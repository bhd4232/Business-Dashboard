<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Filament\Support\Colors\Color;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A label on chat customers (Wholesale, Repeat buyer ...). Made in the ERP, or taken from a QR-linked number's
 * WhatsApp Business labels. Per company; see App\Services\Crm\ChatLabelService.
 */
class ChatLabel extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    /** The colours a label may have (names Filament knows as badge colours, see AppServiceProvider). */
    public const COLORS = [
        'blue' => 'Blue',
        'green' => 'Green',
        'orange' => 'Orange',
        'purple' => 'Purple',
        'amber' => 'Yellow',
        'red' => 'Red',
        'gray' => 'Grey',
    ];

    private const PALETTES = [
        'blue' => Color::Blue,
        'green' => Color::Green,
        'orange' => Color::Orange,
        'purple' => Color::Purple,
        'amber' => Color::Amber,
        'red' => Color::Red,
        'gray' => Color::Gray,
    ];

    protected $fillable = ['company_id', 'name', 'color', 'from_phone'];

    protected $casts = ['from_phone' => 'boolean'];

    /**
     * The Filament palette of a label colour, for a badge's colour.
     *
     * @return array<int, string>
     */
    public static function palette(?string $color): array
    {
        return self::PALETTES[$color] ?? Color::Blue;
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ChatLabelContact::class);
    }

    public function phoneLabels(): HasMany
    {
        return $this->hasMany(WhatsAppPhoneLabel::class);
    }

    /** Still used somewhere: made in the ERP, on a phone now, or put on a customer. */
    public function scopeInUse(Builder $query): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->where('chat_labels.from_phone', false)
            ->orWhereHas('phoneLabels', fn (Builder $phone): Builder => $phone->where('deleted_on_phone', false))
            ->orWhereHas('contacts'));
    }

    /** Its name is the phone's while a phone still has it, so renaming happens there. */
    public function isNamedByPhone(): bool
    {
        return $this->phoneLabels()->where('deleted_on_phone', false)->exists();
    }
}
