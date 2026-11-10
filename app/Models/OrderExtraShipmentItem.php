<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderExtraShipmentItem extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'order_extra_shipment_id', 'product_id', 'product_variant_id', 'name', 'quantity'];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(OrderExtraShipment::class, 'order_extra_shipment_id');
    }
}
