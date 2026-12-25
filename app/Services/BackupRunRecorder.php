<?php

namespace App\Services;

use App\Models\BackupRun;
use App\Support\MemoryLimit;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Wraps one backup so it leaves a `backup_runs` row: running, then success
 * (file name, size, checksum) or failed (the reason).
 *
 * Writing the record must never be the reason a backup does not happen: a
 * pre-deploy backup runs before `migrate`, when the table may not exist yet,
 * and a broken database fails the backup itself anyway. So every database
 * call here is guarded and a problem is only logged.
 *
 * A scheduled or deploy backup that fails is also reported to the Super
 * Admins (Deploy Error Logs + bell), but only for the first failure in a row:
 * an hourly job that keeps failing must not send 24 alerts a day.
 */
class BackupRunRecorder
{
    /** Memory set aside while a backup runs, so that a "memory exhausted" error can still be reported. */
    private const CRASH_RESERVE_BYTES = 8 * 1024 * 1024;

    /**
     * @param  callable(): array{name?: string, size?: int, sha256?: string|null, note?: string, offsite?: array}  $work
     * @return array<string, mixed> what $work returned
     */
    public function record(string $scope, string $kind, callable $work): array
    {
        // Also for a backup started from the panel: a web request has the server's lower limit.
        MemoryLimit::atLeast();

        $previousFailed = (bool) $this->safely(fn (): bool => $this->lastFinishedStatus($scope, $kind) === BackupRun::STATUS_FAILED);
        $run = $this->safely(fn (): ?BackupRun => $this->start($scope, $kind));
        $finished = false;

        // A fatal PHP error (memory exhausted, time limit) cannot be caught: the catch below never
        // runs and the row would stay "running" until the next run called it "interrupted". The
        // shutdown function still runs after such an error, so it writes the real reason.
        if ($run !== null) {
            register_shutdown_function(function () use ($run, &$finished): void {
                if (! $finished) {
                    $this->closeAfterCrash($run, error_get_last());
                }
            });
        }

        // Laravel keeps only 32 KB aside to report a fatal error with. That was not enough on the
        // server: reporting ran out of memory a second time, so nothing was printed and the
        // shutdown function above never ran. Laravel frees this reserve before it reports.
        $reserve = HandleExceptions::$reservedMemory;
        HandleExceptions::$reservedMemory = str_repeat('x', self::CRASH_RESERVE_BYTES);

        try {
            $result = $work();
        } catch (Throwable $exception) {
            $finished = true;
            HandleExceptions::$reservedMemory = $reserve;

            $this->safely(fn () => $run?->update([
                'status' => BackupRun::STATUS_FAILED,
                'error' => Str::limit($exception->getMessage(), 2000, ''),
                'finished_at' => now(),
            ]));

            if ($kind !== BackupRun::KIND_MANUAL && ! $previousFailed) {
                $this->safely(fn () => app(DeploymentErrorReporter::class)->report(
                    "backup:{$scope}:{$kind}",
                    $exception,
                    ['scope' => $scope, 'kind' => $kind],
                ));
            }

            throw $exception;
        }

        $finished = true;
        HandleExceptions::$reservedMemory = $reserve;

        $this->safely(function () use ($run, $result): void {
            $values = [
                'status' => BackupRun::STATUS_SUCCESS,
                'filename' => $result['name'] ?? null,
                'size_bytes' => $result['size'] ?? null,
                'sha256' => $result['sha256'] ?? null,
                'finished_at' => now(),
            ];

            // Columns added after the table: a deploy takes its pre-migration backup before
            // they exist, and that run must still be recorded as a success.
            if (isset($result['offsite']) && Schema::hasColumn('backup_runs', 'offsite_at')) {
                $values['offsite_at'] = now();

                if (Schema::hasColumn('backup_runs', 'offsite_to')) {
                    $values['offsite_to'] = implode(',', array_keys((array) ($result['offsite']['destinations'] ?? [])));
                }
            }

            // A place that did not get the copy is not an error of the backup, but it must show.
            $failed = (array) ($result['offsite']['failed'] ?? []);
            $note = collect([
                $result['note'] ?? null,
                $failed !== [] ? 'Not sent to '.implode(', ', array_keys($failed)).': '.implode(' ', $failed) : null,
            ])->filter()->implode(' · ');

            if ($note !== '' && Schema::hasColumn('backup_runs', 'note')) {
                $values['note'] = Str::limit($note, 500, '');
            }

            $run?->update($values);
        });

        return $result;
    }

