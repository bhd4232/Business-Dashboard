<?php

namespace App\Services\Email\Inbox\Imap;

use App\Models\EmailImport;
use App\Models\EmailMessage;
use App\Services\Email\Inbox\InboundEmailService;
use Throwable;

/**
 * Reads the Inbox and the Sent folder of another mail account over IMAP and puts the messages into an ERP mailbox
 * (Email inbox → settings → Import mail). Read-only on the mail server. It works in rounds so a big mailbox never holds one
 * queue job for long: each round reads for about {@see self::BUDGET_SECONDS}, saves where it stopped ({@see EmailImport::$position},
 * {@see EmailImport::$last_uid}) and says whether another round is needed. A message already held (same Message-ID) is skipped,
 * so a run can be started again at any time.
 */
class ImapMailImporter
{
    public const BUDGET_SECONDS = 45;

    /** Messages in a row the ERP could not store before the run gives up (a broken database, not a broken mail). */
    private const GIVE_UP_AFTER = 20;

    public function __construct(private InboundEmailService $inbound) {}

    /**
     * @param  (callable(string, int): ImapConnection)|null  $connect  tests give a fake connection
     * @return bool true when another round is needed
     */
    public function run(EmailImport $import, ?callable $connect = null, ?int $budget = null): bool
    {
        $mailbox = $import->mailbox()->first();

        if ($mailbox === null || ! $import->isActive()) {
            return false;
        }

        $deadline = microtime(true) + ($budget ?? self::BUDGET_SECONDS);
        $connection = null;

        try {
            $connection = $connect !== null ? $connect($import->host, (int) $import->port) : ImapConnection::open($import->host, (int) $import->port);
            $connection->login($import->username, (string) $import->password);

            $import->forceFill(['status' => EmailImport::RUNNING, 'started_at' => $import->started_at ?? now()])->save();

            if ($import->plan === null) {
                $this->plan($import, $connection);
            }

            $more = $this->read($import, $connection, $mailbox, $deadline);
        } catch (Throwable $exception) {
            $this->fail($import, $exception instanceof ImapException ? $exception->getMessage() : __('The import stopped because of an error. Start it again to continue where it stopped.'));

            if (! $exception instanceof ImapException) {
                report($exception);
            }

            return false;
        } finally {
            $connection?->logout();
        }

        if (! $more) {
            // The run is over: the password is not needed any more.
            $import->forceFill(['status' => EmailImport::DONE, 'password' => null, 'finished_at' => now()])->save();
        }

        return $more;
    }

    /** Which folders to read (the Inbox, and the Sent folder when there is one) and how many messages they hold. */
    private function plan(EmailImport $import, ImapConnection $connection): void
    {
        $folders = $connection->folders();
        $plan = [];
        $total = 0;

        $inbox = collect($folders)->first(fn (array $f): bool => strcasecmp($f['name'], 'INBOX') === 0);

        if ($inbox !== null) {
            $plan[] = ['name' => $inbox['name'], 'direction' => EmailMessage::IN];
        }

        $sent = collect($folders)->first(fn (array $f): bool => in_array('\\sent', $f['flags'], true))
            ?? collect($folders)->first(fn (array $f): bool => preg_match('/(^|[.\/])sent( items| mail| messages)?$/i', $f['name']) === 1);

        if ($sent !== null && ($inbox === null || $sent['name'] !== $inbox['name'])) {
            $plan[] = ['name' => $sent['name'], 'direction' => EmailMessage::OUT];
        }

        if ($plan === []) {
            throw new ImapException(__('The mail account has no Inbox to read.'));
        }

        foreach ($plan as $folder) {
            $total += $connection->examine($folder['name']);
        }

        $import->forceFill(['plan' => $plan, 'total' => $total, 'position' => 0, 'last_uid' => 0])->save();
    }

    private function read(EmailImport $import, ImapConnection $connection, \App\Models\EmailMailbox $mailbox, float $deadline): bool
    {
        $plan = (array) $import->plan;
        $bad = 0;

        while (isset($plan[$import->position])) {
            $folder = $plan[$import->position];
            $connection->examine($folder['name']);

            foreach (array_filter($connection->uids(), fn (int $uid): bool => $uid > (int) $import->last_uid) as $uid) {
                if (microtime(true) > $deadline) {
                    $import->save();

                    return true;
                }

                try {
                    $raw = $connection->message($uid);
                    $result = $raw === null ? null : $this->inbound->import($mailbox, $raw, $folder['direction']);

                    if ($result === null) {
                        $import->failed++;
                    } elseif ($result->duplicate) {
                        $import->skipped++;
                    } else {
                        $import->imported++;
                    }

                    $bad = 0;
                } catch (ImapException $exception) {
                    throw $exception;
                } catch (Throwable $exception) {
                    report($exception);
                    $import->failed++;

                    if (++$bad >= self::GIVE_UP_AFTER) {
                        throw $exception;
                    }
                }

                $import->last_uid = $uid;

                if (($import->imported + $import->skipped + $import->failed) % 10 === 0) {
                    $import->save();
                }
            }

            $import->position++;
            $import->last_uid = 0;
            $import->save();
        }

        return false;
    }

    private function fail(EmailImport $import, string $message): void
    {
        $import->forceFill(['status' => EmailImport::FAILED, 'password' => null, 'error' => mb_substr($message, 0, 500), 'finished_at' => now()])->save();
    }
}
