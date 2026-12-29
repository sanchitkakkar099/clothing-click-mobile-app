<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Carrier tracking of shipping orders, copied from the vendor store fulfillment by the vendor platform.
class AddTrackingToOrders extends Migration
{
    public function up()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('tracking_company', 100)->nullable()->after('checkpoint');
            $table->string('tracking_number', 100)->nullable()->after('tracking_company');
            $table->string('tracking_url', 500)->nullable()->after('tracking_number');
        });
    }

    public function down()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['tracking_company', 'tracking_number', 'tracking_url']);
        });
    }
}
