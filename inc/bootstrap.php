<?php
declare(strict_types=1);

$CONFIG = require __DIR__ . '/config.php';
date_default_timezone_set((string) ($CONFIG['timezone'] ?? 'Europe/Amsterdam'));

session_name('qrstudio');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: SAMEORIGIN');

const SCHEMA_VERSION = 1;

function cfg(string $key): mixed
{
    global $CONFIG;
    return $CONFIG[$key] ?? null;
}

// ---------------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------------

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = (array) cfg('db');
    $charset = $c['charset'] ?? 'utf8mb4';
    $dsn = !empty($c['socket'])
        ? "mysql:unix_socket={$c['socket']};dbname={$c['name']};charset={$charset}"
        : "mysql:host={$c['host']};port=" . (int) ($c['port'] ?? 3306) . ";dbname={$c['name']};charset={$charset}";
    try {
        $pdo = new PDO($dsn, (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        error_log('QR Studio database: ' . $e->getMessage());
        http_response_code(503);
        fatal_error('Geen verbinding met de database', 'Controleer de database-instellingen in inc/config.local.php.');
    }
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    ensure_schema($pdo);
    return $pdo;
}

/** Maakt de tabellen aan bij de eerste start vanuit database.sql. */
function ensure_schema(PDO $pdo): void
{
    try {
        $version = (int) json_decode((string) $pdo->query("SELECT value FROM app_settings WHERE skey = 'schema_version'")->fetchColumn());
    } catch (PDOException $e) {
        $version = 0;
    }
    if ($version >= SCHEMA_VERSION) {
        return;
    }
    $sql = (string) file_get_contents(__DIR__ . '/../database.sql');
    $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $pdo->exec($statement);
    }
}

/** UUID versie 7: tijdgeordend, dus vriendelijk voor indexen. */
function uuid(): string
{
    $b = substr(pack('J', (int) floor(microtime(true) * 1000)), 2, 6) . random_bytes(10);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x70);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function is_uuid(mixed $v): bool
{
    return is_string($v) && (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $v);
}

/** Lokale tijd (volgens config 'timezone') als 'Y-m-d H:i:s'. */
function local_now(): string
{
    return date('Y-m-d H:i:s');
}

function app_setting(string $key, mixed $default = null): mixed
{
    $st = db()->prepare('SELECT value FROM app_settings WHERE skey = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $default : json_decode((string) $v, true);
}

function set_app_setting(string $key, mixed $value): void
{
    db()->prepare('INSERT INTO app_settings (skey, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')
        ->execute([$key, json_encode($value)]);
}

// ---------------------------------------------------------------------------
// Adressen en bestanden
// ---------------------------------------------------------------------------

/** Basisadres van de app (zonder slash op het eind), voor dynamische links. */
function public_base(): string
{
    $url = (string) cfg('public_url');
    if ($url !== '') {
        return rtrim($url, '/');
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

/** Korte link van een dynamische code. */
function short_url(string $slug): string
{
    return public_base() . '/r.php?c=' . $slug;
}

function uploads_dir(): string
{
    $dir = __DIR__ . '/../data/uploads';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir;
}

/** Max. uploadgrootte per bestand in bytes (config én php.ini). */
function max_upload_bytes(): int
{
    $toBytes = static function (string $v): int {
        $v = trim($v);
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
    };
    $limits = [(int) cfg('max_upload_mb') << 20, $toBytes((string) ini_get('upload_max_filesize')), $toBytes((string) ini_get('post_max_size'))];
    return min(array_filter($limits, fn ($l) => $l > 0) ?: [2 << 20]);
}

/** Totale opslag per gebruiker in bytes. */
function upload_quota_bytes(): int
{
    return max(1, (int) cfg('upload_quota_mb')) << 20;
}

function format_bytes(int $b): string
{
    if ($b < 1024) {
        return $b . ' B';
    }
    if ($b < 1 << 20) {
        return number_format($b / 1024, 0, ',', '.') . ' kB';
    }
    return number_format($b / (1 << 20), 1, ',', '.') . ' MB';
}

function storage_used(string $userId): int
{
    $st = db()->prepare('SELECT COALESCE(SUM(size), 0) FROM files WHERE user_id = ?');
    $st->execute([$userId]);
    return (int) $st->fetchColumn();
}

/** Verwijdert een geüpload bestand (record + bestand op schijf). */
function delete_file_record(string $storedName): void
{
    if (preg_match('/^[a-f0-9]{32}\.(pdf|png|jpg|gif|webp)$/', $storedName)) {
        @unlink(uploads_dir() . '/' . $storedName);
    }
    db()->prepare('DELETE FROM files WHERE stored_name = ?')->execute([$storedName]);
}

/** Verwijdert een gebruiker met al zijn gegevens, inclusief bestanden op schijf. */
function delete_user(string $userId): void
{
    $st = db()->prepare('SELECT stored_name FROM files WHERE user_id = ?');
    $st->execute([$userId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $f) {
        delete_file_record((string) $f);
    }
    // Codes, scans en instellingen verdwijnen via ON DELETE CASCADE.
    db()->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);
}

// ---------------------------------------------------------------------------
// Accounts en sessies
// ---------------------------------------------------------------------------

function current_user(bool $reload = false): ?array
{
    static $user = false;
    if ($user !== false && !$reload) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['uid']) && is_uuid($_SESSION['uid'])) {
        $st = db()->prepare('SELECT id, email, name, role, is_active, created_at, last_login_at FROM users WHERE id = ?');
        $st->execute([$_SESSION['uid']]);
        $row = $st->fetch();
        if ($row && (int) $row['is_active'] === 1) {
            $user = $row;
        } else {
            unset($_SESSION['uid']);
        }
    }
    return $user;
}

/** Id van de ingelogde gebruiker. */
function uid(): string
{
    return (string) (current_user()['id'] ?? '');
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function require_login(bool $api = false): array
{
    $u = current_user();
    if ($u) {
        return $u;
    }
    if ($api) {
        json_out(['error' => 'Niet ingelogd.'], 401);
    }
    $target = user_count() === 0 ? 'register.php' : 'login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? 'index.php');
    redirect($target);
}

function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        fatal_error('Geen toegang', 'Deze pagina is alleen voor beheerders.');
    }
    return $u;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $user['id'];
    unset($_SESSION['csrf']);
    db()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([local_now(), $user['id']]);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
}

