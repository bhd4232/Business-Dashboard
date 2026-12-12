<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A visitor's comment on a blog post of the website (Noor Solar move, step 1b), or a reply to one (`parent_id`). Like
 * the Noor Solar website, a comment is shown at once ("approved"); staff hide it or put it back to waiting under
 * Site → Website content → Blog comments. The website shows only approved comments of published posts.
 */
class StorefrontBlogComment extends Model
{
    use BelongsToCompany;
    use SoftDeletes;

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PENDING = 'pending';

    public const STATUS_HIDDEN = 'hidden';

    public const STATUSES = [
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_PENDING => 'Pending',
        self::STATUS_HIDDEN => 'Hidden',
    ];

    protected $fillable = [
        'company_id', 'storefront_blog_post_id', 'parent_id', 'author_name', 'author_email', 'company_name', 'content',
        'status', 'ip_hash',
    ];

    protected $casts = [
        'likes_count' => 'integer',
    ];

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), self::STATUS_APPROVED);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(StorefrontBlogPost::class, 'storefront_blog_post_id')->withTrashed();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
