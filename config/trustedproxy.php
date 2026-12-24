<?php

return [

    // Set this only when Cloudflare or a load balancer stands in front of the site: its addresses,
    // separated by commas, or "*" when visitors cannot reach the server any other way.
    'proxies' => env('TRUSTED_PROXIES'),

];
