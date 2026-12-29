<div class="space-y-3">
    @if (filled($notice))
        <div class="rounded-lg bg-warning-50 p-3 text-sm text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">
            {{ $notice }}
        </div>
    @endif

    @if (filled($about))
        <div class="flex justify-end"><x-info-tip :text="$about" /></div>
    @endif

    {{-- On a phone each row is a card, where the log has one (the table is inside the Logs page, so the class is here). --}}
    <div @class(['zz-card-list-page' => $this->getTable()->getColumn('phone_card') !== null])>
        {{ $this->table }}
    </div>
</div>
