<?php

namespace App\Services;

use App\order_checkpoints;
use App\orders;
use App\posts;
use App\User;
use App\user_notifications;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Store pickup orders follow Shopify only (no timer):
 * - the app creates a real pickup order in the parent store, at the pickup location
 * - "Ready for pickup" in Shopify  -> webhook fulfillment_orders/line_items_prepared_for_pickup
 *   -> checkpoint ready_for_pickup + push to the buyer
 * - "Mark as picked up" in Shopify -> webhook fulfillments/create -> checkpoint picked_up
 */
class ShopifyPickupService
{
    const SHOP = 'parenttesting.myshopify.com';

    const WEBHOOK_TOPICS = [
        'FULFILLMENT_ORDERS_LINE_ITEMS_PREPARED_FOR_PICKUP',
        'FULFILLMENTS_CREATE',
    ];

    /**
     * Create the parent-store pickup order. Returns ['id' => numeric id, 'name' => '#1110']
     * or null when Shopify refused it (the caller falls back to the old REST order).
     */
    public function createPickupOrder(array $o)
    {
        $currency = strtoupper($o['currency'] ?? 'CAD');
        $money = function ($amount) use ($currency) {
            return ['shopMoney' => ['amount' => number_format((float) $amount, 2, '.', ''), 'currencyCode' => $currency]];
        };

        $order = [
            'currency' => $currency,
            'email' => $o['email'] ?? null,
            'lineItems' => [[
                'variantId' => 'gid://shopify/ProductVariant/' . $o['variant_id'],
                'quantity' => 1,
                'requiresShipping' => true, // required for a pickup order, not inherited from the variant
            ]],
            'shippingLines' => [['title' => 'Store pickup', 'priceSet' => $money(0)]],
            'fulfillmentOrders' => [[
                'deliveryMethod' => ['methodType' => 'PICK_UP'],
                'assignedLocationId' => config('services.shopify.pickup_location_id'),
            ]],
            'financialStatus' => 'PAID',
            'transactions' => [['kind' => 'SALE', 'status' => 'SUCCESS', 'amountSet' => $money($o['amount'])]],
            'note' => 'Thank you for your order!',
            'tags' => ['Mobile App', 'Pickup'],
        ];
        if (!empty($o['email'])) {
            $order['customer'] = ['toUpsert' => array_filter([
                'email' => $o['email'],
                'firstName' => $o['address']['first_name'] ?? null,
                'lastName' => $o['address']['last_name'] ?? null,
            ])];
        }
        if (!empty($o['address'])) {
            $order['billingAddress'] = $this->mailingAddress($o['address']);
        }

        $res = $this->graphql(
            'mutation($order: OrderCreateOrderInput!, $options: OrderCreateOptionsInput) {
               orderCreate(order: $order, options: $options) { order { id legacyResourceId name } userErrors { field code message } }
             }',
            ['order' => $order, 'options' => [
                'inventoryBehaviour' => 'DECREMENT_OBEYING_POLICY',
                'sendReceipt' => false,
                'sendFulfillmentReceipt' => false,
            ]],
            config('services.shopify.pickup_api_version')
        );

