-- Apply once to existing databases to make the eight-hour timeout idle-based.
CREATE OR REPLACE FUNCTION public.jfr_report_session_user(p_token text)
RETURNS TABLE (user_id uuid, full_name text, email text, role text)
LANGUAGE sql
AS $$
  UPDATE public.jfr_report_sessions AS s
     SET last_seen_at = now(),
         expires_at = now() + interval '8 hours'
    FROM public.jfr_report_users AS u
   WHERE s.user_id = u.user_id
     AND u.is_active
     AND s.expires_at > now()
     AND s.token_hash = digest(COALESCE(p_token, ''), 'sha256')
  RETURNING u.user_id, u.full_name, u.email, u.role;
$$;
