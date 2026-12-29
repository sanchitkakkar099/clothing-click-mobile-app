<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Order progress as reported by Shopify (or, for pickup, the pickup timer for now): one row per
 * order and checkpoint, the first time it is reached. The unique key also makes sure each
 * checkpoint is recorded (and notified) once, however often it is reported.
 */
class CreateOrderCheckpointsTable extends Migration
{
    public function up()
    {
        Schema::create('order_checkpoints', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->integer('order_id');
            $table->string('checkpoint', 30);      // purchased, ready_for_pickup, in_transit, out_for_delivery, delivered...
            $table->timestamp('reached_at')->nullable();
            $table->string('source', 30)->nullable(); // app, pickup_timer, shopify
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['order_id', 'checkpoint']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('checkpoint', 30)->nullable()->after('status'); // latest checkpoint reached
        });

        // every existing order was purchased at its creation time
        DB::statement("INSERT INTO order_checkpoints (order_id, checkpoint, reached_at, source)
                       SELECT id, 'purchased', created_at, 'app' FROM orders");
        DB::statement("UPDATE orders SET checkpoint = 'purchased'");

        // pickup orders already past the pickup time (10 minutes) are ready for pickup. Laravel's
        // clock, not MySQL NOW(): order times are stored in the app timezone, the server is UTC.
        $now = now()->toDateTimeString();
        DB::statement("INSERT INTO order_checkpoints (order_id, checkpoint, reached_at, source)
                       SELECT id, 'ready_for_pickup', DATE_ADD(created_at, INTERVAL 10 MINUTE), 'pickup_timer'
                       FROM orders WHERE type_of_order = 2 AND DATE_ADD(created_at, INTERVAL 10 MINUTE) <= ?", [$now]);
        DB::statement("UPDATE orders SET checkpoint = 'ready_for_pickup'
                       WHERE type_of_order = 2 AND DATE_ADD(created_at, INTERVAL 10 MINUTE) <= ?", [$now]);
    }

    public function down()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('checkpoint');
        });
        Schema::dropIfExists('order_checkpoints');
    }
}
