/*
 * QR-weergave: zet een gecodeerde QR (zie qr-encoder.js) om naar een gestileerde SVG,
 * en van daaruit naar PNG. Ondersteunt kleuren, kleurverloop, modulevormen,
 * hoekvormen (finder patterns) en een logo in het midden.
 */
const QRRender = (() => {
  const DEFAULT_STYLE = {
    ecl: 'M',
    margin: 4,
    fg: '#000000',
    bg: '#ffffff',
    transparent: false,
    gradient: false,
    fg2: '#4f46e5',
    gradientType: 'diagonal',   // diagonal | horizontal | vertical | radial
    moduleShape: 'square',      // square | rounded | dots | mini | vertical | horizontal
    eyeShape: 'square',         // square | rounded | circle | leaf
    eyeColorOn: false,
    eyeColor: '#4f46e5',
    logo: '',                   // data-URL
    logoSize: 22,               // % van de QR-breedte
    logoBg: true,
  };

  const MODULE_SHAPES = [
    ['square', 'Vierkant'], ['rounded', 'Afgerond'], ['dots', 'Stippen'],
    ['mini', 'Klein'], ['vertical', 'Verticaal'], ['horizontal', 'Horizontaal'],
  ];
  const EYE_SHAPES = [['square', 'Vierkant'], ['rounded', 'Afgerond'], ['circle', 'Rond'], ['leaf', 'Blad']];

  let uid = 0;
  const HEX = /^#[0-9a-f]{6}$/i;
  const n = v => Math.round(v * 1000) / 1000;

  function normalize(style) {
    const s = { ...DEFAULT_STYLE, ...(style || {}) };
    for (const k of ['fg', 'bg', 'fg2', 'eyeColor']) if (!HEX.test(s[k])) s[k] = DEFAULT_STYLE[k];
    if (!'LMQH'.includes(s.ecl) || s.ecl.length !== 1) s.ecl = 'M';
    s.margin = Math.max(0, Math.min(20, parseInt(s.margin, 10) || 0));
    s.logoSize = Math.max(8, Math.min(32, Number(s.logoSize) || 22));
    if (typeof s.logo !== 'string' || !s.logo.startsWith('data:image/')) s.logo = '';
    return s;
  }

  function encode(payload, style) {
    return QR.encodeText(payload, normalize(style).ecl);
  }

  // ---- Padbouwstenen ----
  function rect(x, y, w, h, r = 0) {
    r = Math.min(r, w / 2, h / 2);
    if (r <= 0) return `M${n(x)},${n(y)}h${n(w)}v${n(h)}h${n(-w)}z`;
    return `M${n(x + r)},${n(y)}h${n(w - 2 * r)}a${n(r)},${n(r)} 0 0 1 ${n(r)},${n(r)}v${n(h - 2 * r)}` +
      `a${n(r)},${n(r)} 0 0 1 ${n(-r)},${n(r)}h${n(-(w - 2 * r))}a${n(r)},${n(r)} 0 0 1 ${n(-r)},${n(-r)}` +
      `v${n(-(h - 2 * r))}a${n(r)},${n(r)} 0 0 1 ${n(r)},${n(-r)}z`;
  }
  function circle(cx, cy, r) {
    return `M${n(cx - r)},${n(cy)}a${n(r)},${n(r)} 0 1 0 ${n(2 * r)},0a${n(r)},${n(r)} 0 1 0 ${n(-2 * r)},0z`;
  }
  // Rechthoek met per hoek een eigen straal: [linksboven, rechtsboven, rechtsonder, linksonder]
  function rectCorners(x, y, w, h, [tl, tr, br, bl]) {
    let p = `M${n(x + tl)},${n(y)}H${n(x + w - tr)}`;
    if (tr) p += `A${n(tr)},${n(tr)} 0 0 1 ${n(x + w)},${n(y + tr)}`;
    p += `V${n(y + h - br)}`;
    if (br) p += `A${n(br)},${n(br)} 0 0 1 ${n(x + w - br)},${n(y + h)}`;
    p += `H${n(x + bl)}`;
    if (bl) p += `A${n(bl)},${n(bl)} 0 0 1 ${n(x)},${n(y + h - bl)}`;
    p += `V${n(y + tl)}`;
    if (tl) p += `A${n(tl)},${n(tl)} 0 0 1 ${n(x + tl)},${n(y)}`;
    return p + 'z';
  }

  // ---- Data-modules ----
  function modulePath(size, isDark, shape, m) {
    let d = '';
    if (shape === 'square' || shape === 'horizontal') {
      // Horizontale runs samenvoegen: kleinere SVG en geen naden
      const inset = shape === 'horizontal' ? 0.1 : 0;
      for (let y = 0; y < size; y++) {
        let x = 0;
        while (x < size) {
          if (!isDark(x, y)) { x++; continue; }
          const start = x;
          while (x < size && isDark(x, y)) x++;
          d += shape === 'square'
            ? `M${start + m},${y + m}h${x - start}v1h${start - x}z`
            : rect(start + m + inset, y + m + inset, x - start - 2 * inset, 1 - 2 * inset, 0.4);
        }
      }
      return d;
    }
    if (shape === 'vertical') {
      for (let x = 0; x < size; x++) {
        let y = 0;
        while (y < size) {
          if (!isDark(x, y)) { y++; continue; }
          const start = y;
          while (y < size && isDark(x, y)) y++;
          d += rect(x + m + 0.1, start + m + 0.1, 0.8, y - start - 0.2, 0.4);
        }
      }
      return d;
    }
    for (let y = 0; y < size; y++) {
      for (let x = 0; x < size; x++) {
        if (!isDark(x, y)) continue;
        const X = x + m, Y = y + m;
        if (shape === 'dots') d += circle(X + 0.5, Y + 0.5, 0.45);
        else if (shape === 'mini') d += `M${n(X + 0.14)},${n(Y + 0.14)}h.72v.72h-.72z`;
        else { // rounded: alleen buitenhoeken zonder buren afronden
          const up = isDark(x, y - 1), down = isDark(x, y + 1), left = isDark(x - 1, y), right = isDark(x + 1, y);
          const r = 0.5;
          d += rectCorners(X, Y, 1, 1, [
            !up && !left ? r : 0, !up && !right ? r : 0, !down && !right ? r : 0, !down && !left ? r : 0,
          ]);
        }
      }
    }
    return d;
  }

  // ---- Hoeken (finder patterns) ----
  function eyePaths(positions, shape) {
    let ring = '', center = '';
    for (const [x, y, corner] of positions) {
      const cx = x + 3.5, cy = y + 3.5;
      if (shape === 'circle') {
        ring += circle(cx, cy, 3.5) + circle(cx, cy, 2.5);
        center += circle(cx, cy, 1.5);
      } else if (shape === 'rounded') {
        ring += rect(x, y, 7, 7, 2.2) + rect(x + 1, y + 1, 5, 5, 1.4);
        center += rect(x + 2, y + 2, 3, 3, 0.9);
      } else if (shape === 'leaf') {
        // Afgeronde hoeken, behalve de hoek die naar het midden van de code wijst
        const R = [3, 3, 3, 3], r1 = [2, 2, 2, 2], r2 = [1.3, 1.3, 1.3, 1.3];
        const sharp = { tl: 2, tr: 3, bl: 1 }[corner]; // index van de hoek richting het midden
        R[sharp] = 0; r1[sharp] = 0; r2[sharp] = 0;
        ring += rectCorners(x, y, 7, 7, R) + rectCorners(x + 1, y + 1, 5, 5, r1);
        center += rectCorners(x + 2, y + 2, 3, 3, r2);
      } else {
        ring += rect(x, y, 7, 7) + rect(x + 1, y + 1, 5, 5);
        center += rect(x + 2, y + 2, 3, 3);
      }
    }
    return { ring, center };
  }

  const escAttr = s => String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');

  /**
   * Maakt een SVG-string.
   * opts.px: vaste breedte/hoogte in pixels (nodig voor PNG-export)
   */
  function svg(qr, style, opts = {}) {
    const s = normalize(style);
    const N = qr.size, m = s.margin, T = N + 2 * m;
    const id = 'q' + (++uid).toString(36) + Math.random().toString(36).slice(2, 6);

    let logo = null;
    if (s.logo) {
      const ls = N * s.logoSize / 100;
      logo = { x: (N - ls) / 2, y: (N - ls) / 2, s: ls, pad: s.logoBg ? 0.6 : 0.2 };
    }
    const inFinder = (x, y) => (x < 7 && y < 7) || (x >= N - 7 && y < 7) || (x < 7 && y >= N - 7);
    const underLogo = (x, y) => logo &&
      x + 1 > logo.x - logo.pad && x < logo.x + logo.s + logo.pad &&
      y + 1 > logo.y - logo.pad && y < logo.y + logo.s + logo.pad;
    const isDark = (x, y) => x >= 0 && y >= 0 && x < N && y < N && qr.modules[y][x] && !inFinder(x, y) && !underLogo(x, y);

    let defs = '', fill = s.fg;
    if (s.gradient) {
      fill = `url(#${id}g)`;
      const stops = `<stop offset="0" stop-color="${s.fg}"/><stop offset="1" stop-color="${s.fg2}"/>`;
      if (s.gradientType === 'radial') {
        defs = `<radialGradient id="${id}g" gradientUnits="userSpaceOnUse" cx="${T / 2}" cy="${T / 2}" r="${n(N * 0.72)}">${stops}</radialGradient>`;
      } else {
        const [x1, y1, x2, y2] = s.gradientType === 'horizontal' ? [m, 0, m + N, 0]
          : s.gradientType === 'vertical' ? [0, m, 0, m + N] : [m, m, m + N, m + N];
        defs = `<linearGradient id="${id}g" gradientUnits="userSpaceOnUse" x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}">${stops}</linearGradient>`;
      }
    }
    const eyeFill = s.eyeColorOn ? s.eyeColor : fill;
    const crisp = s.moduleShape === 'square' ? ' shape-rendering="crispEdges"' : '';
    const eyeCrisp = s.eyeShape === 'square' ? ' shape-rendering="crispEdges"' : '';

    const body = modulePath(N, isDark, s.moduleShape, m);
    const eyes = eyePaths([[m, m, 'tl'], [m + N - 7, m, 'tr'], [m, m + N - 7, 'bl']], s.eyeShape);

    const size = opts.px ? ` width="${opts.px}" height="${opts.px}"` : '';
    let out = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${T} ${T}"${size}>`;
    if (defs) out += `<defs>${defs}</defs>`;
    if (!s.transparent) out += `<rect width="${T}" height="${T}" fill="${s.bg}"/>`;
    if (body) out += `<path d="${body}" fill="${fill}"${crisp}/>`;
    out += `<path d="${eyes.ring}" fill="${eyeFill}" fill-rule="evenodd"${eyeCrisp}/>`;
    out += `<path d="${eyes.center}" fill="${eyeFill}"${eyeCrisp}/>`;
    if (logo) {
      const lx = logo.x + m, ly = logo.y + m;
      if (s.logoBg) {
        out += `<path d="${rect(lx - logo.pad, ly - logo.pad, logo.s + 2 * logo.pad, logo.s + 2 * logo.pad, 1)}" fill="${s.transparent ? '#ffffff' : s.bg}"/>`;
      }
      out += `<image href="${escAttr(s.logo)}" x="${n(lx)}" y="${n(ly)}" width="${n(logo.s)}" height="${n(logo.s)}" preserveAspectRatio="xMidYMid meet"/>`;
    }
    return out + '</svg>';
  }

  /** Veilige variant: geeft { svg, qr, error } terug in plaats van te gooien. */
  function render(payload, style, opts) {
    try {
      const qr = encode(payload, style);
      return { qr, svg: svg(qr, style, opts), error: null };
    } catch (err) {
      return { qr: null, svg: '', error: err.message };
    }
  }

  /** Pixelgrootte afronden op een veelvoud van het aantal modules (scherpe randen). */
  function pixelSize(qr, style, px) {
    const T = qr.size + 2 * normalize(style).margin;
    return Math.max(1, Math.round(px / T)) * T;
  }

  function svgToCanvas(svgString, px, whiteBg = false) {
    return new Promise((resolve, reject) => {
      const img = new Image();
      img.onload = () => {
        const c = document.createElement('canvas');
        c.width = c.height = px;
        const ctx = c.getContext('2d');
        if (whiteBg) { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, px, px); }
        ctx.drawImage(img, 0, 0, px, px);
        resolve(c);
      };
      img.onerror = () => reject(new Error('Afbeelding renderen mislukt.'));
      img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svgString);
    });
  }

  async function toPNG(qr, style, px) {
    const real = pixelSize(qr, style, px);
    const canvas = await svgToCanvas(svg(qr, style, { px: real }), real);
    const blob = await new Promise(r => canvas.toBlob(r, 'image/png'));
    return { blob, px: real };
  }

  function toSVGFile(qr, style) {
    return '<?xml version="1.0" encoding="UTF-8"?>\n' + svg(qr, style) + '\n';
  }

  /**
   * Controleert of de code leesbaar is met de ingebouwde scanner van de browser.
   * Geeft true/false terug, of null als de browser dit niet ondersteunt.
   */
  let detector;
  async function scanCheck(qr, style, payload) {
    if (!('BarcodeDetector' in window)) return null;
    try {
      detector ||= new BarcodeDetector({ formats: ['qr_code'] });
      const canvas = await svgToCanvas(svg(qr, style, { px: 640 }), 640, true);
      const res = await detector.detect(canvas);
      return res.some(r => r.rawValue === payload);
    } catch {
      return null;
    }
  }

  // ---- Kleine voorbeeldjes voor de vormkeuze ----
  const SAMPLE = [
    [1, 1, 0, 1, 1],
    [1, 0, 0, 1, 0],
    [0, 1, 1, 1, 0],
    [1, 1, 0, 0, 1],
    [0, 1, 1, 0, 1],
  ];
  function sampleModules(shape, color = 'currentColor') {
    const d = modulePath(5, (x, y) => x >= 0 && y >= 0 && x < 5 && y < 5 && SAMPLE[y][x] === 1, shape, 0.5);
    return `<svg viewBox="0 0 6 6"><path d="${d}" fill="${color}"/></svg>`;
  }
  function sampleEye(shape, color = 'currentColor') {
    const e = eyePaths([[0.5, 0.5, 'tl']], shape);
    return `<svg viewBox="0 0 8 8"><path d="${e.ring}" fill="${color}" fill-rule="evenodd"/><path d="${e.center}" fill="${color}"/></svg>`;
  }

  // Contrast (WCAG) tussen twee hex-kleuren
  function luminance(hex) {
    const c = [1, 3, 5].map(i => parseInt(hex.substr(i, 2), 16) / 255)
      .map(v => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  function contrast(a, b) {
    const [l1, l2] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (l1 + 0.05) / (l2 + 0.05);
  }

  /** Waarschuwingen over de leesbaarheid van een stijl. */
  function warnings(style) {
    const s = normalize(style);
    const out = [];
    const bg = s.transparent ? '#ffffff' : s.bg;
    const fgs = [s.fg].concat(s.gradient ? [s.fg2] : [], s.eyeColorOn ? [s.eyeColor] : []);
    if (fgs.some(c => luminance(c) > luminance(bg))) {
      out.push('De voorgrond is lichter dan de achtergrond. Veel scanners lezen omgekeerde codes niet.');
    } else if (fgs.some(c => contrast(c, bg) < 3)) {
      out.push('Weinig contrast tussen voorgrond en achtergrond. Kies een donkerdere voorgrondkleur.');
    }
    if (s.logo && s.ecl !== 'H' && s.logoSize > 14) out.push('Gebruik foutcorrectie H als je een logo toevoegt.');
    if (s.logo && s.logoSize > 26) out.push('Groot logo: test of de code nog goed scant.');
    if (s.margin < 2) out.push('Een witrand van minder dan 2 modules kan het scannen bemoeilijken.');
    return out;
  }

  return {
    DEFAULT_STYLE, MODULE_SHAPES, EYE_SHAPES,
    normalize, encode, svg, render, pixelSize, svgToCanvas, toPNG, toSVGFile, scanCheck,
    sampleModules, sampleEye, warnings,
  };
})();
