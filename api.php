<?php
require __DIR__ . '/inc/bootstrap.php';
$USER = require_login(true);

const TYPES = ['url', 'text', 'wifi', 'email', 'tel', 'sms', 'whatsapp', 'vcard', 'geo', 'event', 'links', 'file'];
const REDIRECT_TYPES = ['url', 'whatsapp', 'geo'];   // dynamisch: direct doorsturen
const DYNAMIC_ONLY = ['links', 'file'];
const SETTING_KEYS = ['default_style', 'png_size', 'print'];
const MAX_PAYLOAD = 7100;       // max. bytes die in een QR-code passen
const MAX_STYLE = 600000;       // incl. logo als data-URL
const MAX_CODES_PER_REQUEST = 2000;
const UPLOAD_TYPES = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];
const SLUG_CHARS = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$in = [];
if ($method === 'POST' && $action !== 'upload') {
    check_csrf();
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) {
        json_out(['error' => 'Ongeldige invoer.'], 400);
    }
}

function row_out(array $r): array
{
    $dynamic = ($r['mode'] ?? 'static') === 'dynamic';
    return [
        'id'           => $r['id'],
        'name'         => $r['name'],
        'type'         => $r['type'],
        'mode'         => $dynamic ? 'dynamic' : 'static',
        'data'         => json_decode($r['data'], true) ?: new stdClass(),
        'payload'      => $r['payload'],
        'style'        => json_decode($r['style'], true) ?: new stdClass(),
        'tags'         => $r['tags'] === '' ? [] : explode(',', $r['tags']),
        'notes'        => (string) $r['notes'],
        'favorite'     => (bool) $r['favorite'],
        'slug'         => $r['slug'],
        'short_url'    => $r['slug'] ? short_url($r['slug']) : null,
        'target'       => (string) $r['target'],
        'active'       => (bool) $r['is_active'],
        'expires_at'   => $r['expires_at'],
        'fallback_url' => $r['fallback_url'],
        'scans'        => (int) ($r['scans'] ?? 0),
        'last_scan'    => $r['last_scan'] ?? null,
        'created_at'   => $r['created_at'],
        'updated_at'   => $r['updated_at'],
    ];
}

function clean_tags(mixed $tags): string
{
    if (is_string($tags)) {
        $tags = explode(',', $tags);
    }
    if (!is_array($tags)) {
        return '';
    }
    $out = [];
    foreach ($tags as $t) {
        $t = trim(str_replace(',', ' ', (string) $t));
        if ($t !== '' && !in_array(mb_strtolower($t), array_map('mb_strtolower', $out), true)) {
            $out[] = mb_substr($t, 0, 40);
        }
    }
    return mb_substr(implode(',', array_slice($out, 0, 20)), 0, 1000);
}

function is_web_url(string $u): bool
{
    return strlen($u) <= 2000 && (bool) preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $u) && filter_var($u, FILTER_VALIDATE_URL) !== false;
}

function new_slug(): string
{
    do {
        $s = '';
        for ($i = 0; $i < 6; $i++) {
            $s .= SLUG_CHARS[random_int(0, strlen(SLUG_CHARS) - 1)];
        }
    } while (slug_taken($s));
    return $s;
}

/** Korte codes zijn uniek over alle gebruikers heen. */
function slug_taken(string $slug, ?string $exceptId = null): bool
{
    $st = db()->prepare('SELECT id FROM codes WHERE slug = ?');
    $st->execute([$slug]);
    $id = $st->fetchColumn();
    return $id !== false && $id !== $exceptId;
}

/** Is dit een geüpload bestand van de ingelogde gebruiker? */
function owns_upload(mixed $f): bool
{
    if (!is_string($f) || !preg_match('/^[a-f0-9]{32}\.(pdf|png|jpg|gif|webp)$/', $f) || !is_file(uploads_dir() . '/' . $f)) {
        return false;
    }
    $st = db()->prepare('SELECT 1 FROM files WHERE stored_name = ? AND user_id = ?');
    $st->execute([$f, uid()]);
    return (bool) $st->fetchColumn();
}

