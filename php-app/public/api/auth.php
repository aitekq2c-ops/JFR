<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_method('POST');
require_csrf();
$request = read_json_body();
$action = strtolower(trim((string)($request['action'] ?? '')));
$allowedActions = ['bootstrap_status', 'login', 'me', 'logout', 'list_users', 'create_user', 'update_user', 'reset_password'];

if (!in_array($action, $allowedActions, true)) {
    json_response(['error' => 'Unsupported account action.'], 400);
}

$payload = $request;
unset($payload['action']);

try {
    $token = $action === 'login' || $action === 'bootstrap_status'
        ? ''
        : (string)($_SESSION['report_token'] ?? '');
    $statement = db()->prepare(
        'SELECT public.jfr_report_auth_api(:action, CAST(:payload AS jsonb), :token) AS result'
    );
    $statement->execute([
        'action' => $action,
        'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        'token' => $token,
    ]);
    $result = json_decode((string)$statement->fetchColumn(), true);
    if (!is_array($result)) {
        throw new RuntimeException('The database returned an invalid authentication response.');
    }

    $status = (int)($result['statusCode'] ?? 500);
    $body = is_array($result['body'] ?? null) ? $result['body'] : ['error' => 'Authentication failed.'];

    if ($action === 'login' && $status >= 200 && $status < 300) {
        $reportToken = $body['token'] ?? '';
        if (!is_string($reportToken) || $reportToken === '') {
            throw new RuntimeException('The database did not create a session.');
        }
        refresh_php_session_after_auth();
        $_SESSION['report_token'] = $reportToken;
        $_SESSION['user'] = $body['user'] ?? null;
        unset($body['token']);
        $body['csrfToken'] = csrf_token();
    } elseif ($action === 'me' && $status >= 200 && $status < 300) {
        $body['csrfToken'] = csrf_token();
    } elseif ($action === 'logout' && $status >= 200 && $status < 300) {
        clear_report_session();
        refresh_php_session_after_auth();
        $body['csrfToken'] = csrf_token();
    } elseif ($status === 401) {
        clear_report_session();
    }

    json_response($body, max(100, min(599, $status)));
} catch (Throwable $error) {
    log_server_error($error);
    json_response(['error' => 'Authentication service is temporarily unavailable.'], 503);
}
