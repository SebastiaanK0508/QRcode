<?php
/*
 * Openbaar adres van dynamische QR-codes: r.php?c=<korte code>
 * Registreert de scan (zonder IP-adres op te slaan) en stuurt door of toont een landingspagina.
 * Deze pagina vraagt bewust nooit om in te loggen.
 */
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/landing.php';

header('Cache-Control: no-store, max-age=0');

$slug = (string) ($_GET['c'] ?? '');
if (!preg_match('/^[A-Za-z0-9_-]{3,40}$/', $slug)) {
    landing_message(404, 'QR-code niet gevonden', 'Deze link bestaat niet. Controleer of de code goed is gescand.');
}

$st = db()->prepare("SELECT c.*, u.is_active AS owner_active FROM codes c JOIN users u ON u.id = c.user_id
                     WHERE c.slug = ? AND c.mode = 'dynamic'");
$st->execute([$slug]);
$code = $st->fetch();
if (!$code) {
    landing_message(404, 'QR-code niet gevonden', 'Deze QR-code bestaat niet (meer).');
}

if ((int) $code['owner_active'] !== 1) {
    landing_message(410, 'Deze QR-code is niet actief', 'Het account achter deze code is uitgeschakeld.');
}

$data = json_decode($code['data'], true) ?: [];
$expired = $code['expires_at'] && $code['expires_at'] < date('Y-m-d');
if ((int) $code['is_active'] !== 1 || $expired) {
    if ($code['fallback_url'] !== '' && preg_match('#^https?://#i', $code['fallback_url'])) {
        header('Location: ' . $code['fallback_url'], true, 302);
        exit;
    }
    landing_message(410, $expired ? 'Deze QR-code is verlopen' : 'Deze QR-code is niet actief',
        'De eigenaar heeft deze code (tijdelijk) uitgeschakeld.');
}

// Extra downloads vanaf de landingspagina: tellen niet als scan
if (isset($_GET['vcf']) && $code['type'] === 'vcard') {
    $name = preg_replace('/[^\w\- ]+/u', '', trim(($data['first'] ?? '') . ' ' . ($data['last'] ?? ''))) ?: 'contact';
    header('Content-Type: text/vcard; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.vcf"');
    echo $code['target'];
    exit;
}
if (isset($_GET['ics']) && $code['type'] === 'event') {
    $event = str_replace('BEGIN:VEVENT', "BEGIN:VEVENT\r\nUID:" . $slug . '@qr-studio' . "\r\nDTSTAMP:" . gmdate('Ymd\THis\Z'), $code['target']);
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="afspraak.ics"');
    echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//QR Studio//NL\r\n" . $event . "\r\nEND:VCALENDAR\r\n";
    exit;
}

// Scan registreren (niet bij voorbeeld door de eigenaar, en niet bij link-previews en bots)
$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
$ownerPreview = isset($_GET['preview']) && current_user() && uid() === $code['user_id'];
if (!$ownerPreview && !is_bot($ua)) {
    log_scan($code['id'], $ua);
}

switch ($code['type']) {
    case 'url':
    case 'whatsapp':
    case 'geo':
        if (!preg_match('#^https?://#i', $code['target'])) {
            landing_message(500, 'Ongeldige bestemming', 'Deze QR-code heeft geen geldige link.');
        }
        header('Location: ' . $code['target'], true, 302);
        exit;

    case 'file':
        serve_file($data, $code['user_id'], isset($_GET['download']));

    default:
        landing_page($code, $data);
}

// ---------------------------------------------------------------------------

function is_bot(string $ua): bool
{
    return $ua === '' || (bool) preg_match(
        '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|telegram|slack|discord|linkedin|skype|preview|curl|wget|python|java\/|go-http|headless/i',
        $ua
    );
}

function ua_info(string $ua): array
{
    $os = match (true) {
        (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'iOS',
        (bool) preg_match('/Android/i', $ua)          => 'Android',
        (bool) preg_match('/Windows/i', $ua)          => 'Windows',
        (bool) preg_match('/CrOS/i', $ua)             => 'ChromeOS',
        (bool) preg_match('/Macintosh|Mac OS X/i', $ua) => 'macOS',
        (bool) preg_match('/Linux/i', $ua)            => 'Linux',
        default                                       => 'Overig',
    };
    $device = match (true) {
        (bool) preg_match('/iPad|Tablet/i', $ua), $os === 'Android' && !preg_match('/Mobile/i', $ua) => 'Tablet',
        (bool) preg_match('/Mobi|iPhone|iPod|Android/i', $ua) => 'Mobiel',
        default => 'Desktop',
    };
    $browser = match (true) {
        (bool) preg_match('/Edg(e|A|iOS)?\//', $ua)       => 'Edge',
        (bool) preg_match('/SamsungBrowser/', $ua)        => 'Samsung Internet',
        (bool) preg_match('/OPR\/|Opera/', $ua)           => 'Opera',
        (bool) preg_match('/Firefox|FxiOS/', $ua)         => 'Firefox',
        (bool) preg_match('/CriOS|Chrome/', $ua)          => 'Chrome',
        (bool) preg_match('/Safari/', $ua)                => 'Safari',
        default                                           => 'Overig',
    };
    return compact('os', 'device', 'browser');
}

/** Anonieme bezoekers-id: per dag wisselend, zonder IP-adres op te slaan. */
function visitor_id(string $ua): string
{
    $secret = app_setting('visitor_secret');
    if (!$secret) {
        db()->prepare("INSERT IGNORE INTO app_settings (skey, value) VALUES ('visitor_secret', ?)")
            ->execute([json_encode(bin2hex(random_bytes(32)))]);
        $secret = app_setting('visitor_secret'); // bij gelijktijdige scans wint de eerste
    }
    $salt = hash('sha256', $secret . date('Y-m-d'));
    return substr(hash('sha256', $salt . ($_SERVER['REMOTE_ADDR'] ?? '') . $ua), 0, 16);
}

function log_scan(string $codeId, string $ua): void
{
    try {
        $info = ua_info($ua);
        $lang = strtolower(substr((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 2));
        db()->prepare('INSERT INTO scans (id, code_id, scanned_at, visitor, device, os, browser, lang) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([uuid(), $codeId, local_now(), visitor_id($ua), $info['device'], $info['os'], $info['browser'], preg_match('/^[a-z]{2}$/', $lang) ? $lang : '']);
    } catch (Throwable $e) {
        error_log('QR Studio scan: ' . $e->getMessage()); // doorsturen gaat altijd voor
    }
}

function serve_file(array $data, string $ownerId, bool $download): never
{
    $types = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    $file = (string) ($data['file'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}\.(pdf|png|jpg|gif|webp)$/', $file, $m) || !is_file(uploads_dir() . '/' . $file)) {
        landing_message(404, 'Bestand niet gevonden', 'Het bestand achter deze QR-code is niet meer beschikbaar.');
    }
    $st = db()->prepare('SELECT 1 FROM files WHERE stored_name = ? AND user_id = ?');
    $st->execute([$file, $ownerId]);
    if (!$st->fetchColumn()) {
        landing_message(404, 'Bestand niet gevonden', 'Het bestand achter deze QR-code is niet meer beschikbaar.');
    }
    $path = uploads_dir() . '/' . $file;
    $name = (string) ($data['name'] ?? ('bestand.' . $m[1]));
    $ascii = preg_replace('/[^\w\-. ]+/', '_', $name);
    header('Content-Type: ' . $types[$m[1]]);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
    readfile($path);
    exit;
}
