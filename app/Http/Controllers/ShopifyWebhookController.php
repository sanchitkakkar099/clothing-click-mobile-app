<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\posts;

/**
 * Receives Shopify webhooks: products/create|update|delete keep the app's posts in sync;
 * fulfillment_orders/line_items_prepared_for_pickup and fulfillments/create move store
 * pickup orders to "ready for pickup" and "picked up".
 */
class ShopifyWebhookController extends Controller
{
    public function handle(Request $request)
    {
        $body   = $request->getContent();

        // Verify the request really comes from Shopify (HMAC-SHA256 of the raw body). Webhooks made
        // in the store admin and webhooks the custom app subscribed to are signed with different secrets.
        $hmac = (string) $request->header('X-Shopify-Hmac-Sha256');
        $valid = false;
        foreach ([config('services.shopify.webhook_secret'), config('services.shopify.app_secret')] as $secret) {
            if (!empty($secret) && $hmac !== '' && hash_equals(base64_encode(hash_hmac('sha256', $body, $secret, true)), $hmac)) {
                $valid = true;
                break;
            }
        }
        if (!$valid) {
            \Log::warning('Shopify webhook rejected: invalid signature', ['topic' => $request->header('X-Shopify-Topic')]);
            return response()->json(['status' => false, 'message' => 'Unauthorized'], 401);
        }

        $topic   = $request->header('X-Shopify-Topic');

        // store pickup progress (quick: answered after the work, Shopify retries on failure)
        if (in_array($topic, ['fulfillment_orders/line_items_prepared_for_pickup', 'fulfillments/create'], true)) {
            $payload = json_decode($body, true) ?: [];
            $service = app(\App\Services\ShopifyPickupService::class);
            try {
                $result = $topic === 'fulfillments/create'
                    ? $service->onFulfillmentCreated($payload)
                    : $service->onPreparedForPickup($payload);
            } catch (\Throwable $e) {
                \Log::error('Shopify pickup webhook error', ['topic' => $topic, 'message' => $e->getMessage(), 'line' => $e->getLine()]);
                return response()->json(['status' => false], 500);
            }
            \Log::info('Shopify pickup webhook', ['topic' => $topic, 'result' => $result]);
            return response()->json(['status' => true, 'result' => $result]);
        }

        $product = json_decode($body);
        if (!$product || empty($product->id)) {
            return response()->json(['status' => false, 'message' => 'Invalid payload'], 400);
        }

        // Shopify expects a 2xx within a few seconds. Syncing downloads images, so
        // answer first and do the work after the response has been sent.
        $content = json_encode(['status' => true]);
        $response = response($content, 200)
            ->header('Content-Type', 'application/json')
            ->header('Content-Length', strlen($content))
            ->header('Connection', 'close');

        app()->terminating(function () use ($topic, $product) {
            ignore_user_abort(true);
            set_time_limit(0);
            try {
                if ($topic === 'products/delete') {
                    // Product removed on Shopify: hide the post instead of deleting it
                    posts::where('shopify_product_id', $product->id)->update(['is_active' => 0]);
                } else {
                    app(HomeController::class)->syncShopifyProduct($product);
                }
            } catch (\Throwable $e) {
                \Log::error('Shopify webhook sync error', [
                    'topic'      => $topic,
                    'product_id' => $product->id,
                    'message'    => $e->getMessage(),
                    'line'       => $e->getLine(),
                ]);
            }
        });

        return $response;
    }
}
