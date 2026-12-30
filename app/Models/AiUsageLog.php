<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Scopes\CompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One call to an AI service, as App\Services\Ai\AiUsage writes it. A log: nothing edits or deletes a row by hand;
 * rows older than thirteen months are pruned.
 */
class AiUsageLog extends Model
{
    use BelongsToCompany;
    use MassPrunable;

    public const KEEP_MONTHS = 13;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'units' => 'integer',
            'cost_usd' => 'decimal:6',
            'duration_ms' => 'integer',
        ];
    }

    public function prunable(): Builder
    {
        return static::query()->withoutGlobalScope(CompanyScope::class)->where('created_at', '<', now()->subMonths(self::KEEP_MONTHS));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
