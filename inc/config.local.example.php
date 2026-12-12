<?php
// Kopieer naar inc/config.local.php en vul in. Dat bestand komt niet in git.
return [
    'db' => [
        'host' => 'localhost',
        'name' => 'qrstudio',
        'user' => 'webuser',
        'pass' => 'binck@guus2025',
    ],
    // Lokaal ontwikkelen? Laat dynamische links dan naar je eigen machine wijzen:
    // 'public_url' => 'http://localhost:8000',
];