function file_of(array $row): ?string
{
    if (($row['type'] ?? '') !== 'file') {
        return null;
    }
    $f = json_decode((string) $row['data'], true)['file'] ?? null;
    return is_string($f) ? $f : null;
}

/** Valideert een code en geeft kolomwaarden terug (of gooit een foutmelding). */
function validate_code(array $c, ?array $existing = null): array
{
    $type = (string) ($c['type'] ?? 'text');
    if (!in_array($type, TYPES, true)) {
        $type = 'text';
    }
    $mode = ($c['mode'] ?? 'static') === 'dynamic' || in_array($type, DYNAMIC_ONLY, true) ? 'dynamic' : 'static';
    $data = is_array($c['data'] ?? null) ? $c['data'] : [];

    $style = json_encode(is_array($c['style'] ?? null) ? $c['style'] : new stdClass(), JSON_FLAGS);
    if (strlen($style) > MAX_STYLE) {
        throw new InvalidArgumentException('Het logo is te groot. Gebruik een kleinere afbeelding.');
    }

    $v = [
        'type'         => $type,
        'mode'         => $mode,
        'style'        => $style,
        'tags'         => clean_tags($c['tags'] ?? ''),
        'notes'        => mb_substr((string) ($c['notes'] ?? ''), 0, 5000),
        'favorite'     => !empty($c['favorite']) ? 1 : 0,
        'slug'         => null,
        'target'       => '',
        'is_active'    => array_key_exists('active', $c) ? (!empty($c['active']) ? 1 : 0) : 1,
        'expires_at'   => null,
        'fallback_url' => '',
    ];

    if ($mode === 'dynamic') {
        // Korte code: blijft gelijk zodra hij bestaat, anders gekozen of willekeurig.
        $slug = trim((string) ($c['slug'] ?? ''));
        $current = $existing['slug'] ?? null;
        if ($slug !== '' && $slug !== $current && !preg_match('/^[A-Za-z0-9_-]{3,40}$/', $slug)) {
            throw new InvalidArgumentException('De korte code mag alleen letters, cijfers, - en _ bevatten (3–40 tekens).');
        }
        if ($slug === '' || ($slug !== $current && slug_taken($slug, $existing['id'] ?? null))) {
            if ($slug !== '' && empty($c['slug_auto'])) {
                throw new InvalidArgumentException('Deze korte code is al in gebruik. Kies een andere.');
            }
            $slug = new_slug();
        }
        $v['slug'] = $slug;

        // Bestemming
        $target = (string) ($c['target'] ?? '');
        if (strlen($target) > MAX_PAYLOAD * 2) {
            throw new InvalidArgumentException('De inhoud is te lang.');
        }
        if (in_array($type, REDIRECT_TYPES, true) && !is_web_url($target)) {
            throw new InvalidArgumentException('Vul een geldig webadres in (beginnend met http:// of https://).');
        }
        if ($type === 'file' && !owns_upload($data['file'] ?? null)) {
            throw new InvalidArgumentException('Upload eerst een bestand.');
        }
        if ($type === 'links') {
            $links = [];
            foreach ((array) ($data['links'] ?? []) as $l) {
                $url = trim((string) ($l['url'] ?? ''));
                if ($url === '') {
                    continue;
                }
                if (!is_web_url($url) && !preg_match('/^(mailto|tel):[^\s]{1,500}$/i', $url)) {
                    throw new InvalidArgumentException('Ongeldige link: ' . mb_substr($url, 0, 60));
                }
                $links[] = ['label' => mb_substr(trim((string) ($l['label'] ?? '')), 0, 100), 'url' => $url];
            }
            if (!$links) {
                throw new InvalidArgumentException('Voeg minstens één link toe.');
            }
            $data['links'] = array_slice($links, 0, 50);
        }
        if (!in_array($type, ['links', 'file'], true) && $target === '') {
            throw new InvalidArgumentException('De QR-code heeft geen inhoud.');
        }
        $v['target'] = $target;

        $exp = (string) ($c['expires_at'] ?? '');
        $v['expires_at'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp) && checkdate((int) substr($exp, 5, 2), (int) substr($exp, 8, 2), (int) substr($exp, 0, 4)) ? $exp : null;
        $fb = trim((string) ($c['fallback_url'] ?? ''));
        if ($fb !== '' && !is_web_url($fb)) {
            throw new InvalidArgumentException('De alternatieve link moet beginnen met http:// of https://.');
        }
        $v['fallback_url'] = $fb;
        $payload = short_url($slug);
    } else {
        $payload = (string) ($c['payload'] ?? '');
        if ($payload === '') {
            throw new InvalidArgumentException('De QR-code heeft geen inhoud.');
        }
    }
    if (strlen($payload) > MAX_PAYLOAD) {
        throw new InvalidArgumentException('De inhoud is te lang voor een QR-code.');
    }
    $v['payload'] = $payload;
    $v['data'] = json_encode($data ?: new stdClass(), JSON_FLAGS);
    if (strlen($v['data']) > MAX_STYLE) {
        throw new InvalidArgumentException('De inhoud is te groot.');
    }

    $name = trim((string) ($c['name'] ?? ''));
    $v['name'] = mb_substr($name !== '' ? $name : mb_substr($payload, 0, 60), 0, 200);
    return $v;
}

