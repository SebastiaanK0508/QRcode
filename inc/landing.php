<?php
/* Openbare landingspagina's van dynamische QR-codes (mobiel-eerst, zonder externe bestanden). */

function landing_accent(array $code): string
{
    $style = json_decode($code['style'] ?? '{}', true) ?: [];
    $c = (string) ($style['fg'] ?? '');
    if (!preg_match('/^#[0-9a-f]{6}$/i', $c)) {
        return '#4f46e5';
    }
    // Te lichte kleur? Dan de standaardkleur, zodat witte knoptekst leesbaar blijft.
    [$r, $g, $b] = sscanf($c, '#%02x%02x%02x');
    $lum = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
    // Bijna zwart (de standaard) is in donkere modus slecht zichtbaar: dan ook de standaardkleur.
    return ($lum > 0.55 || $lum < 0.08) ? '#4f46e5' : $c;
}

function landing_html(string $title, string $body, string $accent = '#4f46e5', int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    $t = e($title);
    echo <<<HTML
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="{$accent}">
<title>{$t}</title>
<style>
  :root { --accent: {$accent}; --bg: #f4f5f7; --card: #fff; --text: #161a22; --muted: #687083; --border: #e5e7eb; }
  @media (prefers-color-scheme: dark) { :root { --bg: #0f1115; --card: #181b22; --text: #e7e9ee; --muted: #9aa3b2; --border: #2a2f3a; } }
  * { box-sizing: border-box; }
  body { margin: 0; min-height: 100vh; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
         background: var(--bg); color: var(--text); display: flex; justify-content: center; padding: 28px 16px 40px; }
  main { width: 100%; max-width: 440px; }
  .card { background: var(--card); border: 1px solid var(--border); border-radius: 18px; padding: 26px 22px; box-shadow: 0 6px 24px rgba(0,0,0,.06); }
  .hero { text-align: center; margin-bottom: 18px; }
  .avatar { width: 76px; height: 76px; border-radius: 50%; background: var(--accent); color: #fff; display: inline-flex;
            align-items: center; justify-content: center; font-size: 28px; font-weight: 700; margin-bottom: 12px; }
  .icon { width: 64px; height: 64px; border-radius: 18px; background: color-mix(in srgb, var(--accent) 12%, transparent); color: var(--accent);
          display: inline-flex; align-items: center; justify-content: center; margin-bottom: 12px; }
  .icon svg { width: 32px; height: 32px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
  h1 { font-size: 22px; line-height: 1.25; margin: 0 0 4px; }
  .sub { color: var(--muted); margin: 0; }
  .text { white-space: pre-wrap; word-break: break-word; }
  .rows { margin: 18px 0 6px; border-top: 1px solid var(--border); }
  .row { display: flex; align-items: center; gap: 12px; padding: 12px 0; border-bottom: 1px solid var(--border); }
  .row .k { color: var(--muted); font-size: 13px; }
  .row .v { font-weight: 600; word-break: break-word; }
  .row > div { flex: 1; min-width: 0; }
  a.row { color: inherit; text-decoration: none; }
  .btn { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; padding: 14px 16px; margin-top: 12px;
         border-radius: 12px; border: 1px solid var(--accent); background: var(--accent); color: #fff; font: inherit; font-weight: 650;
         text-decoration: none; cursor: pointer; text-align: center; }
  .btn.secondary { background: transparent; color: var(--accent); }
  .small-btn { flex: none; padding: 7px 12px; border-radius: 9px; border: 1px solid var(--border); background: transparent; color: var(--text);
               font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
  .note { color: var(--muted); font-size: 13.5px; margin-top: 16px; text-align: center; }
  .links .btn { margin-top: 10px; }
</style>
</head>
<body><main>{$body}</main>
<script>
document.addEventListener('click', function (ev) {
  var b = ev.target.closest('[data-copy]');
  if (!b) return;
  navigator.clipboard.writeText(b.getAttribute('data-copy')).then(function () {
    var t = b.textContent; b.textContent = 'Gekopieerd'; setTimeout(function () { b.textContent = t; }, 1500);
  });
});
</script>
</body>
</html>
HTML;
    exit;
}

function landing_message(int $status, string $title, string $text): never
{
    $body = '<div class="card hero"><div class="icon">' . landing_icon('alert') . '</div><h1>' . e($title) . '</h1><p class="sub">' . e($text) . '</p></div>';
    landing_html($title, $body, '#4f46e5', $status);
}

function landing_icon(string $name): string
{
    $icons = [
        'alert' => '<path d="M12 3 2 21h20z"/><path d="M12 10v4M12 17.5h.01"/>',
        'text'  => '<path d="M4 6h16M4 12h16M4 18h10"/>',
        'wifi'  => '<path d="M2 8.5a15 15 0 0 1 20 0M5 12a10 10 0 0 1 14 0M8.5 15.5a5 5 0 0 1 7 0"/><path d="M12 19h.01"/>',
        'mail'  => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'phone' => '<path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2"/>',
        'sms'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'cal'   => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'link'  => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    ];
    return '<svg viewBox="0 0 24 24">' . ($icons[$name] ?? '') . '</svg>';
}

function landing_date(string $value, bool $withTime): string
{
    $ts = strtotime($value);
    if ($ts === false) return $value;
    $days = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'];
    $months = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
    $s = $days[(int) date('w', $ts)] . ' ' . date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
    return $withTime ? $s . ', ' . date('H:i', $ts) : $s;
}

function safe_href(string $url): string
{
    return preg_match('#^(https?://|mailto:|tel:|sms:)#i', $url) ? e($url) : '#';
}

function landing_page(array $code, array $d): never
{
    $accent = landing_accent($code);
    $self = 'r.php?c=' . rawurlencode((string) $code['slug']);
    $v = fn (string $k) => trim((string) ($d[$k] ?? ''));
    $hero = fn (string $icon, string $title, string $sub = '') =>
        '<div class="hero"><div class="icon">' . landing_icon($icon) . '</div><h1>' . e($title) . '</h1>' . ($sub !== '' ? '<p class="sub">' . e($sub) . '</p>' : '') . '</div>';
    $copyRow = fn (string $label, string $value) =>
        '<div class="row"><div><div class="k">' . e($label) . '</div><div class="v">' . e($value) . '</div></div>'
        . '<button class="small-btn" data-copy="' . e($value) . '">Kopieer</button></div>';
    $title = (string) $code['name'];

    switch ($code['type']) {
        case 'text':
            $body = '<div class="card">' . $hero('text', $title) . '<div class="text">' . e((string) ($d['text'] ?? '')) . '</div>'
                . '<button class="btn secondary" data-copy="' . e((string) ($d['text'] ?? '')) . '">Tekst kopiëren</button></div>';
            break;

        case 'wifi':
            $rows = $copyRow('Netwerknaam', $v('ssid'));
            if (($d['enc'] ?? 'WPA') !== 'nopass') {
                $rows .= $copyRow('Wachtwoord', (string) ($d['pass'] ?? ''));
            }
            $body = '<div class="card">' . $hero('wifi', 'Wifi', $v('ssid')) . '<div class="rows">' . $rows . '</div>'
                . '<p class="note">Open de wifi-instellingen van je telefoon, kies dit netwerk en plak het wachtwoord.</p></div>';
            break;

        case 'email':
            $body = '<div class="card">' . $hero('mail', $title, $v('to'))
                . ($v('subject') !== '' ? '<div class="rows"><div class="row"><div><div class="k">Onderwerp</div><div class="v">' . e($v('subject')) . '</div></div></div></div>' : '')
                . '<a class="btn" href="' . safe_href((string) $code['target']) . '">E-mail opstellen</a>'
                . '<button class="btn secondary" data-copy="' . e($v('to')) . '">Adres kopiëren</button></div>';
            break;

        case 'tel':
            $nr = preg_replace('/[^\d+]/', '', $v('number'));
            $body = '<div class="card">' . $hero('phone', $title, $v('number'))
                . '<a class="btn" href="tel:' . e($nr) . '">Bellen</a>'
                . '<button class="btn secondary" data-copy="' . e($v('number')) . '">Nummer kopiëren</button></div>';
            break;

        case 'sms':
            $nr = preg_replace('/[^\d+]/', '', $v('number'));
            $href = 'sms:' . $nr . ($v('body') !== '' ? '?&body=' . rawurlencode($v('body')) : '');
            $body = '<div class="card">' . $hero('sms', $title, $v('number'))
                . ($v('body') !== '' ? '<div class="rows"><div class="row"><div><div class="k">Bericht</div><div class="v">' . e($v('body')) . '</div></div></div></div>' : '')
                . '<a class="btn" href="' . e($href) . '">SMS versturen</a></div>';
            break;

        case 'vcard':
            $name = trim($v('first') . ' ' . $v('last')) ?: $v('org');
            $initials = mb_strtoupper(mb_substr($v('first') ?: $name, 0, 1) . mb_substr($v('last'), 0, 1));
            $sub = implode(' · ', array_filter([$v('title'), $v('org') !== $name ? $v('org') : '']));
            $rows = '';
            $link = function (string $label, string $value, string $href) use (&$rows) {
                $rows .= '<a class="row" href="' . safe_href($href) . '"><div><div class="k">' . e($label) . '</div><div class="v">' . e($value) . '</div></div></a>';
            };
            if ($v('mobile') !== '') $link('Mobiel', $v('mobile'), 'tel:' . preg_replace('/[^\d+]/', '', $v('mobile')));
            if ($v('phone') !== '') $link('Telefoon', $v('phone'), 'tel:' . preg_replace('/[^\d+]/', '', $v('phone')));
            if ($v('email') !== '') $link('E-mail', $v('email'), 'mailto:' . $v('email'));
            if ($v('url') !== '') {
                $url = preg_match('#^https?://#i', $v('url')) ? $v('url') : 'https://' . $v('url');
                $link('Website', $v('url'), $url);
            }
            $addr = trim(implode(', ', array_filter([$v('street'), trim($v('zip') . ' ' . $v('city')), $v('country')])));
            if ($addr !== '') $link('Adres', $addr, 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($addr));
            if ($v('note') !== '') $rows .= '<div class="row"><div><div class="k">Notitie</div><div class="v">' . e($v('note')) . '</div></div></div>';
            $body = '<div class="card"><div class="hero"><div class="avatar">' . e($initials) . '</div><h1>' . e($name) . '</h1>'
                . ($sub !== '' ? '<p class="sub">' . e($sub) . '</p>' : '') . '</div>'
                . '<a class="btn" href="' . e($self) . '&amp;vcf=1">Opslaan in contacten</a>'
                . ($rows !== '' ? '<div class="rows">' . $rows . '</div>' : '') . '</div>';
            break;

        case 'event':
            $allDay = !empty($d['allDay']);
            if ($allDay) {
                $when = landing_date($v('startDate'), false);
                if ($v('endDate') !== '' && $v('endDate') !== $v('startDate')) $when .= ' t/m ' . landing_date($v('endDate'), false);
            } else {
                $when = landing_date($v('start'), true);
                if ($v('end') !== '') {
                    $when .= substr($v('end'), 0, 10) === substr($v('start'), 0, 10)
                        ? ' – ' . date('H:i', strtotime($v('end')) ?: 0) : ' t/m ' . landing_date($v('end'), true);
                }
            }
            $rows = '<div class="row"><div><div class="k">Wanneer</div><div class="v">' . e($when) . '</div></div></div>';
            if ($v('location') !== '') {
                $rows .= '<a class="row" href="https://www.google.com/maps/search/?api=1&amp;query=' . e(rawurlencode($v('location'))) . '"><div><div class="k">Waar</div><div class="v">' . e($v('location')) . '</div></div></a>';
            }
            if ($v('description') !== '') {
                $rows .= '<div class="row"><div><div class="k">Omschrijving</div><div class="v text">' . e($v('description')) . '</div></div></div>';
            }
            $body = '<div class="card">' . $hero('cal', $v('title') ?: $title) . '<div class="rows">' . $rows . '</div>'
                . '<a class="btn" href="' . e($self) . '&amp;ics=1">Toevoegen aan agenda</a></div>';
            break;

        case 'links':
            $buttons = '';
            foreach ((array) ($d['links'] ?? []) as $l) {
                $url = (string) ($l['url'] ?? '');
                $label = trim((string) ($l['label'] ?? '')) ?: preg_replace('#^(https?://|mailto:|tel:)(www\.)?#i', '', $url);
                $buttons .= '<a class="btn" href="' . safe_href($url) . '" rel="noopener">' . e($label) . '</a>';
            }
            $body = '<div class="card links">' . $hero('link', $v('title') ?: $title, $v('description')) . $buttons . '</div>';
            break;

        default:
            landing_message(404, 'QR-code niet gevonden', 'Deze QR-code kan niet worden getoond.');
    }
    landing_html($title, $body, $accent);
}
