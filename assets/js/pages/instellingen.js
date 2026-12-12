(async () => {
  const $ = id => document.getElementById(id);
  const style = await App.defaultStyle();

  const preview = () => { $('preview').innerHTML = QRRender.render('https://voorbeeld.nl', style).svg; };
  const controls = UI.styleControls($('style-controls'), style, preview);
  $('png-size').value = String(await App.pngSize());
  if (!$('png-size').value) $('png-size').value = '1024';
  preview();

  $('save').onclick = async () => {
    try {
      await App.api('settings_save', { body: { key: 'default_style', value: style } });
      await App.api('settings_save', { body: { key: 'png_size', value: Number($('png-size').value) } });
      await App.settings(true);
      App.toast('Instellingen opgeslagen');
    } catch (err) {
      App.toast(err.message, 'error');
    }
  };

  $('reset').onclick = () => {
    controls.set({ ...QRRender.DEFAULT_STYLE });
    $('png-size').value = '1024';
    preview();
    App.toast('Fabrieksinstellingen geladen. Klik op opslaan om ze te bewaren.');
  };

  $('import').onchange = async ev => {
    const file = ev.target.files[0];
    ev.target.value = '';
    if (!file) return;
    try {
      const json = JSON.parse(await file.text());
      const n = Array.isArray(json.codes) ? json.codes.length : 0;
      if (!n) throw new Error('Dit bestand bevat geen QR-codes.');
      if (!App.confirmAction(`${n} QR-code${n === 1 ? '' : 's'} toevoegen aan je bibliotheek?`)) return;
      const res = await App.api('import', { body: { codes: json.codes } });
      App.toast(`${res.imported} codes teruggezet`);
    } catch (err) {
      App.toast(err instanceof SyntaxError ? 'Dit is geen geldig back-upbestand.' : err.message, 'error');
    }
  };
})();
