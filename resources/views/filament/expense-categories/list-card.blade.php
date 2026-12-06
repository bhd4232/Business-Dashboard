@php
    use App\Models\ExpenseCategory;
    use Illuminate\Support\Str;

    $description = $record->description ? Str::limit($record->description, 110) : null;
@endphp

<div class="zz-expense-category-card">
    <div class="zz-expense-category-card-top">
        <div class="zz-expense-category-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ __('Slug') }}: {{ $record->slug }}</span>
        </div>
        <span class="zz-expense-category-card-status {{ $record->is_active ? 'zz-expense-category-card-status-ok' : '' }}">{{ $record->is_active ? __('Active') : __('Inactive') }}</span>
    </div>

    @if ($description)
        <p class="zz-expense-category-card-description">{{ $description }}</p>
    @endif

    @if ($record->trashed())
        <div class="zz-expense-category-card-trash">{{ __('Moved to trash at') }} {{ $record->deleted_at?->format('d M Y H:i') }}</div>
    @endif
</div>
