# Retry temporary session checks before showing sign in

## Decided

During saved-session restoration, retry transient network failures and HTTP 502/503/504 before showing a login failure. Only an explicit session-expired response should clear the browser token.

## Tried and ruled out

The app already persists its token in `sessionStorage`, which survives a same-tab reload. Switching to `localStorage` or extending the server session would weaken the current session boundary without fixing an unavailable auth service. The auth gateway briefly returned 502, then served the expected JSON response on retest.

## Watch out

A temporary auth-service outage is not proof that a saved token expired. Keep the token in `sessionStorage` and preserve the eight-hour server expiry; retry only the idempotent `/me` check.

In the code: `app.js` uses `verifySavedSession()` for the `/me` restore request and retries 502/503/504 or fetch-level network errors twice. `index.html` updates the `app.js` cache-busting query when published.
