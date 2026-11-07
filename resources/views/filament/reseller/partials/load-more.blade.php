{{-- Under a phone card list: one tap shows more (LoadsMoreRecords). --}}
@if ($this->canLoadMore())
    <button type="button" wire:click="loadMore" class="rp-load-more md:hidden" data-load-more>{{ __('Show more') }}</button>
@endif
