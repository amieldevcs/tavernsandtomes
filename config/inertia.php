<?php

declare(strict_types=1);

// Only what differs from the package. Inertia is used for the admin panel alone.
return [

    // Pages are rendered in the browser. There is no Node server to do it for us.
    'ssr' => ['enabled' => false],

    // Where the tests look when they check that a page exists.
    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => [resource_path('admin/pages')],
        'page_extensions' => ['vue'],
    ],

];
