<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['grn_no', 'purchase_order_id', 'received_on', 'total_amount', 'received_by', 'status', 'notes'])]
class GoodsReceived extends Model
{
    protected $table = 'goods_received';

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'total_amount' => 'decimal:2',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
