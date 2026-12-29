@php
    use App\Support\LocalTime;
    use Illuminate\Support\Str;

    $question = $this->questionFor($record);
    $reason = $this->handoverReason($record->note);
@endphp

<x-record-card class="zz-unanswered-card" :title="$this->customerName($record)" :aside="LocalTime::todayOrDateTime($record->created_at, '—')">
    <div class="zz-rcard-body">{{ $question ? Str::limit($question, 220) : '—' }}</div>
    @if ($reason)
        <div class="zz-rcard-note">{{ Str::limit($reason, 160) }}</div>
    @endif
</x-record-card>
