<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Pickup progress now comes from Shopify only: drop the "ready for pickup" rows the old
// 10-minute timer made, and put those orders back on their latest real checkpoint.
class RemovePickupTimerCheckpoints extends Migration
{
    public function up()
    {
        $ids = DB::table('order_checkpoints')->where('source', 'pickup_timer')->pluck('order_id');
        DB::table('order_checkpoints')->where('source', 'pickup_timer')->delete();

        $rank = \App\order_checkpoints::RANK;
        foreach ($ids as $id) {
            $latest = DB::table('order_checkpoints')->where('order_id', $id)->pluck('checkpoint')
                ->sortByDesc(function ($c) use ($rank) { return $rank[$c] ?? 0; })->first();
            DB::table('orders')->where('id', $id)->update(['checkpoint' => $latest ?: 'purchased']);
        }
    }

    public function down()
    {
        // timer checkpoints are not recreated
    }
}
