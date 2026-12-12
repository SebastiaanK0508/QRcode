<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require __DIR__ . '/inc/layout.php';

page_start('Bulk maken', 'bulk', 'Maak in één keer tientallen QR-codes uit een lijst, bijvoorbeeld voor tafelnummers, producten of links.');
?>
<div class="split">
  <div class="stack">
    <section class="card">
      <div class="card-head"><div><h2>Invoer</h2><p>Eén code per regel. Je kunt ook plakken vanuit Excel (twee kolommen).</p></div></div>
      <div class="form-grid">
        <div class="field full"><label>Formaat</label>
          <select id="format">
            <option value="plain">Alleen inhoud: één URL of tekst per regel</option>
            <option value="named">Naam en inhoud: naam;inhoud (of tab/komma)</option>
          </select></div>
        <div class="field full"><label for="input">Lijst</label>
          <textarea id="input" style="min-height:200px;font-family:ui-monospace,Menlo,monospace;font-size:13px"
            placeholder="https://voorbeeld.nl/tafel/1&#10;https://voorbeeld.nl/tafel/2&#10;https://voorbeeld.nl/tafel/3"></textarea></div>
        <div class="field"><label for="prefix">Naam-voorvoegsel (bij alleen inhoud)</label><input type="text" id="prefix" placeholder="Bijv. Tafel"></div>
        <div class="field"><label for="tags">Tags bij opslaan</label><input type="text" id="tags" placeholder="Bijv. restaurant, 2026"></div>
        <div class="field full"><label class="check"><input type="checkbox" id="skip-header"> Eerste regel is een kop (overslaan)</label></div>
        <div class="field full"><label class="check"><input type="checkbox" id="dynamic"> Dynamische codes maken (achteraf aan te passen, met scanstatistieken)</label>
          <span class="hint">Dynamische codes worden eerst opgeslagen; daarna download of print je ze vanuit de bibliotheek.</span></div>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><div><h2>Stijl voor alle codes</h2></div>
        <button type="button" class="btn sm ghost" id="reset-style">Standaardstijl</button></div>
      <div id="style-controls"></div>
    </section>
  </div>

  <aside>
    <section class="card">
      <div class="card-head"><div><h2>Resultaat</h2><p id="count">Nog geen codes.</p></div></div>
      <div class="stack" style="gap:8px">
        <div class="btn-row">
          <select id="png-size" style="flex:1.2">
            <option value="512">512 px</option><option value="1024">1024 px</option><option value="2048">2048 px</option>
          </select>
          <button class="btn" id="zip-png">ZIP (PNG)</button>
          <button class="btn" id="zip-svg">ZIP (SVG)</button>
        </div>
        <div class="btn-row">
          <button class="btn" id="print">Etiketten printen</button>
          <button class="btn primary" id="save">Alles opslaan</button>
        </div>
      </div>
      <div class="progress" id="progress" hidden><div></div></div>
      <hr class="divider">
      <div class="bulk-grid" id="grid"></div>
    </section>
  </aside>
</div>
<?php page_end(['qr-encoder.js', 'qr-render.js', 'qr-types.js', 'ui.js', 'pages/bulk.js']);