function user_count(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
}

function admin_count(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
}

function registration_open(): bool
{
    return user_count() === 0 || (bool) app_setting('registration', (bool) cfg('registration'));
}

function normalize_email(string $email): string
{
    return mb_strtolower(trim($email));
}

function valid_email(string $email): bool
{
    return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/** Wachtwoordregels; geeft een foutmelding of null terug. */
function password_problem(string $pw): ?string
{
    if (mb_strlen($pw) < 8) {
        return 'Kies een wachtwoord van minimaal 8 tekens.';
    }
    if (strlen($pw) > 72) {
        return 'Kies een wachtwoord van maximaal 72 tekens.';
    }
    return null;
}

function email_taken(string $email, ?string $exceptId = null): bool
{
    $st = db()->prepare('SELECT id FROM users WHERE email = ?');
    $st->execute([normalize_email($email)]);
    $id = $st->fetchColumn();
    return $id !== false && $id !== $exceptId;
}

function create_user(string $name, string $email, string $password, string $role = 'user'): string
{
    $id = uuid();
    db()->prepare('INSERT INTO users (id, email, name, password_hash, role, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, ?)')
        ->execute([$id, normalize_email($email), mb_substr(trim($name), 0, 100), password_hash($password, PASSWORD_DEFAULT),
            $role === 'admin' ? 'admin' : 'user', local_now()]);
    return $id;
}

/** Tijdelijk wachtwoord dat makkelijk over te nemen is (geen 0/O, 1/l). */
function random_password(int $len = 12): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

// Bescherming tegen het raden van wachtwoorden: max. 8 mislukte pogingen per 15 minuten,
// per e-mailadres én per IP-adres. Het IP-adres wordt alleen gehasht opgeslagen.
const LOGIN_MAX_ATTEMPTS = 8;
const LOGIN_WINDOW = 900;

function ip_hash(): string
{
    return hash('sha256', 'qrstudio|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}

function too_many_attempts(string $email): bool
{
    $since = date('Y-m-d H:i:s', time() - LOGIN_WINDOW);
    $st = db()->prepare('SELECT (SELECT COUNT(*) FROM login_attempts WHERE email = ? AND attempted_at > ?)
                              , (SELECT COUNT(*) FROM login_attempts WHERE ip_hash = ? AND attempted_at > ?)');
    $st->execute([normalize_email($email), $since, ip_hash(), $since]);
    [$byEmail, $byIp] = $st->fetch(PDO::FETCH_NUM);
    return (int) $byEmail >= LOGIN_MAX_ATTEMPTS || (int) $byIp >= LOGIN_MAX_ATTEMPTS * 2;
}

function record_failed_attempt(string $email): void
{
    db()->prepare('INSERT INTO login_attempts (id, email, ip_hash, attempted_at) VALUES (?, ?, ?, ?)')
        ->execute([uuid(), mb_substr(normalize_email($email), 0, 190), ip_hash(), local_now()]);
    db()->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
}

function clear_attempts(string $email): void
{
    db()->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([normalize_email($email)]);
}

// ---------------------------------------------------------------------------
// Hulpfuncties
// ---------------------------------------------------------------------------

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

/** CSRF-controle voor de JSON-API. */
function check_csrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        json_out(['error' => 'Sessie verlopen, herlaad de pagina.'], 403);
    }
}

/** CSRF-controle voor gewone formulieren. */
function form_csrf_ok(): bool
{
    $t = $_POST['csrf'] ?? '';
    return is_string($t) && hash_equals(csrf_token(), $t);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Zet (met argument) of haal (zonder argument) een eenmalige melding op. */
function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

/** Alleen relatieve doorverwijzingen binnen de app (tegen open redirects). */
function safe_next(mixed $next): string
{
    $next = is_string($next) ? $next : '';
    if ($next === '' || str_contains($next, '//') || str_contains($next, '\\') || !preg_match('#^/?[A-Za-z0-9_\-./?=&%]*$#', $next)) {
        return 'index.php';
    }
    return $next;
}

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function fatal_error(string $title, string $text): never
{
    $status = http_response_code() >= 400 ? (int) http_response_code() : 500;
    if (str_ends_with((string) ($_SERVER['SCRIPT_NAME'] ?? ''), 'api.php')) {
        json_out(['error' => $title . '. ' . $text], $status);
    }
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . '</title><style>body{font:16px/1.5 system-ui,sans-serif;display:flex;min-height:100vh;align-items:center;'
        . 'justify-content:center;margin:0;background:#f5f6f8;color:#161a22}div{max-width:420px;margin:20px;padding:28px;background:#fff;'
        . 'border-radius:14px;border:1px solid #e2e5ea}h1{font-size:20px;margin:0 0 8px}p{margin:0;color:#5b6375}a{color:#4f46e5}</style>'
        . '</head><body><div><h1>' . e($title) . '</h1><p>' . e($text) . '</p></div></body></html>';
    exit;
}
