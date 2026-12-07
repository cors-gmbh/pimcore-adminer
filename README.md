[![CORS - One system. Down to the Core.](https://raw.githubusercontent.com/cors-gmbh/.github/refs/heads/main/cors-banner.jpg)](https://cors.gmbh)

# cors/adminer

Brings the [Adminer](https://www.adminer.org) database manager into Pimcore Studio. Pimcore admins open it from the
Studio menu and land directly in the Pimcore database, without a separate login.

Thanks to [Blackbit](https://github.com/BlackbitDigitalCommerce) for the original implementation in their DataDirector
bundle; this bundle is the standalone version of it.

> [!NOTE]
> Branch `2026.x` supports Pimcore 2026 with Pimcore Studio only; Pimcore 2026 no longer has the classic admin UI.
> For Pimcore 11 use branch `1.x`, for Pimcore 12.3 with the classic admin UI use branch `2.x`.

## Features

- Adminer 6 in a Studio widget under **System → Adminer**.
- Connects automatically with the credentials of Pimcore's Doctrine connection, including its MySQL SSL options.
- Available to Pimcore **admin** users only; everyone else gets a 403.
- Upstream Adminer plugins: frames, tables filter, and the date, JSON, bz2, zip, XML and alter dump formats.
- CORS additions: sticky table headers, readable Unix timestamps (click to toggle), remembered menu scroll position,
  and table/column suggestions in *SQL command*.
- No version check against adminer.org (the version is managed by Composer); Konya design as the only stylesheet.

## Requirements

| Package | Version |
| --- | --- |
| PHP | 8.4 or 8.5 (as required by Pimcore 2026) |
| `pimcore/pimcore` | `^2026.2` |
| `pimcore/studio-ui-bundle` | `^2026.2` |
| `vrana/adminer` | `^6.1` (installed as a dependency) |

## Installation

1. Require the bundle:

   ```bash
   composer require cors/adminer
   ```

2. Register it in `config/bundles.php`. Restrict it to the environments that should have database access:

   ```php
   return [
       // …
       CORS\Bundle\AdminerBundle\CORSAdminerBundle::class => ['dev' => true, 'staging' => true],
   ];
   ```

3. Publish the Studio plugin, in this order:

   ```bash
   bin/console cache:clear      # cache warmup unpacks the Studio build archive into the bundle
   bin/console assets:install   # publishes it to public/bundles/corsadminer
   ```

No security configuration is needed: the routes live under the Studio API prefix and are covered by the firewall and
access control every Studio installation already has. See [Access control and webserver](docs/01-access-control.md)
for the details, including the webserver rule some setups need.

> [!NOTE]
> `vrana/adminer` 6 is not affected by advisory `PKSA-5hbx-ykrq-c4p8` (CVE-2026-25892). If you ignored that advisory
> in `config.audit.ignore` or `config.policy.advisories.ignore-id` for an earlier version of this bundle, you can
> remove the entry.

## Usage

Open Pimcore Studio as an admin user and choose **System → Adminer**. The widget opens Adminer in an iframe, already
connected to the Pimcore database. The database list shows every schema the connection user can see.

## Documentation

- [Access control and webserver](docs/01-access-control.md) – routes, who may use Adminer, webserver and rate-limit
  notes, external scripts.
- [Troubleshooting](docs/02-troubleshooting.md) – verifying the installation and fixing a missing or broken widget.

## Development

The repository doubles as a runnable Pimcore application on **Pimcore 2026 with Studio** (the
CORS bundle template: `Kernel.php`, `bin/console`, `config/`, `dev/`, `docker-compose.yaml`
including the shared `dev-compose` stack). The bundle itself is `src/`
(`CORSAdminerBundle::getPath()`, with `Resources/` inside); everything else at the repository
root only serves the dev harness, the Studio frontend build (`assets/`) or the CI, and
`.gitattributes` keeps it out of the distributed composer package.

```bash
docker compose up -d
docker compose exec -T php composer install
docker compose exec -T php vendor/bin/pimcore-install \
    --install-profile='App\InstallProfile\StudioInstallProfile' \
    --admin-username=admin --admin-password=admin --no-interaction
docker compose exec -T php bin/console cache:clear
docker compose exec -T php bin/console assets:install --symlink --relative public
```

Studio is then served at `https://cors-pimcore-adminer.dev.localhost/pimcore-studio/`, Adminer
under **System → Adminer**.

The install profile (`dev/InstallProfile/StudioInstallProfile.php`) declares the bundles and
infrastructure the harness needs (Studio backend/UI, generic data index + OpenSearch, Mercure,
Doctrine messenger transport). Connection defaults point at the dev-compose services and live
in `.env`; the Pimcore bundles are registered in `config/bundles.php`, the bundle under
development in `Kernel.php`.

The files marked "ZENTRAL VERWALTETE DATEI" (`docker-compose.yaml`, `bin/console`, most of
`config/`, `.github/workflows/static.yaml`) are synced from `cors-gmbh/shared-workflows-private`;
repository-specific additions belong in `compose.override.yaml`, `config/local/` or separate files.

Static checks run the same way as in CI. This repository is public, so the shared rule set comes
from the public `coreshop/test-setup` package instead of the private `cors/dev`:

```bash
vendor/bin/ecs check src
vendor/bin/phpstan analyse
vendor/bin/psalm
```

The bundle is tested with Behat on CoreShop's testing kit: domain features for the access control and the asset
routes, Studio features for the navigation entry, the widget and Adminer in it. How to install and run them is
described in [Running the Tests](docs/running-the-tests.md).

### Product registration

The test application boots only with a registered Pimcore instance. The instance identifier
(`PIMCORE_INSTANCE_IDENTIFIER`) is committed in `.env`; put `PIMCORE_ENCRYPTION_SECRET` and
`PIMCORE_PRODUCT_KEY` of an instance registered at license.pimcore.com into your uncommitted
`.env.local`. CI gets the same three values from the repository secrets of the same name.

### Studio frontend build

The Studio plugin ships as a build archive in `src/Resources/build-dist/build-<id>.zip`;
Pimcore's `BuildArchiveExtractor` unpacks it into `src/Resources/public/studio` at cache
warmup, so a project needs no npm. The build id is a hash of the frontend sources, and the
synced frontend-build workflow refreshes the archive on every push to a version branch.

The npm version of `@pimcore/studio-ui-bundle` in `assets/package.json` has to match the
composer-installed PHP bundle of the target installation; the shared module federation
singletons break otherwise. The archive on this branch is built against 2026.2.8.

To rebuild locally after changing the frontend code (Node 22):

```bash
cd <bundle-root>/assets
npm install
npm run build        # writes the archive; commit it together with the source change
```

During development `npm run dev-server` inside `assets` starts the rsbuild dev server.

## License

MIT, see [LICENSE.md](LICENSE.md).
