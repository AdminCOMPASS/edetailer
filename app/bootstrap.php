<?php
declare(strict_types=1);

const COMPASS_ROOT = __DIR__ . '/..';

$configFile = COMPASS_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "COMPASS E-Detailer is not configured. Copy config/config.example.php to config/config.php and update the database and APP_KEY settings.\n";
    exit;
}

/** @var array<string,mixed> $GLOBALS['COMPASS_CONFIG'] */
$GLOBALS['COMPASS_CONFIG'] = require $configFile;
date_default_timezone_set((string) config('app.timezone', 'UTC'));

function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['COMPASS_CONFIG'] ?? [];
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $db = (array) config('database', []);
    $pdo = new PDO(
        (string) ($db['dsn'] ?? ''),
        (string) ($db['username'] ?? ''),
        (string) ($db['password'] ?? ''),
        (array) ($db['options'] ?? [])
    );
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

function utc_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function db_to_iso(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    $timestamp = strtotime($value . ' UTC');
    return $timestamp === false ? null : gmdate('c', $timestamp);
}

function iso_to_db(null|string $value): ?string
{
    if ($value === null || trim($value) === '') {
        return null;
    }
    $timestamp = strtotime($value);
    if ($timestamp === false) {
        throw new HttpError(400, 'Invalid date or time value.');
    }
    return gmdate('Y-m-d H:i:s', $timestamp);
}

final class HttpError extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((bool) config('app.trust_proxy_headers', true)) {
        $proto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        return $proto === 'https';
    }
    return false;
}

function security_headers(): void
{
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
    header('Cache-Control: no-store');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function json_response(array $payload, int $status = 200): never
{
    security_headers();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function text_response(string $body, int $status = 200, string $contentType = 'text/plain; charset=utf-8'): never
{
    security_headers();
    http_response_code($status);
    header('Content-Type: ' . $contentType);
    echo $body;
    exit;
}

function redirect_to(string $location, int $status = 302): never
{
    security_headers();
    http_response_code($status);
    header('Location: ' . $location);
    exit;
}

function json_body(): array
{
    $max = (int) config('app.max_json_bytes', 2500000);
    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > $max) {
        throw new HttpError(413, 'Request body is too large.');
    }
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    if (strlen($raw) > $max) {
        throw new HttpError(413, 'Request body is too large.');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new HttpError(400, 'Invalid JSON request body.');
    }
    return $decoded;
}

function request_ip(): string
{
    if ((bool) config('app.trust_proxy_headers', true)) {
        $forwarded = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        if ($forwarded !== '') {
            return substr($forwarded, 0, 64);
        }
    }
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
}

function user_agent(): string
{
    return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
}

function normalize_username(mixed $value): string
{
    return strtolower(trim((string) $value));
}

function valid_username(string $value): bool
{
    return preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/', $value) === 1;
}

function password_issue(string $password): string
{
    $length = strlen($password);
    if ($length < 12) {
        return 'Password must be at least 12 characters.';
    }
    if ($length > 128) {
        return 'Password must be no longer than 128 characters.';
    }
    if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password must contain uppercase, lowercase, number, and symbol characters.';
    }
    return '';
}

function secure_password_hash(string $password): string
{
    $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    $hash = password_hash($password, $algorithm);
    if (!is_string($hash)) {
        throw new RuntimeException('Password hashing failed.');
    }
    return $hash;
}

function random_password(): string
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnopqrstuvwxyz';
    $numbers = '23456789';
    $symbols = '!@#$%*?';
    $all = $upper . $lower . $numbers . $symbols;
    $pick = static fn(string $chars): string => $chars[random_int(0, strlen($chars) - 1)];
    $chars = [$pick($upper), $pick($lower), $pick($numbers), $pick($symbols)];
    for ($i = 0; $i < 12; $i++) {
        $chars[] = $pick($all);
    }
    shuffle($chars);
    return implode('', $chars);
}

function user_public(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'username' => (string) $row['username'],
        'displayName' => (string) $row['display_name'],
        'email' => (string) ($row['email'] ?? ''),
        'role' => (string) $row['role'],
        'active' => (bool) $row['active'],
        'mustChangePassword' => (bool) $row['must_change_password'],
        'expiresAt' => db_to_iso($row['expires_at'] ?? null),
        'lockedUntil' => db_to_iso($row['locked_until'] ?? null),
        'createdAt' => db_to_iso($row['created_at'] ?? null),
        'updatedAt' => db_to_iso($row['updated_at'] ?? null),
    ];
}

