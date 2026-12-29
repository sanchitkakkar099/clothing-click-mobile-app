<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

// Order progress, one row per order and checkpoint (first time reached).
class order_checkpoints extends Model
{
    public $timestamps = false;

    protected $fillable = ['order_id', 'checkpoint', 'reached_at', 'source', 'created_at'];

    protected $casts = ['order_id' => 'integer'];

    // Order of checkpoints within a method: an order never moves back to a lower one.
    const RANK = [
        'purchased' => 0,
        'ready_for_pickup' => 1, 'picked_up' => 2,
        'in_transit' => 1, 'out_for_delivery' => 2,
        'ready_for_delivery' => 1,
        'delivered' => 3,
    ];

    // What the app shows for each checkpoint: [status, screen title], by delivery method.
    const LABELS = [
        'pickup' => [
            'purchased' => ['Purchased', 'Order has been purchased'],
            'ready_for_pickup' => ['Ready for pickup', 'Order is ready for pickup'],
            'picked_up' => ['Picked up', 'Order has been picked up'],
        ],
        'shipping' => [
            'purchased' => ['Purchased', 'Order has been purchased'],
            'in_transit' => ['On its way', 'Order is on its way'],
            'out_for_delivery' => ['Out for delivery', 'Order is out for delivery'],
            'delivered' => ['Delivered', 'Order has been delivered'],
        ],
        'local_delivery' => [
            'purchased' => ['Purchased', 'Order has been purchased'],
            'ready_for_delivery' => ['Ready for delivery', 'Order is ready for delivery'],
            'delivered' => ['Delivered', 'Order has been delivered'],
        ],
    ];

    /** Record a checkpoint once. Returns true when it is new (so callers notify only once). */
    public static function reach($orderId, $checkpoint, $reachedAt = null, $source = 'app')
    {
        $inserted = DB::table('order_checkpoints')->insertOrIgnore([
            'order_id' => $orderId,
            'checkpoint' => $checkpoint,
            'reached_at' => $reachedAt ?: now(),
            'source' => $source,
        ]);

        if ($inserted) {
            $current = DB::table('orders')->where('id', $orderId)->value('checkpoint');
            if (!$current || (self::RANK[$checkpoint] ?? 0) > (self::RANK[$current] ?? 0)) {
                DB::table('orders')->where('id', $orderId)->update(['checkpoint' => $checkpoint]);
            }
        }

        return (bool) $inserted;
    }
}
