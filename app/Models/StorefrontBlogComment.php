<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A visitor's comment on a blog post (Noor Solar move). It is shown at once (the old website's rule) and staff hide the
 * ones that should not stay. The e-mail address is kept for staff and never sent to the website.
 */
class StorefrontBlogComment extends Model
{
    use BelongsToCompany;

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PENDING = 'pending';

    public const STATUS_HIDDEN = 'hidden';

    public const STATUSES = [
        self::STATUS_APPROVED => 'Shown',
        self::STATUS_PENDING => 'Waiting',
        self::STATUS_HIDDEN => 'Hidden',
    ];

    protected $fillable = [
        'company_id', 'storefront_blog_post_id', 'parent_id', 'author_name', 'author_email', 'company_name', 'content', 'status',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(StorefrontBlogPost::class, 'storefront_blog_post_id')->withTrashed();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** What the website shows. */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }
}
