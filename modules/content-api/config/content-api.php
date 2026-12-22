<?php

return [
    'version' => '1.1.0',

    // Defaults are stored in content_api_settings on first save.
    'settings' => [
        'api_enabled' => false,
        'max_upload_kb' => 10240,
        'rate_limit_per_minute' => 120,
        'audit_enabled' => true,
        'resource_toggles' => [],
    ],

    // Strict server-side upload allow-lists. Never add executable or markup
    // formats here; the API is intentionally limited to images, PDF and text.
    'uploads' => [
        'images' => [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
        ],
        // Store product validation accepts JPG, PNG and WebP only.
        'product_images' => [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ],
        'documents' => [
            'pdf' => 'application/pdf',
            'txt' => 'text/plain',
        ],
        'maximum_image_dimension' => 12000,
    ],
];
