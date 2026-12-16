<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// When the buyer was told a pickup order is ready (so each order is notified once).
class AddPickupReadyNotifiedAtToOrders extends Migration
{
    public function up()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('pickup_ready_notified_at')->nullable()->after('type_of_order');
        });

        // pickup orders placed before this release are not notified now
        DB::statement("UPDATE orders SET pickup_ready_notified_at = created_at WHERE type_of_order = 2");
    }

    public function down()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('pickup_ready_notified_at');
        });
    }
}