function audit(string $action, ?array $auth = null, ?int $targetUserId = null, ?int $targetVisitId = null, string $details = ''): void
{
    $stmt = db()->prepare('INSERT INTO audit_logs(user_id,username,action,target_user_id,target_visit_id,details,ip_address,user_agent,created_at) VALUES(?,?,?,?,?,?,?,?,?)');
    $stmt->execute([
        $auth['user']['id'] ?? null,
        $auth['user']['username'] ?? '',
        $action,
        $targetUserId,
        $targetVisitId,
        substr($details, 0, 5000),
        request_ip(),
        user_agent(),
        utc_now(),
    ]);
}

function session_cookie(string $token, int $maxAge): void
{
    setcookie((string) config('app.cookie_name', 'compass_edetailer_session'), $token, [
        'expires' => time() + $maxAge,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clear_session_cookie(): void
{
    setcookie((string) config('app.cookie_name', 'compass_edetailer_session'), '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function token_hash(string $token): string
{
    $key = (string) config('app.app_key', '');
    if (strlen($key) < 32 || str_starts_with($key, 'CHANGE_THIS')) {
        throw new RuntimeException('APP_KEY must be changed to a random secret containing at least 32 characters.');
    }
    return hash_hmac('sha256', $token, $key);
}

function create_auth_session(int $userId): string
{
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $csrf = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    $now = utc_now();
    $ttl = max(1, (int) config('app.session_ttl_hours', 8)) * 3600;
    $expires = gmdate('Y-m-d H:i:s', time() + $ttl);
    $stmt = db()->prepare('INSERT INTO user_sessions(token_hash,user_id,csrf_token,created_at,last_seen_at,expires_at,ip_address,user_agent) VALUES(?,?,?,?,?,?,?,?)');
    $stmt->execute([token_hash($token), $userId, $csrf, $now, $now, $expires, request_ip(), user_agent()]);
    session_cookie($token, $ttl);
    return $csrf;
}

function current_auth(): ?array
{
    $cookieName = (string) config('app.cookie_name', 'compass_edetailer_session');
    $token = (string) ($_COOKIE[$cookieName] ?? '');
    if ($token === '') {
        return null;
    }
    $stmt = db()->prepare("SELECT s.token_hash,s.user_id,s.csrf_token,s.created_at AS session_created_at,s.last_seen_at,s.expires_at AS session_expires_at,
        u.id,u.username,u.display_name,u.email,u.role,u.active,u.must_change_password,u.expires_at,u.locked_until,u.created_at,u.updated_at
        FROM user_sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? LIMIT 1");
    $stmt->execute([token_hash($token)]);
    $row = $stmt->fetch();
    if (!$row) {
        clear_session_cookie();
        return null;
    }
    $now = time();
    $sessionExpires = strtotime((string) $row['session_expires_at'] . ' UTC') ?: 0;
    $lastSeen = strtotime((string) $row['last_seen_at'] . ' UTC') ?: 0;
    $idleSeconds = max(1, (int) config('app.idle_timeout_minutes', 30)) * 60;
    $accountExpires = $row['expires_at'] ? (strtotime((string) $row['expires_at'] . ' UTC') ?: 0) : null;
    $invalid = $sessionExpires <= $now || $lastSeen <= $now - $idleSeconds || !(bool) $row['active'] || ($accountExpires !== null && $accountExpires <= $now);
    if ($invalid) {
        $delete = db()->prepare('DELETE FROM user_sessions WHERE token_hash=?');
        $delete->execute([(string) $row['token_hash']]);
        clear_session_cookie();
        return null;
    }
    if ($now - $lastSeen > 60) {
        $update = db()->prepare('UPDATE user_sessions SET last_seen_at=? WHERE token_hash=?');
        $update->execute([utc_now(), (string) $row['token_hash']]);
    }
    $publicUser = user_public($row);
    $auth = [
        'tokenHash' => (string) $row['token_hash'],
        'csrfToken' => (string) $row['csrf_token'],
        'user' => $publicUser,
    ];
    $auth['user']['scopeLabel'] = function_exists('scope_label_for_auth') ? scope_label_for_auth($auth) : 'Assigned access';
    return $auth;
}

function require_auth(?string $role = null, bool $api = true): array
{
    $auth = current_auth();
    if (!$auth) {
        if ($api) {
            json_response(['error' => 'Authentication required.'], 401);
        }
        redirect_to('/login');
    }
    if ($role !== null && $auth['user']['role'] !== $role) {
        if ($api) {
            json_response(['error' => 'Administrator access required.'], 403);
        }
        text_response('Access denied.', 403);
    }
    return $auth;
}

function require_password_ready(array $auth, bool $api = true): void
{
    if (!(bool) $auth['user']['mustChangePassword']) {
        return;
    }
    if ($api) {
        json_response(['error' => 'Password change required.', 'mustChangePassword' => true], 428);
    }
    redirect_to('/change-password');
}

function require_csrf(array $auth): void
{
    $provided = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($provided === '' || !hash_equals((string) $auth['csrfToken'], $provided)) {
        throw new HttpError(403, 'Invalid CSRF token.');
    }
}

function invalidate_user_sessions(int $userId): void
{
    $stmt = db()->prepare('DELETE FROM user_sessions WHERE user_id=?');
    $stmt->execute([$userId]);
}

function cleanup_expired_data(): void
{
    if (random_int(1, 100) !== 1) {
        return;
    }
    $idleCutoff = gmdate('Y-m-d H:i:s', time() - max(1, (int) config('app.idle_timeout_minutes', 30)) * 60);
    $stmt = db()->prepare('DELETE FROM user_sessions WHERE expires_at<=? OR last_seen_at<=?');
    $stmt->execute([utc_now(), $idleCutoff]);
    $stmt = db()->prepare('DELETE FROM login_ip_limits WHERE updated_at<?');
    $stmt->execute([gmdate('Y-m-d H:i:s', time() - 86400)]);
}

function login_rate_limited(): bool
{
    $ipHash = hash('sha256', request_ip());
    $windowSeconds = 15 * 60;
    $now = utc_now();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT window_started_at,attempt_count FROM login_ip_limits WHERE ip_hash=? FOR UPDATE');
        $stmt->execute([$ipHash]);
        $row = $stmt->fetch();
        if (!$row) {
            $insert = $pdo->prepare('INSERT INTO login_ip_limits(ip_hash,window_started_at,attempt_count,updated_at) VALUES(?,?,1,?)');
            $insert->execute([$ipHash, $now, $now]);
            $pdo->commit();
            return false;
        }
        $start = strtotime((string) $row['window_started_at'] . ' UTC') ?: 0;
        if (time() - $start > $windowSeconds) {
            $update = $pdo->prepare('UPDATE login_ip_limits SET window_started_at=?,attempt_count=1,updated_at=? WHERE ip_hash=?');
            $update->execute([$now, $now, $ipHash]);
            $pdo->commit();
            return false;
        }
        $count = (int) $row['attempt_count'] + 1;
        $update = $pdo->prepare('UPDATE login_ip_limits SET attempt_count=?,updated_at=? WHERE ip_hash=?');
        $update->execute([$count, $now, $ipHash]);
        $pdo->commit();
        return $count > 30;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function count_active_admins(int $excludingId = 0): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1 AND id<>? AND (expires_at IS NULL OR expires_at>?)");
    $stmt->execute([$excludingId, utc_now()]);
    return (int) $stmt->fetchColumn();
}

function visit_accessible(array $auth, int $visitId, bool $forUpdate = false): array
{
    $stmt = db()->prepare('SELECT * FROM visit_records WHERE id=? AND deleted_at IS NULL LIMIT 1');
    $stmt->execute([$visitId]);
    $visit = $stmt->fetch();
    if (!$visit) {
        throw new HttpError(404, 'Visit record not found.');
    }
    $isAdmin = $auth['user']['role'] === 'admin';
    $isOwner = (int) $visit['owner_user_id'] === (int) $auth['user']['id'];
    $canView = $isAdmin || $isOwner || (($visit['owner_user_id'] ?? null) !== null && can_view_user($auth, (int) $visit['owner_user_id']));
    if (!$canView) {
        throw new HttpError(403, 'You do not have permission to access this visit record.');
    }
    if ($forUpdate && !$isAdmin && !$isOwner) {
        throw new HttpError(403, 'Managers may review subordinate client records but only the account owner or system administrator may edit them.');
    }
    if ($forUpdate && $auth['user']['role'] === 'presenter') {
        throw new HttpError(403, 'Presenter accounts have read-only access.');
    }
    return $visit;
}

function extract_billing_totals(array $state): array
{
    $summary = isset($state['_billingSummary']) && is_array($state['_billingSummary']) ? $state['_billingSummary'] : [];
    return [
        max(0, (float) ($summary['PHP'] ?? 0)),
        max(0, (float) ($summary['USD'] ?? 0)),
    ];
}

function extract_visit_metadata(array $state): array
{
    $client = isset($state['client']) && is_array($state['client']) ? $state['client'] : [];
    $company = trim((string) ($client['company'] ?? ''));
    $representative = trim((string) ($client['representative'] ?? ''));
    $visitDate = trim((string) ($client['date'] ?? ''));
    if ($visitDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $visitDate) !== 1) {
        $visitDate = '';
    }
    return [$company, $representative, $visitDate !== '' ? $visitDate : null];
}

require_once __DIR__ . '/hierarchy.php';

cleanup_expired_data();
