<?php

namespace App\Services\NoorImport;

/** What an import run did (or, in a dry run, would do), part by part, with the things the owner must look at. */
final class ImportReport
{
    public const CREATED = 'created';

    public const EXISTING = 'existing';

    public const UNCONFIRMED = 'unconfirmed';

    public const SKIPPED = 'skipped';

    public const FAILED = 'failed';

    public const OUTCOMES = [self::CREATED, self::EXISTING, self::UNCONFIRMED, self::SKIPPED, self::FAILED];

    /** @var array<string, array<string, int>> entity => outcome => rows */
    private array $counts = [];

    /** @var array<string, list<string>> */
    private array $notes = [];

    /** @var array<string, array<string, array<string, mixed>>> entity => source id => {label, confirm, …} */
    private array $review = [];

    private int $files = 0;

    public function count(string $entity, string $outcome, int $times = 1): void
    {
        if ($times < 1) {
            return;
        }

        $this->counts[$entity][$outcome] = ($this->counts[$entity][$outcome] ?? 0) + $times;
    }

    public function note(string $entity, string $message): void
    {
        $this->notes[$entity][] = $message;
    }

    /**
     * A row the owner has to confirm (or has confirmed) before it is imported. `$extra` adds fields the owner fills in
     * next to "confirm" (for example the status a closed quotation request is to get); none by default.
     *
     * @param  array<string, mixed>  $extra
     */
    public function review(string $entity, string $sourceId, string $label, bool $confirmed, array $extra = []): void
    {
        $this->review[$entity][$sourceId] = ['label' => $label, 'confirm' => $confirmed] + $extra;
    }

    public function file(): void
    {
        $this->files++;
    }

    public function filesCopied(): int
    {
        return $this->files;
    }

    /** @return array<string, array<string, int>> */
    public function counts(): array
    {
        return $this->counts;
    }

    public function total(string $entity, string $outcome): int
    {
        return $this->counts[$entity][$outcome] ?? 0;
    }

    /** @return array<string, list<string>> */
    public function notes(): array
    {
        return $this->notes;
    }

    /** @return array<string, array<string, array<string, mixed>>> */
    public function reviewRows(): array
    {
        return $this->review;
    }

    public function hasFailures(): bool
    {
        foreach ($this->counts as $outcomes) {
            if (($outcomes[self::FAILED] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }
}
