<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Product Brands Feature
    |--------------------------------------------------------------------------
    |
    | When disabled, brand management, selectors, filters, and storefront/API
    | brand output are hidden. Existing brand records and product.brand_id
    | values remain preserved in the database.
    |
    */
    'brands_enabled' => (bool) env('CATALOG_BRANDS_ENABLED', false),
];
