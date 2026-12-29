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

    // Kept for installed app versions. Pickup progress now comes from Shopify only (no timer):
    // pickup_status purchased | pickup (ready to collect) | picked_up; pickup_at = when Shopify
    // marked it ready; processing_at is always null (there is no Processing step any more).
    protected $appends = ['pickup_status', 'processing_at', 'pickup_at'];

    public function getProcessingAtAttribute()
    {
        return null;
    }

    public function getPickupAtAttribute()
    {
        if ($this->type_of_order != 2) {
            return null;
        }
        $ready = $this->checkpoints->firstWhere('checkpoint', 'ready_for_pickup');
        return $ready ? date('Y-m-d H:i:s', strtotime($ready->reached_at)) : null;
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

        // Order progress: the checkpoint reached last and when each was reached, all from Shopify
        // (carrier updates for shipping; "Ready for pickup" / picked up for pickup orders).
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
        $data['delivery_method'] = $this->delivery_method;
        // carrier tracking (shipping orders); empty until the vendor adds tracking in Shopify
        $data['tracking_company'] = (string) ($this->tracking_company ?? '');
        $data['tracking_number'] = (string) ($this->tracking_number ?? '');
        $data['tracking_url'] = (string) ($this->tracking_url ?? '');
        $data['checkpoint'] = $checkpoint;
        $data['checkpoint_history'] = $history;
        // what the app shows: status name and screen title for the checkpoint and delivery method
        $label = \App\order_checkpoints::LABELS[$this->delivery_method][$checkpoint] ?? null;
        $data['checkpoint_status'] = $label[0] ?? ucwords(str_replace('_', ' ', $checkpoint));
        $data['checkpoint_title'] = $label[1] ?? $data['checkpoint_status'];

        $data['app_order_id'] = $this->id;
        $number = ltrim((string) $this->shopify_order_number, '#');
        if (ctype_digit($number)) {
            $data['id'] = (int) $number;
        }
        // The app shows "status", so pickup orders send their Shopify progress there
        // (Purchased -> Ready for pickup -> Picked up). The stored status is not changed.
        if ($this->type_of_order == 2) {
            $data['status'] = $data['checkpoint_status'];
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
        if ($this->type_of_order != 2) {
            return null;
        }
        return ['ready_for_pickup' => 'pickup', 'picked_up' => 'picked_up'][$this->checkpoint] ?? 'purchased';
    }

}
