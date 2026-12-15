<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';
require_method('GET');

function query_date(string $key): ?string
{
    $value = trim((string)($_GET[$key] ?? ''));
    if ($value === '') {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
        return null;
    }
    return $value;
}

try {
    $user = current_report_user();
    if (!$user) {
        json_response(['error' => 'Your session expired. Sign in again.'], 401);
    }

    $fromInput = trim((string)($_GET['from'] ?? ''));
    $toInput = trim((string)($_GET['to'] ?? ''));
    $fromDate = query_date('from');
    $toDate = query_date('to');
    $status = strtoupper(trim((string)($_GET['status'] ?? 'ALL')));
    $search = trim((string)($_GET['search'] ?? ''));
    $searchLength = preg_match_all('/./us', $search, $searchCharacters);
    if (($fromInput !== '' && $fromDate === null)
        || ($toInput !== '' && $toDate === null)
        || !in_array($status, ['ALL', 'ANSWERED', 'MISSED'], true)
        || $searchLength === false
        || $searchLength > 120
        || ($fromDate !== null && $toDate !== null && $fromDate > $toDate)) {
        json_response(['error' => 'Invalid filters. Check dates, status, and search length.'], 400);
    }

    $sql = <<<'SQL'
WITH input AS (
  SELECT CAST(? AS date) AS from_date,
         CAST(? AS date) AS to_date,
         CAST(? AS text) AS status_filter,
         CAST(? AS text) AS search_text
),
matching AS (
  SELECT
    l.call_id::text AS call_id,
    l.call_at,
    UPPER(l.call_type) AS call_type,
    COALESCE(NULLIF(c.customer_name, ''), NULLIF(l.raw_payload->>'name', ''), 'Unknown caller') AS customer_name,
    COALESCE(l.customer_number, '') AS customer_number,
    COALESCE(NULLIF(l.agent, ''), l.raw_payload->>'agent', l.raw_payload->>'user', l.raw_payload->>'team', '') AS agent,
    GREATEST(COALESCE(l.duration_seconds, 0), 0) AS duration_seconds,
    COALESCE(l.recording_url, '') AS recording_url
  FROM public.call_logs AS l
  LEFT JOIN public.customers AS c ON c.customer_id = l.customer_id
  CROSS JOIN input AS i
  WHERE l.call_type IN ('answered', 'missed')
    AND (i.from_date IS NULL OR l.call_at >= (i.from_date::timestamp AT TIME ZONE 'Asia/Kolkata'))
    AND (i.to_date IS NULL OR l.call_at < ((i.to_date + 1)::timestamp AT TIME ZONE 'Asia/Kolkata'))
    AND (i.search_text = '' OR strpos(
      LOWER(CONCAT_WS(' ', COALESCE(c.customer_name, ''), COALESCE(l.raw_payload->>'name', ''),
        COALESCE(l.customer_number, ''), COALESCE(l.agent, ''), COALESCE(l.raw_payload->>'agent', ''),
        COALESCE(l.raw_payload->>'user', ''), COALESCE(l.raw_payload->>'team', ''))),
      LOWER(i.search_text)
    ) > 0)
),
stats AS (
  SELECT COUNT(*)::integer AS total,
         COUNT(*) FILTER (WHERE call_type = 'ANSWERED')::integer AS answered,
         COUNT(*) FILTER (WHERE call_type = 'MISSED')::integer AS missed
  FROM matching
),
visible_limited AS (
  SELECT m.*
  FROM matching AS m
  CROSS JOIN input AS i
  WHERE i.status_filter = 'ALL' OR m.call_type = i.status_filter
  ORDER BY m.call_at DESC, m.call_id DESC
  LIMIT 251
),
visible AS (
  SELECT *, ROW_NUMBER() OVER (ORDER BY call_at DESC, call_id DESC) AS row_number
  FROM visible_limited
),
row_list AS (
  SELECT COALESCE(jsonb_agg(jsonb_build_object(
    'callAt', call_at,
    'callType', call_type,
    'customerName', customer_name,
    'customerNumber', customer_number,
    'agent', agent,
    'durationSeconds', duration_seconds,
    'recordingUrl', recording_url
  ) ORDER BY call_at DESC, call_id DESC) FILTER (WHERE row_number <= 250), '[]'::jsonb) AS rows,
         COALESCE(MAX(row_number) > 250, FALSE) AS truncated
  FROM visible
)
SELECT rl.rows,
       s.total,
       s.answered,
       s.missed,
       CASE WHEN s.total = 0 THEN 0
            ELSE ROUND((s.answered * 100.0 / s.total)::numeric, 1)
       END AS "answerRate",
       rl.truncated
FROM stats AS s
CROSS JOIN row_list AS rl;
SQL;

    $statement = db()->prepare($sql);
    foreach ([$fromDate, $toDate, $status, $search] as $index => $value) {
        $statement->bindValue($index + 1, $value, $value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    }
    $statement->execute();
    $row = $statement->fetch();
    if (!$row) {
        throw new RuntimeException('The report query returned no summary row.');
    }
    $rows = json_decode((string)$row['rows'], true);
    json_response([
        'rows' => is_array($rows) ? $rows : [],
        'total' => (int)$row['total'],
        'answered' => (int)$row['answered'],
        'missed' => (int)$row['missed'],
        'answerRate' => (float)$row['answerRate'],
        'truncated' => filter_var($row['truncated'], FILTER_VALIDATE_BOOLEAN),
    ]);
} catch (Throwable $error) {
    log_server_error($error);
    json_response(['error' => 'Could not load reports. Check the PHP service logs.'], 503);
}
