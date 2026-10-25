# Security

## No HTML From Data

`v-html` with anything that came from users or the API is an XSS hole. Render text with interpolation. If a library takes an HTML string (SweetAlert `html`, chart tooltips), escape interpolated values:

```js
const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (char) => `&#${char.charCodeAt(0)};`);
Swal.fire({ html: `The timer on <b>${escapeHtml(task.code)}</b> stops.` });
```

## Secrets Don't Belong in the Bundle

Every `VITE_*` variable ships to the browser. Only public values (API base URL, public DSNs). API keys for third parties stay on the server.

## Tokens

Read and write the access token only through the auth store/cookie helper the project uses. Don't copy it into `localStorage`, logs or URLs.

## Redirects

A `?to=` after login must be an internal path (`startsWith("/")` and not `//`) before `router.replace`.

## Client Checks Are UX, Not Security

Hiding a button doesn't protect an endpoint. Assume every request can be sent by hand; the server enforces permissions, ownership, locks and limits.

## Downloads and Uploads

Use the authenticated client for both. Check type/size before upload for UX; the server validates again. Revoke object URLs after downloading.
