{{-- Order activity as a timeline (owner request 2026-11-07): one block per day, newest first, an icon coloured by what kind of event it was, the sentence, and the time. $feed comes from OrderActivityFeedService::narrate(). --}}
@php
    $icons = [
        'created' => 'heroicon-o-plus-circle', 'viewed' => 'heroicon-o-eye', 'printed' => 'heroicon-o-printer', 'status' => 'heroicon-o-arrow-path',
        'money' => 'heroicon-o-banknotes', 'courier' => 'heroicon-o-truck', 'deleted' => 'heroicon-o-trash', 'edit' => 'heroicon-o-pencil-square',
    ];
    $days = $feed->groupBy(fn (array $entry): string => $entry['at']?->format('Y-m-d') ?? '');
    $dayLabel = function (string $day): string {
        if ($day === '') {
            return '';
        }

        $date = \Illuminate\Support\Carbon::parse($day);

        return $date->isToday() ? __('Today') : ($date->isYesterday() ? __('Yesterday') : $date->localFormat('d M Y'));
    };
@endphp
<div class="zz-tl">
    @foreach ($days as $day => $entries)
        <section class="zz-tl-day">
            <h4 class="zz-tl-dayh">{{ $dayLabel((string) $day) }}</h4>
            <ol class="zz-tl-list">
                @foreach ($entries as $entry)
                    <li class="zz-tl-item zz-tl-{{ $entry['tone'] ?? 'info' }}">
                        <span class="zz-tl-dot"><x-filament::icon :icon="$icons[$entry['kind'] ?? 'edit'] ?? 'heroicon-o-pencil-square'" class="zz-tl-ic" /></span>
                        <div class="zz-tl-body">
                            <p>{{ $entry['text'] }}</p>
                            <time>{{ $entry['at']?->localFormat('h:i A') }}</time>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach
</div>
