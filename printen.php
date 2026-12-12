<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require __DIR__ . '/inc/layout.php';

page_start('Printen', 'printen', 'Maak een printklare poster, tafelkaart of een vel etiketten. Print direct of sla op als PDF.');
?>
<style id="page-style"></style>
<div class="split wide-aside">
  <div class="stack">
    <div class="tabs" id="tpl-tabs">
      <button data-tpl="poster">Poster</button>
      <button data-tpl="tent">Tafelkaart</button>
      <button data-tpl="labels">Etiketten</button>
    </div>

    <section class="card" id="src-single">
      <div class="card-head"><div><h2>QR-code</h2><p id="src-hint">Kies welke code je wilt printen.</p></div></div>
      <select id="code-select"></select>
    </section>

    <section class="card" id="src-multi">
      <div class="card-head"><div><h2>QR-codes</h2><p>Vink aan welke codes op de etiketten komen en hoe vaak.</p></div>
        <div class="btn-row" style="flex:none"><button class="btn sm" id="pick-all">Alles</button><button class="btn sm" id="pick-none">Niets</button></div></div>
      <div class="pick-list" id="pick-list"></div>
    </section>

    <section class="card" id="opts-text">
      <div class="card-head"><div><h2>Tekst</h2><p>Lege velden worden weggelaten.</p></div>
        <button class="btn sm" id="suggest">Tekst voorstellen</button></div>
      <div class="form-grid">
        <div class="field full"><label for="title">Titel</label><input type="text" id="title" data-s="title" placeholder="Bijv. Scan voor onze wifi"></div>
        <div class="field full" data-only="poster"><label for="desc">Uitleg (boven de code)</label><textarea id="desc" data-s="desc" placeholder="Bijv. Open de camera van je telefoon en richt hem op de code."></textarea></div>
        <div class="field full"><label for="caption">Tekst onder de code</label><textarea id="caption" data-s="caption" style="min-height:60px"></textarea></div>
        <div class="field full" data-only="poster"><label for="footer">Voettekst (onderaan het blad)</label><input type="text" id="footer" data-s="footer"></div>
      </div>
    </section>

    <section class="card" id="opts-poster">
      <h2 style="margin-bottom:14px">Opmaak poster</h2>
      <div class="form-grid">
        <div class="field"><label>Papierformaat</label>
          <select data-s="paper">
            <option value="210x297">A4 staand</option><option value="297x210">A4 liggend</option>
            <option value="148x210">A5 staand</option><option value="210x148">A5 liggend</option>
            <option value="105x148">A6 (flyer/kaartje)</option><option value="297x420">A3 staand</option>
          </select></div>
        <div class="field"><label>Grootte QR-code (cm)</label><input type="number" min="2" max="30" step="0.5" data-s="qrCm"></div>
        <div class="field"><label>Tekstgrootte</label>
          <select data-s="fs"><option value="0.75">Klein</option><option value="1">Normaal</option><option value="1.3">Groot</option><option value="1.6">Extra groot</option></select></div>
        <div class="field"><label>Uitlijning tekst</label>
          <select data-s="align"><option value="center">Gecentreerd</option><option value="left">Links</option></select></div>
        <div class="field"><label>Kleur titel</label><input type="color" data-s="accent"></div>
        <div class="field" style="justify-content:flex-end"><label class="check"><input type="checkbox" data-s="frame"> Kader om de pagina</label></div>
      </div>
    </section>

    <section class="card" id="opts-tent">
      <h2 style="margin-bottom:6px">Opmaak tafelkaart</h2>
      <p class="muted small" style="margin:0 0 14px">A4 staand, in het midden dubbelvouwen. De bovenste helft staat op zijn kop, zodat de kaart van twee kanten leesbaar is.</p>
      <div class="form-grid">
        <div class="field"><label>Grootte QR-code (cm)</label><input type="number" min="2" max="11" step="0.5" data-s="tentCm"></div>
        <div class="field"><label>Tekstgrootte</label>
          <select data-s="fs"><option value="0.75">Klein</option><option value="1">Normaal</option><option value="1.3">Groot</option><option value="1.6">Extra groot</option></select></div>
        <div class="field"><label>Kleur titel</label><input type="color" data-s="accent"></div>
      </div>
    </section>

    <section class="card" id="opts-labels">
      <h2 style="margin-bottom:14px">Etiketten (A4)</h2>
      <div class="form-grid">
        <div class="field full"><label>Etiketvel</label>
          <select data-s="labelPreset">
            <option value="3x8">3 × 8 — 70 × 37 mm (24 per vel)</option>
            <option value="3x7">3 × 7 — 70 × 42,3 mm (21 per vel)</option>
            <option value="2x4">2 × 4 — 105 × 74 mm (8 per vel)</option>
            <option value="4x10">4 × 10 — 48,5 × 25,4 mm (40 per vel)</option>
            <option value="2x5">Visitekaartjes 2 × 5 — 85 × 55 mm</option>
            <option value="3x4">Vierkant 3 × 4 — 60 × 60 mm</option>
            <option value="custom">Eigen indeling…</option>
          </select></div>
        <div class="field" data-custom><label>Kolommen</label><input type="number" min="1" max="10" data-s="cols"></div>
        <div class="field" data-custom><label>Rijen</label><input type="number" min="1" max="20" data-s="rows"></div>
        <div class="field" data-custom><label>Marge boven/onder (mm)</label><input type="number" min="0" max="50" step="0.5" data-s="marginTop"></div>
        <div class="field" data-custom><label>Marge links/rechts (mm)</label><input type="number" min="0" max="50" step="0.5" data-s="marginSide"></div>
        <div class="field" data-custom><label>Ruimte tussen kolommen (mm)</label><input type="number" min="0" max="20" step="0.5" data-s="gapX"></div>
        <div class="field" data-custom><label>Ruimte tussen rijen (mm)</label><input type="number" min="0" max="20" step="0.5" data-s="gapY"></div>
        <div class="field"><label>Tekst op etiket</label>
          <select data-s="labelText">
            <option value="none">Geen</option><option value="name">Naam van de code</option>
            <option value="summary">Korte inhoud</option><option value="title">Titel + tekst onder de code</option>
          </select></div>
        <div class="field"><label>Tekstgrootte</label>
          <select data-s="labelFs"><option value="0.8">Klein</option><option value="1">Normaal</option><option value="1.25">Groot</option></select></div>
        <div class="field"><label>Eerste etiketten overslaan</label><input type="number" min="0" max="200" data-s="skip">
          <span class="hint">Handig voor een vel dat al deels gebruikt is.</span></div>
        <div class="field" style="justify-content:center;gap:8px">
          <label class="check"><input type="checkbox" data-s="fill"> Vel vullen met één code</label>
          <label class="check"><input type="checkbox" data-s="cut"> Snijlijnen tonen</label>
        </div>
      </div>
    </section>
  </div>

  <aside>
    <section class="card">
      <div class="card-head"><div><h2>Voorbeeld</h2><p id="page-info"></p></div></div>
      <div class="pages-preview" id="pages"></div>
      <button class="btn primary block" id="print" style="margin-top:16px"><?= icon('print') ?>Afdrukken / opslaan als PDF</button>
      <p class="muted small" style="margin:10px 0 0">Tip: kies in het printvenster <b>Werkelijke grootte</b> (100%) en zet kop- en voetteksten uit.</p>
    </section>
  </aside>
</div>
<?php page_end(['qr-encoder.js', 'qr-render.js', 'qr-types.js', 'ui.js', 'pages/printen.js']);
