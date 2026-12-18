# Jain Farms Call Reports

Private static staff dashboard for answered and missed call activity. The site uses plain HTML, CSS, and JavaScript. n8n handles API requests and PostgreSQL stores call records, staff accounts, and hashed sessions. No PHP or n8n secret is shipped to the browser.

## Site files

- `index.html` — sign-in, first-admin setup, call dashboard, and user-management interface.
- `styles.css` — responsive Jain Farms styling.
- `app.js` — session login, report filters, and role-aware user management.
- `migrations/001_report_access.sql` — idempotent PostgreSQL schema and account API functions.

## n8n API

The active workflow is `N3XSeb4IsTEX6fnI`. The static site calls these HTTPS webhooks:

- `POST /webhook/jfr-call-report-auth` — sign-in, session status/logout, and protected account actions.
- `GET /webhook/jfr-call-reports` — returns calls only for a valid bearer session.
- `POST /webhook/jfr-call-report-init` — initializes the access schema; protected by the existing `JFR Call Reports Staff Login` Basic Auth credential.
- `POST /webhook/jfr-call-report-bootstrap` — creates the first super admin once; protected by the same Basic Auth credential.

n8n uses the `Postgres account 2` credential. It must remain in n8n. The API allows the origin `https://jfr.aitekq2c.in` and returns JSON with CORS headers.

## First-time setup

1. Deploy the static site files to `https://jfr.aitekq2c.in/`.
2. Open the site. If the PostgreSQL access tables are missing, the setup panel appears.
3. When the super-admin setup panel appears, enter the current reports Basic Auth username and password, then select **Apply access setup update**. The protected init webhook applies `migrations/001_report_access.sql` through n8n before account creation.
4. When no active super admin exists, enter the new super-admin name, email, and password (12–72 characters), then select **Set up super admin**. A verified reports sign-in is required, and setup closes when an active super admin exists.
5. The new super admin is signed in automatically. On later visits, sign in at `https://jfr.aitekq2c.in/` with that super-admin email and password. Only a super admin can create another super admin; admins can create admin and user accounts from **Manage users**.

If the current Basic Auth password has changed, use the current credential configured for `JFR Call Reports Staff Login`. An admin cannot create or promote a super admin through user management; only a super admin can do that. The protected bootstrap path creates a super admin only when no active super admin exists.

## Roles and security

- `super_admin` can manage all roles and accounts.
- `admin` can create and manage `admin` and `user` accounts, but cannot access or assign the `super_admin` role.
- `user` can view call reports only.
- Passwords are hashed in PostgreSQL using `pgcrypto` bcrypt; plaintext passwords and hashes are never returned.
- Session tokens are random, expire after eight hours without activity, and only their SHA-256 hashes are stored in PostgreSQL. Authenticated activity renews the timeout. The browser keeps the token in tab-scoped session storage so page refreshes retain sign-in; closing the tab or signing out clears it.
- Password reset and account deactivation revoke the affected account's sessions. At least one active super admin is preserved.

For an existing database, apply `migrations/003_report_session_idle_timeout.sql` once as a database owner. Pushing the migration file does not apply it to PostgreSQL.

## Deploy

Publish `index.html`, `styles.css`, and `app.js` together to the static hosting root. Keep the cache-busting versions on the CSS and JavaScript references in `index.html` in sync when publishing edits. Do not add credentials, API tokens, or database connection details to these files.

## Digest schedule

The live n8n report schedule is 8:00 AM and 4:00 PM in `Asia/Kolkata`.
