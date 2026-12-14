<?php
declare(strict_types=1);

function app_env(string $name, ?string $default = null): ?string
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header('Cache-Control: no-store, private');
}

send_security_headers();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('jfr_php_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => filter_var(app_env('APP_COOKIE_SECURE', 'true'), FILTER_VALIDATE_BOOLEAN),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function json_response(array $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        json_response(['error' => 'Method not allowed.'], 405);
    }
}

function read_json_body(): array
{
    $length = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length > 32768) {
        json_response(['error' => 'Request is too large.'], 413);
    }
    $raw = file_get_contents('php://input');
    $value = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($value)) {
        json_response(['error' => 'Invalid JSON request.'], 400);
    }
    return $value;
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $known = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || !is_string($known) || $known === '' || !hash_equals($known, $sent)) {
        json_response(['error' => 'Request verification failed. Refresh the page and retry.'], 403);
    }
}

function db(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = app_env('DB_HOST');
    $name = app_env('DB_NAME');
    $user = app_env('DB_USER');
    $password = app_env('DB_PASSWORD');
    if (!$host || !$name || !$user || $password === null || $password === '') {
        throw new RuntimeException('Database configuration is incomplete.');
    }

    $port = app_env('DB_PORT', '5432');
    $sslmode = app_env('DB_SSLMODE', 'prefer');
    $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=%s;connect_timeout=5', $host, $port, $name, $sslmode);
    $connection = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $connection;
}

function log_server_error(Throwable $error): void
{
    error_log('JFR PHP app error: ' . get_class($error) . ': ' . $error->getMessage());
}

function clear_report_session(): void
{
    unset($_SESSION['report_token'], $_SESSION['user']);
}

function current_report_user(): ?array
{
    $token = $_SESSION['report_token'] ?? '';
    if (!is_string($token) || $token === '') {
        return null;
    }

    $statement = db()->prepare(
        'SELECT user_id::text AS id, full_name AS name, email, role
           FROM public.jfr_report_session_user(:token)'
    );
    $statement->execute(['token' => $token]);
    $user = $statement->fetch();
    if (!$user) {
        clear_report_session();
        return null;
    }
    $_SESSION['user'] = $user;
    return $user;
}

function refresh_php_session_after_auth(): void
{
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Could not rotate the PHP session identifier.');
    }
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
