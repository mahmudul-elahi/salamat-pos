<?php

declare(strict_types=1);

return [

    /*
     * Products are only sent and searched where a Meilisearch host is set.
     */
    'driver' => env('SCOUT_DRIVER', env('MEILISEARCH_HOST') ? 'meilisearch' : 'null'),

    /*
     * The POS keeps the "products" index up to date for the Salamat website.
     */
    'prefix' => env('SCOUT_PREFIX', ''),

    /*
     * The index of tekzo.com.bd, which that website fills itself. The POS only searches it.
     */
    'website_products_index' => env('SCOUT_WEBSITE_PRODUCTS_INDEX', 'tekzo_products'),

    'queue' => env('SCOUT_QUEUE', true),

    'after_commit' => true,

    /*
     * When Meilisearch cannot be reached, a change is sent again for about 20 minutes.
     */
    'jobs' => [
        'tries' => 5,
        'backoff' => [30, 120, 300, 900],
    ],

    'chunk' => [
        'searchable' => 500,
        'unsearchable' => 500,
    ],

    'soft_delete' => false,

    'identify' => false,

    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST'),
        'key' => env('MEILISEARCH_KEY'),
    ],

];
