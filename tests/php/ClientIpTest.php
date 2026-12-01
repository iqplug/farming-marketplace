<?php
use IqpBox\Security\ClientIp;
use IqpBox\Security\SessionManager;
return [
    'Cloudflare edge passes the visitor IP' => function () {
        t_equal(ClientIp::get(['REMOTE_ADDR' => '173.245.48.10', 'HTTP_CF_CONNECTING_IP' => '41.58.1.2']), '41.58.1.2', 'cf v4');
    },
    'forged header from a non-Cloudflare address is ignored' => function () {
        t_equal(ClientIp::get(['REMOTE_ADDR' => '102.89.3.4', 'HTTP_CF_CONNECTING_IP' => '1.1.1.1']), '102.89.3.4', 'forged');
    },
    'Cloudflare IPv6 edge is trusted' => function () {
        t_equal(ClientIp::get(['REMOTE_ADDR' => '2400:cb00::1', 'HTTP_CF_CONNECTING_IP' => '2c0f:f248::5']), '2c0f:f248::5', 'cf v6');
    },
    'invalid header value falls back to REMOTE_ADDR' => function () {
        t_equal(ClientIp::get(['REMOTE_ADDR' => '173.245.48.10', 'HTTP_CF_CONNECTING_IP' => 'not-an-ip']), '173.245.48.10', 'invalid');
    },
    'missing REMOTE_ADDR gives 0.0.0.0' => function () { t_equal(ClientIp::get([]), '0.0.0.0', 'empty'); },
    'https detected from trusted proxy header only' => function () {
        t_equal(SessionManager::isHttpsFor(['REMOTE_ADDR' => '173.245.48.10', 'HTTP_X_FORWARDED_PROTO' => 'https']), true, 'trusted');
        t_equal(SessionManager::isHttpsFor(['REMOTE_ADDR' => '102.89.3.4', 'HTTP_X_FORWARDED_PROTO' => 'https']), false, 'untrusted');
    },
];
