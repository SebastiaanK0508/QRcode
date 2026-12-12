(async () => {
  const $ = id => document.getElementById(id);
  const { esc } = App;
  const params = new URLSearchParams(location.search);
  const MM = 96 / 25.4; // px per mm

  const LABEL_PRESETS = {
    '3x8': { cols: 3, rows: 8, marginTop: 0.5, marginSide: 0, gapX: 0, gapY: 0 },
    '3x7': { cols: 3, rows: 7, marginTop: 0.4, marginSide: 0, gapX: 0, gapY: 0 },
    '2x4': { cols: 2, rows: 4, marginTop: 0.5, marginSide: 0, gapX: 0, gapY: 0 },
    '4x10': { cols: 4, rows: 10, marginTop: 21.5, marginSide: 8, gapX: 0, gapY: 0 },
    '2x5': { cols: 2, rows: 5, marginTop: 11, marginSide: 15, gapX: 10, gapY: 0 },
    '3x4': { cols: 3, rows: 4, marginTop: 28.5, marginSide: 15, gapX: 0, gapY: 0 },
  };

  const DEFAULTS = {
    tpl: 'poster', paper: '210x297', qrCm: 10, fs: '1', align: 'center', accent: '#111111', frame: false,
    tentCm: 7, labelPreset: '3x8', ...LABEL_PRESETS['3x8'], labelText: 'name', labelFs: '1',
    skip: 0, fill: false, cut: true,
  };
  const stored = JSON.parse(localStorage.getItem('qr-print-settings') || '{}');
  const S = { ...DEFAULTS, ...stored, title: '', desc: '', caption: '', footer: '' };

  // ---- Codes laden: bibliotheek + eventueel concept(en) ----
  let codes = [];
  try { codes = await App.api('list'); } catch (err) { App.toast(err.message, 'error'); }
  if (params.get('draft')) {
    try {
      const drafts = JSON.parse(sessionStorage.getItem('qr-print-draft') || '[]');
      drafts.forEach((d, i) => codes.unshift({ ...d, id: 'draft-' + i, tags: [], draft: true, name: (d.name || 'Niet opgeslagen code') + ' (niet opgeslagen)' }));
    } catch { /* negeren */ }
  }
  const byId = id => codes.find(c => String(c.id) === String(id));

  const ids = (params.get('ids') || '').split(',').filter(Boolean);
  const draftIds = codes.filter(c => c.draft).map(c => c.id);
  const preselect = draftIds.length ? draftIds : ids.filter(id => byId(id));
  let singleId = preselect[0] ?? codes[0]?.id;
  const multi = new Map(); // id -> aantal
  (preselect.length ? preselect : []).forEach(id => multi.set(String(id), 1));

  if (params.get('tpl')) S.tpl = params.get('tpl');
  else if (preselect.length > 1) S.tpl = 'labels';
  if (!['poster', 'tent', 'labels'].includes(S.tpl)) S.tpl = 'poster';

  // ---- Bronkeuze ----
  if (!codes.length) {
    document.querySelector('.split').innerHTML = `<div class="empty" style="grid-column:1/-1"><h3>Nog niets om te printen</h3>
      <p>Maak eerst een QR-code (en sla hem op) om hier een poster of etiketten van te maken.</p>
      <a class="btn primary" href="maken.php">${App.icon('plus')} QR-code maken</a></div>`;
    return;
  }
  $('code-select').innerHTML = codes.map(c => `<option value="${esc(c.id)}">${esc(c.name)} — ${esc(UI.typeLabel(c.type))}</option>`).join('');
  $('code-select').value = String(singleId);
  $('code-select').onchange = () => {
    const prev = suggestions(byId(singleId));
    singleId = $('code-select').value;
    // Tekst automatisch meewisselen zolang de gebruiker niets zelf heeft aangepast
    if (['title', 'desc', 'caption'].every(k => S[k] === '' || S[k] === prev[k])) applySuggestions();
    render();
  };

  function renderPickList() {
    $('pick-list').innerHTML = codes.map(c => {
      const id = String(c.id), on = multi.has(id);
      return `<label class="pick-item"><input type="checkbox" data-pick="${esc(id)}"${on ? ' checked' : ''}>
        ${UI.thumb(c)}<span class="t">${esc(c.name)}</span>
        <input type="number" min="1" max="500" value="${multi.get(id) || 1}" data-copies="${esc(id)}" title="Aantal"${on ? '' : ' disabled'}></label>`;
    }).join('');
  }
  $('pick-list').addEventListener('input', ev => {
    const pick = ev.target.dataset.pick, cp = ev.target.dataset.copies;
    if (pick) {
      if (ev.target.checked) multi.set(pick, 1); else multi.delete(pick);
      $('pick-list').querySelector(`[data-copies="${CSS.escape(pick)}"]`).disabled = !ev.target.checked;
    }
    if (cp && multi.has(cp)) multi.set(cp, Math.max(1, Math.min(500, parseInt(ev.target.value, 10) || 1)));
    render();
  });
  $('pick-all').onclick = () => { codes.forEach(c => multi.has(String(c.id)) || multi.set(String(c.id), 1)); renderPickList(); render(); };
  $('pick-none').onclick = () => { multi.clear(); renderPickList(); render(); };
  renderPickList();

  // ---- Tekstvoorstellen ----
  function suggestions(code) {
    if (!code) return { title: '', desc: '', caption: '' };
    const d = code.data || {};
    const scan = 'Open de camera van je telefoon en richt hem op de QR-code.';
    switch (code.type) {
      case 'wifi': return {
        title: 'Verbind met onze wifi',
        desc: scan + '\nTik op de melding om direct verbinding te maken.',
        caption: `Netwerk: ${d.ssid || ''}` + (d.enc !== 'nopass' && d.pass ? `\nWachtwoord: ${d.pass}` : ''),
      };
      case 'url': return {
        title: 'Scan de QR-code',
        desc: scan + '\nDe website opent dan vanzelf.',
        caption: String(code.mode === 'dynamic' ? (d.url || '') : code.payload).replace(/^https?:\/\/(www\.)?/i, '').replace(/\/$/, '').replace(/\?.*$/, ''),
      };
      case 'vcard': return { title: 'Sla mijn gegevens op', desc: 'Scan de code om mijn contactgegevens direct in je telefoon op te slaan.', caption: QRTypes.summary(code) };
      case 'event': return { title: 'Zet het in je agenda', desc: 'Scan de code om de afspraak aan je agenda toe te voegen.', caption: d.title || '' };
      case 'email': return { title: 'Stuur ons een e-mail', desc: scan, caption: d.to || '' };
      case 'tel': return { title: 'Bel ons', desc: scan, caption: d.number || '' };
      case 'sms': return { title: 'Stuur ons een sms', desc: scan, caption: d.number || '' };
      case 'whatsapp': return { title: 'Stuur ons een WhatsApp', desc: scan, caption: d.number || '' };
      case 'geo': return { title: 'Hier vind je ons', desc: 'Scan de code om de locatie op de kaart te openen.', caption: '' };
      case 'links': return { title: d.title || 'Scan de QR-code', desc: scan, caption: '' };
      case 'file': return { title: 'Scan de QR-code', desc: scan + '\nHet document opent dan vanzelf.', caption: '' };
      default: return { title: 'Scan de QR-code', desc: scan, caption: '' };
    }
  }
  function applySuggestions() {
    Object.assign(S, suggestions(byId(singleId)));
    syncInputs();
  }
  $('suggest').onclick = () => { applySuggestions(); render(); };

  // ---- Instellingen koppelen ----
  function syncInputs() {
    document.querySelectorAll('[data-s]').forEach(el => {
      const v = S[el.dataset.s];
      if (el.type === 'checkbox') el.checked = !!v;
      else if (document.activeElement !== el) el.value = v ?? '';
    });
    document.querySelectorAll('[data-custom]').forEach(el => { el.hidden = S.labelPreset !== 'custom'; });
  }
  document.addEventListener('input', ev => {
    const el = ev.target.closest('[data-s]');
    if (!el) return;
    const k = el.dataset.s;
    S[k] = el.type === 'checkbox' ? el.checked : el.type === 'number' ? (parseFloat(el.value) || 0) : el.value;
    if (k === 'labelPreset' && LABEL_PRESETS[S.labelPreset]) Object.assign(S, LABEL_PRESETS[S.labelPreset]);
    syncInputs();
    render();
  });

  $('tpl-tabs').onclick = ev => {
    const b = ev.target.closest('[data-tpl]');
    if (!b) return;
    S.tpl = b.dataset.tpl;
    render();
  };

  // ---- Paginaopbouw ----
  const el = (tag, cls, css = {}, text) => {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    Object.assign(e.style, css);
    if (text != null) e.textContent = text;
    return e;
  };
  const qrBox = (code, sizeMM) => {
    const box = el('div', 'qr', { width: sizeMM + 'mm', height: sizeMM + 'mm' });
    box.innerHTML = UI.thumb(code);
    return box;
  };
  const newSheet = (w, h, cls) => el('div', 'sheet ' + cls, { width: w + 'mm', height: h + 'mm' });

  function posterPages(code) {
    const [w, h] = S.paper.split('x').map(Number);
    const short = Math.min(w, h);
    const pad = short <= 105 ? 8 : short <= 148 ? 12 : 18;
    const fs = Number(S.fs) * Math.min(1.4, short / 210);
    const sheet = newSheet(w, h, 'poster');
    sheet.style.padding = pad + 'mm';
    if (S.frame) sheet.style.boxShadow = `inset 0 0 0 ${pad * 0.35}mm #fff, inset 0 0 0 ${pad * 0.35 + 0.8}mm ${S.accent}`;
    const left = S.align === 'left';
    const textCss = left ? { alignSelf: 'stretch', textAlign: 'left' } : {};
    sheet.append(
      el('div', 'p-title pre', { fontSize: 30 * fs + 'pt', color: S.accent, ...textCss }, S.title.trim()),
      el('div', 'p-desc pre', { fontSize: 14 * fs + 'pt', ...textCss }, S.desc.trim()),
    );
    let qrMM = Math.max(20, Math.min(S.qrCm * 10, w - pad * 2, (h - pad * 2) * 0.72));
    sheet.append(qrBox(code, qrMM), el('div', 'p-caption pre', { fontSize: 13 * fs + 'pt' }, S.caption.trim()));
    const foot = el('div', 'p-footer pre', { fontSize: 9 * fs + 'pt', bottom: pad * 0.55 + 'mm' }, S.footer.trim());
    sheet.append(foot);
    return [{ sheet, w, h }];
  }

  function tentPages(code) {
    const w = 210, h = 297, half = h / 2;
    const fs = Number(S.fs);
    const sheet = newSheet(w, h, 'tent');
    const qrMM = Math.max(20, Math.min(S.tentCm * 10, 110));
    for (const top of [0, half]) {
      const part = el('div', 'half', { top: top + 'mm', height: half + 'mm', padding: '10mm 14mm' });
      if (top === 0) part.style.transform = 'rotate(180deg)';
      part.append(
        el('div', 'pre', { fontSize: 22 * fs + 'pt', fontWeight: 750, color: S.accent, marginBottom: '5mm', lineHeight: 1.15 }, S.title.trim()),
        qrBox(code, qrMM),
        el('div', 'pre', { fontSize: 12 * fs + 'pt', fontWeight: 600, marginTop: '4mm' }, S.caption.trim()),
      );
      sheet.append(part);
    }
    sheet.append(el('div', 'fold', { top: half + 'mm' }));
    return [{ sheet, w, h }];
  }

  function labelPages() {
    const W = 210, H = 297;
    const cols = Math.max(1, Math.min(10, Math.round(S.cols)));
    const rows = Math.max(1, Math.min(20, Math.round(S.rows)));
    const lw = (W - 2 * S.marginSide - (cols - 1) * S.gapX) / cols;
    const lh = (H - 2 * S.marginTop - (rows - 1) * S.gapY) / rows;
    if (lw < 10 || lh < 10) return [];
    const perPage = cols * rows;

    let items = [];
    for (const [id, n] of multi) {
      const c = byId(id);
      if (c) for (let i = 0; i < n; i++) items.push(c);
    }
    if (S.fill && items.length) {
      const free = perPage - (S.skip % perPage);
      items = Array(Math.max(free, 1)).fill(items[0]);
    }
    if (!items.length) return [];
    const skip = Math.max(0, Math.floor(S.skip));
    const slots = [...Array(skip).fill(null), ...items];

    const pad = Math.min(3, Math.min(lw, lh) * 0.08);
    const fsMM = Math.max(2.2, Math.min(5, lh * 0.1)) * Number(S.labelFs);
    const textFor = c => {
      if (S.labelText === 'name') return c.name.replace(/ \(niet opgeslagen\)$/, '');
      if (S.labelText === 'summary') return QRTypes.summary(c);
      if (S.labelText === 'title') return [S.title.trim(), S.caption.trim()].filter(Boolean).join('\n');
      return '';
    };

    const pages = [];
    for (let p = 0; p * perPage < slots.length; p++) {
      const sheet = newSheet(W, H, 'labels');
      slots.slice(p * perPage, (p + 1) * perPage).forEach((c, i) => {
        const col = i % cols, row = Math.floor(i / cols);
        const label = el('div', 'label' + (S.cut ? ' cut' : ''), {
          left: S.marginSide + col * (lw + S.gapX) + 'mm', top: S.marginTop + row * (lh + S.gapY) + 'mm',
          width: lw + 'mm', height: lh + 'mm', padding: pad + 'mm',
        });
        if (c) {
          const text = textFor(c);
          const horizontal = text && lw / lh >= 1.45;
          let qrMM;
          if (!text) qrMM = Math.min(lw, lh) - 2 * pad;
          else if (horizontal) qrMM = Math.min(lh - 2 * pad, lw * 0.55);
          else qrMM = Math.min(lw - 2 * pad, lh - 2 * pad - fsMM * 2.8);
          label.style.flexDirection = horizontal ? 'row' : 'column';
          label.append(qrBox(c, Math.max(5, qrMM)));
          if (text) {
            const lines = horizontal ? Math.max(1, Math.floor((lh - 2 * pad) / (fsMM * 1.25))) : 2;
            label.append(el('div', 'lt pre', {
              fontSize: fsMM + 'mm', textAlign: horizontal ? 'left' : 'center', fontWeight: 600,
              display: '-webkit-box', webkitBoxOrient: 'vertical', webkitLineClamp: String(lines),
              flex: horizontal ? '1' : 'none', maxWidth: '100%',
            }, text));
          }
        }
        sheet.append(label);
      });
      pages.push({ sheet, w: W, h: H });
    }
    return pages;
  }

  let pages = [];
  function render() {
    localStorage.setItem('qr-print-settings', JSON.stringify(
      Object.fromEntries(Object.entries(S).filter(([k]) => !['title', 'desc', 'caption', 'footer'].includes(k)))));

    document.querySelectorAll('#tpl-tabs button').forEach(b => b.classList.toggle('active', b.dataset.tpl === S.tpl));
    const labels = S.tpl === 'labels';
    $('src-single').hidden = labels;
    $('src-multi').hidden = !labels;
    $('opts-poster').hidden = S.tpl !== 'poster';
    $('opts-tent').hidden = S.tpl !== 'tent';
    $('opts-labels').hidden = !labels;
    $('opts-text').hidden = labels && S.labelText !== 'title';
    document.querySelectorAll('[data-only]').forEach(e => { e.hidden = e.dataset.only !== S.tpl; });

    const code = byId(singleId);
    pages = S.tpl === 'poster' ? posterPages(code) : S.tpl === 'tent' ? tentPages(code) : labelPages();

    const box = $('pages');
    box.innerHTML = '';
    const avail = Math.min(box.clientWidth || 380, 420);
    pages.forEach((pg, i) => {
      const scale = avail / (pg.w * MM);
      const wrap = el('div', 'sheet-wrap', { width: pg.w * MM * scale + 'px', height: pg.h * MM * scale + 'px' });
      pg.sheet.style.transform = `scale(${scale})`;
      wrap.append(pg.sheet);
      box.append(wrap);
      if (pages.length > 1) box.append(el('div', 'page-label', {}, `Pagina ${i + 1}`));
    });
    if (!pages.length) {
      box.innerHTML = `<div class="empty" style="width:100%">${labels ? 'Kies een of meer codes voor de etiketten.' : 'Kies een code.'}</div>`;
    }
    $('print').disabled = !pages.length;
    const n = pages.length;
    $('page-info').textContent = n ? `${n} pagina${n === 1 ? '' : "'s"} · ${pages[0].w} × ${pages[0].h} mm` : '';
    $('page-style').textContent = n ? `@page { size: ${pages[0].w}mm ${pages[0].h}mm; margin: 0; }` : '';
  }

  // De bladen zelf (niet een kopie) naar de printcontainer verplaatsen: zo blijven
  // SVG-verwijzingen (kleurverlopen) uniek en zichtbaar.
  window.addEventListener('beforeprint', () => {
    render();
    $('print-root').replaceChildren(...pages.map(p => {
      p.sheet.style.transform = 'none';
      return p.sheet;
    }));
  });
  window.addEventListener('afterprint', () => {
    $('print-root').replaceChildren();
    render();
  });
  $('print').onclick = () => window.print();
  window.addEventListener('resize', App.debounce(render, 150));

  syncInputs();
  if (S.tpl !== 'labels' || S.labelText === 'title') applySuggestions();
  render();
})();
