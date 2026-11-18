<?php

namespace App\Models\Concerns;

use App\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Relations hanging off a loaded record follow that record, not whichever
 * company happens to be chosen: the record itself came through CompanyScope,
 * and its related rows are tied to it by a key. A webhook, a queued job or a
 * command that has no company chosen can therefore still read an order's items
 * or a conversation's channel (audit SEC-18). Direct queries (`Model::query()`)
 * and route model binding stay scoped.
 *
 * Part of BelongsToCompany; a model without a company_id of its own that points
 * at company-owned models (a message, a lead activity) uses it directly.
 */
trait RelationsFollowTheirRecord
{
    protected function newBelongsTo(Builder $query, Model $child, $foreignKey, $ownerKey, $relation)
    {
        return parent::newBelongsTo($query->withoutGlobalScope(CompanyScope::class), $child, $foreignKey, $ownerKey, $relation);
    }

    protected function newHasOne(Builder $query, Model $parent, $foreignKey, $localKey)
    {
        return parent::newHasOne($query->withoutGlobalScope(CompanyScope::class), $parent, $foreignKey, $localKey);
    }

    protected function newHasMany(Builder $query, Model $parent, $foreignKey, $localKey)
    {
        return parent::newHasMany($query->withoutGlobalScope(CompanyScope::class), $parent, $foreignKey, $localKey);
    }
}
