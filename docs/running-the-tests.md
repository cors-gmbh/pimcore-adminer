# Running the Tests

The bundle is tested with Behat on top of CoreShop's testing kit (`coreshop/core-shop`'s TestBundle, see CoreShop's
"Testing Kit" docs). Two profiles exist:

| Profile     | Features             | Needs                              |
|-------------|----------------------|------------------------------------|
| `default`   | `features/domain`    | MySQL, OpenSearch                  |
| `ui_studio` | `features/ui/studio` | plus a web server and chromedriver |

The bundle renders no pages of a website, so there is no `ui` profile.

| Suite                        | Feature                                         | What it covers                                                                                                     |
|------------------------------|-------------------------------------------------|--------------------------------------------------------------------------------------------------------------------|
| `domain_adminer_access`      | `features/domain/access/access.feature`         | Who reaches the Adminer routes: nobody without a login, no Studio user who is not an admin (permissions and roles do not help), admins get the asset routes |
| `domain_adminer_assets`      | `features/domain/assets/assets.feature`         | The asset routes: Adminer's static files and the Konya design with their content types, other file types, missing files, paths that try to leave their directory |
| `ui_studio_adminer_widget`   | `features/ui/studio/widget/widget.feature`      | The navigation entry and the widget, Adminer logged in to the Pimcore database without a login form, its stylesheets and scripts, the headers of the page, users who are no admin |
| `ui_studio_adminer_database` | `features/ui/studio/database/database.feature`  | Adminer at work on the Pimcore database: the databases it offers, tables, selected data, SQL commands one after the other, the table and column suggestions |

Adminer itself cannot run inside the Behat process: it sends its headers with `header()`, keeps its state in a native
PHP session and ends its login page and its redirects with `exit`. The domain features therefore only request what the
bundle answers before Adminer runs (the refusals and the asset routes), through the kernel of the Behat process after a
real Studio login (`tests/Behat/Context/Domain/AdminerRequestContext.php`). Should such a request run Adminer after
all, a shutdown function fails the run instead of letting Adminer's `exit` end it with status 0. Everything that
needs Adminer's page runs in the Studio profile, where the lane's web server serves it: the scenarios switch into the
widget's iframe and read Adminer's page (`tests/Behat/Element/AdminerElement.php`), and they request the Adminer
routes from the browser, with the session of the Studio login.