const COLS = ['name', 'type', 'mode', 'data', 'payload', 'style', 'tags', 'notes', 'favorite', 'slug', 'target', 'is_active', 'expires_at', 'fallback_url'];

function insert_code(array $v, ?string $created = null): string
{
    $id = uuid();
    $cols = implode(', ', COLS);
    $params = implode(', ', array_map(fn ($c) => ':' . $c, COLS));
    $st = db()->prepare("INSERT INTO codes (id, user_id, $cols, created_at, updated_at) VALUES (:id, :uid, $params, :c, :u)");
    $st->execute(array_intersect_key($v, array_flip(COLS)) + ['id' => $id, 'uid' => uid(), 'c' => $created ?? local_now(), 'u' => local_now()]);
    return $id;
}

function select_sql(string $where = '1=1'): string
{
    return "SELECT c.*, (SELECT COUNT(*) FROM scans s WHERE s.code_id = c.id) AS scans,
                   (SELECT MAX(scanned_at) FROM scans s WHERE s.code_id = c.id) AS last_scan
            FROM codes c WHERE c.user_id = :uid AND ($where)";
}

/** Haalt een code van de ingelogde gebruiker op; codes van anderen bestaan niet. */
function get_code(mixed $id): array
{
    if (!is_uuid($id)) {
        json_out(['error' => 'QR-code niet gevonden.'], 404);
    }
    $st = db()->prepare(select_sql('c.id = :id'));
    $st->execute(['uid' => uid(), 'id' => $id]);
    $r = $st->fetch();
    if (!$r) {
        json_out(['error' => 'QR-code niet gevonden.'], 404);
    }
    return $r;
}

function ids_from(mixed $ids): array
{
    return array_values(array_unique(array_filter(is_array($ids) ? $ids : [$ids], 'is_uuid')));
}

function require_post(): void
{
    global $method;
    if ($method !== 'POST') {
        json_out(['error' => 'POST vereist.'], 405);
    }
}

