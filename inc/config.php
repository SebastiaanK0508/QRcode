<?php
/*
 * Basisinstellingen. Geheimen (zoals het databasewachtwoord) horen NIET hier, maar in
 * inc/config.local.php (staat in .gitignore). Zie inc/config.local.example.php.
 */
$config = [
    'app_name'        => 'QR Studio',

    // MariaDB / MySQL
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'socket'  => null,          // bijv. '/tmp/mysql.sock'; heeft voorrang op host/port
        'name'    => 'qrstudio',
        'user'    => 'qrstudio',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    // Basisadres voor dynamische codes. Dit adres komt in de QR-codes te staan:
    // niet meer wijzigen nadat er codes geprint zijn.
    'public_url'      => 'https://qrstudio.webius.nl',

    // Mogen nieuwe gebruikers zichzelf aanmelden? (Beheerders kunnen dit ook in Beheer wijzigen.)
    // Het allereerste account wordt altijd beheerder.
    'registration'    => true,

    'timezone'        => 'Europe/Amsterdam',
    'max_upload_mb'   => 20,        // per bestand (ook beperkt door php.ini)
    'upload_quota_mb' => 250,       // totale opslag per gebruiker
];

if (is_file(__DIR__ . '/config.local.php')) {
    $local = require __DIR__ . '/config.local.php';
    if (is_array($local)) {
        $config = array_replace_recursive($config, $local);
    }
}

return $config;
