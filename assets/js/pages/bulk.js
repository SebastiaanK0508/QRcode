(async () => {
  const $ = id => document.getElementById(id);
  const { esc } = App;
  const MAX = 500;
  const style = await App.defaultStyle();
  style.logo = style.logo || '';
  let items = [];

  const controls = UI.styleControls($('style-controls'), style, App.debounce(update, 120));
  $('reset-style').onclick = async () => { controls.set(await App.defaultStyle()); update(); };
  $('png-size').value = String(Math.min(2048, await App.pngSize()));
  if (!$('png-size').value) $('png-size').value = '1024';

  function parse() {
    let lines = $('input').value.split(/\r?\n/).map(l => l.trim()).filter(Boolean);
    if ($('skip-header').checked) lines = lines.slice(1);
    const named = $('format').value === 'named';
    const prefix = $('prefix').value.trim();
    return lines.slice(0, MAX).map((line, i) => {
      let name = '', content = line;
      if (named) {
        const m = line.match(/^([^;\t,]*)[;\t,](.*)$/);
        if (m) { name = m[1].trim().replace(/^"|"$/g, ''); content = m[2].trim().replace(/^"|"$/g, ''); }
      }
      if (!name) name = prefix ? `${prefix} ${i + 1}` : content.replace(/^https?:\/\/(www\.)?/i, '').slice(0, 60);
      const { type, data } = QRTypes.detect(content);
      const payload = QRTypes.build(type, data) || content;
      if ($('dynamic').checked) {
        const slug = App.randomSlug();
        return { name, type, data, mode: 'dynamic', slug, slug_auto: true, target: QRTypes.target(type, data), payload: App.shortBase + slug, style };
      }
      return { name, type, data, payload, style };
    });
  }

  function update() {
    items = parse();
    const total = $('input').value.split(/\r?\n/).filter(l => l.trim()).length;
    let errors = 0;
    $('grid').innerHTML = items.map(it => {
      const r = QRRender.render(it.payload, style);
      it.error = r.error;
      if (r.error) { errors++; return `<div class="bulk-item error"><div class="n">${esc(it.name)}</div><div>${esc(r.error)}</div></div>`; }
      return `<div class="bulk-item" title="${esc(it.payload)}">${r.svg}<div class="n">${esc(it.name)}</div></div>`;
    }).join('');
    const ok = items.length - errors;
    $('count').textContent = items.length
      ? `${ok} code${ok === 1 ? '' : 's'}` + (errors ? ` · ${errors} met fout` : '') + (total > MAX ? ` · alleen de eerste ${MAX} regels` : '')
      : 'Nog geen codes.';
    const dyn = $('dynamic').checked;
    for (const b of ['zip-png', 'zip-svg', 'print']) $(b).disabled = ok === 0 || dyn;
    $('save').disabled = ok === 0;
  }
  const valid = () => items.filter(it => !it.error).map(it => ({ ...it, style: { ...style } }));

  ['input', 'format', 'prefix', 'skip-header', 'dynamic'].forEach(id => $(id).addEventListener('input', App.debounce(update, 200)));

  function progress(done, total) {
    $('progress').hidden = done >= total;
    $('progress').firstElementChild.style.width = (done / total * 100) + '%';
  }

  for (const fmt of ['png', 'svg']) {
    $('zip-' + fmt).onclick = async ev => {
      const btn = ev.currentTarget;
      btn.disabled = true;
      try {
        const blob = await App.zipCodes(valid(), fmt, Number($('png-size').value), progress);
        App.download(blob, `qr-codes-bulk-${new Date().toISOString().slice(0, 10)}.zip`);
      } catch (err) {
        App.toast(err.message, 'error');
      } finally {
        btn.disabled = false;
        $('progress').hidden = true;
      }
    };
  }

  $('print').onclick = () => App.printDraft(valid(), 'labels');

  $('save').onclick = async () => {
    const list = valid();
    if (!App.confirmAction(`${list.length} QR-code${list.length === 1 ? '' : 's'} opslaan in je bibliotheek?`)) return;
    $('save').disabled = true;
    try {
      const tags = $('tags').value;
      const res = await App.api('save_many', { body: { items: list.map(it => ({ ...it, tags })) } });
      App.toast(`${res.ids.length} codes opgeslagen`);
      setTimeout(() => { location.href = 'bibliotheek.php'; }, 700);
    } catch (err) {
      App.toast(err.message, 'error');
      $('save').disabled = false;
    }
  };

  update();
})();
