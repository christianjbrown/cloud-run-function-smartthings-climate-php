# CLAUDE.md

Guidance for working in this repository. Match the existing conventions exactly — this codebase is
small, uniform, and highly opinionated, so new code should be indistinguishable from what's here.

## What this is

A deployable **Google Cloud Run function** (PHP 8.5+, `php85` runtime) that returns the latest
temperature and relative humidity from your [SmartThings](https://www.smartthings.com/) sensors as a
single JSON envelope, with an average across all non-stale readings. It is an **application, not a
library**: the `run()` function in `index.php` builds the config, a Doctrine entity manager and a
`CloudRunFunction` (via `CloudRunFunctionFactory`), and returns the PSR-7 response.

**Where the readings come from.** This function never talks to SmartThings. Edge drivers on the hub
send every reading to a relay on the local network, which posts them to the separate
`post-smartthings-readings` function; that function writes each sensor's latest reading to the shared
`smartthings_sensors` table and the house-average history to `smartthings_climate`. This function only
reads `smartthings_sensors` back, through the shared `christianjbrown/christianbrown-database-orm`
package (`ChristianBrown\Database\...`), which is the single home for every entity on the shared
`christianbrown` schema.

The app consumes sibling packages from Packagist: `cloud-run-function-lib` (the HTTP
envelope/gating/caching framework), `user-friendly-exception`, and `code-quality-scripts` (dev). It runs
on Google's [Functions Framework](https://github.com/GoogleCloudPlatform/functions-framework-php)
locally.

## Commands

Binaries install into `bin/` (Composer `bin-dir`), not `vendor/bin/`. Both `bin/` and `vendor/` are
gitignored and Composer-installed, so run `composer install` first. Unlike the libraries, this app
**commits `composer.lock`** for reproducible deploys.

| Task | Command |
| --- | --- |
| Run the function locally (Functions Framework) | `composer start` |
| Run tests + coverage (opens HTML report) | `composer test` |
| Run tests, no coverage | `php -d memory_limit=-1 ./bin/phpunit --no-coverage` |
| Run one test | `php -d memory_limit=-1 ./bin/phpunit --filter DataProviderTest` |
| Static analysis | `composer stan` |
| Check code style | `composer check-style` |
| Auto-fix code style | `composer fix-style` |
| Check / fix style on git diff only | `composer check-style-diff` / `composer fix-style-diff` |

### OpenAPI docs (dev-only, npm)

The committed `openapi.yaml` (generated from the `#[OA\...]` attributes in `src/` — see the Architecture
notes) can be previewed and rendered with [Redoc](https://redocly.com/) via `@redocly/cli`. This tooling
is **dev-only**: `package.json`, `package-lock.json`, `node_modules/` and the built `openapi.html` are all
in `.gcloudignore`, so the deploy upload stays pure-PHP and the php85 buildpack never sees a Node app.
There are **no runtime dependencies** — nothing here ships to GCP or runs in the deployed function.

| Task | Command |
| --- | --- |
| Install the docs tooling (once) | `npm install` |
| Live preview in the browser | `npm run docs:preview` |
| Build static `openapi.html` (git-ignored) | `npm run docs:build` |
| Lint the spec | `npm run docs:lint` |

`npm run docs:lint` runs Redocly's opinionated `recommended` ruleset and reports findings for the
minimal, generated, unauthenticated single-endpoint spec (e.g. `security-defined`); these are
informational and are **not** a CI gate. Do not "fix" them by hand-editing `openapi.yaml` — it is
regenerated from `src/` and CI fails on any drift (`composer openapi:generate` + `git diff --exit-code`).

`composer start` exports `.local.env` (git-ignored) and serves the function at `http://localhost:8080`
(override with `PORT`) via `FUNCTION_TARGET=run` on the Functions Framework router. A local run needs
`SMARTTHINGS_DATABASE_DSN` and `K_REVISION` set, and a reachable database. See `README.md` for the full
env-var list.

Style tooling comes from the `christianjbrown/code-quality-scripts` dev dependency: `check-style`
runs **PHP_CodeSniffer 4** with the `ChristianBrown` standard (slevomat sniffs plus PSR/PEAR/Squiz/Generic)
for linting, and **php-cs-fixer** (`@PhpCsFixer`/`@Symfony`) handles formatting; the `bin/php-cs*` scripts
are thin wrappers over it.
Static analysis is **PHPStan at `level: max`** (`phpstan.neon.dist`), over `src`, `tests` and `index.php`, so a broken constructor call in the composition root fails CI. Always run `composer fix-style`
first, then `composer check-style` to surface anything left to fix by hand, then `composer stan` and
`composer test` before finishing.

## Architecture

Everything lives directly under `src/` (no sub-layers). PSR-4: `ChristianBrown\SmartThingsClimate\` →
`src/` (`autoload`), `ChristianBrown\SmartThingsClimate\Tests\` → `tests/` (`autoload-dev`). The
top-level `index.php` holds the framework entry point and is intentionally outside the namespace.

- **`index.php`** - defines `run(ServerRequestInterface): ResponseInterface`, the Functions Framework
  target. It is a thin **composition root only**: it reads `getenv()`, builds a `Config` via
  `ConfigTransformer`, then constructs an anonymous `CloudRunFunctionFactoryInterface` whose `create()`
  holds all the failable wiring (the Doctrine entity manager over the DSN, the shared
  `SmartThingsSensorReader`, a `SensorReadingBuilder` with a `NativeClock`, and the `DataProvider`
  wrapped in `ErrorLoggingDataProvider`, handed to a `CloudRunFunction`). It hands that factory + the
  `FunctionConfig` to a `RequestHandler` and returns `handle($request)`. All the `new` wiring lives
  here (outside the namespace, so it is excluded from coverage/PHPStan/phpcs, which only scan
  `src`/`tests`); the testable orchestration lives in `src`.
- **`RequestHandler`** / **`RequestHandlerInterface`** — the testable entry-point orchestration.
  `handle()` calls the injected `CloudRunFunctionFactoryInterface::create()` and returns
  `CloudRunFunction::run($request)`, wrapping **both** in one `try/catch (Throwable)`. Because the
  object graph is built in the factory *before* the `CloudRunFunction` exists, a failure there would
  otherwise escape as a bare 500;
  the catch instead `error_log()`s the cause and returns the framework's JSON error envelope built by the injected `JsonResponseFactoryInterface`,
  keeping the response contract consistent (CDN stale-if-error still shields visitors).
- **`CloudRunFunctionFactoryInterface`** — the seam that defers the failable wiring so `RequestHandler` can
  wrap it; implemented as an anonymous class in `index.php` (the composition root) and mocked in tests.
- **`Config`** / **`ConfigInterface`** - a small holder for the database DSN, plus the
  `FunctionConfigInterface` (from `cloud-run-function-lib`) that drives gating/caching.
- **`ConfigTransformer`** / **`ConfigTransformerInterface`** - builds a `Config` from the environment
  array. `extractRequiredString()` guards the required `SMARTTHINGS_DATABASE_DSN` with sequential
  presence/type checks, delegating the rest of the env to the injected
  `FunctionConfigTransformerInterface` (from `CloudRunFunctionFactory::createConfigTransformer()`).
- **Shared ORM (`ChristianBrown\Database\...`)** - the `EntityManagerFactory` (Doctrine `EntityManager`
  from the DSN), the `SmartThingsSensor` entity and the `SmartThingsSensorReader` (implementing
  `SmartThingsSensorListerInterface`) all come from the `christianbrown-database-orm` package, not
  this repo.
- **`DataProvider`** - implements the lib's `DataProviderInterface` and only orchestrates: it lists
  every sensor through the injected `SmartThingsSensorListerInterface`, turns each into a
  `DeviceReading` with the `SensorReadingBuilder` (dropping sensors with nothing to report), and hands
  the list to the `OutputTransformer`.
- **`SensorReadingBuilder`** / **`SensorReadingBuilderInterface`** - maps one stored sensor to a
  `DeviceReading`: label, room, and a `Measurement` per stored value with its time, flagged stale when
  older than `STALE_THRESHOLD` (24h) against an injected PSR-20 clock. A value without a time is
  ignored, and a sensor with neither measurement gives `null`.
- **`ErrorLoggingDataProvider`** - logs an unexpected failure with `error_log()` before rethrowing it,
  since the framework answers it with a generic error and keeps the cause to itself.
- **`DeviceReading`** / **`DeviceReadingInterface`** - a plain typed DTO for one device's name, room,
  and temperature/humidity `Measurement`s (value, timestamp, stale flag).
- **`OutputTransformer`** — sorts the readings by label, maps each through
  `DeviceReadingOutputTransformer`, and unions on the non-stale temperature and humidity averages.
- **`DeviceReadingOutputTransformer`** — shapes one `DeviceReading` into the response array, unioning
  each optional block (room, temperature, humidity) so its presence is an independent path.

## Conventions (follow all of these)

- `declare(strict_types=1);` on every file, immediately after `<?php`.
- **Every concrete class is `final` and implements a matching `...Interface`** in the same namespace
  (`DataProvider`/`DataProviderInterface`, `OutputTransformer`/`OutputTransformerInterface`). No
  abstract base classes — composition over inheritance.
- **Constants live on the interface, not the class**: env keys (`ENV_*`), the `STALE_THRESHOLD`, and response body keys (`KEY_*`) — all typed constants.
- **No constructor property promotion** — declare typed `private` properties and assign them in the
  constructor body. Class members (properties then methods) are ordered **alphabetically**.
- Import functions explicitly with `use function array_filter;` etc. (after class imports, blank line
  between groups) and call them unqualified.
- **Value objects** (`Config`, `DeviceReading`): required fields are constructor args; getters `getX()`
  (boolean getters `isX()`). No enums, no `readonly`, no immutability.
- **Transformers**: one `transform(...)` method returning the shaped result. Arrays crossing a public
  boundary carry a `@param mixed[]` / `@return mixed[]` docblock so PHPStan `level: max` is satisfied
  (the payload can be a list or a map, so `mixed[]`, not `array<string, mixed>`).
- **Coverage-driven control flow**: guards are deliberately split into sequential `if`s (rather than a
  single `||`) and optional blocks are unioned as self-contained helpers so each branch is an
  independently reachable path — keep this pattern, it exists to hit 100% path coverage.
- **A method that does not use `$this` must be `static`** (called via `self::`) — a stateless helper is
  static. Enforced for private methods by the shared `RequireStaticPrivateMethodRule` PHPStan rule (via
  `code-quality-scripts`' `config/phpstan.neon`); interface/override methods stay instance.

## Testing

The `phpunit.xml` config is strict (`requireCoverageMetadata`, `beStrictAboutCoverageMetadata`,
`failOnRisky`, `failOnWarning`, `beStrictAboutOutputDuringTests`, path coverage). With that in mind:

- **Coverage must stay at 100%** — line, path, method/function, and branch. Every code path, including
  each defensive guard and every optional-field block in the transformers and `DataProvider`, must be
  exercised. **Always run `composer test` and check the coverage report** before finishing — it prints
  a text summary to stdout and writes HTML to `.phpunit.cache/code-coverage-html/index.html`. New code
  without full coverage is not done.
- **Every test class needs a `#[CoversClass(...)]` attribute** (may list more than one) or the run
  fails. Use PHPUnit 12 **attributes, not annotations**: `#[CoversClass]`, `#[DataProvider]`,
  `#[TestWith]`.
- Tests mirror `src/` under `tests/`, one `final class XTest extends TestCase` per class. Mock every
  collaborator with `$this->createMock(SomeInterface::class)`; assert statically (`self::assertSame`).
  Reference the **same interface constants** production code uses so no strings are hardcoded.

## Adding a feature

1. Add the class + its matching interface (constants, if any, on the interface).
2. Follow the conventions above (final, no promotion, alphabetical members, function imports,
   `mixed[]` docblocks on array boundaries, sequential guards for path coverage).
3. If it needs new wiring, extend `index.php`'s `run()` to construct and inject it.
4. Add a matching `#[CoversClass]` test under `tests/`.
5. Run `composer fix-style`, then `composer check-style`, then `composer stan`, then `composer test`
   and **confirm the coverage report is 100%** on lines, paths, methods, and branches.
