@php
    use App\Filament\Resources\Expenses\ExpenseResource;
    use App\Support\MoneyFormatter;

    $scan = $getLivewire()->getRecord();
@endphp

<div class="zz-pv">
    <section class="zz-pd-card zz-scan-lines">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-list-bullet" class="zz-pd-hi" />
            {{ __('Expense lines') }}
        </h3>

        @forelse ($scan->items as $item)
            <article class="zz-scan-line">
                <div class="zz-scan-line-top">
                    <div class="zz-scan-line-date">
                        <b>{{ \App\Support\LocalTime::date($item->expense_date, __('No date')) }}</b>
                        <small>{{ $item->description ?: '—' }}</small>
                    </div>
                    <b class="zz-scan-line-amount">{{ $item->amount !== null ? MoneyFormatter::screenCurrency((float) $item->amount, 'BDT') : '—' }}</b>
                </div>
                <div class="zz-scan-line-meta">
                    <span>{{ $item->category?->name ?: ($item->new_category_name ? __('New: :name', ['name' => $item->new_category_name]) : __('No category')) }}</span>
                    <span>{{ $item->account?->name ?: __('No account') }}</span>
                    @if ($item->reference)
                        <span>{{ $item->reference }}</span>
                    @endif
                </div>
                @if ($item->expense)
                    <a href="{{ ExpenseResource::getUrl('view', ['record' => $item->expense]) }}" class="zz-scan-line-link">{{ __('Expense') }} {{ $item->expense->expense_number }}</a>
                @endif
            </article>
        @empty
            <p class="zz-pd-empty">{{ __('No expense lines yet.') }}</p>
        @endforelse
    </section>
</div>