        $created = $res['data']['orderCreate']['order'] ?? null;
        if (!$created) {
            Log::warning('Shopify pickup order refused', [
                'transaction_id' => $o['transaction_id'] ?? null,
                'errors' => $res['data']['orderCreate']['userErrors'] ?? ($res['errors'] ?? $res),
            ]);
            return null;
        }
        return ['id' => (string) $created['legacyResourceId'], 'name' => $created['name']];
    }

    /** Shopify webhook: staff pressed "Ready for pickup" on the order. */
    public function onPreparedForPickup($payload)
    {
        $foId = $payload['fulfillment_order']['id'] ?? null;
        if (!$foId || ($payload['fulfillment_order']['delivery_method']['method_type'] ?? 'pickup') !== 'pickup') {
            return 'ignored';
        }
        $res = $this->graphql('query($id: ID!) { fulfillmentOrder(id: $id) { order { legacyResourceId } } }', ['id' => $foId]);
        $shopifyOrderId = $res['data']['fulfillmentOrder']['order']['legacyResourceId'] ?? null;
        $order = $shopifyOrderId ? orders::where('shopify_order_id', $shopifyOrderId)->where('type_of_order', 2)->first() : null;
        if (!$order) {
            Log::info('Ready-for-pickup webhook for an order the app does not have', ['fulfillment_order' => $foId, 'shopify_order_id' => $shopifyOrderId]);
            return 'unknown order';
        }

        if (!order_checkpoints::reach($order->id, 'ready_for_pickup', now(), 'shopify')) {
            return 'already recorded'; // Shopify retries webhooks: notify once
        }
        try {
            $this->notifyReady($order);
        } catch (\Throwable $e) {
            Log::error('Pickup ready notification failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
        return 'ready_for_pickup';
    }

    /** Shopify webhook: a fulfillment was created; on a pickup order that means it was picked up. */
    public function onFulfillmentCreated($payload)
    {
        if (($payload['status'] ?? 'success') !== 'success' || empty($payload['order_id'])) {
            return 'ignored';
        }
        $order = orders::where('shopify_order_id', (string) $payload['order_id'])->where('type_of_order', 2)->first();
        if (!$order) {
            return 'not a pickup order';
        }
        $at = !empty($payload['created_at']) ? date('Y-m-d H:i:s', strtotime($payload['created_at'])) : now();
        return order_checkpoints::reach($order->id, 'picked_up', $at, 'shopify') ? 'picked_up' : 'already recorded';
    }

    /** Subscribe the parent store to the pickup webhooks (safe to run again). */
    public function registerWebhooks($callbackUrl)
    {
        $existing = $this->graphql('{ webhookSubscriptions(first: 100) { nodes { topic endpoint { ... on WebhookHttpEndpoint { callbackUrl } } } } }');
        if (!isset($existing['data'])) {
            return ['error' => $existing];
        }
        $have = [];
        foreach ($existing['data']['webhookSubscriptions']['nodes'] as $n) {
            $have[$n['topic'] . ' ' . ($n['endpoint']['callbackUrl'] ?? '')] = true;
        }

        $out = [];
        foreach (self::WEBHOOK_TOPICS as $topic) {
            if (isset($have["$topic $callbackUrl"])) {
                $out[$topic] = 'already subscribed';
                continue;
            }
            $r = $this->graphql(
                'mutation($topic: WebhookSubscriptionTopic!, $sub: WebhookSubscriptionInput!) {
                   webhookSubscriptionCreate(topic: $topic, webhookSubscription: $sub) { webhookSubscription { id } userErrors { field message } }
                 }',
                ['topic' => $topic, 'sub' => ['callbackUrl' => $callbackUrl, 'format' => 'JSON']]
            );
            $out[$topic] = isset($r['data']['webhookSubscriptionCreate']['webhookSubscription']['id'])
                ? 'subscribed'
                : json_encode($r['data']['webhookSubscriptionCreate']['userErrors'] ?? ($r['errors'] ?? $r));
        }
        return $out;
    }

    protected function notifyReady(orders $order)
    {
        $buyer = User::find($order->buyer_id);
        if (!$buyer || (int) $buyer->is_delete === 1) {
            return;
        }
        $post = posts::find($order->product_id);
        $store = $post ? User::find($post->user_id) : User::find($order->seller_id);
        $storeName = $store->name ?? 'the store';
        $number = $order->toAppArray()['id']; // the order number the app shows (Shopify number)
        $item = $post->title ?? 'your item';

        $title = 'Order is ready for pickup';
        $message = "Your order #{$number} ({$item}) is ready to pick up at {$storeName}.";

        user_notifications::create([
            'type' => 'ORDER_READY_FOR_PICKUP',
            'user_id' => $buyer->id,
            'resource_id' => $order->id,
            'resource_id_two' => $order->product_id,
            'title' => $title,
            'message' => $message,
        ]);

        // order updates are sent like a receipt, whatever the buyer's marketing toggles say
        SendFirebaseNotification($title, $message, getUsersFCMTokens($buyer->id), [
            'type' => 'ORDER_READY_FOR_PICKUP',
            'order_id' => $number,
            'post_id' => $order->product_id,
            'sender_id' => $store->id ?? $order->seller_id,
        ]);
    }

    protected function mailingAddress(array $a)
    {
        $code = function ($v, $max) {
            $v = strtoupper(trim((string) $v));
            return ($v !== '' && strlen($v) <= $max) ? $v : null;
        };
        return array_filter([
            'firstName' => $a['first_name'] ?? null,
            'lastName' => $a['last_name'] ?? null,
            'address1' => $a['address1'] ?? null,
            'address2' => $a['address2'] ?? null,
            'city' => $a['city'] ?? null,
            'provinceCode' => $code($a['province'] ?? '', 3),
            'countryCode' => $code($a['country'] ?? '', 2),
            'zip' => $a['zip'] ?? null,
            'phone' => $a['phone'] ?? null,
        ], function ($v) { return $v !== null && $v !== ''; });
    }

    protected function graphql($query, array $variables = [], $version = '2026-10')
    {
        try {
            $resp = Http::timeout(30)
                ->withHeaders(['X-Shopify-Access-Token' => config('services.shopify.access_token')])
                ->post('https://' . self::SHOP . "/admin/api/{$version}/graphql.json", ['query' => $query, 'variables' => (object) $variables]);
            return $resp->json() ?? ['errors' => 'HTTP ' . $resp->status()];
        } catch (\Throwable $e) {
            return ['errors' => $e->getMessage()];
        }
    }
}
