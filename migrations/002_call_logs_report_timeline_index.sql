-- Run this file as a standalone psql command. CREATE INDEX CONCURRENTLY cannot
-- run inside a transaction block. This migration is intentionally unapplied.
CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_call_logs_report_timeline
    ON public.call_logs (call_at DESC, call_id DESC)
    WHERE call_type IN ('answered', 'missed');
