<?php

namespace App\Services\NoorImport;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** One kind of row of the old website, brought into the ERP. */
abstract class Importer
{
    /** The key used in the report, the confirmation file and --only. */
    abstract public function entity(): string;

    abstract public function run(ImportContext $context): void;

    /**
     * The Bangla versions an old row carried in its "...Bn" columns, as the `translations` column of the ERP's own
     * models: field => {bn: text}. Empty ones are left out.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $map  ERP field => the old column holding its Bangla text
     * @return array<string, array{bn: string}>|null
     */
    protected function translations(array $row, array $map): ?array
    {
        $translations = [];

        foreach ($map as $field => $column) {
            $text = trim((string) ($row[$column] ?? ''));

            if ($text !== '') {
                $translations[$field] = ['bn' => $text];
            }
        }

        return $translations === [] ? null : $translations;
    }

    protected function text(mixed $value, ?int $limit = null): ?string
    {
        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        return $limit !== null ? Str::limit($text, $limit, '') : $text;
    }

    /** An ISO date of the old database as a Carbon date; null when it is empty or cannot be read. */
    protected function dateOf(mixed $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Rows of one old table gathered by the column that points at their owner, oldest first (by `$order`: a number
     * compares as a number, text such as an ISO date as text).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<array<string, mixed>>>
     */
    protected function groupedBy(array $rows, string $key, string $order = 'createdAt'): array
    {
        usort($rows, function (array $a, array $b) use ($order): int {
            $left = $a[$order] ?? '';
            $right = $b[$order] ?? '';

            return is_numeric($left) && is_numeric($right) ? $left <=> $right : strcmp((string) $left, (string) $right);
        });

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(string) ($row[$key] ?? '')][] = $row;
        }

        return $grouped;
    }

    /**
     * Makes one record inside its own savepoint, so one bad row is reported and the others still go in.
     *
     * @param  callable(): Model  $make
     */
    protected function create(ImportContext $context, string $sourceId, callable $make): ?Model
    {
        try {
            $record = DB::transaction($make);
            $context->remember($this->entity(), $sourceId, $record);
            $context->report->count($this->entity(), ImportReport::CREATED);

            return $record;
        } catch (Throwable $exception) {
            $context->report->count($this->entity(), ImportReport::FAILED);
            $context->report->note($this->entity(), __('Row :id was not imported: :reason', ['id' => $sourceId, 'reason' => Str::limit($exception->getMessage(), 200)]));

            return null;
        }
    }
}
