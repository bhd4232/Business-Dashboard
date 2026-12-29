@php
    use App\Filament\Pages\ToChase;
    use App\Support\LocalTime;

    $page = $getLivewire();
@endphp

<div class="zz-chase-card">
    <div class="zz-chase-card-head">
        <div class="zz-chase-card-identity">
            <b>{{ $record['name'] ?: __('No name') }}</b>
            <a href="tel:+{{ $record['phone'] }}">{{ $record['phone'] }}</a>
        </div>
        <span class="zz-chase-card-time">{{ LocalTime::todayOrDateTime($record['last_at']) }}</span>
    </div>
    @if (filled($record['detail']))
        <p class="zz-chase-card-detail">{{ $record['detail'] }}</p>
    @endif
    @if ($page->showsSources())
        <div class="zz-chase-card-sources">
            @foreach ($record['sources'] as $source)
                <x-filament::badge :color="ToChase::sourceColor($source)">{{ ToChase::sourceLabel($source) }}</x-filament::badge>
            @endforeach
        </div>
    @endif
    @if ($page->openView() === 'contacted')
        <span class="zz-chase-card-contacted">{{ __('Contacted :when', ['when' => LocalTime::todayOrDateTime($record['contacted_at'])]) }}</span>
    @endif
</div>