/** Ruimt uploads op die na een dag nog steeds niet aan een code hangen (bijv. upload zonder opslaan). */
function cleanup_orphan_files(): void
{
    $st = db()->prepare("SELECT f.stored_name FROM files f
        WHERE f.user_id = ? AND f.created_at < ?
          AND NOT EXISTS (SELECT 1 FROM codes c WHERE c.user_id = f.user_id AND c.type = 'file'
                          AND JSON_UNQUOTE(JSON_EXTRACT(c.data, '$.file')) = f.stored_name)");
    $st->execute([uid(), date('Y-m-d H:i:s', time() - 86400)]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $f) {
        delete_file_record((string) $f);
    }
}

/** Maakt een eigen kopie van een geüpload bestand (telt mee voor de opslag). */
function copy_upload(string $src): string
{
    if (!owns_upload($src)) {
        throw new InvalidArgumentException('Het bestand van deze code bestaat niet meer.');
    }
    $st = db()->prepare('SELECT * FROM files WHERE stored_name = ?');
    $st->execute([$src]);
    $file = $st->fetch();
    if (storage_used(uid()) + (int) $file['size'] > upload_quota_bytes()) {
        throw new InvalidArgumentException('Je opslag is vol. Verwijder eerst oude bestanden of codes.');
    }
    $copy = bin2hex(random_bytes(16)) . '.' . pathinfo($src, PATHINFO_EXTENSION);
    if (!copy(uploads_dir() . '/' . $src, uploads_dir() . '/' . $copy)) {
        throw new RuntimeException('Bestand kopiëren mislukt.');
    }
    db()->prepare('INSERT INTO files (id, user_id, stored_name, original_name, mime, size, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([uuid(), uid(), $copy, $file['original_name'], $file['mime'], $file['size'], local_now()]);
    return $copy;
}

function too_big_message(): string
{
    return 'Het bestand is te groot (max. ' . str_replace('.', ',', (string) round(max_upload_bytes() / 1048576, 1)) . ' MB).';
}

try {
    switch ($action) {
        case 'list':
            $st = db()->prepare(select_sql() . ' ORDER BY c.updated_at DESC, c.id DESC');
            $st->execute(['uid' => uid()]);
            json_out(array_map('row_out', $st->fetchAll()));

        case 'get':
            json_out(row_out(get_code($_GET['id'] ?? '')));

        case 'save':
            require_post();
            $id = $in['id'] ?? null;
            $existing = $id ? get_code($id) : null;
            $v = validate_code($in, $existing);
            if ($existing) {
                $oldFile = file_of($existing);
                if ($oldFile !== null && $oldFile !== file_of($v)) {
                    delete_file_record($oldFile); // bestand vervangen of type gewijzigd
                }
                $cols = array_diff(COLS, ['favorite']);
                $set = implode(', ', array_map(fn ($c) => "$c = :$c", $cols));
                $st = db()->prepare("UPDATE codes SET $set, updated_at = :u WHERE id = :id AND user_id = :uid");
                $st->execute(array_intersect_key($v, array_flip($cols)) + ['u' => local_now(), 'id' => $existing['id'], 'uid' => uid()]);
                $id = $existing['id'];
            } else {
                $id = insert_code($v);
            }
            json_out(row_out(get_code($id)));

        case 'save_many':
            require_post();
            $items = $in['items'] ?? [];
            if (!is_array($items) || count($items) > MAX_CODES_PER_REQUEST) {
                json_out(['error' => 'Ongeldige lijst (max. ' . MAX_CODES_PER_REQUEST . ').'], 400);
            }
            $pdo = db();
            $pdo->beginTransaction();
            $ids = [];
            foreach ($items as $item) {
                $ids[] = insert_code(validate_code(is_array($item) ? $item : []));
            }
            $pdo->commit();
            json_out(['ids' => $ids]);

        case 'delete':
            require_post();
            $ids = ids_from($in['ids'] ?? []);
            $deleted = 0;
            if ($ids) {
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $st = db()->prepare("SELECT * FROM codes WHERE user_id = ? AND id IN ($ph)");
                $st->execute([uid(), ...$ids]);
                $rows = $st->fetchAll();
                $st = db()->prepare("DELETE FROM codes WHERE user_id = ? AND id IN ($ph)");
                $st->execute([uid(), ...$ids]);
                $deleted = $st->rowCount();
                foreach ($rows as $r) {
                    if ($f = file_of($r)) {
                        delete_file_record($f);
                    }
                }
            }
            json_out(['deleted' => $deleted]);

        case 'duplicate':
            require_post();
            $r = get_code($in['id'] ?? '');
            $v = array_intersect_key($r, array_flip(COLS));
            $v['name'] = mb_substr($v['name'] . ' (kopie)', 0, 200);
            $v['favorite'] = 0;
            if ($v['mode'] === 'dynamic') {
                $v['slug'] = new_slug();
                $v['payload'] = short_url($v['slug']);
                if (($src = file_of($r)) !== null) {
                    $data = json_decode($r['data'], true);
                    $data['file'] = copy_upload($src);
                    $v['data'] = json_encode($data, JSON_FLAGS);
                }
            } else {
                $v['slug'] = null;
            }
            json_out(row_out(get_code(insert_code($v))));

        case 'favorite':
            require_post();
            $r = get_code($in['id'] ?? '');
            db()->prepare('UPDATE codes SET favorite = ? WHERE id = ? AND user_id = ?')->execute([!empty($in['value']) ? 1 : 0, $r['id'], uid()]);
            json_out(['ok' => true]);

        case 'set_active':
            require_post();
            $r = get_code($in['id'] ?? '');
            db()->prepare('UPDATE codes SET is_active = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                ->execute([!empty($in['value']) ? 1 : 0, local_now(), $r['id'], uid()]);
            json_out(row_out(get_code($r['id'])));

        case 'upload':
            require_post();
            check_csrf();
            $f = $_FILES['file'] ?? null;
            if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
                json_out(['error' => in_array($err, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? too_big_message() : 'Uploaden mislukt.'], 400);
            }
            if ($f['size'] > max_upload_bytes()) {
                json_out(['error' => too_big_message()], 400);
            }
            cleanup_orphan_files();
            if (storage_used(uid()) + (int) $f['size'] > upload_quota_bytes()) {
                json_out(['error' => 'Je opslag is vol (' . (int) cfg('upload_quota_mb') . ' MB). Verwijder eerst oude bestanden of codes.'], 400);
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            $ext = UPLOAD_TYPES[$mime] ?? null;
            if (!$ext) {
                json_out(['error' => 'Alleen PDF, PNG, JPG, GIF of WebP is toegestaan.'], 400);
            }
            $name = bin2hex(random_bytes(16)) . '.' . $ext;
            if (!move_uploaded_file($f['tmp_name'], uploads_dir() . '/' . $name)) {
                json_out(['error' => 'Opslaan van het bestand mislukt.'], 500);
            }
            $original = mb_substr(basename((string) $f['name']), 0, 150);
            db()->prepare('INSERT INTO files (id, user_id, stored_name, original_name, mime, size, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([uuid(), uid(), $name, $original, $mime, (int) $f['size'], local_now()]);
            json_out(['file' => $name, 'name' => $original, 'mime' => $mime, 'size' => (int) $f['size']]);

        case 'stats':
            $id = $_GET['id'] ?? '';
            $code = $id !== '' ? get_code($id) : null;
            $days = max(7, min(365, (int) ($_GET['days'] ?? 30)));
            $from = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
            $today = date('Y-m-d 00:00:00');
            $week = date('Y-m-d 00:00:00', strtotime('-6 days'));
            $w = $code ? 'c.user_id = :uid AND s.code_id = :id' : 'c.user_id = :uid';
            $p = $code ? ['uid' => uid(), 'id' => $code['id']] : ['uid' => uid()];
            $q = function (string $sql, array $extra = []) use ($p) {
                $st = db()->prepare($sql);
                $st->execute($p + $extra);
                return $st;
            };
            $from_scans = 'FROM scans s JOIN codes c ON c.id = s.code_id';

            $totals = $q("SELECT COUNT(*) AS total,
                                 COUNT(DISTINCT CASE WHEN s.scanned_at >= :from1 THEN CONCAT(s.visitor, DATE(s.scanned_at)) END) AS uniq,
                                 COALESCE(SUM(s.scanned_at >= :today), 0) AS today, COALESCE(SUM(s.scanned_at >= :week), 0) AS week,
                                 COALESCE(SUM(s.scanned_at >= :from2), 0) AS period, MAX(s.scanned_at) AS last
                          $from_scans WHERE $w", ['today' => $today, 'week' => $week, 'from1' => $from, 'from2' => $from])->fetch();
            $daily = $q("SELECT DATE_FORMAT(s.scanned_at, '%Y-%m-%d') AS d, COUNT(*) AS n $from_scans
                         WHERE $w AND s.scanned_at >= :from GROUP BY d ORDER BY d", ['from' => $from])->fetchAll(PDO::FETCH_KEY_PAIR);
            $breakdown = [];
            foreach (['device', 'os', 'browser'] as $col) {
                $breakdown[$col] = array_map(fn ($r) => ['k' => $r['k'], 'n' => (int) $r['n']],
                    $q("SELECT s.$col AS k, COUNT(*) AS n $from_scans WHERE $w AND s.scanned_at >= :from
                        GROUP BY s.$col ORDER BY n DESC", ['from' => $from])->fetchAll());
            }
            $hours = $q("SELECT HOUR(s.scanned_at) AS h, COUNT(*) AS n $from_scans
                         WHERE $w AND s.scanned_at >= :from GROUP BY h", ['from' => $from])->fetchAll(PDO::FETCH_KEY_PAIR);
            $recent = $q("SELECT s.scanned_at, s.device, s.os, s.browser, s.lang, c.id AS code_id, c.name
                          $from_scans WHERE $w ORDER BY s.scanned_at DESC, s.id DESC LIMIT 25")->fetchAll();
            $top = [];
            if (!$code) {
                $st = db()->prepare("SELECT c.id, c.name, c.type, c.is_active AS active, c.expires_at,
                        (SELECT COUNT(*) FROM scans s WHERE s.code_id = c.id) AS total,
                        (SELECT COUNT(*) FROM scans s WHERE s.code_id = c.id AND s.scanned_at >= :from) AS period,
                        (SELECT MAX(scanned_at) FROM scans s WHERE s.code_id = c.id) AS last
                    FROM codes c WHERE c.user_id = :uid AND c.mode = 'dynamic' ORDER BY period DESC, total DESC, c.name LIMIT 50");
                $st->execute(['uid' => uid(), 'from' => $from]);
                $top = array_map(fn ($r) => ['total' => (int) $r['total'], 'period' => (int) $r['period'], 'active' => (int) $r['active']] + $r, $st->fetchAll());
            }

            $series = [];
            for ($i = $days - 1; $i >= 0; $i--) {
                $d = date('Y-m-d', strtotime("-$i days"));
                $series[] = ['date' => $d, 'n' => (int) ($daily[$d] ?? 0)];
            }
            json_out([
                'days'      => $days,
                'totals'    => array_map(fn ($v) => $v === null ? null : (is_numeric($v) ? (int) $v : $v), $totals),
                'series'    => $series,
                'hours'     => array_map(fn ($h) => (int) ($hours[$h] ?? 0), range(0, 23)),
                'breakdown' => $breakdown,
                'recent'    => $recent,
                'top'       => $top,
            ]);

        case 'scans_csv':
            $id = $_GET['id'] ?? '';
            $code = $id !== '' ? get_code($id) : null;
            $st = db()->prepare('SELECT s.scanned_at, c.name, c.slug, s.device, s.os, s.browser, s.lang
                                 FROM scans s JOIN codes c ON c.id = s.code_id
                                 WHERE c.user_id = ?' . ($code ? ' AND s.code_id = ?' : '') . ' ORDER BY s.scanned_at, s.id');
            $st->execute($code ? [uid(), $code['id']] : [uid()]);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="qr-scans-' . date('Y-m-d') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM, zodat Excel UTF-8 herkent
            fputcsv($out, ['Tijdstip', 'Code', 'Korte code', 'Apparaat', 'Besturingssysteem', 'Browser', 'Taal'], ';', '"', '');
            while ($r = $st->fetch(PDO::FETCH_NUM)) {
                // Formules in Excel voorkomen (CSV-injectie)
                $r = array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v, $r);
                fputcsv($out, $r, ';', '"', '');
            }
            exit;

        case 'settings':
            $st = db()->prepare('SELECT skey, value FROM user_settings WHERE user_id = ?');
            $st->execute([uid()]);
            $out = [];
            foreach ($st->fetchAll() as $r) {
                if (in_array($r['skey'], SETTING_KEYS, true)) {
                    $out[$r['skey']] = json_decode($r['value'], true);
                }
            }
            json_out((object) $out);

        case 'settings_save':
            require_post();
            $key = (string) ($in['key'] ?? '');
            if (!in_array($key, SETTING_KEYS, true)) {
                json_out(['error' => 'Onbekende instelling.'], 400);
            }
            $value = json_encode($in['value'] ?? null, JSON_FLAGS);
            if (strlen($value) > MAX_STYLE) {
                json_out(['error' => 'Instelling is te groot.'], 400);
            }
            db()->prepare('INSERT INTO user_settings (user_id, skey, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
                ->execute([uid(), $key, $value]);
            json_out(['ok' => true]);

        case 'export':
            $st = db()->prepare(select_sql() . ' ORDER BY c.created_at, c.id');
            $st->execute(['uid' => uid()]);
            $rows = array_map('row_out', $st->fetchAll());
            header('Content-Disposition: attachment; filename="qr-studio-backup-' . date('Y-m-d') . '.json"');
            json_out(['app' => 'qr-studio', 'version' => 3, 'exported_at' => date('c'), 'codes' => $rows]);

        case 'import':
            require_post();
            $codes = $in['codes'] ?? null;
            if (!is_array($codes) || count($codes) > MAX_CODES_PER_REQUEST) {
                json_out(['error' => 'Dit is geen geldige QR Studio-back-up (max. ' . MAX_CODES_PER_REQUEST . ' codes).'], 400);
            }
            $pdo = db();
            $pdo->beginTransaction();
            $n = 0;
            $skipped = 0;
            foreach ($codes as $c) {
                if (!is_array($c)) {
                    continue;
                }
                // Bestanden zitten niet in de back-up: zulke codes overslaan als het bestand niet van jou is.
                if (($c['type'] ?? '') === 'file' && !owns_upload($c['data']['file'] ?? null)) {
                    $skipped++;
                    continue;
                }
                // Een gekopieerde code krijgt altijd een nieuw id; is de korte code al bezet, dan een nieuwe.
                unset($c['id']);
                $c['slug_auto'] = true;
                if (($c['type'] ?? '') === 'file') {
                    $c['data']['file'] = copy_upload($c['data']['file']); // nooit één bestand delen tussen codes
                }
                $created = isset($c['created_at']) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $c['created_at'])
                    ? $c['created_at'] : null;
                insert_code(validate_code($c), $created);
                $n++;
            }
            $pdo->commit();
            json_out(['imported' => $n, 'skipped' => $skipped]);

        default:
            json_out(['error' => 'Onbekende actie.'], 404);
    }
} catch (InvalidArgumentException $ex) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    json_out(['error' => $ex->getMessage()], 422);
} catch (Throwable $ex) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    error_log('QR Studio: ' . $ex->getMessage());
    json_out(['error' => 'Er ging iets mis op de server.'], 500);
}
