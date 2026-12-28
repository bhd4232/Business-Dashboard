@php
    use App\Models\ExpenseCategory;
    use Illuminate\Support\Str;

    $description = $record->description ? Str::limit($record->description, 110) : null;
@endphp

<div class="zz-expense-category-card">
    <div class="zz-expense-category-card-top">
        <div class="zz-expense-category-card-identity">
            <b>{{ $record->name }}</b>
        </div>
        @if (! $record->is_active)
            <span class="zz-expense-category-card-status">{{ __('Inactive') }}</span>
        @endif
    </div>

    @if ($description)
        <p class="zz-expense-category-card-description">{{ $description }}</p>
    @endif

    @if ($record->trashed())
        <div class="zz-expense-category-card-trash">{{ __('Moved to trash at') }} {{ \App\Support\LocalTime::dateTime($record->deleted_at) }}</div>
    @endif
</div>
