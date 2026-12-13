<?php

return [
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173/web-topics'), '/'),

    'author' => [
        'name' => env('BLOG_AUTHOR_NAME', 'Emma De Clercq'),
    ],

    'activitypub' => [
        'username' => env('AP_USERNAME', 'blog'),
        'domain' => env('AP_DOMAIN', 'emma.the-hivemind.be'),
    ],

];
