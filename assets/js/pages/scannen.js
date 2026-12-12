(() => {
  const $ = id => document.getElementById(id);
  const { esc, icon } = App;
  const supported = 'BarcodeDetector' in window;
  let detector = null;
  let stream = null, scanning = false;
  const results = [];
  let ownCodes = null; // eigen dynamische codes, om gescande korte links te herkennen
  App.api('list').then(list => { ownCodes = list.filter(c => c.mode === 'dynamic'); render(); }).catch(() => {});

  if (!supported) {
    $('unsupported').hidden = false;
    $('cam-toggle').disabled = true;
    $('drop').style.opacity = .5;
    $('drop').style.pointerEvents = 'none';
    return;
  }
  detector = new BarcodeDetector({ formats: ['qr_code'] });

  function addResult(value, source) {
    const last = results[0];
    if (last && last.value === value && Date.now() - last.time < 4000) return;
    results.unshift({ value, source, time: Date.now() });
    if (navigator.vibrate) navigator.vibrate(60);
    render();
  }

  function render() {
    $('clear').hidden = !results.length;
    $('res-hint').textContent = results.length ? `${results.length} gescand` : 'Nog niets gescand.';
    $('results').innerHTML = results.map((r, i) => {
      const { type, data } = QRTypes.detect(r.value);
      const isWeb = /^https?:\/\//i.test(r.value);
      const own = ownCodes && r.value.startsWith(App.shortBase)
        ? ownCodes.find(c => c.slug === r.value.slice(App.shortBase.length)) : null;
      const qs = new URLSearchParams({ type, ...Object.fromEntries(Object.entries(data).map(([k, v]) => [k, typeof v === 'boolean' ? (v ? '1' : '0') : v])) });
      return `<div class="result-item">
        <div style="display:flex;gap:8px;align-items:center"><span class="badge accent">${esc(QRTypes.TYPES[type].label)}</span>
          <span class="small muted">${esc(r.source)} · ${new Date(r.time).toLocaleTimeString('nl-NL')}</span></div>
        <pre>${esc(r.value)}</pre>
        ${own ? `<div class="status ok" style="margin:0 0 8px">${icon('check')}<span>Dit is jouw dynamische code <b>${esc(own.name)}</b> (${own.scans} scans).
          <a href="statistieken.php?id=${own.id}">Statistieken</a> · <a href="maken.php?id=${own.id}">Bewerken</a></span></div>` : ''}
        <div class="btn-row" style="justify-content:flex-start">
          <button class="btn sm" data-copy="${i}" style="flex:none">${icon('copy')} Kopiëren</button>
          ${isWeb ? `<a class="btn sm" style="flex:none" href="${esc(r.value)}" target="_blank" rel="noopener noreferrer">${icon('external')} Openen</a>` : ''}
          <a class="btn sm" style="flex:none" href="maken.php?${esc(qs.toString())}">${icon('plus')} Als nieuwe code maken</a>
        </div></div>`;
    }).join('');
  }

  $('results').addEventListener('click', ev => {
    const b = ev.target.closest('[data-copy]');
    if (b) App.copyText(results[b.dataset.copy].value).catch(err => App.toast(err.message, 'error'));
  });
  $('clear').onclick = () => { results.length = 0; render(); };

  // ---- Camera ----
  async function listCameras() {
    const devices = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'videoinput');
    const sel = $('camera');
    if (devices.length > 1) {
      const cur = sel.value;
      sel.innerHTML = devices.map((d, i) => `<option value="${esc(d.deviceId)}">${esc(d.label || 'Camera ' + (i + 1))}</option>`).join('');
      if (cur) sel.value = cur;
      sel.hidden = false;
    }
  }

  async function startCamera() {
    try {
      const deviceId = $('camera').value;
      stream = await navigator.mediaDevices.getUserMedia({
        video: deviceId ? { deviceId: { exact: deviceId } } : { facingMode: 'environment' }, audio: false,
      });
    } catch (err) {
      App.toast(err.name === 'NotAllowedError' ? 'Geen toegang tot de camera. Sta dit toe in je browser.' : 'Camera starten mislukt.', 'error');
      return;
    }
    const video = $('video');
    video.srcObject = stream;
    await video.play();
    $('placeholder').hidden = true;
    $('frame').hidden = false;
    $('cam-toggle').textContent = 'Camera stoppen';
    scanning = true;
    listCameras();
    loop();
  }

  function stopCamera() {
    scanning = false;
    stream?.getTracks().forEach(t => t.stop());
    stream = null;
    $('video').srcObject = null;
    $('placeholder').hidden = false;
    $('frame').hidden = true;
    $('cam-toggle').textContent = 'Camera starten';
  }

  async function loop() {
    if (!scanning) return;
    try {
      const found = await detector.detect($('video'));
      found.forEach(f => addResult(f.rawValue, 'Camera'));
    } catch { /* frame nog niet klaar */ }
    setTimeout(loop, 250);
  }

  $('cam-toggle').onclick = () => (stream ? stopCamera() : startCamera());
  $('camera').onchange = () => { if (stream) { stopCamera(); startCamera(); } };
  document.addEventListener('visibilitychange', () => { if (document.hidden && stream) stopCamera(); });

  // ---- Afbeeldingen ----
  async function scanFile(file) {
    if (!file || !/^image\//.test(file.type)) return;
    try {
      const bitmap = await createImageBitmap(file);
      const found = await detector.detect(bitmap);
      if (!found.length) App.toast(`Geen QR-code gevonden in ${file.name || 'de afbeelding'}`, 'error');
      found.forEach(f => addResult(f.rawValue, file.name || 'Afbeelding'));
    } catch {
      App.toast('Deze afbeelding kon niet worden gelezen.', 'error');
    }
  }
  $('file').onchange = ev => { [...ev.target.files].forEach(scanFile); ev.target.value = ''; };
  const drop = $('drop');
  drop.addEventListener('dragover', ev => { ev.preventDefault(); drop.classList.add('over'); });
  drop.addEventListener('dragleave', () => drop.classList.remove('over'));
  drop.addEventListener('drop', ev => {
    ev.preventDefault();
    drop.classList.remove('over');
    [...ev.dataTransfer.files].forEach(scanFile);
  });
  document.addEventListener('paste', ev => {
    [...(ev.clipboardData?.files || [])].forEach(scanFile);
  });
})();
