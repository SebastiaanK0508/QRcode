/* Herbruikbare UI-onderdelen: typekeuze, invoerformulier en stijlinstellingen. */
const UI = (() => {
  const { esc, icon } = App;

  const PRESETS = [
    { name: 'Klassiek', s: { fg: '#000000', bg: '#ffffff', gradient: false, moduleShape: 'square', eyeShape: 'square', eyeColorOn: false } },
    { name: 'Modern', s: { fg: '#1f2937', bg: '#ffffff', gradient: false, moduleShape: 'rounded', eyeShape: 'rounded', eyeColorOn: false } },
    { name: 'Stippen', s: { fg: '#111827', bg: '#ffffff', gradient: false, moduleShape: 'dots', eyeShape: 'circle', eyeColorOn: false } },
    { name: 'Indigo', s: { fg: '#312e81', bg: '#ffffff', gradient: false, moduleShape: 'rounded', eyeShape: 'leaf', eyeColorOn: true, eyeColor: '#4f46e5' } },
    { name: 'Oceaan', s: { fg: '#0369a1', fg2: '#1e3a8a', bg: '#ffffff', gradient: true, gradientType: 'diagonal', moduleShape: 'rounded', eyeShape: 'rounded', eyeColorOn: false } },
    { name: 'Zonsondergang', s: { fg: '#ea580c', fg2: '#be185d', bg: '#ffffff', gradient: true, gradientType: 'diagonal', moduleShape: 'dots', eyeShape: 'circle', eyeColorOn: false } },
    { name: 'Bos', s: { fg: '#14532d', bg: '#f7fdf9', gradient: false, moduleShape: 'vertical', eyeShape: 'rounded', eyeColorOn: true, eyeColor: '#15803d' } },
    { name: 'Druif', s: { fg: '#6d28d9', fg2: '#0f172a', bg: '#ffffff', gradient: true, gradientType: 'radial', moduleShape: 'mini', eyeShape: 'square', eyeColorOn: false } },
  ];

  /** Knoppen om het soort code te kiezen. */
  function typePicker(container, active, onPick) {
    container.innerHTML = Object.entries(QRTypes.TYPES).map(([k, T]) =>
      `<button type="button" class="type-btn${k === active ? ' active' : ''}" data-type="${k}">${icon(T.icon)}<span>${esc(T.label)}</span></button>`
    ).join('');
    container.onclick = ev => {
      const b = ev.target.closest('[data-type]');
      if (!b) return;
      container.querySelectorAll('.type-btn').forEach(x => x.classList.toggle('active', x === b));
      onPick(b.dataset.type);
    };
  }

  /**
   * Invoervelden voor een type. data wordt direct bijgewerkt.
   * ctx.mode ('static' | 'dynamic') bepaalt welke velden zichtbaar zijn.
   */
  function typeForm(container, type, data, onChange, ctx = { mode: 'static' }) {
    const T = QRTypes.TYPES[type];
    Object.assign(data, { ...QRTypes.defaults(type), ...data });

    const linksHTML = () => {
      const links = data.links?.length ? data.links : (data.links = [{ label: '', url: '' }]);
      return `<div class="link-rows">${links.map((l, i) => `
        <div class="link-row" data-i="${i}">
          <input type="text" data-link="label" value="${esc(l.label || '')}" placeholder="Knoptekst, bijv. Bekijk het menu">
          <input type="url" data-link="url" value="${esc(l.url || '')}" placeholder="https://…">
          <button type="button" class="btn ghost icon-only" data-link-del title="Verwijderen">${icon('x')}</button>
        </div>`).join('')}</div>
        <button type="button" class="btn sm" data-link-add style="margin-top:8px">${icon('plus')} Link toevoegen</button>`;
    };
    const fileHTML = () => `
      <div class="file-box">
        <div class="file-info">${data.file
          ? `${icon('file')}<div><b>${esc(data.name || 'Bestand')}</b><div class="small muted">${esc(App.formatSize(data.size || 0))}</div></div>`
          : `<span class="muted small">Nog geen bestand gekozen (max. ${App.formatSize(App.uploadMax)}).</span>`}</div>
        <label class="btn sm">${icon('upload')} ${data.file ? 'Vervangen' : 'Bestand kiezen'}
          <input type="file" data-upload accept="application/pdf,image/png,image/jpeg,image/gif,image/webp" hidden></label>
      </div>
      <div class="small muted" data-upload-status></div>`;

    function render() {
      container.innerHTML = T.fields.map(f => {
        const id = 'f-' + f.k;
        const v = data[f.k] ?? '';
        const cls = 'field' + (f.full ? ' full' : '');
        const hint = f.hint ? `<span class="hint">${esc(f.hint)}</span>` : '';
        if (f.t === 'checkbox') {
          return `<div class="${cls}" data-field="${f.k}"><label class="check"><input type="checkbox" id="${id}" data-k="${f.k}"${v ? ' checked' : ''}> ${esc(f.label)}</label>${hint}</div>`;
        }
        let input;
        if (f.t === 'links') input = `<div data-links>${linksHTML()}</div>`;
        else if (f.t === 'file') input = `<div data-filebox>${fileHTML()}</div>`;
        else if (f.t === 'textarea') input = `<textarea id="${id}" data-k="${f.k}" placeholder="${esc(f.ph || '')}">${esc(v)}</textarea>`;
        else if (f.t === 'select') input = `<select id="${id}" data-k="${f.k}">${f.opts.map(([ov, ol]) => `<option value="${esc(ov)}"${ov === v ? ' selected' : ''}>${esc(ol)}</option>`).join('')}</select>`;
        else input = `<input type="${f.t}" id="${id}" data-k="${f.k}" value="${esc(v)}" placeholder="${esc(f.ph || '')}" autocomplete="off">`;
        return `<div class="${cls}" data-field="${f.k}"><label for="${id}">${esc(f.label)}</label>${input}${hint}</div>`;
      }).join('');
      applyVisibility();
    }

    const applyVisibility = () => {
      for (const f of T.fields) {
        if (!f.showIf) continue;
        const el = container.querySelector(`[data-field="${f.k}"]`);
        if (el) el.hidden = !f.showIf(data, ctx);
      }
    };

    container.oninput = container.onchange = ev => {
      const linkEl = ev.target.closest('[data-link]');
      if (linkEl) {
        const i = Number(linkEl.closest('.link-row').dataset.i);
        data.links[i][linkEl.dataset.link] = linkEl.value;
        onChange();
        return;
      }
      if (ev.target.matches('[data-upload]')) return;
      const el = ev.target.closest('[data-k]');
      if (!el) return;
      data[el.dataset.k] = el.type === 'checkbox' ? el.checked : el.value;
      applyVisibility();
      onChange();
    };
    container.onclick = ev => {
      if (ev.target.closest('[data-link-add]')) {
        data.links.push({ label: '', url: '' });
        container.querySelector('[data-links]').innerHTML = linksHTML();
        container.querySelector('.link-row:last-child input')?.focus();
      } else if (ev.target.closest('[data-link-del]')) {
        data.links.splice(Number(ev.target.closest('.link-row').dataset.i), 1);
        container.querySelector('[data-links]').innerHTML = linksHTML();
        onChange();
      }
    };
    container.addEventListener('change', async ev => {
      if (!ev.target.matches('[data-upload]')) return;
      const file = ev.target.files[0];
      if (!file) return;
      const status = container.querySelector('[data-upload-status]');
      status.textContent = `Bezig met uploaden van ${file.name}…`;
      try {
        Object.assign(data, await App.upload(file));
        container.querySelector('[data-filebox]').innerHTML = fileHTML();
        onChange();
      } catch (err) {
        status.textContent = '';
        App.toast(err.message, 'error');
      }
    });

    render();
    const first = container.querySelector('input:not([type=checkbox]):not([type=file]), textarea');
    return { focus: () => first?.focus(), refresh: applyVisibility };
  }

  /** Logo verkleinen naar max. 512 px en als PNG-data-URL teruggeven. */
  function readLogo(file) {
    return new Promise((resolve, reject) => {
      if (!/^image\//.test(file.type)) return reject(new Error('Kies een afbeelding (PNG, JPG, SVG of WebP).'));
      const reader = new FileReader();
      reader.onerror = () => reject(new Error('Bestand lezen mislukt.'));
      reader.onload = () => {
        const img = new Image();
        img.onerror = () => reject(new Error('Deze afbeelding kan niet worden gelezen.'));
        img.onload = () => {
          const max = 512;
          const w = img.naturalWidth || max, h = img.naturalHeight || max;
          const scale = Math.min(1, max / Math.max(w, h));
          const c = document.createElement('canvas');
          c.width = Math.max(1, Math.round(w * scale));
          c.height = Math.max(1, Math.round(h * scale));
          c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
          resolve(c.toDataURL('image/png'));
        };
        img.src = reader.result;
      };
      reader.readAsDataURL(file);
    });
  }

  /**
   * Stijlinstellingen. style wordt direct bijgewerkt; onChange() na elke wijziging.
   * Geeft { set(newStyle) } terug.
   */
  function styleControls(container, style, onChange, { compact = false } = {}) {
    const presetHTML = PRESETS.map((p, i) => {
      const { svg } = QRRender.render('QR', { ...QRRender.DEFAULT_STYLE, ...p.s, margin: 1, ecl: 'L' });
      return `<button type="button" class="preset" data-preset="${i}">${svg}<span>${esc(p.name)}</span></button>`;
    }).join('');

    container.innerHTML = `
      <div class="section-title">Snelle stijlen</div>
      <div class="preset-row">${presetHTML}</div>

      <div class="section-title">Kleuren</div>
      <div class="form-grid">
        <div class="field"><label>Voorgrond</label>
          <div class="color-field"><input type="color" data-k="fg"><input type="text" data-k="fg" data-hex maxlength="7"></div></div>
        <div class="field"><label>Achtergrond</label>
          <div class="color-field"><input type="color" data-k="bg"><input type="text" data-k="bg" data-hex maxlength="7"></div></div>
        <div class="field full"><div class="checks">
          <label class="check"><input type="checkbox" data-k="transparent"> Transparante achtergrond</label>
          <label class="check"><input type="checkbox" data-k="gradient"> Kleurverloop</label>
          <label class="check"><input type="checkbox" data-k="eyeColorOn"> Aparte kleur voor hoeken</label>
        </div></div>
        <div class="field" data-show="gradient"><label>Tweede kleur verloop</label>
          <div class="color-field"><input type="color" data-k="fg2"><input type="text" data-k="fg2" data-hex maxlength="7"></div></div>
        <div class="field" data-show="gradient"><label>Richting</label>
          <select data-k="gradientType">
            <option value="diagonal">Diagonaal</option><option value="horizontal">Horizontaal</option>
            <option value="vertical">Verticaal</option><option value="radial">Vanuit het midden</option>
          </select></div>
        <div class="field" data-show="eyeColorOn"><label>Kleur hoeken</label>
          <div class="color-field"><input type="color" data-k="eyeColor"><input type="text" data-k="eyeColor" data-hex maxlength="7"></div></div>
      </div>

      <div class="section-title">Vorm van de puntjes</div>
      <div class="shape-grid">${QRRender.MODULE_SHAPES.map(([v, l]) =>
        `<button type="button" class="shape-btn" data-k="moduleShape" data-v="${v}">${QRRender.sampleModules(v)}<span>${l}</span></button>`).join('')}</div>

      <div class="section-title">Vorm van de hoeken</div>
      <div class="shape-grid">${QRRender.EYE_SHAPES.map(([v, l]) =>
        `<button type="button" class="shape-btn" data-k="eyeShape" data-v="${v}">${QRRender.sampleEye(v)}<span>${l}</span></button>`).join('')}</div>

      ${compact ? '' : `
      <div class="section-title">Logo</div>
      <div class="logo-row">
        <div class="logo-thumb" id="logo-thumb"></div>
        <div class="btn-row" style="flex:1">
          <label class="btn sm">${icon('upload')} Logo kiezen<input type="file" accept="image/*" id="logo-file" hidden></label>
          <button type="button" class="btn sm danger" id="logo-remove">Verwijderen</button>
        </div>
      </div>
      <div class="form-grid" data-show="logo" style="margin-top:12px">
        <div class="field"><label>Logogrootte: <span id="logo-size-val"></span>%</label><input type="range" min="8" max="32" step="1" data-k="logoSize"></div>
        <div class="field" style="justify-content:flex-end"><label class="check"><input type="checkbox" data-k="logoBg"> Vlak achter logo</label></div>
      </div>`}

      <div class="section-title">Techniek</div>
      <div class="form-grid">
        <div class="field"><label>Foutcorrectie</label>
          <select data-k="ecl">
            <option value="L">L · 7% (meeste data)</option><option value="M">M · 15% (standaard)</option>
            <option value="Q">Q · 25%</option><option value="H">H · 30% (meest robuust)</option>
          </select></div>
        <div class="field"><label>Witrand (modules)</label><input type="number" min="0" max="20" data-k="margin"></div>
      </div>`;

    function sync() {
      container.querySelectorAll('[data-k]').forEach(el => {
        const k = el.dataset.k, v = style[k];
        if (el.classList.contains('shape-btn')) el.classList.toggle('active', el.dataset.v === v);
        else if (el.type === 'checkbox') el.checked = !!v;
        else if (document.activeElement !== el) el.value = v ?? '';
      });
      container.querySelectorAll('[data-show]').forEach(el => { el.hidden = !style[el.dataset.show]; });
      const thumb = container.querySelector('#logo-thumb');
      if (thumb) thumb.innerHTML = style.logo ? `<img src="${esc(style.logo)}" alt="">` : '<span class="small muted">geen</span>';
      const rm = container.querySelector('#logo-remove');
      if (rm) rm.disabled = !style.logo;
      const sv = container.querySelector('#logo-size-val');
      if (sv) sv.textContent = style.logoSize;
    }

    function set(key, value) {
      style[key] = value;
      sync();
      onChange(key);
    }

    container.addEventListener('input', ev => {
      const el = ev.target.closest('[data-k]');
      if (!el || el.classList.contains('shape-btn')) return;
      const k = el.dataset.k;
      let v = el.type === 'checkbox' ? el.checked : el.value;
      if (el.dataset.hex !== undefined) {
        if (!/^#?[0-9a-f]{6}$/i.test(v)) return;
        v = (v.startsWith('#') ? v : '#' + v).toLowerCase();
      }
      if (el.type === 'number' || el.type === 'range') v = Number(v);
      set(k, v);
    });
    container.addEventListener('click', ev => {
      const shape = ev.target.closest('.shape-btn');
      if (shape) return set(shape.dataset.k, shape.dataset.v);
      const preset = ev.target.closest('[data-preset]');
      if (preset) {
        Object.assign(style, PRESETS[preset.dataset.preset].s);
        sync();
        onChange('preset');
      }
      if (ev.target.closest('#logo-remove')) set('logo', '');
    });
    container.querySelector('#logo-file')?.addEventListener('change', async ev => {
      const file = ev.target.files[0];
      ev.target.value = '';
      if (!file) return;
      try {
        style.logo = await readLogo(file);
        if (style.ecl !== 'H') {
          style.ecl = 'H';
          App.toast('Foutcorrectie op H gezet zodat de code met logo leesbaar blijft');
        }
        sync();
        onChange('logo');
      } catch (err) {
        App.toast(err.message, 'error');
      }
    });

    sync();
    return {
      set(newStyle) { for (const k of Object.keys(style)) delete style[k]; Object.assign(style, newStyle); sync(); },
    };
  }

  /** Kleine QR-afbeelding (SVG-string) voor lijsten en kaarten. */
  function thumb(code, cls = '') {
    const { svg, error } = QRRender.render(code.payload, code.style);
    if (error) return `<div class="small muted">Fout</div>`;
    return cls ? svg.replace('<svg ', `<svg class="${cls}" `) : svg;
  }

  function typeLabel(type) {
    return QRTypes.TYPES[type]?.label || 'Tekst';
  }

  function typeIcon(type) {
    return icon(QRTypes.TYPES[type]?.icon || 'text');
  }

  return { PRESETS, typePicker, typeForm, styleControls, thumb, typeLabel, typeIcon, readLogo };
})();
