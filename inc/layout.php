<?php

const ICONS = [
    'logo'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 14h3v3h-3zM18 18h3v3h-3zM14 20.5h.01M20.5 14h.01"/>',
    'home'     => '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>',
    'plus'     => '<path d="M12 5v14M5 12h14"/>',
    'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    'print'    => '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/>',
    'layers'   => '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>',
    'scan'     => '<path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2M7 12h10"/>',
    'settings' => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
    'chart'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
    'logout'   => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
    'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
    'shield'   => '<path d="M12 3 4 6v6c0 4.5 3.4 8.2 8 9 4.6-.8 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
];

function icon(string $name): string
{
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' . (ICONS[$name] ?? '') . '</svg>';
}

function page_start(string $title, string $active, string $subtitle = ''): void
{
    $nav = [
        'index'        => ['index.php', 'Dashboard', 'home'],
        'maken'        => ['maken.php', 'Maken', 'plus'],
        'bibliotheek'  => ['bibliotheek.php', 'Bibliotheek', 'grid'],
        'statistieken' => ['statistieken.php', 'Statistieken', 'chart'],
        'printen'      => ['printen.php', 'Printen', 'print'],
        'bulk'         => ['bulk.php', 'Bulk', 'layers'],
        'scannen'      => ['scannen.php', 'Scannen', 'scan'],
        'instellingen' => ['instellingen.php', 'Instellingen', 'settings'],
    ];
    $app = (string) cfg('app_name');
    ?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<meta name="theme-color" content="#4f46e5">
<meta name="short-base" content="<?= e(short_url('')) ?>">
<meta name="upload-max" content="<?= max_upload_bytes() ?>">
<title><?= e($title) ?> · <?= e($app) ?></title>
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="manifest" href="manifest.webmanifest">
<link rel="stylesheet" href="assets/css/app.css?v=<?= filemtime(__DIR__ . '/../assets/css/app.css') ?>">
</head>
<body>
<div class="app">
  <aside class="sidebar">
    <a class="brand" href="index.php"><?= icon('logo') ?><span><?= e($app) ?></span></a>
    <nav class="nav">
      <?php foreach ($nav as $key => [$href, $label, $ic]): ?>
        <a href="<?= $href ?>" class="<?= $key === $active ? 'active' : '' ?>"><?= icon($ic) ?><span><?= e($label) ?></span></a>
      <?php endforeach; ?>
    </nav>
    <?php $u = current_user(); if ($u): ?>
    <div class="nav nav-user">
      <div class="who" title="<?= e($u['email']) ?>"><strong><?= e($u['name']) ?></strong><span><?= e($u['email']) ?></span></div>
      <a href="account.php" class="<?= $active === 'account' ? 'active' : '' ?>"><?= icon('user') ?><span>Account</span></a>
      <?php if ($u['role'] === 'admin'): ?>
        <a href="beheer.php" class="<?= $active === 'beheer' ? 'active' : '' ?>"><?= icon('shield') ?><span>Beheer</span></a>
      <?php endif; ?>
      <a href="logout.php"><?= icon('logout') ?><span>Uitloggen</span></a>
    </div>
    <?php endif; ?>
  </aside>
  <main class="content">
    <header class="page-head">
      <h1><?= e($title) ?></h1>
      <?php if ($subtitle !== ''): ?><p><?= e($subtitle) ?></p><?php endif; ?>
    </header>
    <?= flash_html() ?>
<?php
}

function flash_html(): string
{
    $f = flash();
    if (!$f) {
        return '';
    }
    return '<div class="notice ' . ($f['type'] === 'error' ? 'error' : 'ok') . '" role="status">' . e($f['msg']) . '</div>';
}

/** Eenvoudige pagina zonder menu (inloggen, registreren). */
function auth_page_start(string $title): void
{
    $app = (string) cfg('app_name');
    ?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#4f46e5">
<title><?= e($title) ?> · <?= e($app) ?></title>
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/app.css?v=<?= filemtime(__DIR__ . '/../assets/css/app.css') ?>">
</head>
<body class="login-page">
  <div class="login-card card">
    <div class="brand"><?= icon('logo') ?><span><?= e($app) ?></span></div>
    <?= flash_html() ?>
<?php
}

function auth_page_end(): void
{
    ?>
  </div>
</body>
</html>
<?php
}

function page_end(array $scripts = []): void
{
    $all = array_merge(['app.js'], $scripts);
    ?>
  </main>
</div>
<div id="print-root"></div>
<div id="toasts" class="toasts" aria-live="polite"></div>
<?php foreach ($all as $s): $file = __DIR__ . '/../assets/js/' . $s; ?>
<script src="assets/js/<?= e($s) ?>?v=<?= is_file($file) ? filemtime($file) : 0 ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
