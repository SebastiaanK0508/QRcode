<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require __DIR__ . '/inc/layout.php';

page_start('Scannen', 'scannen', 'Lees een QR-code met je camera of uit een afbeelding, bijvoorbeeld om een geprinte code te controleren.');
?>
<div id="unsupported" class="status warn" style="margin-bottom:16px" hidden>
  <span>Deze browser heeft geen ingebouwde QR-herkenning. Scannen werkt in Chrome, Edge en de meeste Android-browsers. In Safari kun je de Camera-app van je iPhone gebruiken.</span>
</div>
<div class="split even">
  <section class="card">
    <div class="card-head"><div><h2>Camera</h2><p>Houd de code binnen het kader.</p></div>
      <div class="btn-row" style="flex:none">
        <select id="camera" style="max-width:200px" hidden></select>
        <button class="btn primary" id="cam-toggle">Camera starten</button>
      </div></div>
    <div class="scanner-view">
      <video id="video" playsinline muted></video>
      <div class="frame" id="frame" hidden></div>
      <div class="placeholder" id="placeholder">Camera staat uit</div>
    </div>
    <div class="section-title" style="margin-top:20px">Of uit een afbeelding</div>
    <label class="dropzone" id="drop">
      <input type="file" id="file" accept="image/*" multiple hidden>
      <strong>Sleep een afbeelding hierheen</strong><br>
      <span class="small">of klik om een bestand te kiezen · plakken (Cmd/Ctrl+V) kan ook</span>
    </label>
  </section>

  <section class="card">
    <div class="card-head"><div><h2>Resultaten</h2><p id="res-hint">Nog niets gescand.</p></div>
      <button class="btn sm" id="clear" hidden>Wissen</button></div>
    <div id="results"></div>
  </section>
</div>
<?php page_end(['qr-types.js', 'pages/scannen.js']);
