<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require __DIR__ . '/inc/layout.php';

$st = db()->prepare('SELECT COUNT(*) FROM codes WHERE user_id = ?');
$st->execute([uid()]);
$count = (int) $st->fetchColumn();
$used = storage_used(uid());
$quota = upload_quota_bytes();
$pct = min(100, (int) round($used / $quota * 100));

page_start('Instellingen', 'instellingen', 'Je standaardstijl en back-ups.');
?>
<div class="split">
  <div class="stack">
    <section class="card">
      <div class="card-head"><div><h2>Standaardstijl</h2><p>Deze stijl wordt gebruikt voor elke nieuwe QR-code en bij bulk.</p></div></div>
      <div id="style-controls"></div>
      <hr class="divider">
      <div class="form-grid">
        <div class="field"><label for="png-size">Standaard PNG-grootte</label>
          <select id="png-size">
            <option value="512">512 px</option><option value="1024">1024 px</option>
            <option value="2048">2048 px</option><option value="4096">4096 px</option>
          </select></div>
      </div>
      <div class="btn-row" style="margin-top:16px;justify-content:flex-start">
        <button class="btn primary" id="save" style="flex:none">Instellingen opslaan</button>
        <button class="btn ghost" id="reset" style="flex:none">Terug naar fabrieksinstellingen</button>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><div><h2>Back-up</h2><p>Download al je codes als één bestand, of zet een back-up terug.</p></div></div>
      <div class="btn-row" style="justify-content:flex-start">
        <a class="btn" style="flex:none" href="api.php?action=export">Back-up downloaden (.json)</a>
        <label class="btn" style="flex:none">Back-up terugzetten…<input type="file" id="import" accept="application/json,.json" hidden></label>
      </div>
      <p class="muted small" style="margin:10px 0 0">Bij terugzetten worden de codes uit de back-up toegevoegd; bestaande codes blijven staan.</p>
    </section>
  </div>

  <aside>
    <section class="card">
      <h2 style="margin-bottom:12px">Voorbeeld standaardstijl</h2>
      <div class="preview" id="preview"></div>
    </section>
    <section class="card">
      <h2 style="margin-bottom:10px">Jouw gebruik</h2>
      <table class="table">
        <tr><td class="muted">Opgeslagen codes</td><td class="num"><?= $count ?></td></tr>
        <tr><td class="muted">Opslag bestanden</td><td class="num"><?= e(format_bytes($used)) ?> / <?= e(format_bytes($quota)) ?></td></tr>
      </table>
      <div class="meter<?= $pct >= 90 ? ' full' : '' ?>" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>" aria-label="Gebruikte opslag"><span style="width:<?= max($pct, $used > 0 ? 1 : 0) ?>%"></span></div>
      <p class="muted small" style="margin:8px 0 0">Instellingen en codes zijn persoonlijk: andere gebruikers zien ze niet. Je wachtwoord en gegevens wijzig je via <a href="account.php">Account</a>.</p>
    </section>
  </aside>
</div>
<?php page_end(['qr-encoder.js', 'qr-render.js', 'qr-types.js', 'ui.js', 'pages/instellingen.js']);
