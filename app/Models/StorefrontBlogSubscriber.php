<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Someone who asked the website for the blog's newsletter (Noor Solar move). One row per e-mail address and company. */
class StorefrontBlogSubscriber extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'email', 'locale', 'unsubscribed_at'];

    protected $casts = ['unsubscribed_at' => 'datetime'];

    public function isSubscribed(): bool
    {
        return $this->unsubscribed_at === null;
    }

    public function scopeSubscribed(Builder $query): Builder
    {
        return $query->whereNull('unsubscribed_at');
    }
}
