<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Automated review bubbles in the chat: type rate_user / review_received.
class AddSystemMessageColumnsToMessages extends Migration
{
    public function up()
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('type', 30)->nullable()->after('message');            // NULL for normal messages
            $table->tinyInteger('is_system')->default(0)->after('type');
            $table->integer('visible_to_user_id')->nullable()->after('is_system'); // NULL = both users
            $table->index(['post_id', 'is_system']);
        });
    }

    public function down()
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['post_id', 'is_system']);
            $table->dropColumn(['type', 'is_system', 'visible_to_user_id']);
        });
    }
}
