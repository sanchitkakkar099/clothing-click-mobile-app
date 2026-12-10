<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddReviewSystemColumnsToReviews extends Migration
{
    public function up()
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->tinyInteger('punctuality')->nullable()->after('rating');   // 1, 2 or 3; NULL for legacy
            $table->tinyInteger('communication')->nullable()->after('punctuality');
            $table->tinyInteger('honesty')->nullable()->after('communication');
            $table->enum('reviewed_role', ['buyer', 'seller'])->nullable()->after('honesty');
            $table->enum('status', ['pending', 'published'])->default('pending')->after('reviewed_role');
            $table->timestamp('published_at')->nullable()->after('status');
        });

        // Existing reviews stay visible: published at their creation time. Their role comes from
        // the listing, as the old reviews list did: the reviewed user owns the post -> seller.
        DB::statement("UPDATE reviews SET status = 'published', published_at = created_at");
        DB::statement("UPDATE reviews r LEFT JOIN posts p ON p.id = r.post_id
                       SET r.reviewed_role = IF(p.user_id = r.user_id, 'seller', 'buyer')");

        // One review per reviewer -> reviewed user: keep the newest if old data has more.
        DB::statement("DELETE r1 FROM reviews r1 JOIN reviews r2
                       ON r1.review_by = r2.review_by AND r1.user_id = r2.user_id AND r1.id < r2.id");

        Schema::table('reviews', function (Blueprint $table) {
            $table->unique(['review_by', 'user_id']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down()
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['review_by', 'user_id']);
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn(['punctuality', 'communication', 'honesty', 'reviewed_role', 'status', 'published_at']);
        });
    }
}
