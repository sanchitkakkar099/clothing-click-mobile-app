<?php

namespace App;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class orders extends Model
{
    use HasFactory;

    protected $fillable = [
        'seller_id', 'buyer_id', 'product_id','currency', 'tax', 'total', 'payment_mode', 'transaction_id', 'status', 'shipping_address_id','billing_address_id','type_of_order','shopify_order_id','shopify_order_number','variant_id'
    ];

    // Sent to the app with every order: pickup progress worked out from the order time.
    protected $appends = ['pickup_status', 'processing_at', 'pickup_at'];

    // Pickup orders: "purchased" for the first 5 minutes, then "processing", and "pickup"
    // (ready to collect) 10 minutes after the order. Null for delivery orders.
    const PROCESSING_AFTER_MINUTES = 5;
    const PICKUP_AFTER_MINUTES = 10;

    public function getProcessingAtAttribute()
    {
        return ($this->type_of_order == 2 && $this->created_at)
            ? $this->created_at->copy()->addMinutes(self::PROCESSING_AFTER_MINUTES)->toDateTimeString()
            : null;
    }

    public function getPickupAtAttribute()
    {
        return ($this->type_of_order == 2 && $this->created_at)
            ? $this->created_at->copy()->addMinutes(self::PICKUP_AFTER_MINUTES)->toDateTimeString()
            : null;
    }

    // The app shows order_details.id as the order number, so send the Shopify order number
    // there (#1108 -> 1108) and keep our own id in app_order_id. Orders without a Shopify
    // number keep their own id.
    public function checkpoints()
    {
        return $this->hasMany('App\order_checkpoints', 'order_id', 'id')->orderBy('reached_at')->orderBy('id');
    }

    // type_of_order: 1 = shipping, 2 = pickup, 3 = local delivery
    public function getDeliveryMethodAttribute()
    {
        return [1 => 'shipping', 2 => 'pickup', 3 => 'local_delivery'][(int) $this->type_of_order] ?? 'shipping';
    }

    public function toAppArray()
    {
        $data = $this->toArray();
        unset($data['checkpoints']);

        // Order progress: the checkpoint reached last and when each was reached. Shipping comes
        // from Shopify (carrier updates); pickup still follows the pickup timer.
        // by time; same time -> in checkpoint order (a late event can share a timestamp)
        $history = $this->checkpoints->sortBy(function ($c) {
            return [strtotime($c->reached_at), \App\order_checkpoints::RANK[$c->checkpoint] ?? 0];
        })->map(function ($c) {
            return ['checkpoint' => $c->checkpoint, 'reached_at' => $c->reached_at ? date('c', strtotime($c->reached_at)) : null];
        })->values()->all();
        if (empty($history) && $this->created_at) {
            $history[] = ['checkpoint' => 'purchased', 'reached_at' => $this->created_at->toIso8601String()];
        }
        $checkpoint = $this->checkpoint ?: 'purchased';
        if ($this->pickup_status === 'pickup' && !collect($history)->contains('checkpoint', 'ready_for_pickup')) {
            // the pickup job runs every minute; don't make the app wait for it
            $history[] = ['checkpoint' => 'ready_for_pickup', 'reached_at' => date('c', strtotime($this->pickup_at))];
            $checkpoint = 'ready_for_pickup';
        }
        $data['delivery_method'] = $this->delivery_method;
        // carrier tracking (shipping orders); empty until the vendor adds tracking in Shopify
        $data['tracking_company'] = (string) ($this->tracking_company ?? '');
        $data['tracking_number'] = (string) ($this->tracking_number ?? '');
        $data['tracking_url'] = (string) ($this->tracking_url ?? '');
        $data['checkpoint'] = $checkpoint;
        $data['checkpoint_history'] = $history;

        $data['app_order_id'] = $this->id;
        $number = ltrim((string) $this->shopify_order_number, '#');
        if (ctype_digit($number)) {
            $data['id'] = (int) $number;
        }
        // The app shows "status", so pickup orders send their timed progress there
        // (Purchased -> Processing -> Pickup). The stored status is not changed.
        if ($this->pickup_status) {
            $data['status'] = ucfirst($this->pickup_status);
        }
        return $data;
    }

    // The app sends back the id it was given: a Shopify order number (looked up within the
    // buyer's own orders) or, for orders without one, our own id.
    public static function findForApp($id, $buyerId)
    {
        return self::where('buyer_id', $buyerId)->where('shopify_order_number', '#' . $id)->first()
            ?? self::find($id);
    }

    public function getPickupStatusAttribute()
    {
        if ($this->type_of_order != 2 || !$this->created_at) {
            return null;
        }
        $minutes = $this->created_at->diffInMinutes(now());
        if ($minutes >= self::PICKUP_AFTER_MINUTES) {
            return 'pickup';
        }
        return $minutes >= self::PROCESSING_AFTER_MINUTES ? 'processing' : 'purchased';
    }

}
