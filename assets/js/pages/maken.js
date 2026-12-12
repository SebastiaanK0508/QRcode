(async () => {
  const $ = id => document.getElementById(id);
  const params = new URLSearchParams(location.search);

  let id = params.get('id') || null; // UUID
  let type = QRTypes.TYPES[params.get('type')] ? params.get('type') : 'url';
  let mode = params.get('mode') === 'dynamic' ? 'dynamic' : 'static';
  const dataByType = {};
  let style = await App.defaultStyle();
  let favorite = false;
  let current = { qr: null, payload: '' };
  let dirty = false;
  // Dynamisch
  let slug = '', savedSlug = null, slugAuto = true, savedMode = null;
  const ctx = { mode };

  $('png-size').value = String(await App.pngSize());
  if (!$('png-size').value) $('png-size').value = '1024';

  if (id) {
    try {
      const c = await App.api('get', { params: { id } });
      type = c.type in QRTypes.TYPES ? c.type : 'text';
      dataByType[type] = { ...c.data };
      style = QRRender.normalize(c.style);
      mode = savedMode = c.mode;
      slug = c.slug || '';
      savedSlug = c.mode === 'dynamic' ? c.slug : null;
      slugAuto = false;
      $('name').value = c.name;
      $('tags').value = c.tags.join(', ');
      $('notes').value = c.notes;
      $('dyn-active').checked = c.active;
      $('dyn-expires').value = c.expires_at || '';
      $('dyn-fallback').value = c.fallback_url || '';
      favorite = c.favorite;
    } catch (err) {
      App.toast(err.message, 'error');
      id = null;
      history.replaceState(null, '', 'maken.php');
    }
  } else {
    // Velden vooraf invullen via de URL, bijv. maken.php?type=url&url=https://...
    const pre = {};
    for (const f of QRTypes.TYPES[type].fields) if (params.has(f.k)) pre[f.k] = f.t === 'checkbox' ? params.get(f.k) === '1' : params.get(f.k);
    dataByType[type] = pre;
  }
  if (QRTypes.TYPES[type].dynamicOnly) mode = 'dynamic';

  // ---- Onderdelen opbouwen ----
  let form;
  function showForm() {
    dataByType[type] ||= {};
    form = UI.typeForm($('type-form'), type, dataByType[type], changed, ctx);
  }
  UI.typePicker($('type-grid'), type, t => {
    type = t;
    if (QRTypes.TYPES[type].dynamicOnly) mode = 'dynamic';
    showForm();
    updateMode();
    changed();
    form.focus();
  });
  const controls = UI.styleControls($('style-controls'), style, changed);

  $('reset-style').onclick = async () => {
    controls.set(await App.defaultStyle());
    changed();
  };
  for (const el of ['name', 'tags', 'notes', 'dyn-active', 'dyn-expires', 'dyn-fallback']) {
    $(el).addEventListener('input', () => { dirty = true; });
  }

  // ---- Statisch / dynamisch ----
  $('mode-seg').onclick = ev => {
    const b = ev.target.closest('[data-mode]');
    if (!b || b.disabled) return;
    if (b.dataset.mode === mode) return;
    if (savedMode === 'dynamic' && b.dataset.mode === 'static' &&
        !App.confirmAction('Als je deze code statisch maakt, werken eerder geprinte exemplaren niet meer zodra je opslaat. Doorgaan?')) return;
    mode = b.dataset.mode;
    updateMode();
    changed();
  };

  function updateMode() {
    const T = QRTypes.TYPES[type];
    ctx.mode = mode;
    form.refresh();
    if (mode === 'dynamic' && !slug) { slug = App.randomSlug(); slugAuto = true; }
    document.querySelectorAll('#mode-seg button').forEach(b => {
      b.classList.toggle('active', b.dataset.mode === mode);
      b.disabled = b.dataset.mode === 'static' && !!T.dynamicOnly;
    });
    $('mode-hint').textContent = mode === 'dynamic'
      ? (T.dynHint || '') + ' Je ziet hoe vaak hij gescand wordt.'
      : 'De inhoud staat in de code zelf. Werkt altijd en overal, maar is achteraf niet te wijzigen.';
    $('dyn-card').hidden = mode !== 'dynamic';
    $('dyn-slug').value = slug;
    $('stats-link').hidden = !(id && savedSlug);
    if (id) $('stats-link').href = 'statistieken.php?id=' + id;
    const warn = [];
    if (mode === 'dynamic' && App.isLocalBase) {
      warn.push('Je gebruikt de app nu via een lokaal adres. Dynamische codes werken alleen voor anderen als de app online staat (of stel <code>public_url</code> in via <code>inc/config.php</code>).');
    }
    $('dyn-warn').innerHTML = warn.map(w => `<div class="status warn">${App.icon('alert')}<span>${w}</span></div>`).join('');
  }

  $('dyn-slug').addEventListener('input', () => {
    const v = $('dyn-slug').value.trim();
    if (!/^[A-Za-z0-9_-]{3,40}$/.test(v)) return;
    if (savedSlug && v !== savedSlug && !$('dyn-slug').dataset.warned) {
      $('dyn-slug').dataset.warned = '1';
      App.toast('Let op: na opslaan werkt de oude korte link niet meer.', 'error');
    }
    slug = v;
    slugAuto = false;
    changed();
  });
  $('copy-short').onclick = () => App.copyText(App.shortBase + slug).catch(err => App.toast(err.message, 'error'));

  // ---- Voorbeeld ----
  function changed() {
    dirty = true;
    renderPreview();
  }

  const statusBox = (cls, ic, text) => `<div class="status ${cls}">${App.icon(ic)}<span>${App.esc(text)}</span></div>`;

  const runScanCheck = App.debounce(async () => {
    const { qr, payload } = current;
    if (!qr) return;
    const ok = await QRRender.scanCheck(qr, style, payload);
    if (current.qr !== qr) return; // intussen gewijzigd
    let html = extraStatus();
    if (ok === true) html = statusBox('ok', 'check', 'Scantest geslaagd: de code is leesbaar.') + html;
    else if (ok === false) html = statusBox('err', 'alert', 'Scantest mislukt: de browser kon de code niet lezen. Probeer meer contrast, een kleiner logo of foutcorrectie H.') + html;
    $('status').innerHTML = html;
  }, 350);

  const dynReady = () => mode !== 'dynamic' || (id && savedSlug === slug && savedMode === 'dynamic');

  function extraStatus() {
    let html = QRRender.warnings(style).map(w => statusBox('warn', 'alert', w)).join('');
    if (mode === 'dynamic' && !dynReady()) {
      html = statusBox('info', 'info', 'Sla de code eerst op. Daarna werkt de korte link en kun je hem downloaden en printen.') + html;
    }
    return html;
  }

  function renderPreview() {
    const data = dataByType[type];
    const complete = QRTypes.isComplete(type, data, mode);
    const payload = mode === 'dynamic' ? App.shortBase + slug : QRTypes.build(type, data);
    const target = mode === 'dynamic' ? QRTypes.target(type, data) : '';

    $('short-url').textContent = App.shortBase + slug;
    $('open-short').href = App.shortBase + slug + '&preview=1';
    $('open-short').hidden = !dynReady();
    $('payload').textContent = mode === 'dynamic'
      ? `In de QR-code: ${payload}\n\nBestemming: ${target || (type === 'file' ? data.name || '(geen bestand)' : type === 'links' ? `${(data.links || []).filter(l => l.url).length} link(s)` : '(leeg)')}`
      : payload || '(leeg)';

    const exportBtns = ['dl-png', 'dl-svg', 'copy-img', 'to-print'];
    if (!complete) {
      current = { qr: null, payload: '' };
      $('preview').innerHTML = '<div class="empty-state">Vul de gegevens in om je QR-code te zien.</div>';
      $('meta').textContent = '';
      $('status').innerHTML = '';
      [...exportBtns, 'save', 'copy-payload'].forEach(b => { $(b).disabled = true; });
      return;
    }
    const r = QRRender.render(payload, style);
    if (r.error) {
      current = { qr: null, payload };
      $('preview').innerHTML = `<div class="empty-state">${App.esc(r.error)}</div>`;
      $('meta').textContent = '';
      $('status').innerHTML = statusBox('err', 'alert', r.error);
      [...exportBtns, 'save', 'copy-payload'].forEach(b => { $(b).disabled = true; });
      return;
    }
    current = { qr: r.qr, payload, target };
    $('preview').innerHTML = r.svg;
    const q = r.qr;
    $('meta').textContent = `${mode === 'dynamic' ? 'Dynamisch · ' : ''}Versie ${q.version} · ${q.size}×${q.size} modules · foutcorrectie ${q.ecl} · ${new TextEncoder().encode(payload).length} bytes`;
    $('status').innerHTML = extraStatus();
    $('save').disabled = false;
    $('copy-payload').disabled = false;
    exportBtns.forEach(b => { $(b).disabled = !dynReady(); });
    runScanCheck();
  }

  function codeObject() {
    const T = QRTypes.TYPES[type];
    return {
      id, type, mode, favorite,
      name: $('name').value.trim() || T.summary(dataByType[type]).slice(0, 80) || T.label,
      data: dataByType[type],
      payload: current.payload,
      target: current.target || '',
      style: { ...style },
      tags: $('tags').value,
      notes: $('notes').value,
      slug, slug_auto: slugAuto,
      active: $('dyn-active').checked,
      expires_at: $('dyn-expires').value || null,
      fallback_url: $('dyn-fallback').value.trim(),
    };
  }

  // ---- Acties ----
  $('save').onclick = async () => {
    if (!current.qr) return;
    const btn = $('save');
    btn.disabled = true;
    try {
      const saved = await App.api('save', { body: codeObject() });
      const isNew = !id;
      id = saved.id;
      savedMode = saved.mode;
      if (saved.mode === 'dynamic') { slug = savedSlug = saved.slug; slugAuto = false; }
      $('name').value = saved.name;
      dirty = false;
      history.replaceState(null, '', 'maken.php?id=' + id);
      document.querySelector('.page-head h1').textContent = 'QR-code bewerken';
      btn.querySelector('span').textContent = 'Wijzigingen opslaan';
      updateMode();
      renderPreview();
      dirty = false;
      App.toast(isNew ? 'Opgeslagen in je bibliotheek'
        : saved.mode === 'dynamic' ? 'Opgeslagen. De QR-code zelf blijft hetzelfde.' : 'Wijzigingen opgeslagen');
    } catch (err) {
      App.toast(err.message, 'error');
    } finally {
      btn.disabled = false;
    }
  };
  if (id) $('save').querySelector('span').textContent = 'Wijzigingen opslaan';

  $('dl-png').onclick = async () => {
    try { await App.downloadCode(codeObject(), 'png', Number($('png-size').value)); }
    catch (err) { App.toast(err.message, 'error'); }
  };
  $('dl-svg').onclick = () => App.downloadCode(codeObject(), 'svg');
  $('copy-img').onclick = async () => {
    try {
      const { blob } = await QRRender.toPNG(current.qr, style, Number($('png-size').value));
      await App.copyImage(blob);
    } catch (err) { App.toast(err.message, 'error'); }
  };
  $('copy-payload').onclick = () => App.copyText(current.payload).catch(err => App.toast(err.message, 'error'));
  $('to-print').onclick = () => {
    if (id && !dirty) location.href = 'printen.php?ids=' + id;
    else App.printDraft([codeObject()]);
  };

  window.addEventListener('beforeunload', ev => {
    if (dirty && current.qr) { ev.preventDefault(); ev.returnValue = ''; }
  });
  // Niet waarschuwen bij navigeren naar printen met concept
  $('to-print').addEventListener('click', () => { dirty = false; }, true);

  showForm();
  updateMode();
  renderPreview();
  dirty = false;
})();
