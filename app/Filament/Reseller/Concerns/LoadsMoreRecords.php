<?php

namespace App\Filament\Reseller\Concerns;

/**
 * "Load more" under a phone card list (owner-approved boards, 2026-11-06): one tap shows the next page of
 * records below the ones already on screen, by raising the table's records-per-page one step. Large screens keep
 * the normal page links.
 */
trait LoadsMoreRecords
{
    /** The steps the list grows by; the table's per-page options must contain them. */
    protected function loadMoreSteps(): array
    {
        return [10, 25, 50, 100];
    }

    public function canLoadMore(): bool
    {
        $perPage = (int) ($this->getTableRecordsPerPage() ?: $this->loadMoreSteps()[0]);

        return $perPage < max($this->loadMoreSteps())
            && $this->getTableRecords()->total() > $perPage;
    }

    public function loadMore(): void
    {
        $perPage = (int) ($this->getTableRecordsPerPage() ?: $this->loadMoreSteps()[0]);

        foreach ($this->loadMoreSteps() as $step) {
            if ($step > $perPage) {
                $this->tableRecordsPerPage = $step;
                $this->resetPage();

                return;
            }
        }
    }
}