    /**
     * Closes a run whose process ended before it finished, with the PHP error that ended it when
     * there was one. Never throws: it runs at shutdown, possibly with the memory used up.
     *
     * @param  array{type?: int, message?: string, file?: string, line?: int}|null  $lastError  error_get_last()
     */
    public function closeAfterCrash(BackupRun $run, ?array $lastError): void
    {
        $fatal = [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];

        $reason = $lastError !== null && in_array($lastError['type'] ?? 0, $fatal, true)
            ? 'Stopped by a PHP error: '.($lastError['message'] ?? '').' ('.basename((string) ($lastError['file'] ?? '')).':'.($lastError['line'] ?? 0).')'
            : 'The process ended before the backup finished (stopped from outside, for example by a restart).';

        $this->safely(fn () => $run->update([
            'status' => BackupRun::STATUS_FAILED,
            'error' => Str::limit($reason, 2000, ''),
            'finished_at' => now(),
        ]));
    }

    /**
     * A run that is already over, recorded afterwards. A restore replaces the database, and
     * with it the row a start-then-finish record() would have been updating, so it writes one
     * row when everything is done. Never throws.
     *
     * @param  array{status?: string, filename?: string|null, size?: int|null, error?: string|null, note?: string|null, started_at?: \Carbon\CarbonInterface}  $values
     */
    public function recordFinished(string $scope, string $kind, array $values): void
    {
        $this->safely(function () use ($scope, $kind, $values): void {
            if (! Schema::hasTable('backup_runs')) {
                return;
            }

            $row = [
                'scope' => $scope,
                'kind' => $kind,
                'status' => $values['status'] ?? BackupRun::STATUS_SUCCESS,
                'filename' => $values['filename'] ?? null,
                'size_bytes' => $values['size'] ?? null,
                'error' => isset($values['error']) ? Str::limit((string) $values['error'], 2000, '') : null,
                'started_at' => $values['started_at'] ?? now(),
                'finished_at' => now(),
            ];

            if (filled($values['note'] ?? null) && Schema::hasColumn('backup_runs', 'note')) {
                $row['note'] = Str::limit((string) $values['note'], 500, '');
            }

            BackupRun::query()->create($row);
        });
    }

    /**
     * Drops the "running" rows a restored database comes with. A dump is taken while its own
     * backup is still recorded as running, so every restore brings one back that would stay
     * "running" for ever; nothing can be running in a database that was just loaded.
     */
    public function discardUnfinished(): void
    {
        $this->safely(function (): void {
            if (Schema::hasTable('backup_runs')) {
                BackupRun::query()->where('status', BackupRun::STATUS_RUNNING)->delete();
            }
        });
    }

    /** The checksum recorded when this file was made, or null when none was recorded. */
    public function recordedChecksum(string $filename): ?string
    {
        return $this->safely(function () use ($filename): ?string {
            if (! Schema::hasTable('backup_runs')) {
                return null;
            }

            return BackupRun::query()
                ->where('filename', $filename)
                ->where('status', BackupRun::STATUS_SUCCESS)
                ->whereNotNull('sha256')
                ->latest('id')
                ->value('sha256');
        });
    }

    protected function start(string $scope, string $kind): ?BackupRun
    {
        if (! Schema::hasTable('backup_runs')) {
            return null;
        }

        // A run that never finished (the container restarted in the middle of
        // it) would stay "running" for ever: close it before starting a new one.
        BackupRun::query()
            ->where('scope', $scope)
            ->where('kind', $kind)
            ->where('status', BackupRun::STATUS_RUNNING)
            ->where('started_at', '<', now()->subSeconds((int) config('backup.database.timeout', 900) + 300))
            ->update([
                'status' => BackupRun::STATUS_FAILED,
                'error' => 'Interrupted before it finished (the server may have restarted).',
                'finished_at' => now(),
            ]);

        return BackupRun::query()->create([
            'scope' => $scope,
            'kind' => $kind,
            'status' => BackupRun::STATUS_RUNNING,
            'started_at' => now(),
        ]);
    }

    protected function lastFinishedStatus(string $scope, string $kind): ?string
    {
        if (! Schema::hasTable('backup_runs')) {
            return null;
        }

        return BackupRun::query()
            ->where('scope', $scope)
            ->where('kind', $kind)
            ->whereIn('status', [BackupRun::STATUS_SUCCESS, BackupRun::STATUS_FAILED])
            ->latest('id')
            ->value('status');
    }

    protected function safely(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            Log::warning('Could not record the backup run: '.$exception->getMessage());

            return null;
        }
    }
}
