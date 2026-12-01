<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'razorpay' => [
        'key' => env('RAZORPAY_KEY_ID', 'rzp_test_dummy_key_12345'),
        'secret' => env('RAZORPAY_KEY_SECRET', 'dummy_secret_67890'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET', 'dummy_webhook_secret'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID', 'dummy_google_client_id.apps.googleusercontent.com'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET', 'dummy_google_client_secret'),
        'redirect' => env('GOOGLE_REDIRECT_URI', 'http://localhost:8000/auth/google/callback'),
    ],

    'admin' => [
        'email' => env('ADMIN_NOTIFICATION_EMAIL', 'admin@haridwarbliss.com'),
    ],

    'nimbuspost' => [
        'base_url' => rtrim((string) env('NIMBUSPOST_BASE_URL', 'https://api-v2.nimbuspost.com'), '/'),
        'api_key' => env('NIMBUSPOST_API_KEY'),
        'api_secret' => env('NIMBUSPOST_API_SECRET'),
        'warehouse_id' => env('NIMBUSPOST_WAREHOUSE_ID', '7f8a72aa-e52b-4916-b67b-23e78cba50bc'),
        'warehouse_code' => env('NIMBUSPOST_WAREHOUSE_CODE', 'WH-001'),
        'warehouse_name' => env('NIMBUSPOST_WAREHOUSE_NAME', 'Haridwar Bliss Warehouse'),
        'webhook_secret' => env('NIMBUSPOST_WEBHOOK_SECRET', 'haridwar_bliss_nimbus_secret_2026'),
        'auto_create_shipment' => env('NIMBUSPOST_AUTO_CREATE_SHIPMENT', true),
        'mock_mode' => env('NIMBUSPOST_MOCK_MODE', false),
    ],

    'meta' => [
        'pixel_enabled' => filter_var(env('META_PIXEL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'pixel_id' => env('META_PIXEL_ID'),
        'capi_enabled' => filter_var(env('META_CAPI_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'capi_access_token' => env('META_CAPI_ACCESS_TOKEN'),
        'test_event_code' => env('META_CAPI_TEST_EVENT_CODE'),
        'graph_api_version' => env('META_GRAPH_API_VERSION', 'v22.0'),
        'capi_pageview_enabled' => filter_var(env('META_CAPI_PAGEVIEW_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'exclude_admins' => filter_var(env('META_EXCLUDE_ADMINS', true), FILTER_VALIDATE_BOOLEAN),
        'cod_purchase_trigger' => env('META_COD_PURCHASE_TRIGGER', 'on_order_placed'),
        'recurring_event_mode' => env('META_RECURRING_EVENT_MODE', 'purchase'),
        'consent_banner_enabled' => filter_var(env('META_CONSENT_BANNER_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'queue_connection' => env('META_QUEUE_CONNECTION'),
        'debug_logging' => filter_var(env('META_DEBUG_LOGGING', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'google_tracking' => [
        'enabled' => filter_var(env('GOOGLE_TRACKING_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'tag_id' => env('GOOGLE_TAG_ID'),
        'ga4_measurement_id' => env('GOOGLE_GA4_MEASUREMENT_ID'),
        'ga4_api_secret' => env('GOOGLE_GA4_API_SECRET'),
        'ads_conversion_id' => env('GOOGLE_ADS_CONVERSION_ID'),
        'ads_labels' => [
            'purchase' => env('GOOGLE_ADS_PURCHASE_LABEL'),
            'begin_checkout' => env('GOOGLE_ADS_BEGIN_CHECKOUT_LABEL'),
            'add_to_cart' => env('GOOGLE_ADS_ADD_TO_CART_LABEL'),
            'generate_lead' => env('GOOGLE_ADS_LEAD_LABEL'),
            'sign_up' => env('GOOGLE_ADS_SIGNUP_LABEL'),
            'subscribe' => env('GOOGLE_ADS_SUBSCRIBE_LABEL'),
            'contact' => env('GOOGLE_ADS_CONTACT_LABEL'),
        ],
        'enhanced_conversions_enabled' => filter_var(env('GOOGLE_ENHANCED_CONVERSIONS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'exclude_admins' => filter_var(env('GOOGLE_EXCLUDE_ADMINS', true), FILTER_VALIDATE_BOOLEAN),
        'cod_purchase_trigger' => env('GOOGLE_COD_PURCHASE_TRIGGER', 'on_order_placed'),
        'consent_banner_enabled' => filter_var(env('GOOGLE_CONSENT_BANNER_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'queue_connection' => env('GOOGLE_QUEUE_CONNECTION'),
        'debug_logging' => filter_var(env('GOOGLE_TRACKING_DEBUG_LOGGING', false), FILTER_VALIDATE_BOOLEAN),
    ],

];
