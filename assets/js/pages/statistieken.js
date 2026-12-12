(async () => {
  const $ = id => document.getElementById(id);
  const { esc, icon } = App;
  const params = new URLSearchParams(location.search);
  const nf = new Intl.NumberFormat('nl-NL');
  const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

  let codes = [];
  try { codes = (await App.api('list')).filter(c => c.mode === 'dynamic'); } catch (err) { App.toast(err.message, 'error'); }

  if (!codes.length) {
    document.querySelector('.filters').hidden = true;
    $('content').innerHTML = `<div class="empty"><h3>Nog geen dynamische QR-codes</h3>
      <p>Statistieken zijn er voor dynamische codes: die verwijzen via je eigen server, zodat elke scan geteld wordt
      en je de bestemming later nog kunt wijzigen.</p>
      <a class="btn primary" href="maken.php?mode=dynamic">${icon('plus')} Dynamische code maken</a></div>`;
    return;
  }

  $('code').innerHTML += codes.map(c => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
  if (params.get('id') && codes.some(c => String(c.id) === params.get('id'))) $('code').value = params.get('id');
  if (params.get('days')) $('days').value = params.get('days');

  // ---- Grafieken ----
  function niceStep(max) {
    if (max <= 4) return 1;
    const raw = max / 4;
    const pow = 10 ** Math.floor(Math.log10(raw));
    return [1, 2, 5, 10].map(m => m * pow).find(s => s >= raw);
  }

  /** Kolomgrafiek met één reeks: [{ label, tip, n }] */
  function columnChart(el, rows, { height = 220, xLabelEvery } = {}) {
    const W = Math.max(280, el.clientWidth || 600);
    const m = { top: 12, right: 8, bottom: 24, left: 34 };
    const pw = W - m.left - m.right, ph = height - m.top - m.bottom;
    const max = Math.max(1, ...rows.map(r => r.n));
    const step = niceStep(max);
    const top = Math.ceil(max / step) * step;
    const y = v => m.top + ph - (v / top) * ph;
    const band = pw / rows.length;
    const bw = Math.max(1, Math.min(24, band - 2)); // max. 24px, 2px lucht ertussen
    const every = xLabelEvery || Math.ceil(rows.length / Math.max(2, Math.floor(pw / 64)));

    let svg = `<svg viewBox="0 0 ${W} ${height}" height="${height}" role="img" aria-label="Kolomgrafiek">`;
    for (let v = 0; v <= top; v += step) {
      svg += `<line class="grid-line" x1="${m.left}" x2="${W - m.right}" y1="${y(v)}" y2="${y(v)}"/>`;
      svg += `<text class="axis-text" x="${m.left - 8}" y="${y(v) + 4}" text-anchor="end">${nf.format(v)}</text>`;
    }
    rows.forEach((r, i) => {
      const cx = m.left + band * i + band / 2;
      const x = cx - bw / 2;
      if (r.n > 0) {
        const h = Math.max(2, (r.n / top) * ph), yy = m.top + ph - h, rad = Math.min(4, bw / 2, h);
        // Afgeronde bovenkant, rechte onderkant op de basislijn
        svg += `<path class="bar" data-i="${i}" d="M${x},${m.top + ph}V${yy + rad}Q${x},${yy} ${x + rad},${yy}H${x + bw - rad}Q${x + bw},${yy} ${x + bw},${yy + rad}V${m.top + ph}Z"/>`;
      }
      if (i % every === 0) svg += `<text class="axis-text" x="${cx}" y="${height - 6}" text-anchor="middle">${esc(r.label)}</text>`;
    });
    // Onzichtbare, brede vlakken voor de tooltip
    rows.forEach((r, i) => {
      svg += `<rect class="hit" data-i="${i}" x="${m.left + band * i}" y="${m.top}" width="${band}" height="${ph}"/>`;
    });
    svg += '</svg>';
    el.innerHTML = `<div class="chart-wrap">${svg}<div class="chart-tip" hidden></div></div>`;

    const wrap = el.firstElementChild, tip = wrap.querySelector('.chart-tip');
    wrap.addEventListener('mousemove', ev => {
      const hit = ev.target.closest('.hit');
      wrap.querySelectorAll('.bar.hover').forEach(b => b.classList.remove('hover'));
      if (!hit) { tip.hidden = true; return; }
      const i = Number(hit.dataset.i), r = rows[i];
      wrap.querySelector(`.bar[data-i="${i}"]`)?.classList.add('hover');
      tip.innerHTML = `${esc(r.tip)}<br><b>${nf.format(r.n)}</b> scan${r.n === 1 ? '' : 's'}`;
      const box = wrap.getBoundingClientRect(), scale = box.width / W;
      tip.style.left = (m.left + band * i + band / 2) * scale + 'px';
      tip.style.top = Math.max(0, y(r.n)) * scale + 'px';
      tip.hidden = false;
    });
    wrap.addEventListener('mouseleave', () => { tip.hidden = true; wrap.querySelectorAll('.bar.hover').forEach(b => b.classList.remove('hover')); });
  }

  function hbars(list) {
    if (!list.length) return '<p class="muted small" style="margin:0">Nog geen scans in deze periode.</p>';
    const max = Math.max(...list.map(r => r.n));
    const total = list.reduce((s, r) => s + r.n, 0);
    return `<div class="hbars">${list.map(r => `
      <div class="hbar" title="${esc(r.k || 'Onbekend')}: ${Math.round(r.n / total * 100)}%">
        <span class="k">${esc(r.k || 'Onbekend')}</span>
        <span class="track"><span class="fill" style="width:${(r.n / max) * 85}%"></span><span class="n">${nf.format(r.n)}</span></span>
      </div>`).join('')}</div>`;
  }

  const MONTHS = ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'];
  const dayLabel = d => `${Number(d.slice(8, 10))} ${MONTHS[Number(d.slice(5, 7)) - 1]}`;

  /** Dagreeks; bij lange periodes per week samenvoegen. */
  function seriesRows(series) {
    if (series.length <= 92) return series.map(s => ({ label: dayLabel(s.date), tip: dayLabel(s.date) + ' ' + s.date.slice(0, 4), n: s.n }));
    const weeks = [];
    for (let i = 0; i < series.length; i += 7) {
      const chunk = series.slice(i, i + 7);
      weeks.push({ label: dayLabel(chunk[0].date), tip: `Week van ${dayLabel(chunk[0].date)}`, n: chunk.reduce((s, c) => s + c.n, 0) });
    }
    return weeks;
  }

  // ---- Laden en tonen ----
  async function load() {
    const id = $('code').value, days = $('days').value;
    history.replaceState(null, '', 'statistieken.php?' + new URLSearchParams({ ...(id ? { id } : {}), days }));
    $('csv').href = 'api.php?action=scans_csv' + (id ? '&id=' + id : '');
    let st;
    try {
      st = await App.api('stats', { params: { ...(id ? { id } : {}), days } });
    } catch (err) {
      App.toast(err.message, 'error');
      return;
    }
    const code = codes.find(c => String(c.id) === id);
    const T = st.totals;
    const long = st.series.length > 92;

    $('content').innerHTML = `
      ${code ? `<section class="card" style="margin-bottom:16px">
        <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
          <div style="width:72px;flex:none">${UI.thumb(code)}</div>
          <div style="flex:1;min-width:200px">
            <h2>${esc(code.name)} ${code.active ? '' : '<span class="badge off">Gepauzeerd</span>'}</h2>
            <div class="small muted" style="word-break:break-all">${esc(code.short_url)} → ${esc(QRTypes.summary(code) || code.target)}</div>
          </div>
          <a class="btn" href="maken.php?id=${code.id}">${icon('edit')} Bewerken</a>
        </div></section>` : ''}
      <div class="stats">
        <div class="card stat"><div class="value">${nf.format(T.period || 0)}</div><div class="label">Scans in deze periode</div></div>
        <div class="card stat"><div class="value">${nf.format(T.uniq || 0)}</div><div class="label">Unieke bezoekers</div></div>
        <div class="card stat"><div class="value">${nf.format(T.today || 0)}</div><div class="label">Vandaag</div></div>
        <div class="card stat"><div class="value">${nf.format(T.total || 0)}</div><div class="label">Totaal sinds begin</div></div>
      </div>
      <section class="card" style="margin-bottom:16px">
        <div class="card-head"><div><h2>Scans per ${long ? 'week' : 'dag'}</h2>
          <p>${T.last ? 'Laatste scan: ' + esc(App.formatDate(T.last, true, true)) : 'Nog geen scans.'}</p></div></div>
        <div id="chart-days"></div>
        <details class="payload-box"><summary>Als tabel tonen</summary>
          <div class="table-scroll" style="max-height:260px;margin-top:8px"><table class="table">
            <thead><tr><th>${long ? 'Week' : 'Datum'}</th><th class="num">Scans</th></tr></thead>
            <tbody>${seriesRows(st.series).slice().reverse().map(r => `<tr><td>${esc(r.tip)}</td><td class="num">${nf.format(r.n)}</td></tr>`).join('')}</tbody>
          </table></div></details>
      </section>
      <div class="stats-grid" style="margin-bottom:16px">
        <section class="card"><h2 style="margin-bottom:14px">Apparaat</h2>${hbars(st.breakdown.device)}</section>
        <section class="card"><h2 style="margin-bottom:14px">Besturingssysteem</h2>${hbars(st.breakdown.os)}</section>
        <section class="card"><h2 style="margin-bottom:14px">Browser</h2>${hbars(st.breakdown.browser)}</section>
      </div>
      <section class="card" style="margin-bottom:16px">
        <div class="card-head"><div><h2>Tijdstip van de dag</h2><p>Alle scans in deze periode, per uur.</p></div></div>
        <div id="chart-hours"></div>
      </section>
      ${!code ? `<section class="card" style="margin-bottom:16px">
        <h2 style="margin-bottom:10px">Per code</h2>
        <div class="table-scroll"><table class="table">
          <thead><tr><th>Code</th><th>Status</th><th class="num">Deze periode</th><th class="num">Totaal</th><th>Laatste scan</th></tr></thead>
          <tbody>${st.top.map(c => `<tr>
            <td><a href="statistieken.php?id=${c.id}&days=${st.days}">${esc(c.name)}</a></td>
            <td>${!Number(c.active) ? '<span class="badge off">Gepauzeerd</span>'
              : c.expires_at && c.expires_at < today ? '<span class="badge off">Verlopen</span>' : '<span class="badge dyn">Actief</span>'}</td>
            <td class="num">${nf.format(c.period)}</td><td class="num">${nf.format(c.total)}</td>
            <td class="muted">${c.last ? esc(App.formatDate(c.last, true, true)) : '–'}</td></tr>`).join('')}</tbody>
        </table></div></section>` : ''}
      <section class="card">
        <h2 style="margin-bottom:10px">Laatste scans</h2>
        ${st.recent.length ? `<div class="table-scroll"><table class="table">
          <thead><tr><th>Tijdstip</th>${code ? '' : '<th>Code</th>'}<th>Apparaat</th><th>Systeem</th><th>Browser</th><th>Taal</th></tr></thead>
          <tbody>${st.recent.map(r => `<tr><td>${esc(App.formatDate(r.scanned_at, true, true))}</td>
            ${code ? '' : `<td>${esc(r.name)}</td>`}<td>${esc(r.device)}</td><td>${esc(r.os)}</td><td>${esc(r.browser)}</td><td>${esc(r.lang || '–')}</td></tr>`).join('')}</tbody>
        </table></div>` : '<p class="muted small" style="margin:0">Nog geen scans. Scan de code met je telefoon om het te testen.</p>'}
      </section>`;

    last = st;
    drawCharts();
  }

  let last = null;
  function drawCharts() {
    if (!last) return;
    columnChart($('chart-days'), seriesRows(last.series));
    columnChart($('chart-hours'), last.hours.map((n, h) => ({ label: String(h).padStart(2, '0'), tip: `${String(h).padStart(2, '0')}:00–${String(h).padStart(2, '0')}:59`, n })), { height: 180, xLabelEvery: 3 });
  }

  $('code').onchange = load;
  $('days').onchange = load;
  window.addEventListener('resize', App.debounce(drawCharts, 200));
  load();
})();