Adminer connects with the credentials of the Pimcore database connection and offers every database that user can
see. The test runs share their MySQL server with CoreShop and other bundles, so the Studio scenarios keep Adminer to
the database of the test app (`tests/Behat/Context/Hook/AdminerDatabaseContext.php`): before every scenario Pimcore's
cache lists only that database for Adminer (`PimcoreAdminerPlugin::databases()` reads the cache first; the cache lives
in the lane's database, so the web server reads what Behat writes), and Adminer only works on tables the scenarios
create (prefix `behat_adminer_`, dropped before and after every scenario).

Bundle-specific steps live in `tests/Behat` (namespace `CORS\Bundle\AdminerBundle\Tests\Behat`), suites in
`tests/Behat/Resources/config/suites`, the widget's registration for the kit's panel steps in
`tests/Behat/Resources/config/testkit.yml`. Everything else (contexts, profiles, lanes) comes from the kit. The test app
itself is configured in `config/packages/test/cors_adminer.yaml` (`config/packages/test/config.yaml` is synced from the
CORS bundle template and stays as it is; the bundle's file is named to load after it, because it overrides one of its
parameters):

- The test app registers CoreShop's `CoreShopTestBundle` only, not CoreShop's core bundle: the bundle needs nothing of
  CoreShop but the kit. The Behat workflow of CI still calls `bin/console coreshop:install`, which the test environment
  answers with a placeholder command (`tests/Behat/Command/CoreShopInstallPlaceholderCommand.php`).
- The bundle has no installer and no configuration options, so there is no `pimcore:bundle:install` step.
- The test environment uses mock-file sessions, as the kit expects. Pimcore's session is therefore not a native PHP
  session there, and Adminer opens a native session of its own (`adminer_sid`) instead of sharing Pimcore's as it does
  in production; the session handling of `DefaultController` for a shared native session is not exercised.

The PHPUnit tests in `tests/Unit` (`phpunit.dist.xml`, run by the Static workflow) are independent of all this: PHPUnit
only scans `tests/Unit`.

## Prerequisites

- `composer install` (pulls `coreshop/core-shop` in as a dev dependency, which ships the kit and its contexts; Behat
  itself comes with `coreshop/test-setup`).
- MySQL on `127.0.0.1:33306` (root/root) and OpenSearch on `http://127.0.0.1:19200`: the kit's defaults, the same
  servers CoreShop's own Behat setup uses. The bundle gets its own database `adminer_behat` and index prefix
  `adminer_behat_` (see `.testkit.env`), so it does not collide with CoreShop or other bundles on the same servers.
- The Pimcore license variables in `.env.local` (see the README).
- Chrome plus a matching chromedriver for the `ui_studio` profile: `vendor/bin/bdi detect drivers` downloads it to
  `./drivers`.

## Install

From the bundle root (`K` is only a shorthand):

```bash
K=vendor/bin/coreshop-testkit
docker exec coreshop-studio-behat-db mysql -uroot -proot -e "CREATE DATABASE adminer_behat CHARSET=utf8mb4"
$K shell bin/console assets:install --symlink
rm -rf var/cache
cp .env.local var/.env.local.bak                  # pimcore-install appends to it, see below
$K shell vendor/bin/pimcore-install --no-interaction --skip-validation \
    --install-profile 'CoreShop\Bundle\TestBundle\InstallProfile\CoreShopTestInstallProfile'
cp var/.env.local.bak .env.local
git checkout config/bundles.php config/packages/doctrine_mapping_types.yaml   # see below
$K shell bin/console pimcore:deployment:classes-rebuild --force --create-classes
$K shell bin/console generic-data-index:update:index -r
vendor/bin/bdi detect drivers
```

`$K shell` runs a command with the kit's environment (`APP_ENV=test`, database DSN, index prefix, ...).
`pimcore-install` appends `DATABASE_URL` and friends of the test database to `.env.local`, which would point the dev
stack at it, hence the copy. It also rewrites `config/bundles.php` and `config/packages/doctrine_mapping_types.yaml`,
which the checkout restores. Locally `pimcore-install` and `classes-rebuild` may need more memory than PHP's default:
prefix them with `php -d memory_limit=-1`.

## Run

```bash
$K run features/domain               # domain profile, no web server needed
$K server start                      # web server for the Studio profile (lane 1: http://localhost:9080)
$K run features/ui/studio            # ui_studio profile
$K all 1 everything                  # every profile, one lane
$K server stop
```

The kit picks the profile from the path; do not pass `-p` to `run` (set `TESTKIT_PROFILE=<profile>` instead). Further
arguments go to Behat, e.g. `$K run features/ui/studio/database --name="SQL commands"`. The web server runs the test
kernel without debug: after changing configuration or PHP code of the bundle, stop it, remove `var/cache/test` and
start it again.

Scenarios tagged `@wip` describe what the bundle should do but currently does not (each has a comment starting with
"Suspected bug"); the profiles exclude them. Run them with

```bash
$K run --tags='@wip' features/ui/studio
```

CI runs the plain Behat invocation, which works locally as well:

```bash
$K shell vendor/bin/behat --strict --no-interaction -vvv -f progress --config behat.yml.dist -p default
$K shell vendor/bin/behat --strict --no-interaction -vvv -f progress --config behat.yml.dist -p ui_studio
```

## Local overrides

The committed settings use the kit's default ports (web server 9080, chromedriver 9515). If they are taken on your
machine, keep the overrides in two git-ignored files instead of changing committed ones:

`.testkit.local.env`:

```bash
. "$TESTKIT_PROJECT_DIR/.testkit.env"
TESTKIT_HTTP_PORT_BASE=9539                 # lane 1 = :9540
TESTKIT_CHROMEDRIVER_PORT=10040
TESTKIT_CHROMEDRIVER_PORT_BASE=10040
TESTKIT_BEHAT_CONFIG_BASE=behat.local.yml
```

`behat.local.yml`:

```yaml
imports:
    - behat.yml.dist

ui_studio:
    extensions:
        Behat\MinkExtension:
            base_url: 'http://localhost:9540'
            sessions:
                panther:
                    panther:
                        manager_options:
                            port: 10040
```

Then select them with an absolute path before calling the kit: `export TESTKIT_CONFIG=$PWD/.testkit.local.env`.
For the plain Behat invocation, pass `--config behat.local.yml` instead of `--config behat.yml.dist`.

## CI

`.github/workflows/behat_domain.yml` and `.github/workflows/behat_ui_studio.yml` call `behat.yaml` of
`cors-gmbh/shared-workflows` with the `default` and the `ui_studio` profile (no bundle installer: the bundle has none):
a mirror of the Behat workflow of `coreshop/workflow-collection` that takes the Pimcore registration
(`PIMCORE_ENCRYPTION_SECRET`, `PIMCORE_INSTANCE_IDENTIFIER`, `PIMCORE_PRODUCT_KEY`) as the explicit secret `env_local`
and the composer credentials (`COMPOSER_AUTH`) as `composer_auth`, since `secrets: inherit` does not reach a workflow
of another organization. Every package of the test app (`coreshop/core-shop` included) comes from the public Packagist.
