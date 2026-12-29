<?php

namespace App\Console\Commands;

use App\orders;
use App\posts;
use App\User;
use App\user_notifications;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Every minute: tell buyers when their store pickup order is ready to collect (once per order).
class NotifyPickupReady extends Command
{
    protected $signature = 'orders:notify-pickup-ready';

    protected $description = 'Send the "ready for pickup" notification for store pickup orders that just became ready';

    public function handle()
    {
        $readyBefore = now()->subMinutes(orders::PICKUP_AFTER_MINUTES);

        $due = orders::where('type_of_order', 2)
            ->whereNull('pickup_ready_notified_at')
            ->where('created_at', '<=', $readyBefore)
            ->where('created_at', '>=', now()->subDay()) // never a burst of old orders
            ->orderBy('id')
            ->get();

        $sent = 0;
        foreach ($due as $order) {
            // claim it first, so two runs can never notify the same order twice
            $claimed = DB::table('orders')->where('id', $order->id)->whereNull('pickup_ready_notified_at')
                ->update(['pickup_ready_notified_at' => now()]);
            if (!$claimed) {
                continue;
            }

            \App\order_checkpoints::reach($order->id, 'ready_for_pickup', $order->created_at->copy()->addMinutes(orders::PICKUP_AFTER_MINUTES), 'pickup_timer');

            try {
                $this->notifyBuyer($order);
                $sent++;
            } catch (\Throwable $e) {
                Log::error('Pickup ready notification failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }

        $this->info("Sent {$sent} pickup notification(s).");
        return 0;
    }

    protected function notifyBuyer(orders $order)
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

        $title = 'Ready for pickup';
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
}
