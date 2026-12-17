<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Villa sites and the console call this API from the Nuxt server and pass
    | on the visitor's address. Only the servers listed here are believed, so
    | nobody else can invent an address to get around the rate limits. List
    | the Nuxt server when it does not run on this machine. Never use "*".
    |
    */

    'proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),

];
