<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_CALLBACK_URL'),
    ],

	'mailjet' => [
		'key' => env('MAILJET_APIKEY'),
		'secret' => env('MAILJET_SECRET'),
		'from_address' => env('MAIL_FROM_ADDRESS'),
		'from_name' => env('MAIL_FROM_NAME'),
	],


	'stripe' => [
		'secret' => env('STRIPE_SECRET_KEY'),
		'publishable' => env('STRIPE_PUBLISH_KEY'),
	],

	'shopify' => [
		'access_token' => env('SHOPIFY_ACCESS_TOKEN'),
		// JSON map of vendor store domain => access token, e.g. {"drip-click-2.myshopify.com":"shpat_..."}
		'vendor_tokens' => env('SHOPIFY_VENDOR_TOKENS'),
		// vendor platform that holds each vendor store's Shopify token (server-to-server, shared key)
		'vendor_platform_url' => env('VENDOR_PLATFORM_URL', 'https://vendor.clothingclick.ca/api/storeappInfo'),
		'vendor_platform_key' => env('VENDOR_PLATFORM_KEY'),
		'webhook_secret' => env('SHOPIFY_WEBHOOK_SECRET'),
		// API secret of the parent store's custom app: signs the webhooks that app subscribed to
		'app_secret' => env('SHOPIFY_APP_SECRET'),
		// store pickup orders are created at this parent-store location (Settings > Pickup in store)
		'pickup_location_id' => env('SHOPIFY_PICKUP_LOCATION_ID', 'gid://shopify/Location/66380726362'),
		// first stable API version that creates pickup orders (orderCreate fulfillmentOrders)
		'pickup_api_version' => env('SHOPIFY_PICKUP_API_VERSION', '2027-01'),
	],

    // push notifications (FCM HTTP v1). Read through config(): env() is empty once config is cached.
    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID', 'cloth-app-313704'),
        'service_account_base64' => env('FIREBASE_SERVICE_ACCOUNT_BASE64'),
        // used when the base64 value above is missing or invalid
        'service_account_file' => env('FIREBASE_SERVICE_ACCOUNT_FILE', base_path('firebase-service-account.json')),
    ],

];
