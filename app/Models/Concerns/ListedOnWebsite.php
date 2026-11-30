<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * What the website's short content lists have in common (testimonials, FAQ, figures, certificates, partners): an
 * "Active" switch, a sort order, and the order the website lists them in. A model that uses it also uses
 * `BelongsToCompany`, `HasTranslations` (when its text has a Bangla version), `NotifiesWebsiteOfStorefrontChanges` and
 * `SoftDeletes`.
 */
trait ListedOnWebsite
{
    protected static function bootListedOnWebsite(): void
    {
        static::creating(function ($model): void {
            $model->sort_order ??= 0;
            $model->is_active ??= true;
        });
    }

    public function initializeListedOnWebsite(): void
    {
        $this->mergeCasts(['is_active' => 'boolean', 'sort_order' => 'integer']);
    }

    /** Only what the owner has left switched on. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }

    /** The order of the website's lists: the owner's sort order, then the oldest first. */
    public function scopeInWebsiteOrder(Builder $query): Builder
    {
        return $query->orderBy($this->qualifyColumn('sort_order'))->orderBy($this->qualifyColumn('id'));
    }
}
