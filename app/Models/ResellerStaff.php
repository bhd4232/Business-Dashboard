<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 3: one staff login belonging to one approved reseller. The staff
 * member signs in with their own Customer record (hashed password, same
 * customer guard) and may only handle that reseller's orders, customers
 * and incomplete orders. Money, settings, coupons, expenses and staff
 * management stay with the owner (enforced per page, server-side).
 * Deactivating the row ends the login at once: canAccessPanel() and every
 * page's canAccess() re-check it on each request.
 */
class ResellerStaff extends Model
{
    use BelongsToCompany;

    protected $table = 'reseller_staff';

    protected $fillable = [
        'company_id',
        'reseller_customer_id',
        'customer_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** The approved reseller who owns this staff login. */
    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'reseller_customer_id');
    }

    /** The staff member's own login record. */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
