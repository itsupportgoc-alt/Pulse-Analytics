<?php
/**
 * Copy this file to config/config.php and adjust the values.
 * config/config.php must never be committed with real credentials.
 */
return [
    'app' => [
        'name'     => 'Pulse Analytics',
        'env'      => 'production',      // production | local
        'debug'    => false,
        'timezone' => 'Asia/Manila',
        'url'      => 'https://analytics.example.com', // public URL of this dashboard (no trailing slash)
    ],

    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'pulse_analytics',
        'user'    => 'pulse_user',
        'pass'    => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],

    'security' => [
        'force_https'          => true,   // redirect all admin pages to HTTPS
        'session_name'         => 'pulse_admin',
        'session_lifetime'     => 7200,   // seconds
        // Desktop app only (desktop/launch-pulse.ps1): a separate, long-lived
        // session so the app stays signed in between launches. The website is
        // unaffected and still asks for a login after signing out.
        'desktop_app'              => false,
        'desktop_session_name'     => 'pulse_desktop',
        'desktop_session_lifetime' => 2592000, // 30 days of inactivity
        'login_max_attempts'   => 5,
        'login_lockout_min'    => 15,
        'trusted_proxies'      => [],     // e.g. ['127.0.0.1'] if behind a reverse proxy
        'allowed_origins'      => [],     // extra origins allowed to send tracking data
    ],

    'tracking' => [
        'session_timeout' => 1800,        // 30 minutes of inactivity = new session
        'active_window'   => 300,         // seconds a visitor counts as "online now"
        'anonymize_ip'    => true,
        'respect_dnt'     => false,
        'track_bots'      => false,
        'geo' => [
            'enabled'  => true,           // country lookup (server side, country only)
            'provider' => 'ip-api',       // ip-api (free) | none
            'timeout'  => 2,              // seconds per lookup, failures are non-fatal
        ],
    ],

    'uptime' => [
        'timeout'          => 10,         // seconds
        'slow_threshold_ms'=> 3000,
        'ssl_warn_days'    => 21,
        'max_checks_keep'  => 60,         // days of raw uptime checks to retain
    ],

    'retention' => [
        'events_days'   => 180,
        'pageviews_days'=> 180,
        'visitors_days' => 365,
        'sessions_days' => 365,
        'alerts_days'   => 180,
        'audit_days'    => 365,
    ],

    'mail' => [
        'enabled' => false,
        'from'    => 'analytics@example.com',
        'from_name' => 'Pulse Analytics',
    ],
];
