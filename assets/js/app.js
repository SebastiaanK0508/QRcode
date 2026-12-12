/* Gedeelde hulpfuncties voor alle pagina's. */
const App = (() => {
  const csrf = document.querySelector('meta[name=csrf]')?.content || '';
  const shortBase = document.querySelector('meta[name="short-base"]')?.content || '';
  const uploadMax = Number(document.querySelector('meta[name="upload-max"]')?.content) || 2 * 1024 * 1024;
  const isLocalBase = /^https?:\/\/(localhost|127\.|10\.|192\.168\.|\[::1\]|[^/]*\.local)/i.test(shortBase);

  const SLUG_CHARS = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  const randomSlug = () => Array.from(crypto.getRandomValues(new Uint32Array(6)), n => SLUG_CHARS[n % SLUG_CHARS.length]).join('');

  /** Bestand uploaden (voor dynamische bestand-codes). */
  async function upload(file) {
    if (file.size > uploadMax) throw new Error(`Het bestand is te groot (max. ${(uploadMax / 1048576).toFixed(1)} MB).`);
    const fd = new FormData();
    fd.append('file', file);
    let res;
    try {
      res = await fetch('api.php?action=upload', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf }, credentials: 'same-origin' });
    } catch {
      throw new Error('Geen verbinding met de server.');
    }
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(json.error || 'Uploaden mislukt.');
    return json;
  }

  const formatSize = b => (b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' kB');

  const ICONS = {
    link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    text: '<path d="M4 6h16M4 12h16M4 18h10"/>',
    wifi: '<path d="M2 8.5a15 15 0 0 1 20 0M5 12a10 10 0 0 1 14 0M8.5 15.5a5 5 0 0 1 7 0"/><path d="M12 19h.01"/>',
    mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
    phone: '<path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2"/>',
    sms: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    chat: '<path d="M3 21l1.7-4.6A9 9 0 1 1 8 19.6z"/><path d="M9 10.5c.5 1.8 2.2 3.5 4.5 4"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    pin: '<path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    star: '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3l-5.5 2.9 1-6.2L3 9.6l6.2-.9z"/>',
    edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
    trash: '<path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14"/>',
    download: '<path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>',
    upload: '<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>',
    copy: '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>',
    print: '<path d="M6 9V3h12v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v7H6z"/>',
    check: '<path d="m5 12 5 5 9-10"/>',
    x: '<path d="M6 6l12 12M18 6 6 18"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
    camera: '<path d="M3 8a2 2 0 0 1 2-2h2l2-2h6l2 2h2a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><circle cx="12" cy="13" r="4"/>',
    alert: '<path d="M12 3 2 21h20z"/><path d="M12 10v4M12 17.5h.01"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    external: '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    list: '<path d="M8 6h13M8 12h13M8 18h13M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>',
    file: '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/>',
    chart: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    pause: '<path d="M8 5v14M16 5v14"/>',
    play: '<path d="m7 4 13 8-13 8z"/>',
    save: '<path d="M5 3h11l4 4v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 1-2z"/><path d="M8 3v5h7M8 21v-7h8v7"/>',
  };
  const icon = (name, cls = 'icon') => `<svg class="${cls}" viewBox="0 0 24 24" aria-hidden="true">${ICONS[name] || ''}</svg>`;

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  async function api(action, { params = {}, body } = {}) {
    const qs = new URLSearchParams({ action, ...params }).toString();
    const opts = { headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (body !== undefined) {
      opts.method = 'POST';
      opts.headers['Content-Type'] = 'application/json';
      opts.headers['X-CSRF-Token'] = csrf;
      opts.body = JSON.stringify(body);
    }
    let res;
    try {
      res = await fetch('api.php?' + qs, opts);
    } catch {
      throw new Error('Geen verbinding met de server.');
    }
    if (res.status === 401) {
      location.href = 'login.php?next=' + encodeURIComponent(location.pathname + location.search);
      throw new Error('Niet ingelogd.');
    }
    let json;
    try { json = await res.json(); } catch { throw new Error('Onverwacht antwoord van de server.'); }
    if (!res.ok) throw new Error(json.error || 'Er ging iets mis.');
    return json;
  }

  let settingsCache;
  async function settings(fresh = false) {
    if (!settingsCache || fresh) settingsCache = await api('settings').catch(() => ({}));
    return settingsCache;
  }
  async function defaultStyle() {
    return QRRender.normalize((await settings()).default_style);
  }
  async function pngSize() {
    return Number((await settings()).png_size) || 1024;
  }

  function toast(msg, type = 'ok') {
    const box = document.getElementById('toasts');
    const el = document.createElement('div');
    el.className = 'toast' + (type === 'error' ? ' error' : '');
    el.innerHTML = icon(type === 'error' ? 'alert' : 'check') + `<span>${esc(msg)}</span>`;
    box.appendChild(el);
    setTimeout(() => { el.style.opacity = '0'; el.style.transition = 'opacity .3s'; }, 2600);
    setTimeout(() => el.remove(), 3000);
  }

  function download(blob, name) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 2000);
  }

  function fileName(name, ext) {
    const base = String(name || 'qrcode').normalize('NFKD').replace(/[̀-ͯ]/g, '')
      .replace(/[^\w\- ]+/g, '').trim().replace(/\s+/g, '-').slice(0, 60) || 'qrcode';
    return `${base}.${ext}`;
  }

  async function copyText(text) {
    await navigator.clipboard.writeText(text);
    toast('Gekopieerd naar klembord');
  }

  async function copyImage(blob) {
    if (!window.ClipboardItem) throw new Error('Kopiëren van afbeeldingen wordt niet ondersteund in deze browser.');
    await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
    toast('Afbeelding gekopieerd');
  }

  /** Download één code als PNG of SVG. */
  async function downloadCode(code, format, px) {
    const qr = QRRender.encode(code.payload, code.style);
    if (format === 'svg') {
      download(new Blob([QRRender.toSVGFile(qr, code.style)], { type: 'image/svg+xml' }), fileName(code.name, 'svg'));
    } else {
      const { blob } = await QRRender.toPNG(qr, code.style, px || await pngSize());
      download(blob, fileName(code.name, 'png'));
    }
  }

  // ---- Minimale ZIP-schrijver (zonder compressie) ----
  const CRC_TABLE = (() => {
    const t = new Uint32Array(256);
    for (let i = 0; i < 256; i++) {
      let c = i;
      for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1;
      t[i] = c >>> 0;
    }
    return t;
  })();
  function crc32(bytes) {
    let c = 0xFFFFFFFF;
    for (let i = 0; i < bytes.length; i++) c = CRC_TABLE[(c ^ bytes[i]) & 0xFF] ^ (c >>> 8);
    return (c ^ 0xFFFFFFFF) >>> 0;
  }
  /** files: [{ name, data: Uint8Array|string }] → Blob */
  function zip(files) {
    const enc = new TextEncoder();
    const now = new Date();
    const dosTime = (now.getHours() << 11) | (now.getMinutes() << 5) | (now.getSeconds() >> 1);
    const dosDate = ((now.getFullYear() - 1980) << 9) | ((now.getMonth() + 1) << 5) | now.getDate();
    const parts = [], central = [];
    let offset = 0;
    const used = new Set();
    for (const f of files) {
      let name = f.name, i = 2;
      while (used.has(name)) name = f.name.replace(/(\.\w+)$/, `-${i++}$1`);
      used.add(name);
      const nameBytes = enc.encode(name);
      const data = typeof f.data === 'string' ? enc.encode(f.data) : f.data;
      const crc = crc32(data);
      const local = new DataView(new ArrayBuffer(30));
      local.setUint32(0, 0x04034b50, true);
      local.setUint16(4, 20, true);
      local.setUint16(6, 0x0800, true); // UTF-8 bestandsnamen
      local.setUint16(8, 0, true);
      local.setUint16(10, dosTime, true);
      local.setUint16(12, dosDate, true);
      local.setUint32(14, crc, true);
      local.setUint32(18, data.length, true);
      local.setUint32(22, data.length, true);
      local.setUint16(26, nameBytes.length, true);
      local.setUint16(28, 0, true);
      parts.push(local, nameBytes, data);

      const cen = new DataView(new ArrayBuffer(46));
      cen.setUint32(0, 0x02014b50, true);
      cen.setUint16(4, 20, true);
      cen.setUint16(6, 20, true);
      cen.setUint16(8, 0x0800, true);
      cen.setUint16(10, 0, true);
      cen.setUint16(12, dosTime, true);
      cen.setUint16(14, dosDate, true);
      cen.setUint32(16, crc, true);
      cen.setUint32(20, data.length, true);
      cen.setUint32(24, data.length, true);
      cen.setUint16(28, nameBytes.length, true);
      cen.setUint32(42, offset, true);
      central.push(cen, nameBytes);
      offset += 30 + nameBytes.length + data.length;
    }
    const cenSize = central.reduce((s, p) => s + p.byteLength, 0);
    const end = new DataView(new ArrayBuffer(22));
    end.setUint32(0, 0x06054b50, true);
    end.setUint16(8, files.length, true);
    end.setUint16(10, files.length, true);
    end.setUint32(12, cenSize, true);
    end.setUint32(16, offset, true);
    return new Blob([...parts, ...central, end], { type: 'application/zip' });
  }

  /** Maakt een ZIP van meerdere codes (PNG of SVG). onProgress(done, total) */
  async function zipCodes(codes, format, px, onProgress) {
    const files = [];
    let done = 0;
    for (const c of codes) {
      const qr = QRRender.encode(c.payload, c.style);
      if (format === 'svg') {
        files.push({ name: fileName(c.name, 'svg'), data: QRRender.toSVGFile(qr, c.style) });
      } else {
        const { blob } = await QRRender.toPNG(qr, c.style, px);
        files.push({ name: fileName(c.name, 'png'), data: new Uint8Array(await blob.arrayBuffer()) });
      }
      onProgress?.(++done, codes.length);
    }
    return zip(files);
  }

  /** Datum tonen. Alle tijden uit de database zijn lokale tijd ('Y-m-d H:i:s'). */
  function formatDate(s, _local = true, withTime = false) {
    if (!s) return '';
    const d = new Date(s.replace(' ', 'T'));
    const opts = { day: 'numeric', month: 'short', year: 'numeric' };
    if (withTime) Object.assign(opts, { hour: '2-digit', minute: '2-digit' });
    return d.toLocaleString('nl-NL', opts);
  }

  const debounce = (fn, ms) => {
    let t;
    return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); };
  };

  /** Bewaar een of meer niet-opgeslagen codes om te printen, en ga naar de printpagina. */
  function printDraft(codes, template) {
    try {
      sessionStorage.setItem('qr-print-draft', JSON.stringify(codes));
    } catch {
      toast('Te veel gegevens om zo te printen. Sla de codes eerst op en print ze vanuit de bibliotheek.', 'error');
      return;
    }
    location.href = 'printen.php?draft=1' + (template ? '&tpl=' + template : '');
  }

  function confirmAction(msg) {
    return window.confirm(msg);
  }

  return {
    icon, esc, api, settings, shortBase, uploadMax, isLocalBase, randomSlug, upload, formatSize, defaultStyle, pngSize, toast, download, fileName, copyText, copyImage,
    downloadCode, zip, zipCodes, formatDate, debounce, printDraft, confirmAction,
  };
})();
