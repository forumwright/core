<?php

return [
    // Boot with every extension off (recovery). Or browse with ?safe-mode=<key from Admin → Extensions>.
    // Search engines: off sends noindex on every page and a robots.txt that disallows everything
    // (a site shared by link before launch). Self-hosted installs index by default.
    'indexing' => (bool) env('FW_INDEXING', true),

    // Your other websites that may show this community inside a frame: https://example.com, several with a comma. Nobody else may.
    // People can sign in inside the frame only when both sites share a domain.
    'framed_by' => env('FW_FRAMED_BY'),

    // Release stage shown as a banner on every page: alpha, beta, rc, or empty for none.
    'stage' => env('FW_STAGE'),

    // The product website this community belongs to (forumwright.com for its own community): the header then
    // shows the website's links too, so both read as one place. Empty on other installs.
    'site_url' => env('FW_SITE_URL'),

    // Where the name in the footer leads: help from the people who make and use Forumwright.
    'support_url' => 'https://community.forumwright.com/',

    // Who runs this site, shown on the privacy page: each install fills in its own (empty shows nothing).
    'operator' => [
        'name' => env('FW_OPERATOR_NAME'),
        'postal' => env('FW_OPERATOR_POSTAL'),
        'contact' => env('FW_OPERATOR_CONTACT'),
    ],

    // The name passkeys belong to. Empty: this site's own address. A parent of it, like example.com for forum.example.com: they
    // work there too, so the site can move within that name. Set it before anybody makes one: a later change is a new address to
    // every passkey there is. Whether members can make any is the owner's switch in the admin, under Who gets in.
    // "off" is the emergency brake, for a fault in passkeys themselves: at once nobody can sign in with one, whatever the switch
    // says. Whoever has only passkeys needs their password and a recovery code then.
    'passkeys' => env('FW_PASSKEYS'),

    'safe_mode' => (bool) env('FW_SAFE_MODE', false),

    // A site from Composer: back up the database before "composer update" changes anything.
    'backup_before_update' => (bool) env('FW_BACKUP_BEFORE_UPDATE', true),

    // Tables a backup takes along without their rows: what's kept only for a while, when somebody was told that it's gone afterward. Pro adds one.
    'backups_empty' => [],

    // Where folder extensions live.
    'extensions_path' => env('FW_EXTENSIONS_PATH', base_path('extensions')),
    // Where installed extensions come from besides Packagist: Composer repositories, tried in this order.
    'extension_sources' => (array) json_decode((string) env('FW_EXTENSION_SOURCES', '[]'), true),
    // What Admin → Extensions → Browse shows.
    'catalog_url' => env('FW_CATALOG_URL', 'https://packagist.org'),
    'catalog_packages_url' => env('FW_CATALOG_PACKAGES_URL', 'https://repo.packagist.org'),

    // Sign-ups: the admin setting decides; this is only the default before it's set.
    'registration_open' => true,

    // Avatars: re-encoded to this square size, EXIF dropped.
    'avatar_size' => 256,
    'avatar_max_kb' => 4096,

    // Seconds to wait before emailing about an unread message (someone chatting live never gets one).
    'message_email_delay' => (int) env('FW_MESSAGE_EMAIL_DELAY', 120),

    // Live pushes (BROADCAST_CONNECTION=reverb): where browsers reach the WebSocket server. The site's own address by
    // default, through the same web server (it passes /app/ on to Reverb). Without it pages simply ask every so often.
    'live' => [
        'host' => env('FW_LIVE_HOST', parse_url((string) env('APP_URL', ''), PHP_URL_HOST)),
        'port' => (int) env('FW_LIVE_PORT', 443),
        'tls' => env('FW_LIVE_SCHEME', 'https') === 'https',
    ],

    // Forumwright Pro: 'all' licenses every Pro feature on this install (the community site); otherwise the license
    // key pasted in Admin → Pro, checked against this: the public half of Forumwright's signing key. The secret half is on one computer only.
    'pro' => env('FW_PRO', ''),
    'pro_public_key' => env('FW_PRO_PUBLIC_KEY') ?: 'XqInnxfua8cMXPfBvHIabn/dwPEJ5liV5VbjO7IsvxU=',
    // The admin dashboard's news: Forumwright's announcements (a JSON Feed). Empty turns it off.
    'news_url' => env('FW_NEWS_URL', 'https://community.forumwright.com/t/announcements/feed'),
    // Posts that stop being public are taken back from other servers at this pace (requests a minute, all servers together).
    'federation_deletes_per_minute' => (int) env('FW_FEDERATION_DELETES_PER_MINUTE', 120),

    // Shared hosting with no queue worker: the scheduler (cron) works through the queue each minute.
    'cron_queue' => (bool) env('FW_CRON_QUEUE', false),
    // A fresh copy still being set up in the web installer (set to false when it's done).
    'installing' => (bool) env('FW_INSTALLING', false),

    // Where backups go (outside the web root). Tests point it elsewhere, so they never touch real backups.
    'backups_path' => ($bp = (string) env('FW_BACKUPS_PATH', '')) === '' ? storage_path('app/private/backups') : (str_starts_with($bp, '/') ? $bp : base_path($bp)),
    // The Docker image set up the database itself: the installer only confirms it.
    'db_preset' => (bool) env('FW_DB_PRESET', false),
    // Where this copy looks for new releases (a signed file; see Forumwright\\Update\\Updates).
    'update_url' => env('FW_UPDATE_URL', 'https://forumwright.com/releases/latest.json'),
];
