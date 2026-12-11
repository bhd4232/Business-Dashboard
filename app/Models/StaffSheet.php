<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A staff sheet (Noor Solar move, step 1b part 2): a small grid staff keep together, such as a price list. The grid is
 * `data` in the website's Jspreadsheet shape (`columns`, `data`, and whatever else it carried, kept as it is). A team
 * sheet is open to everyone who uses sheets (`sheets.use`); a private one only to its owner. `StaffSheetService` keeps
 * the rules (size, templates, the save conflict check).
 */
class StaffSheet extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    public const VISIBILITY_TEAM = 'team';

    public const VISIBILITY_PRIVATE = 'private';

    public const VISIBILITIES = [
        self::VISIBILITY_TEAM => 'Team',
        self::VISIBILITY_PRIVATE => 'Only me',
    ];

    protected $fillable = [
        'company_id', 'title', 'data', 'row_count', 'col_count', 'visibility', 'owner_id', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'data' => 'array',
        'row_count' => 'integer',
        'col_count' => 'integer',
    ];

    /** Team sheets and the person's own sheets. */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->where('visibility', self::VISIBILITY_TEAM)
            ->when($user !== null, fn (Builder $mine) => $mine->orWhere('owner_id', $user->getKey())));
    }

    public function isOpenTo(User $user): bool
    {
        return $this->visibility === self::VISIBILITY_TEAM || (int) $this->owner_id === (int) $user->getKey();
    }

    /** Delete (to Trash), restore and delete permanently: the owner, or someone who manages users for a team sheet left behind. */
    public function canBeDeletedBy(User $user): bool
    {
        return (int) $this->owner_id === (int) $user->getKey()
            || ($this->visibility === self::VISIBILITY_TEAM && $user->canManageUsers());
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
