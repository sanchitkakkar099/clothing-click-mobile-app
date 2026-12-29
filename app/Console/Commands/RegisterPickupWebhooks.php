<?php

namespace App\Console\Commands;

use App\Services\ShopifyPickupService;
use Illuminate\Console\Command;

// Subscribe the parent Shopify store to the store-pickup webhooks (safe to run again).
class RegisterPickupWebhooks extends Command
{
    protected $signature = 'shopify:register-pickup-webhooks {--url=https://app.clothingclick.ca/webhooks/shopify}';

    protected $description = 'Subscribe the parent store to ready-for-pickup and fulfillment webhooks';

    public function handle(ShopifyPickupService $service)
    {
        foreach ($service->registerWebhooks($this->option('url')) as $topic => $result) {
            $this->line(str_pad($topic, 52) . (is_string($result) ? $result : json_encode($result)));
        }
        return 0;
    }
}
