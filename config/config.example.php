<?php

// Copy to a server-only location (outside the web root and outside Git), fill in, and point
// FMT_CONFIG at it, or save it as config/config.php (ignored by Git). Never commit real values.

return [
    'app' => [
        'env' => 'development',             // development | production
        'base_url' => 'https://example.invalid',
        'storage_path' => '/home/ACCOUNT/fmt-data', // uploads, logs, backups: outside the web root
    ],
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'fmt',
        'user' => 'fmt',
        'password' => '',
    ],
    'keys' => [
        // Folder for keys.json, created by: php bin/generate-keys.php
        // Outside the web root and outside storage_path. Keep a secure offline copy.
        'path' => '/home/ACCOUNT/fmt-keys',
    ],
    'mail' => [
        'transport' => 'sink',              // sink (writes .eml files to storage_path/mail-sink) | smtp
        'from_address' => 'reminders@example.invalid',
        'from_name' => 'Family Maintenance Tracker',
        // cPanel > Email Accounts > Connect Devices shows these. encryption: tls (port 587) or ssl (465).
        'smtp' => ['host' => 'mail.example.invalid', 'port' => 587, 'encryption' => 'tls', 'user' => 'reminders@example.invalid', 'password' => ''],
    ],
];
