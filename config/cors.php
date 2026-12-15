<?php

/*
 * Same as Laravel's default CORS configuration, except max_age.
 *
 * The frontend calls the API from another origin with an Authorization
 * header, so the browser sends a CORS preflight (OPTIONS) before every API
 * request. With the default max_age of 0 the browser may never reuse a
 * preflight answer: every API call cost two round trips, and every OPTIONS
 * request boots Laravel. Caching the preflight lets the browser skip it for
 * a URL it has already checked. Browsers cap the value (Chrome: 7200 s,
 * Firefox: 86400 s). The preflight answer only lists the allowed methods and
 * headers; every real request is still authenticated and authorized.
 */
return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => (int) env('CORS_MAX_AGE', 7200),

    'supports_credentials' => false,

];
