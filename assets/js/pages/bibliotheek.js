(async () => {
  const $ = id => document.getElementById(id);
  const { esc, icon } = App;
  let codes = [];
  const selected = new Set();
  const thumbCache = new Map();

  // Filters vullen
  $('f-type').innerHTML += Object.entries(QRTypes.TYPES).map(([k, T]) => `<option value="${k}">${esc(T.label)}</option>`).join('');
  const saved = JSON.parse(localStorage.getItem('qr-lib-filters') || '{}');
  for (const k of ['q', 'f-type', 'f-mode', 'sort']) if (saved[k]) $(k).value = saved[k];
  $('f-fav').checked = !!saved.fav;

  async function load() {
    try {
      codes = await App.api('list');
    } catch (err) {
      App.toast(err.message, 'error');
      codes = [];
    }
    const tags = [...new Set(codes.flatMap(c => c.tags))].sort((a, b) => a.localeCompare(b, 'nl'));
    const cur = saved.tag || $('f-tag').value;
    $('f-tag').innerHTML = '<option value="">Alle tags</option>' + tags.map(t => `<option>${esc(t)}</option>`).join('');
    if (tags.includes(cur)) $('f-tag').value = cur;
    render();
  }

  function thumbFor(c) {
    const key = c.id + '|' + c.updated_at;
    if (!thumbCache.has(key)) thumbCache.set(key, UI.thumb(c));
    return thumbCache.get(key);
  }

  function filtered() {
    const q = $('q').value.trim().toLowerCase();
    const type = $('f-type').value, tag = $('f-tag').value, fav = $('f-fav').checked, mode = $('f-mode').value;
    let list = codes.filter(c =>
      (!type || c.type === type) && (!mode || c.mode === mode) && (!tag || c.tags.includes(tag)) && (!fav || c.favorite) &&
      (!q || [c.name, c.payload, c.target, c.slug, c.notes, ...c.tags].join(' ').toLowerCase().includes(q)));
    const sort = $('sort').value;
    if (sort === 'name') list.sort((a, b) => a.name.localeCompare(b.name, 'nl'));
    else if (sort === 'created') list.sort((a, b) => b.created_at.localeCompare(a.created_at) || b.id.localeCompare(a.id));
    return list;
  }

  function render() {
    localStorage.setItem('qr-lib-filters', JSON.stringify({ q: $('q').value, 'f-type': $('f-type').value, 'f-mode': $('f-mode').value, tag: $('f-tag').value, sort: $('sort').value, fav: $('f-fav').checked }));
    const list = filtered();
    $('list').innerHTML = list.map(c => `
      <article class="code-card${selected.has(c.id) ? ' selected' : ''}" data-id="${c.id}">
        <input type="checkbox" class="select-box" title="Selecteren"${selected.has(c.id) ? ' checked' : ''}>
        <a class="thumb" href="maken.php?id=${c.id}" title="Bewerken">${thumbFor(c)}</a>
        <div class="body">
          <div class="name" title="${esc(c.name)}">${esc(c.name)}</div>
          <div class="summary" title="${esc(QRTypes.summary(c))}">${esc(QRTypes.summary(c))}</div>
          <div class="tags"><span class="badge accent">${esc(UI.typeLabel(c.type))}</span>${dynBadges(c)}${c.tags.map(t => `<span class="badge">${esc(t)}</span>`).join('')}</div>
          ${c.mode === 'dynamic' ? `<div class="scans">${icon('chart')} ${c.scans} scan${c.scans === 1 ? '' : 's'}${c.last_scan ? ' · laatst ' + esc(App.formatDate(c.last_scan, true)) : ''}</div>` : ''}
        </div>
        <div class="actions">
          <button class="btn ghost fav${c.favorite ? ' on' : ''}" data-act="fav" title="Favoriet">${icon('star')}</button>
          <a class="btn ghost" href="maken.php?id=${c.id}" title="Bewerken">${icon('edit')}</a>
          <button class="btn ghost" data-act="png" title="Download PNG">${icon('download')}</button>
          <a class="btn ghost" href="printen.php?ids=${c.id}" title="Printen">${icon('print')}</a>
          ${c.mode === 'dynamic' ? `<a class="btn ghost" href="statistieken.php?id=${c.id}" title="Statistieken">${icon('chart')}</a>
          <button class="btn ghost" data-act="active" title="${c.active ? 'Pauzeren' : 'Activeren'}">${icon(c.active ? 'pause' : 'play')}</button>` : ''}
          <button class="btn ghost" data-act="dup" title="Dupliceren">${icon('copy')}</button>
          <span class="spacer"></span>
          <button class="btn ghost danger" data-act="del" title="Verwijderen">${icon('trash')}</button>
        </div>
      </article>`).join('');

    const empty = $('empty');
    if (!list.length) {
      empty.hidden = false;
      empty.innerHTML = codes.length
        ? `<div class="empty"><h3>Geen resultaten</h3><p>Pas je zoekopdracht of filters aan.</p></div>`
        : `<div class="empty"><h3>Nog geen QR-codes</h3><p>Maak je eerste code en sla hem op: hij verschijnt dan hier.</p><a class="btn primary" href="maken.php">${icon('plus')} QR-code maken</a></div>`;
    } else empty.hidden = true;
    updateSelection();
  }

  function dynBadges(c) {
    if (c.mode !== 'dynamic') return '';
    const expired = c.expires_at && c.expires_at < new Date().toISOString().slice(0, 10);
    if (!c.active) return '<span class="badge off">Gepauzeerd</span>';
    if (expired) return '<span class="badge off">Verlopen</span>';
    return '<span class="badge dyn">Dynamisch</span>';
  }

  function updateSelection() {
    for (const id of [...selected]) if (!codes.some(c => c.id === id)) selected.delete(id);
    $('selbar').hidden = selected.size === 0;
    $('selcount').textContent = `${selected.size} geselecteerd`;
  }

  // ---- Events ----
  for (const id of ['q', 'f-type', 'f-mode', 'f-tag', 'sort', 'f-fav']) $(id).addEventListener('input', render);

  $('list').addEventListener('click', async ev => {
    const card = ev.target.closest('.code-card');
    if (!card) return;
    const id = card.dataset.id;
    const code = codes.find(c => c.id === id);
    if (ev.target.classList.contains('select-box')) {
      ev.target.checked ? selected.add(id) : selected.delete(id);
      card.classList.toggle('selected', ev.target.checked);
      updateSelection();
      return;
    }
    const act = ev.target.closest('[data-act]')?.dataset.act;
    if (!act) return;
    try {
      if (act === 'fav') {
        code.favorite = !code.favorite;
        await App.api('favorite', { body: { id, value: code.favorite } });
        render();
      } else if (act === 'active') {
        const upd = await App.api('set_active', { body: { id, value: !code.active } });
        Object.assign(code, upd);
        render();
        App.toast(upd.active ? 'Code is weer actief' : 'Code gepauzeerd');
      } else if (act === 'png') {
        await App.downloadCode(code, 'png');
      } else if (act === 'dup') {
        const copy = await App.api('duplicate', { body: { id } });
        codes.unshift(copy);
        render();
        App.toast('Kopie gemaakt');
      } else if (act === 'del') {
        if (!App.confirmAction(`"${code.name}" verwijderen?`)) return;
        await App.api('delete', { body: { ids: [id] } });
        codes = codes.filter(c => c.id !== id);
        render();
        App.toast('Verwijderd');
      }
    } catch (err) {
      App.toast(err.message, 'error');
    }
  });

  const selCodes = () => codes.filter(c => selected.has(c.id));
  $('sel-all').onclick = () => { filtered().forEach(c => selected.add(c.id)); render(); };
  $('sel-clear').onclick = () => { selected.clear(); render(); };
  $('sel-print').onclick = () => { location.href = 'printen.php?tpl=labels&ids=' + [...selected].join(','); };
  for (const fmt of ['png', 'svg']) {
    $('sel-' + fmt).onclick = async ev => {
      const btn = ev.currentTarget, label = btn.textContent;
      btn.disabled = true;
      try {
        const blob = await App.zipCodes(selCodes(), fmt, await App.pngSize(), (d, t) => { btn.textContent = `${d}/${t}…`; });
        App.download(blob, `qr-codes-${new Date().toISOString().slice(0, 10)}.zip`);
      } catch (err) {
        App.toast(err.message, 'error');
      } finally {
        btn.disabled = false;
        btn.textContent = label;
      }
    };
  }
  $('sel-delete').onclick = async () => {
    const n = selected.size;
    if (!App.confirmAction(`${n} QR-code${n === 1 ? '' : 's'} verwijderen? Dit kan niet ongedaan worden gemaakt.`)) return;
    try {
      await App.api('delete', { body: { ids: [...selected] } });
      codes = codes.filter(c => !selected.has(c.id));
      selected.clear();
      render();
      App.toast(`${n} verwijderd`);
    } catch (err) {
      App.toast(err.message, 'error');
    }
  };

  load();
})();
