# Jain Farms Call Reports — PHP review build

Standalone PHP replacement for the website's n8n auth and reports API. The image was built on the VPS, and a temporary container verified database access. The public Compose service and DNS have not been switched to this app.

## What it includes

- PHP 8.3 + Apache in Docker; Traefik routes HTTPS to the container.
- Staff login, logout, session restore, call filters, dashboard totals, and staff user management.
- Existing PostgreSQL auth function and tables reused. No schema migration is included.
- Existing report source tables reused: `public.call_logs` and `public.customers`.
- Existing 8-hour database session expiry and login rate limit retained.
- Browser receives only a Secure, HttpOnly, SameSite cookie. The database session token stays in PHP's server-side session storage.
- PDO prepared statements; CSRF token checks; no CORS; no public PostgreSQL port.
- Admin bootstrap remains unavailable on the public PHP page. Existing protected recovery path remains separate.

## Files

- `public/` — copied website UI and same-origin PHP API routes.
- `app/bootstrap.php` — session, CSRF, security headers, and PostgreSQL connection.
- `compose.yaml` — PHP container, persistent PHP session volume, and Traefik labels.
- `docker/` — PHP and Apache production configuration.
- `.env.example` — configuration names only; replace all placeholders on the VPS.

## Before deployment

GitHub deployment stays disabled until the dedicated VPS account, SSH secrets, and repository variables are configured. See [GITHUB_DEPLOYMENT.md](GITHUB_DEPLOYMENT.md). The workflow excludes `.env`, rebuilds the image on the VPS, and checks container health after deployment.

1. Review this folder. Do not stop or remove n8n yet; its call-ingestion and scheduled workflows may still be needed.
2. Back up the PostgreSQL database and current website files.
3. On the VPS, confirm the existing Traefik network name and certificate resolver. The current context reports `n8n_default` and PostgreSQL listening on private address `172.16.1.1:5432`; verify both before use.
4. Provision a least-privilege PostgreSQL user for the app. The existing auth function runs with caller privileges and reads/writes the report user, session, and login-attempt tables; the report route reads `call_logs` and `customers`. Grant only the needed table/function rights after reviewing the live schema. Do not use the PostgreSQL superuser.
5. Create `.env` from `.env.example`, set real values only on the VPS, then restrict it with `chmod 600 .env`. Never commit `.env` or paste its password into chat.
6. Check `docker compose config`; it must show no host-published database or PHP port. Then build and start the PHP service alongside the existing site.
7. Test login, refresh, expiry, reports, filters, staff permissions, and logout before changing DNS or the live site route.
8. Keep the old site and n8n available for rollback until PHP passes production checks.

Example VPS commands, after review and after copying this folder to the VPS:

```sh
cd /path/to/php-app
cp .env.example .env
nano .env
chmod 600 .env
docker network inspect n8n_default
docker compose config
docker compose up -d --build
docker compose ps
docker compose logs --tail=100 jfr-php
```

Do not add `ports:` for PostgreSQL or expose port `5432`. Do not run `docker compose down -v`; that removes persistent PHP sessions. Do not cut over until the real domain and database have been checked.

## Current limits

- The public Compose service and DNS cutover are still pending. The VPS `.env` contains production values and must remain untracked.
- The database connection and required permissions were verified from the Docker network; public login and report flows still need production checks.
- This app replaces the website's login and report retrieval only. It does not replace TeleCMI ingestion, Google Sheets sync, or scheduled n8n work.
