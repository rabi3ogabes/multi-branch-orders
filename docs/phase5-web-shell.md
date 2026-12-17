# Customer web app: the SEO shell and deploy

Laravel serves the customer web app's HTML. Flutter only provides the
JavaScript, WebAssembly and assets. Each public page arrives with real
content already in it: the food court, or a brand's full menu with prices
and opening hours. That content gives search engines something to index and
the browser something to paint first. The Flutter app then boots into
`<div id="app">`. After its first frame it calls `window.__appReady()`,
which removes the server-rendered `<main id="seo">`.

## Deploy the customer app

From the repository root:

```sh
cd apps/customer
flutter build web --release
```

Then copy everything in `build/web/` into `backend/public/` **except
`index.html`**. Laravel's routes replace that file.

```sh
# macOS / Linux
rsync -a --exclude index.html apps/customer/build/web/ backend/public/
```

```powershell
# Windows
robocopy apps\customer\build\web backend\public /E /XF index.html
```

After the copy, `backend/public/flutter_bootstrap.js` exists. The shell
notices it and adds:

```html
<script src="/flutter_bootstrap.js" defer></script>
```

It also adds `preconnect` hints for gstatic, where CanvasKit and fonts come
from. Rendered pages are cached for 5 minutes, so the change can take up to
5 minutes to show. Run `php artisan cache:clear` to make it show at once.

Before the build is copied, every page still renders and responds `200`.
Each page carries this HTML comment: `The customer app isn't built yet …`.

### Things to check on the server

- **Delete `backend/public/robots.txt`.** Nginx or Apache serve real files
  before they reach Laravel, so that default file would hide the generated
  `/robots.txt`. The generated one points to the sitemap and blocks the
  private screens. The same rule applies to any `index.html`,
  `sitemap.xml` or `firebase-messaging-sw.js` left in `public/`.
- `APP_URL` must be the public origin, for example
  `https://order.example.com`. Canonical links, hreflang, the sitemap and
  social cards are built from it, never from the request's `Host` header.
- Run `php artisan storage:link` so brand logos and product photos load
  from `/storage/…`.
- **The Flutter app must mount into `#app`.** The shell sets
  `<base href="/">`, so assets resolve from the site root on deep links
  like `/b/burger-house`. The app must use a custom
  `web/flutter_bootstrap.js` that passes the host element:

  ```js
  {{flutter_js}}
  {{flutter_build_config}}
  _flutter.loader.load({
    config: { hostElement: document.getElementById('app') },
  });
  ```

  The shell's CSS hides `#app` while it is empty. Once Flutter mounts, it
  should fill the viewport. The app's own styles or the `hostElement` sizing
  in the Flutter template set that.

## Web push

`/firebase-messaging-sw.js` is generated from the Firebase web-app config:

```dotenv
FCM_WEB_API_KEY=
FCM_WEB_PROJECT_ID=
FCM_WEB_SENDER_ID=
FCM_WEB_APP_ID=
# optional: FCM_WEB_SDK_VERSION=10.14.1
```

When any of the four is empty, the worker answers `404`. The app's
`webPushProvider` then reports push as unsupported.

When the app is in the background, the worker turns our data-only pushes
into notifications, using `data.title` and `data.body`. A tap focuses or
opens `data.url`, else `/orders/{order_code}`, else `/`.

Never commit real values.

## Routes

| Route | What it serves | Indexed |
|---|---|---|
| `/` | Food court: every active brand, with `WebSite` + `ItemList` JSON-LD | yes |
| `/b/{slug}` | Brand storefront: menu, prices, hours, `Restaurant` JSON-LD with `hasMenu` | yes |
| `/t/{code}` | Tracking shell, generic title, no order data in the HTML | no |
| `/orders`, `/orders/{code}`, `/wallet`, `/account`, `/checkout` | Generic app shell | no |
| `/sitemap.xml` | `/` and each active brand, in `ar` and `en`, with `xhtml:link` alternates and `lastmod` | — |
| `/robots.txt` | Allows everything except `/t/`, `/orders`, `/checkout`, `/wallet`, `/account`, `/admin` and `/api`, and points to the sitemap | — |
| `/firebase-messaging-sw.js` | The FCM service worker, or `404` when push isn't configured | — |
| any other `GET` | The branded 404. `/api/*` and `/admin/*` keep their own 404s | no |

**Language.** The page language comes from `?lang=ar|en`. Without it, the
`Accept-Language` header decides, else Arabic. A page without `?lang`
sends `Vary: Accept-Language`. Its canonical link points to the
`?lang=` URL of the language it rendered in.

**Caching.** Rendered pages are cached for 5 minutes. The cache key includes:
- the brand and its last update;
- the brand's menu version, so a menu edit shows on the next request;
- the language;
- whether the Flutter build is present.

The public pages run without a session, so they set no cookies and a CDN
can cache them.

## Performance notes (Lighthouse)

The shell is built for a fast first paint on mobile:
- No external CSS, fonts or frameworks. The page uses system fonts and one
  inline `<style>` under 6 KB.
- The logo is the likely LCP element. It loads eagerly with
  `fetchpriority="high"`.
- Menu photos are lazy, have explicit `width` and `height`, and cannot
  shift the layout.
- The page needs no JavaScript to render. The Flutter bootstrap is
  deferred, after the content.

Scores still depend on hosting: HTTP/2, compression, and cache headers on
`/storage` and the Flutter assets. They also depend on how heavy the Flutter
bundle is once it loads. Measure on the real server with
`npx lighthouse https://<host>/b/<slug> --form-factor=mobile`.
