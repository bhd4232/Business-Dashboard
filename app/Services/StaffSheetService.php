<?php

namespace App\Services;

use App\Models\StaffSheet;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * The rules of the staff sheets (Noor Solar move, step 1b part 2; the website's `src/lib/mobile/sheets.ts`): a title of
 * at most 120 characters, the grid in the website's shape (`{columns, data: [[...]], ...}`) of at most 2 MB, the two
 * starter templates (blank, price list) and the save check: a save that names the `updated_at` the person opened, while
 * someone else has saved since, is refused with StaffSheetConflictException (HTTP 409) instead of overwriting their work.
 */
class StaffSheetService
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const MAX_TITLE = 120;

    public const TEMPLATE_BLANK = 'blank';

    public const TEMPLATE_PRICE_LIST = 'price-list';

    public const TEMPLATES = [
        self::TEMPLATE_BLANK => 'Blank sheet',
        self::TEMPLATE_PRICE_LIST => 'Price list',
    ];

    public function create(string $title, string $template, string $visibility, User $by): StaffSheet
    {
        $grid = $this->clean($this->starter($template));

        return StaffSheet::query()->create([
            'title' => $this->title($title),
            'data' => $grid['data'],
            'row_count' => $grid['rows'],
            'col_count' => $grid['cols'],
            'visibility' => $this->visibility($visibility),
            'owner_id' => $by->getKey(),
            'created_by' => $by->getKey(),
            'updated_by' => $by->getKey(),
        ]);
    }

    /**
     * Saves a rename, the grid and/or who sees it. `$changes`: `title?`, `data?` (array or JSON text), `visibility?`
     * (owner only). `$baseUpdatedAt` is the `updated_at` the person opened (ISO 8601); null skips the check.
     *
     * @param  array<string, mixed>  $changes
     */
    public function save(StaffSheet $sheet, array $changes, ?string $baseUpdatedAt, User $by): StaffSheet
    {
        if (! $sheet->isOpenTo($by)) {
            throw ValidationException::withMessages(['sheet' => __('That sheet was not found.')]);
        }

        if ($baseUpdatedAt !== null && $baseUpdatedAt !== '' && $this->version($sheet) !== $this->normalizeVersion($baseUpdatedAt)) {
            throw new StaffSheetConflictException($sheet->updater?->name);
        }

        $fill = ['updated_by' => $by->getKey()];

        if (array_key_exists('title', $changes)) {
            $fill['title'] = $this->title((string) $changes['title']);
        }

        if (array_key_exists('data', $changes)) {
            $grid = $this->clean($changes['data']);
            $fill += ['data' => $grid['data'], 'row_count' => $grid['rows'], 'col_count' => $grid['cols']];
        }

        if (array_key_exists('visibility', $changes)) {
            $visibility = $this->visibility((string) $changes['visibility']);

            if ($visibility !== $sheet->visibility && (int) $sheet->owner_id !== (int) $by->getKey()) {
                throw ValidationException::withMessages(['visibility' => __('Only the person who made the sheet can change who sees it.')]);
            }

            $fill['visibility'] = $visibility;
        }

        $sheet->fill($fill);
        // A save always moves the version on, even within the same second, so the next stale save is caught.
        $sheet->updated_at = now()->max($sheet->updated_at?->copy()->addSecond() ?? now());
        $sheet->save();

        return $sheet;
    }

    /** The version a person opened: `updated_at` in ISO 8601 (seconds). */
    public function version(StaffSheet $sheet): string
    {
        return (string) $sheet->updated_at?->copy()->utc()->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * Checks and measures a grid.
     *
     * @return array{data: array<string, mixed>, rows: int, cols: int}
     */
    public function clean(mixed $raw): array
    {
        $value = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($value) || array_is_list($value) || ! isset($value['data']) || ! is_array($value['data'])) {
            throw ValidationException::withMessages(['data' => __('The sheet data is not valid.')]);
        }

        foreach ($value['data'] as $row) {
            if (! is_array($row) || ! array_is_list($row)) {
                throw ValidationException::withMessages(['data' => __('The sheet data is not valid.')]);
            }
        }

        $value['data'] = array_values($value['data']);
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);

        if ($json === false || strlen($json) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['data' => __('The sheet is too big (more than 2 MB).')]);
        }

        $columns = isset($value['columns']) && is_array($value['columns']) ? count($value['columns']) : 0;
        $cols = max([$columns, 0, ...array_map('count', $value['data'])]);

        return ['data' => $value, 'rows' => count($value['data']), 'cols' => $cols];
    }

    /**
     * A starter grid, as on the website: blank (6 columns, 20 rows) or the price list (7 columns with a bold title row
     * and the markup formula in the last column).
     *
     * @return array<string, mixed>
     */
    public function starter(string $template): array
    {
        if ($template === self::TEMPLATE_PRICE_LIST) {
            $headers = ['Model / Spec', 'Voltage', 'Capacity', 'Energy', 'Dealer Price', 'MRP', 'Markup %'];
            $rows = [['Lithium Battery', '', '', '', '', '', '']];

            for ($r = 0; $r < 8; $r++) {
                $line = count($rows) + 1;
                $rows[] = ['', '', '', '', '', '', "=IF(E{$line}>0,ROUND((F{$line}-E{$line})/E{$line}*100,1),\"\")"];
            }

            return [
                'columns' => array_map(fn (string $title, int $i): array => [
                    'title' => $title,
                    'width' => $i === 0 ? 170 : 100,
                    'type' => 'text',
                    'align' => $i === 0 ? 'left' : 'right',
                ], $headers, array_keys($headers)),
                'data' => $rows,
                'style' => ['A1' => 'font-weight:bold;background-color:#E3EDE1;'],
                'mergeCells' => ['A1' => [7, 1]],
            ];
        }

        return [
            'columns' => array_fill(0, 6, ['title' => '', 'width' => 110, 'type' => 'text']),
            'data' => array_fill(0, 20, array_fill(0, 6, '')),
        ];
    }

    protected function title(string $title): string
    {
        $title = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $title)), 0, self::MAX_TITLE);

        if ($title === '') {
            throw ValidationException::withMessages(['title' => __('Give the sheet a name.')]);
        }

        return $title;
    }

    protected function visibility(string $visibility): string
    {
        $visibility = strtolower(trim($visibility)) ?: StaffSheet::VISIBILITY_TEAM;

        if (! array_key_exists($visibility, StaffSheet::VISIBILITIES)) {
            throw ValidationException::withMessages(['visibility' => __('Choose who sees the sheet: only you or the team.')]);
        }

        return $visibility;
    }

    protected function normalizeVersion(string $value): string
    {
        try {
            return \Carbon\CarbonImmutable::parse($value)->utc()->format('Y-m-d\TH:i:s\Z');
        } catch (\Throwable) {
            return $value;
        }
    }
}
