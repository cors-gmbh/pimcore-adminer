# Access control and webserver

Adminer runs with the credentials of the Pimcore database connection and its own login always succeeds, so the bundle
decides who may open it before Adminer runs.

## Routes

The routes live under the Pimcore Studio API prefix:

| Route | Path | Serves |
| --- | --- | --- |
| `cors_adminer` | `/pimcore-studio/api/cors-adminer/adminer` | Adminer itself (the widget's iframe) |
| `cors_adminer_static` | `/pimcore-studio/api/cors-adminer/adminer/static/{path}` | Adminer's CSS, JS and images |
| `cors_adminer_designs` | `/pimcore-studio/api/cors-adminer/adminer/designs/{path}` | the Konya design stylesheet |

The asset routes serve only `css`, `js`, `svg`, `ico`, `png`, `jpg` and `gif` files, and only from inside the
installed `vrana/adminer` package.

## Who may use Adminer

Two layers protect the routes:

1. **The Studio security setup.** The `pimcore_studio` firewall (`^/pimcore-studio/api(/.*)?$`) authenticates the
   request from the session the Studio login writes, which is what makes the widget's iframe work. The
   `- { path: ^/pimcore-studio/api, roles: ROLE_PIMCORE_USER }` rule of a standard Studio setup keeps anonymous
   requests out. The bundle needs no firewall or `access_control` entry of its own.
2. **An admin check in the controller.** Every route answers with 403 *"Adminer is available to Pimcore admin users
   only."* unless the current Pimcore user is an admin. The user is read from the security token, falling back to the
   `pimcore_admin` session. This check does not depend on the project's `access_control` rules.

Beyond that, limit database access by registering the bundle only in the environments that need it (see
[Installation](../README.md#installation)).

> [!WARNING]
> The route paths and the widget's iframe URL are fixed to the default Studio prefix `/pimcore-studio/api`. If your
> project changes `pimcore_studio_backend.url_prefix`, the Adminer routes are no longer covered by the Studio
> firewall. Keep the default prefix, or add a firewall for `^/pimcore-studio/api/cors-adminer` with
> `context: pimcore_admin`. The controller's admin check applies either way.

## Webserver

The asset routes serve URLs ending in `.css`, `.js` and `.svg`. If your webserver resolves such URLs from disk before
passing the request to PHP (the classic Pimcore nginx configuration does), add an exception for the Adminer path:

```nginx
location ~* ^/pimcore-studio/api/cors-adminer {
    rewrite .* /index.php$is_args$args last;
}
```

The Studio plugin itself is a static file under `public/bundles/corsadminer/studio/`. If you publish assets with
`assets:install --symlink`, the webserver needs the same `vendor/` directory as PHP to follow the symlink.

## Rate limiting

Pimcore Studio's rate limiter applies to every request under the Studio API prefix: 500 requests per minute per client
IP (sliding window), shared with the rest of Studio. A page view in Adminer costs a handful of requests, so this only
matters if you script against it.

## External scripts

For the sticky table headers, Adminer pages load jQuery 1.12.4 and jQuery floatThead 2.0.3 from
`cdnjs.cloudflare.com`. If you run a strict Content Security Policy or have no outbound internet access in the
browser, the headers simply stay non-sticky.
