<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One row per user pair, ever: the moment reviews were unlocked for the two users.
class CreateReviewEligibilitiesTable extends Migration
{
    public function up()
    {
        Schema::create('review_eligibilities', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->bigIncrements('id');
            $table->integer('user_low_id');           // min(userA, userB)
            $table->integer('user_high_id');          // max(userA, userB)
            $table->enum('source', ['chat', 'sold']); // what unlocked it first
            $table->integer('post_id')->nullable();   // listing whose chat holds the Rate User card
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_low_id', 'user_high_id']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('review_eligibilities');
    }
}
