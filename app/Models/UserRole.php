<?php

namespace App\Models;

use App\Models\Concerns\TranslatesSystemName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class UserRole extends Model
{
    use SoftDeletes, TranslatesSystemName;

    /** The roles the system ships with; an admin's own roles keep their typed names. */
    protected function systemMarkerAttribute(): string
    {
        return 'slug';
    }

    protected function systemDefaultNames(): array
    {
        return [...array_values(User::ROLES), 'Trade Owner', 'Website sales', 'Blog writer'];
    }

    protected function isSystemNamedRecord(): bool
    {
        return in_array($this->attributes['slug'] ?? null, [...array_keys(User::ROLES), 'trade_owner', 'website_sales', 'blog_writer'], true);
    }

    protected static function booted(): void
    {
        // Hard stop behind the screens' own warning (owner decision 2026-11-06).
        static::deleting(function (self $role): void {
            if (($why = $role->deleteRefusal()) !== null) {
                throw ValidationException::withMessages(['name' => $why]);
            }
        });
    }

    /** Users who hold this role, those in Trash included (a restore must not leave one without a role). */
    public function usersCount(): int
    {
        return User::withTrashed()->where('role', $this->slug)->count();
    }

    /** Why this role cannot be deleted, or null when no user holds it. */
    public function deleteRefusal(): ?string
    {
        $count = $this->usersCount();

        return $count > 0
            ? __('This role is assigned to :count user(s), so it cannot be deleted. Give those users another role first.', ['count' => $count])
            : null;
    }

    protected $fillable = [
        'name',
        'slug',
        'permissions',
        'is_active',
    ];

    protected $casts = [
        'permissions' => 'array',
        'is_active' => 'boolean',
    ];
}
