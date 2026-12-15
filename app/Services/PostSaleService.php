<?php

namespace App\Services;

use App\posts;
use App\ProductVariant;
use App\User;
use App\user_coin_transactions;
use App\user_notifications;
use Illuminate\Support\Facades\DB;

/**
 * Selling an item: the stock check before payment, taking one unit when an order is saved, and
 * marking the post sold (the same thing a manual "Mark as Sold" does).
 */
class PostSaleService
{
    /** Why the item cannot be bought, or null when it can. For the check before payment. */
    public static function unavailableReason($post, $shopifyVariantId = null)
    {
        if (!$post || (int) $post->is_delete === 1 || (int) $post->is_active !== 1) {
            return 'This item is no longer available.';
        }
        if ((int) $post->is_sold === 1) {
            return 'Sorry, this item has already sold.';
        }
        if ($shopifyVariantId) {
            $variant = ProductVariant::where('shopify_variant_id', $shopifyVariantId)->first();
            if ($variant && (int) $variant->post_id === (int) $post->id && (int) $variant->inventory_quantity <= 0) {
                return 'Sorry, this size has already sold.';
            }
        }
        return null;
    }

    /**
     * Take one unit of the bought variant for a paid order. The variant row is locked so two
     * buyers paying at the same moment cannot both get the last unit. When no size has stock
     * left the post is marked sold to this buyer. Returns null on success, else the reason.
     * Posts without local variants (normal user listings) are simply marked sold.
     */
    public static function reserve($postId, $shopifyVariantId, $buyerId)
    {
        $soldOut = false;

        $reason = DB::transaction(function () use ($postId, $shopifyVariantId, $buyerId, &$soldOut) {
            $post = posts::where('id', $postId)->lockForUpdate()->first();
            if (!$post || (int) $post->is_delete === 1) {
                return 'This item is no longer available.';
            }
            if ((int) $post->is_sold === 1) {
                return 'Sorry, this item has just sold.';
            }

            $variants = ProductVariant::where('post_id', $post->id)->lockForUpdate()->get();
            if ($variants->isEmpty()) {
                $soldOut = true;
                return null;
            }

            $variant = $variants->firstWhere('shopify_variant_id', $shopifyVariantId);
            if (!$variant) {
                return 'This size is no longer available.';
            }
            if ((int) $variant->inventory_quantity <= 0) {
                return 'Sorry, this size has just sold.';
            }

            ProductVariant::where('id', $variant->id)->update(['inventory_quantity' => DB::raw('inventory_quantity - 1')]);
            $variant->inventory_quantity = (int) $variant->inventory_quantity - 1;

            $soldOut = $variants->every(function ($v) { return (int) $v->inventory_quantity <= 0; });
            return null;
        });

        if ($reason === null && $soldOut) {
            self::markSold(posts::find($postId), $buyerId);
        }

        return $reason;
    }

    /**
     * Mark a post sold (seller's Sold tab; gone from Home, search and Discover, which list
     * is_sold = 0 only) and give the seller the "sold three items" coins once.
     */
    public static function markSold($post, $buyerId = null)
    {
        if (!$post) {
            return;
        }

        $values = ['is_sold' => 1, 'sold_at' => date('Y-m-d H:i:s')];
        if ($buyerId) {
            $values['sold_user_id'] = $buyerId;
        }
        posts::where('id', $post->id)->update($values);

        self::rewardSeller($post->user_id);
    }

    protected static function rewardSeller($sellerId)
    {
        $seller = User::find($sellerId);
        if (!$seller) {
            return;
        }

        $soldCount = posts::where([['user_id', $seller->id], ['is_sold', 1]])->count();
        if ($soldCount != 3) {
            return;
        }
        if (user_coin_transactions::where([['type', 'EARN_COIN_AFTER_SELL_THREE_ITEMS'], ['user_id', $seller->id]])->count() > 0) {
            return;
        }

        $coins = config('constants.COIN_SELL_THREE_ITEMS');
        user_coin_transactions::create([
            'type' => 'EARN_COIN_AFTER_SELL_THREE_ITEMS',
            'user_id' => $seller->id,
            'is_credit' => 1,
            'amount' => $coins,
            'opening_balance' => $seller->coins,
            'closing_balance' => $seller->coins + $coins,
            'resource_id' => null,
            'description' => 'Earn coin after sell three items',
        ]);

        user_notifications::create([
            'type' => 'EARN_CLICK_COIN',
            'user_id' => $seller->id,
            'resource_id' => $coins,
            'title' => 'Click Coins Earned',
            'message' => 'Sell three items',
        ]);

        User::find($seller->id)->update(['coins' => $seller->coins + $coins]);

        $_getUser = User::with('notificationSetting')->find($seller->id);
        if ($_getUser && (int) $_getUser->notificationSetting->is_coin === 1) {
            SendFirebaseNotification('Click Coin', 'Congratulations, you have earned ' . $coins . ' Click Coins.', getUsersFCMTokens($seller->id), ['type' => 'EARN_CLICK_COIN', 'u_id' => $seller->id]);
        }
    }
}
