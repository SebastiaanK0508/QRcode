<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require __DIR__ . '/inc/layout.php';

$st = db()->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(favorite), 0) AS favs,
        COALESCE(SUM(created_at >= ?), 0) AS month, COALESCE(SUM(mode = 'dynamic'), 0) AS dynamic
    FROM codes WHERE user_id = ?");
$st->execute([date('Y-m-01 00:00:00'), uid()]);
['total' => $total, 'month' => $month, 'dynamic' => $dynamic] = array_map('intval', $st->fetch());
$st = db()->prepare('SELECT COUNT(*) FROM scans s JOIN codes c ON c.id = s.code_id WHERE c.user_id = ? AND s.scanned_at >= ?');
$st->execute([uid(), date('Y-m-d 00:00:00', strtotime('-29 days'))]);
$scans30 = (int) $st->fetchColumn();

page_start('Dashboard', 'index', 'Statische en dynamische QR-codes maken, beheren, meten en printen.');
?>
<div class="stats">
  <div class="card stat"><div class="value"><?= $total ?></div><div class="label">QR-codes</div></div>
  <div class="card stat"><div class="value"><?= $dynamic ?></div><div class="label">Dynamische codes</div></div>
  <a class="card stat" href="statistieken.php" style="color:inherit;text-decoration:none"><div class="value"><?= number_format($scans30, 0, ',', '.') ?></div><div class="label">Scans (30 dagen)</div></a>
  <div class="card stat"><div class="value"><?= $month ?></div><div class="label">Gemaakt deze maand</div></div>
</div>

<section class="card" style="margin-bottom:16px">
  <div class="card-head"><div><h2>Nieuwe QR-code</h2><p>Kies wat de code moet doen.</p></div></div>
  <div class="quick-grid" id="quick"></div>
</section>

<div class="dash-grid">
  <section class="card">
    <div class="card-head"><div><h2>Recent</h2></div><a class="btn sm" href="bibliotheek.php">Alles bekijken</a></div>
    <div class="mini-list" id="recent"></div>
  </section>
  <section class="card">
    <div class="card-head"><div><h2>Favorieten</h2></div></div>
    <div class="mini-list" id="favs"></div>
  </section>
</div>
<?php page_end(['qr-encoder.js', 'qr-render.js', 'qr-types.js', 'ui.js', 'pages/index.js']);
