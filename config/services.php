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

    // TempleOSRS — collection log source.
    'templeosrs' => [
        'url' => env('TEMPLEOSRS_API_URL', 'https://templeosrs.com/api'),
    ],

    // Wise Old Man — EHP/EHB and progress history. The API key is optional;
    // it raises the rate limit from 20 to 100 requests per minute.
    'wiseoldman' => [
        'url' => env('WOM_API_URL', 'https://api.wiseoldman.net/v2'),
        'api_key' => env('WOM_API_KEY'),
        'user_agent' => env('WOM_USER_AGENT', 'RuneManager (+https://'.(parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost').')'),
    ],

    // Official OSRS Group Ironman group page — used to validate a group name at
    // setup. The page returns 200 for both states; a missing group
    // shows an "Unable to find group with name" notice.
    'osrs_group_ironman' => [
        'url' => env('OSRS_GROUP_IRONMAN_URL', 'https://secure.runescape.com/m=hiscore_oldschool_ironman/group-ironman/view-group'),
    ],

];
