<?php

namespace App\Console\Commands;

use App\Services\ReviewService;
use Illuminate\Console\Command;

// Hourly: one-sided reviews older than REVIEW_BLIND_DAYS are published (safe to run twice).
class PublishPendingReviews extends Command
{
    protected $signature = 'reviews:publish-pending';

    protected $description = 'Publish pending reviews older than REVIEW_BLIND_DAYS and notify the reviewed users';

    public function handle()
    {
        $count = ReviewService::publishDue();
        $this->info("Published {$count} review(s).");
        return 0;
    }
}
