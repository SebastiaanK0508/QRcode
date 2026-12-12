(async () => {
  const $ = id => document.getElementById(id);
  const { esc, icon } = App;

  $('quick').innerHTML = Object.entries(QRTypes.TYPES).map(([k, T]) =>
    `<a class="type-btn" href="maken.php?type=${k}">${icon(T.icon)}<span>${esc(T.label)}</span></a>`).join('');

  let codes = [];
  try { codes = await App.api('list'); } catch (err) { App.toast(err.message, 'error'); }

  const item = c => `<a class="mini-item" href="maken.php?id=${c.id}">${UI.thumb(c, 'qr')}
    <div class="t"><div><b>${esc(c.name)}</b></div><div class="small muted">${esc(UI.typeLabel(c.type))}${c.mode === 'dynamic' ? ` · dynamisch · ${c.scans} scans` : ''} · ${esc(QRTypes.summary(c))}</div></div>
    <span class="small muted">${esc(App.formatDate(c.updated_at))}</span></a>`;

  $('recent').innerHTML = codes.length
    ? codes.slice(0, 6).map(item).join('')
    : `<div class="empty"><h3>Nog geen codes</h3><p>Je opgeslagen QR-codes verschijnen hier.</p>
       <a class="btn primary" href="maken.php">${icon('plus')} Eerste code maken</a></div>`;

  const favs = codes.filter(c => c.favorite);
  $('favs').innerHTML = favs.length
    ? favs.slice(0, 6).map(item).join('')
    : `<p class="muted small" style="margin:0">Markeer codes met een ster in de bibliotheek om ze hier snel terug te vinden.</p>`;
})();
