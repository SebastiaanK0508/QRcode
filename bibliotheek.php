<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require __DIR__ . '/inc/layout.php';

page_start('Bibliotheek', 'bibliotheek', 'Al je opgeslagen QR-codes. Zoek, bewerk, download of print ze.');
?>
<div class="toolbar">
  <div class="search"><?= icon('search') ?>
    <input type="search" id="q" placeholder="Zoek op naam, inhoud, tag of notitie…"></div>
  <select id="f-mode"><option value="">Statisch en dynamisch</option><option value="static">Alleen statisch</option><option value="dynamic">Alleen dynamisch</option></select>
  <select id="f-type"><option value="">Alle soorten</option></select>
  <select id="f-tag"><option value="">Alle tags</option></select>
  <select id="sort">
    <option value="updated">Laatst gewijzigd</option>
    <option value="created">Nieuwste eerst</option>
    <option value="name">Naam A–Z</option>
  </select>
  <label class="check"><input type="checkbox" id="f-fav"> Alleen favorieten</label>
  <a class="btn primary" href="maken.php"><?= icon('plus') ?>Nieuw</a>
</div>

<div id="list" class="code-grid"></div>
<div id="empty" hidden></div>

<div class="selection-bar" id="selbar" hidden>
  <span class="count" id="selcount"></span>
  <button class="btn sm" id="sel-all">Alles selecteren</button>
  <button class="btn sm" id="sel-print">Printen</button>
  <button class="btn sm" id="sel-png">ZIP (PNG)</button>
  <button class="btn sm" id="sel-svg">ZIP (SVG)</button>
  <button class="btn sm" id="sel-delete">Verwijderen</button>
  <button class="btn sm" id="sel-clear">Annuleren</button>
</div>
<?php page_end(['qr-encoder.js', 'qr-render.js', 'qr-types.js', 'ui.js', 'pages/bibliotheek.js']);
