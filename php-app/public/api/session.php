<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_method('GET');

try {
    $user = current_report_user();
    json_response([
        'user' => $user,
        'csrfToken' => csrf_token(),
    ]);
} catch (Throwable $error) {
    log_server_error($error);
    json_response(['error' => 'Sign-in service is temporarily unavailable.'], 503);
}
