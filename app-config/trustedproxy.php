<?php

/*
 * Whose X-Forwarded-* headers are believed (Laravel's TrustProxies reads this by itself): proxies on the same machine or a
 * private network, and those named in FW_TRUSTED_PROXIES: addresses and ranges with commas between them, and the word
 * "cloudflare" for Cloudflare's. The private ones always stay: behind Cloudflare there's often an nginx on the same machine
 * too, and without it all visitors would be 127.0.0.1.
 *
 * Never everyone, then a visitor could claim any address. "*", "0.0.0.0/0" and "REMOTE_ADDR" (Symfony puts whoever is
 * asking in its place) all mean that. So only a real address, or a range that isn't half the internet, gets through.
 */
$cloudflare = [ // https://www.cloudflare.com/ips/, read 2026-12-23
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
    '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];
$proxies = ['127.0.0.1', '::1', '172.16.0.0/12', '10.0.0.0/8', '192.168.0.0/16'];
$dropped = []; // the admin's first page names these
foreach (array_filter(array_map(trim(...), explode(',', (string) env('FW_TRUSTED_PROXIES', '')))) as $one) {
    [$address, $length] = [...explode('/', $one, 2), null];
    $most = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 32 : (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? 128 : 0);
    if (strtolower($one) === 'cloudflare') {
        array_push($proxies, ...$cloudflare);
    } elseif ($most > 0 && ($length === null || (ctype_digit($length) && $length >= ($most === 32 ? 8 : 16) && $length <= $most))) {
        $proxies[] = $one;
    } else {
        $dropped[] = $one;
    }
}

return ['proxies' => $proxies, 'dropped' => $dropped];
