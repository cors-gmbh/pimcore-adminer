# Troubleshooting

Check the installation first, then look up the symptom.

## Verify the installation

```bash
bin/console debug:router | grep -i adminer   # cors_adminer, cors_adminer_static, cors_adminer_designs

# 401 or 403 when logged out
curl -sk -o /dev/null -w '%{http_code}\n' https://<host>/pimcore-studio/api/cors-adminer/adminer

# 200: the Studio plugin is published
curl -sk -o /dev/null -w '%{http_code}\n' \
  https://<host>/bundles/corsadminer/studio/<build-id>/static/js/remoteEntry.js
```

`<build-id>` is the directory name under `public/bundles/corsadminer/studio/`.

## Why the order of `cache:clear` and `assets:install` matters

The Studio plugin ships as an archive (`Resources/build-dist/build-<id>.zip`). Pimcore's `BuildArchiveExtractor`
unpacks it into the bundle's `Resources/public/studio` directory during cache warmup; `assets:install` then publishes
that directory. Run the cache warmup first, otherwise there is nothing to publish.

In a Docker image, run both commands at build time: the extractor writes into `vendor/`, which is usually read-only
at runtime.

## Symptoms

| Symptom | Cause and fix |
| --- | --- |
| No **Adminer** entry in Studio | The plugin assets are not reachable. Request `remoteEntry.js` as shown above. A 404 means `assets:install` ran before the cache warmup, or the webserver cannot follow the asset symlink (see [Webserver](01-access-control.md#webserver)). |
| 403 *"Adminer is available to Pimcore admin users only."* | The logged-in user is not a Pimcore admin. This is by design. |
| 401 in the widget although you are logged in | The project changed `pimcore_studio_backend.url_prefix`, so the Adminer routes are outside the Studio firewall. See [Who may use Adminer](01-access-control.md#who-may-use-adminer). |
| Adminer opens but is unstyled | The webserver resolves the `.css`/`.js` asset URLs from disk. Add the rewrite from [Webserver](01-access-control.md#webserver). |
| 429 Too Many Requests | Studio's rate limit (500 requests per minute per IP) was hit. See [Rate limiting](01-access-control.md#rate-limiting). |
