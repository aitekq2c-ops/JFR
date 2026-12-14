# Keep the public reports page login-only

## Decided

The client-facing call reports website should show staff sign-in only. First-admin setup and database recovery stay behind administrator-controlled n8n endpoints.

## Tried and ruled out

Switching the public page to a setup form whenever `needsBootstrap` is true exposed database initialization and super-admin creation on the client URL. Hiding only one message would leave credentialed setup controls available to clients.

## Watch out

If there is no active super-admin, the login page should tell staff to contact the site administrator. Restore access through the protected admin recovery path; do not bring setup credentials back to the public page. The database migration also guards against deactivating the last active super-admin.

In the code: `index.html` contains only the staff sign-in panel. `app.js` keeps the read-only `bootstrap_status` check for a clear unavailable message, while bootstrap and init webhooks remain protected with Basic Auth in the active n8n workflow.
