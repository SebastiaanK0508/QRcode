<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require __DIR__ . '/inc/layout.php';

page_start('Statistieken', 'statistieken', 'Hoe vaak je dynamische QR-codes gescand worden. Er worden geen IP-adressen opgeslagen.');
?>
<div class="filters">
  <select id="code"><option value="">Alle dynamische codes</option></select>
  <select id="days">
    <option value="7">Laatste 7 dagen</option>
    <option value="30" selected>Laatste 30 dagen</option>
    <option value="90">Laatste 90 dagen</option>
    <option value="365">Laatste 12 maanden</option>
  </select>
  <a class="btn" id="csv" href="api.php?action=scans_csv">Exporteren (CSV)</a>
</div>

<div id="content"></div>
<?php page_end(['qr-encoder.js', 'qr-render.js', 'qr-types.js', 'ui.js', 'pages/statistieken.js']);
