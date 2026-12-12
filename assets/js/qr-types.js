/*
 * Soorten QR-codes: velden, opbouw van de inhoud (payload) en herkenning van bestaande inhoud.
 */
const QRTypes = (() => {
  const escWifi = s => String(s).replace(/([\\;,:"])/g, '\\$1');
  const escV = s => String(s).replace(/\\/g, '\\\\').replace(/\r?\n/g, '\\n').replace(/([,;])/g, '\\$1');
  const t = v => (v == null ? '' : String(v).trim());
  const digits = v => t(v).replace(/[^\d+]/g, '');

  // Nederlands 06-nummer → internationaal (voor WhatsApp)
  function intlNumber(v) {
    let d = digits(v).replace(/^\+/, '');
    if (d.startsWith('00')) d = d.slice(2);
    else if (d.startsWith('0')) d = '31' + d.slice(1);
    return d;
  }

  function icalDate(v, allDay) {
    if (!v) return '';
    if (allDay) return v.slice(0, 10).replace(/-/g, '');
    return v.replace(/[-:]/g, '').slice(0, 13) + '00';
  }
  function nextDay(dateStr) {
    const d = new Date(dateStr.slice(0, 10) + 'T12:00:00Z');
    d.setUTCDate(d.getUTCDate() + 1);
    return d.toISOString().slice(0, 10);
  }

  const TYPES = {
    url: {
      label: 'Website', icon: 'link', dyn: 'redirect',
      dynHint: 'Scannen opent direct de website. Je kunt het adres later wijzigen.',
      fields: [
        { k: 'url', label: 'Webadres (URL)', t: 'url', ph: 'https://voorbeeld.nl', full: true },
        { k: 'utm', label: 'Campagne-tracking toevoegen (UTM)', t: 'checkbox', full: true },
        { k: 'utm_source', label: 'Bron (utm_source)', t: 'text', ph: 'qr', showIf: d => !!d.utm },
        { k: 'utm_medium', label: 'Medium (utm_medium)', t: 'text', ph: 'poster', showIf: d => !!d.utm },
        { k: 'utm_campaign', label: 'Campagne (utm_campaign)', t: 'text', ph: 'voorjaar-2026', full: true, showIf: d => !!d.utm },
      ],
      build(d) {
        let u = t(d.url);
        if (!u) return '';
        if (!/^[a-z][a-z0-9+.-]*:/i.test(u)) u = 'https://' + u;
        if (d.utm && /^https?:/i.test(u)) {
          try {
            const url = new URL(u);
            for (const k of ['utm_source', 'utm_medium', 'utm_campaign']) if (t(d[k])) url.searchParams.set(k, t(d[k]));
            u = url.toString();
          } catch { /* ongeldige URL: laten zoals hij is */ }
        }
        return u;
      },
      summary: d => t(d.url),
    },
    text: {
      label: 'Tekst', icon: 'text', dyn: 'page',
      dynHint: 'Scannen opent een pagina met je tekst, die je later kunt aanpassen.',
      fields: [{ k: 'text', label: 'Tekst', t: 'textarea', full: true, ph: 'Elke tekst die je wilt tonen na het scannen' }],
      build: d => (d.text == null ? '' : String(d.text)),
      summary: d => t(d.text).replace(/\s+/g, ' '),
    },
    wifi: {
      label: 'Wifi', icon: 'wifi', dyn: 'page',
      dynHint: 'Let op: een dynamische wifi-code opent een pagina met netwerknaam en wachtwoord om te kopiëren. Automatisch verbinden kan alleen met een statische code.',
      fields: [
        { k: 'ssid', label: 'Netwerknaam (SSID)', t: 'text', full: true },
        { k: 'enc', label: 'Beveiliging', t: 'select', opts: [['WPA', 'WPA / WPA2 / WPA3'], ['WEP', 'WEP'], ['nopass', 'Geen (open netwerk)']], def: 'WPA' },
        { k: 'pass', label: 'Wachtwoord', t: 'text', showIf: d => d.enc !== 'nopass' },
        { k: 'hidden', label: 'Verborgen netwerk', t: 'checkbox', full: true },
      ],
      build(d) {
        if (!d.ssid) return '';
        const enc = d.enc || 'WPA';
        let s = `WIFI:T:${enc};S:${escWifi(d.ssid)};`;
        if (enc !== 'nopass') s += `P:${escWifi(d.pass || '')};`;
        if (d.hidden) s += 'H:true;';
        return s + ';';
      },
      summary: d => t(d.ssid),
    },
    email: {
      label: 'E-mail', icon: 'mail', dyn: 'page',
      dynHint: 'Scannen opent een pagina met een knop om de e-mail op te stellen.',
      fields: [
        { k: 'to', label: 'Aan', t: 'email', ph: 'naam@voorbeeld.nl', full: true },
        { k: 'subject', label: 'Onderwerp', t: 'text', full: true },
        { k: 'body', label: 'Bericht', t: 'textarea', full: true },
      ],
      build(d) {
        const to = t(d.to);
        if (!to) return '';
        const p = [];
        if (t(d.subject)) p.push('subject=' + encodeURIComponent(t(d.subject)));
        if (t(d.body)) p.push('body=' + encodeURIComponent(t(d.body)));
        return 'mailto:' + to + (p.length ? '?' + p.join('&') : '');
      },
      summary: d => t(d.to),
    },
    tel: {
      label: 'Bellen', icon: 'phone', dyn: 'page',
      dynHint: 'Scannen opent een pagina met een belknop. Het nummer kun je later wijzigen.',
      fields: [{ k: 'number', label: 'Telefoonnummer', t: 'tel', ph: '+31 6 12345678', full: true }],
      build: d => (digits(d.number) ? 'tel:' + digits(d.number) : ''),
      summary: d => t(d.number),
    },
    sms: {
      label: 'SMS', icon: 'sms', dyn: 'page',
      dynHint: 'Scannen opent een pagina met een knop om de sms te versturen.',
      fields: [
        { k: 'number', label: 'Telefoonnummer', t: 'tel', ph: '+31 6 12345678', full: true },
        { k: 'body', label: 'Bericht', t: 'textarea', full: true },
      ],
      build: d => (digits(d.number) ? `SMSTO:${digits(d.number)}:${t(d.body)}` : ''),
      summary: d => t(d.number),
    },
    whatsapp: {
      label: 'WhatsApp', icon: 'chat', dyn: 'redirect',
      dynHint: 'Scannen opent direct WhatsApp. Nummer en bericht kun je later wijzigen.',
      fields: [
        { k: 'number', label: 'Telefoonnummer', t: 'tel', ph: '06 12345678 of +32 470 123456', full: true, hint: 'Een nummer dat met 0 begint wordt als Nederlands nummer gezien.' },
        { k: 'body', label: 'Vooringevuld bericht (optioneel)', t: 'textarea', full: true },
      ],
      build(d) {
        const nr = intlNumber(d.number);
        if (!nr) return '';
        return `https://wa.me/${nr}` + (t(d.body) ? '?text=' + encodeURIComponent(t(d.body)) : '');
      },
      summary: d => t(d.number),
    },
    vcard: {
      label: 'Contact', icon: 'user', dyn: 'page',
      dynHint: 'Scannen opent een visitekaartje met een knop “Opslaan in contacten”. Gegevens blijven aanpasbaar.',
      fields: [
        { k: 'first', label: 'Voornaam', t: 'text' },
        { k: 'last', label: 'Achternaam', t: 'text' },
        { k: 'org', label: 'Organisatie', t: 'text' },
        { k: 'title', label: 'Functie', t: 'text' },
        { k: 'mobile', label: 'Mobiel', t: 'tel' },
        { k: 'phone', label: 'Telefoon (werk)', t: 'tel' },
        { k: 'email', label: 'E-mail', t: 'email' },
        { k: 'url', label: 'Website', t: 'url' },
        { k: 'street', label: 'Straat en huisnummer', t: 'text', full: true },
        { k: 'zip', label: 'Postcode', t: 'text' },
        { k: 'city', label: 'Plaats', t: 'text' },
        { k: 'country', label: 'Land', t: 'text' },
        { k: 'note', label: 'Notitie', t: 'text' },
      ],
      build(d) {
        const f = t(d.first), l = t(d.last), org = t(d.org);
        if (!f && !l && !org) return '';
        const L = ['BEGIN:VCARD', 'VERSION:3.0', `N:${escV(l)};${escV(f)};;;`, `FN:${escV([f, l].filter(Boolean).join(' ') || org)}`];
        if (org) L.push('ORG:' + escV(org));
        if (t(d.title)) L.push('TITLE:' + escV(t(d.title)));
        if (t(d.mobile)) L.push('TEL;TYPE=CELL:' + t(d.mobile));
        if (t(d.phone)) L.push('TEL;TYPE=WORK,VOICE:' + t(d.phone));
        if (t(d.email)) L.push('EMAIL:' + t(d.email));
        if (t(d.url)) L.push('URL:' + t(d.url));
        if (t(d.street) || t(d.city) || t(d.zip) || t(d.country)) {
          L.push(`ADR;TYPE=WORK:;;${escV(t(d.street))};${escV(t(d.city))};;${escV(t(d.zip))};${escV(t(d.country))}`);
        }
        if (t(d.note)) L.push('NOTE:' + escV(t(d.note)));
        L.push('END:VCARD');
        return L.join('\r\n');
      },
      summary: d => [t(d.first), t(d.last)].filter(Boolean).join(' ') || t(d.org),
    },
    geo: {
      label: 'Locatie', icon: 'pin', dyn: 'redirect',
      dynHint: 'Scannen opent de locatie in Google Maps.',
      fields: [
        { k: 'lat', label: 'Breedtegraad', t: 'text', ph: '52.3676' },
        { k: 'lng', label: 'Lengtegraad', t: 'text', ph: '4.9041' },
        { k: 'format', label: 'Openen met', t: 'select', full: true, def: 'google', showIf: (d, ctx) => ctx.mode !== 'dynamic',
          opts: [['google', 'Google Maps-link (werkt overal)'], ['geo', 'geo: (standaard kaarten-app)']] },
      ],
      build(d) {
        const lat = parseFloat(t(d.lat).replace(',', '.'));
        const lng = parseFloat(t(d.lng).replace(',', '.'));
        if (!isFinite(lat) || !isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) return '';
        return (d.format || 'google') === 'geo'
          ? `geo:${lat},${lng}`
          : `https://www.google.com/maps/search/?api=1&query=${lat},${lng}`;
      },
      summary: d => (t(d.lat) && t(d.lng) ? `${t(d.lat)}, ${t(d.lng)}` : ''),
    },
    event: {
      label: 'Agenda', icon: 'calendar', dyn: 'page',
      dynHint: 'Scannen opent een pagina met de afspraak en een knop “Toevoegen aan agenda”.',
      fields: [
        { k: 'title', label: 'Titel', t: 'text', full: true },
        { k: 'allDay', label: 'Hele dag', t: 'checkbox', full: true },
        { k: 'start', label: 'Begin', t: 'datetime-local', showIf: d => !d.allDay },
        { k: 'end', label: 'Einde', t: 'datetime-local', showIf: d => !d.allDay },
        { k: 'startDate', label: 'Begindatum', t: 'date', showIf: d => !!d.allDay },
        { k: 'endDate', label: 'Einddatum', t: 'date', showIf: d => !!d.allDay },
        { k: 'location', label: 'Locatie', t: 'text', full: true },
        { k: 'description', label: 'Omschrijving', t: 'textarea', full: true },
      ],
      build(d) {
        if (!t(d.title)) return '';
        const L = ['BEGIN:VEVENT', 'SUMMARY:' + escV(t(d.title))];
        if (d.allDay) {
          if (!d.startDate) return '';
          L.push('DTSTART;VALUE=DATE:' + icalDate(d.startDate, true));
          L.push('DTEND;VALUE=DATE:' + icalDate(nextDay(d.endDate || d.startDate), true));
        } else {
          if (!d.start) return '';
          L.push('DTSTART:' + icalDate(d.start));
          if (d.end) L.push('DTEND:' + icalDate(d.end));
        }
        if (t(d.location)) L.push('LOCATION:' + escV(t(d.location)));
        if (t(d.description)) L.push('DESCRIPTION:' + escV(t(d.description)));
        L.push('END:VEVENT');
        return L.join('\r\n');
      },
      summary: d => t(d.title),
    },
    links: {
      label: 'Linkpagina', icon: 'list', dyn: 'page', dynamicOnly: true,
      dynHint: 'Eén QR-code naar een pagina met meerdere knoppen, bijvoorbeeld menu, reserveren en socials.',
      fields: [
        { k: 'title', label: 'Titel', t: 'text', full: true, ph: 'Bijv. Restaurant De Haven' },
        { k: 'description', label: 'Omschrijving (optioneel)', t: 'textarea', full: true },
        { k: 'links', label: 'Links', t: 'links', full: true },
      ],
      build: () => '',
      summary: d => t(d.title) || `${(d.links || []).length} links`,
    },
    file: {
      label: 'Bestand', icon: 'file', dyn: 'page', dynamicOnly: true,
      dynHint: 'Scannen opent je PDF of afbeelding. Je kunt het bestand later vervangen; de QR-code blijft hetzelfde.',
      fields: [{ k: 'file', label: 'Bestand (PDF, PNG, JPG, GIF of WebP)', t: 'file', full: true }],
      build: () => '',
      summary: d => t(d.name),
    },
  };

  function defaults(type) {
    const d = {};
    for (const f of TYPES[type].fields) if (f.def !== undefined) d[f.k] = f.def;
    return d;
  }

  function build(type, data) {
    const T = TYPES[type] || TYPES.text;
    return T.build({ ...defaults(type in TYPES ? type : 'text'), ...(data || {}) });
  }

  function summary(code) {
    const T = TYPES[code.type];
    const s = T ? T.summary(code.data || {}) : '';
    return s || code.payload || '';
  }

  /** Herkent een bestaande payload (bijv. na scannen) en geeft { type, data } terug. */
  function detect(payload) {
    const p = String(payload || '');
    const unesc = s => s.replace(/\\(.)/g, '$1');
    if (/^WIFI:/i.test(p)) {
      const d = { enc: 'nopass' };
      const re = /([TSPH]):((?:\\.|[^;])*);/gi;
      let m;
      while ((m = re.exec(p.slice(5)))) {
        const key = m[1].toUpperCase(), val = unesc(m[2]);
        if (key === 'T') d.enc = /wep/i.test(val) ? 'WEP' : /nopass|^$/i.test(val) ? 'nopass' : 'WPA';
        if (key === 'S') d.ssid = val;
        if (key === 'P') d.pass = val;
        if (key === 'H') d.hidden = /true/i.test(val);
      }
      return { type: 'wifi', data: d };
    }
    if (/^mailto:/i.test(p)) {
      const [addr, query = ''] = p.slice(7).split('?');
      const q = new URLSearchParams(query);
      return { type: 'email', data: { to: decodeURIComponent(addr), subject: q.get('subject') || '', body: q.get('body') || '' } };
    }
    if (/^tel:/i.test(p)) return { type: 'tel', data: { number: p.slice(4) } };
    if (/^smsto:/i.test(p)) {
      const [, number = '', ...rest] = p.split(':');
      return { type: 'sms', data: { number, body: rest.join(':') } };
    }
    if (/^geo:/i.test(p)) {
      const [lat, lng] = p.slice(4).split(/[,;?]/);
      return { type: 'geo', data: { lat, lng, format: 'geo' } };
    }
    if (/^https?:\/\/wa\.me\//i.test(p)) {
      try {
        const u = new URL(p);
        return { type: 'whatsapp', data: { number: '+' + u.pathname.slice(1), body: u.searchParams.get('text') || '' } };
      } catch { /* val terug op url */ }
    }
    if (/^[a-z][a-z0-9+.-]*:\/\/\S+$/i.test(p) || /^www\.\S+\.\S+$/i.test(p)) return { type: 'url', data: { url: p } };
    return { type: 'text', data: { text: p } };
  }

  /** Inhoud waar een dynamische code naartoe verwijst (redirect-URL of de inhoud voor de landingspagina). */
  function target(type, data) {
    if (type === 'geo') return build('geo', { ...data, format: 'google' });
    return build(type, data);
  }

  /** Is er genoeg ingevuld om een code te maken? */
  function isComplete(type, data, mode) {
    const d = data || {};
    if (type === 'links') return (d.links || []).some(l => t(l.url));
    if (type === 'file') return !!d.file;
    return !!(mode === 'dynamic' ? target(type, d) : build(type, d));
  }

  return { TYPES, defaults, build, target, isComplete, summary, detect };
})();
