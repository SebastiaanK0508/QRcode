<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require __DIR__ . '/inc/layout.php';

$editing = isset($_GET['id']);
page_start($editing ? 'QR-code bewerken' : 'QR-code maken', 'maken', 'Kies het soort code, vul de gegevens in en geef hem je eigen stijl.');
?>
<div class="split">
  <div class="stack">
    <section class="card">
      <div class="mode-bar">
        <div class="seg" id="mode-seg">
          <button type="button" data-mode="static">Statisch</button>
          <button type="button" data-mode="dynamic">Dynamisch</button>
        </div>
        <p id="mode-hint"></p>
      </div>
      <div class="type-grid" id="type-grid"></div>
      <div class="form-grid" id="type-form"></div>
    </section>

    <section class="card" id="dyn-card" hidden>
      <div class="card-head"><div><h2>Dynamische instellingen</h2><p>De QR-code verwijst naar deze korte link op je eigen server.</p></div>
        <a class="btn sm" id="stats-link" hidden><?= icon('chart') ?>Statistieken</a></div>
      <div class="short-link"><span id="short-url"></span>
        <button type="button" class="btn sm" id="copy-short">Kopiëren</button>
        <a class="btn sm" id="open-short" target="_blank" rel="noopener">Testen</a></div>
      <div id="dyn-warn"></div>
      <div class="form-grid" style="margin-top:14px">
        <div class="field full"><label class="check"><input type="checkbox" id="dyn-active" checked> Actief (uitzetten pauzeert de code)</label></div>
        <div class="field"><label for="dyn-expires">Verloopt op (optioneel)</label><input type="date" id="dyn-expires"></div>
        <div class="field"><label for="dyn-fallback">Alternatieve link als de code niet actief is</label><input type="url" id="dyn-fallback" placeholder="https://… (optioneel)"></div>
        <div class="field full"><label for="dyn-slug">Korte code</label><input type="text" id="dyn-slug" maxlength="40" pattern="[A-Za-z0-9_-]{3,40}">
          <span class="hint">Letters, cijfers, - en _. Pas dit niet meer aan nadat de code geprint is: de oude link werkt dan niet meer.</span></div>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><div><h2>Stijl</h2><p>Kleuren, vormen en logo.</p></div>
        <button type="button" class="btn sm ghost" id="reset-style">Standaardstijl</button></div>
      <div id="style-controls"></div>
    </section>

    <section class="card">
      <div class="card-head"><div><h2>Details</h2><p>Om de code terug te vinden in je bibliotheek.</p></div></div>
      <div class="form-grid">
        <div class="field full"><label for="name">Naam</label><input type="text" id="name" maxlength="200" placeholder="Wordt automatisch ingevuld als je niets kiest"></div>
        <div class="field full"><label for="tags">Tags</label><input type="text" id="tags" placeholder="Bijv. werk, flyer, wifi (gescheiden door komma's)"></div>
        <div class="field full"><label for="notes">Notities</label><textarea id="notes" style="min-height:70px" placeholder="Waar hangt deze code? Voor wie is hij?"></textarea></div>
      </div>
    </section>
  </div>

  <aside>
    <section class="card">
      <div class="preview" id="preview"></div>
      <p class="meta-line" id="meta"></p>
      <div id="status"></div>
      <hr class="divider">
      <div class="stack" style="gap:8px">
        <button class="btn primary block" id="save"><?= icon('plus') ?><span>Opslaan in bibliotheek</span></button>
        <div class="btn-row">
          <select id="png-size" style="flex:1.2">
            <option value="256">256 px</option><option value="512">512 px</option><option value="1024">1024 px</option>
            <option value="2048">2048 px</option><option value="4096">4096 px</option>
          </select>
          <button class="btn" id="dl-png">PNG</button>
          <button class="btn" id="dl-svg">SVG</button>
        </div>
        <div class="btn-row">
          <button class="btn" id="copy-img">Kopieer afbeelding</button>
          <button class="btn" id="to-print">Printen</button>
        </div>
      </div>
      <details class="payload-box">
        <summary>Inhoud van de code</summary>
        <pre id="payload"></pre>
        <button class="btn sm" id="copy-payload" style="margin-top:8px">Inhoud kopiëren</button>
      </details>
    </section>
  </aside>
</div>
<?php page_end(['qr-encoder.js', 'qr-render.js', 'qr-types.js', 'ui.js', 'pages/maken.js']);
