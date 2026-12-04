# SmartThings Climate Google Cloud Run Function

[![CI](https://github.com/christianjbrown/cloud-run-function-smartthings-climate-php/actions/workflows/ci.yml/badge.svg)](https://github.com/christianjbrown/cloud-run-function-smartthings-climate-php/actions/workflows/ci.yml) [![License](https://img.shields.io/github/license/christianjbrown/cloud-run-function-smartthings-climate-php)](https://github.com/christianjbrown/cloud-run-function-smartthings-climate-php/blob/main/LICENSE) [![PHP](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2Fchristianjbrown%2Fcloud-run-function-smartthings-climate-php%2Fmain%2Fcomposer.json&query=%24.require.php&label=php&color=777BB4)](https://github.com/christianjbrown/cloud-run-function-smartthings-climate-php/blob/main/composer.json)

A small [Google Cloud Run function](https://cloud.google.com/run) (PHP) that returns the latest temperature and relative humidity from your [SmartThings](https://www.smartthings.com/) sensors as a single JSON payload. 🌡️

It never calls SmartThings itself. Drivers on the hub push every reading to a relay on your network, a companion function stores each sensor's latest value in MySQL, and this one just reads that table back, flags anything older than 24 hours as stale, and returns the lot sorted by name.



## :heavy_check_mark: Prerequisites

- [Git](https://git-scm.com/)
- [PHP](https://www.php.net/) 8.5 or higher (8.x)
- [Composer](https://getcomposer.org/)
- A MySQL database reachable by the function, holding the `smartthings_sensors` table that the readings function fills (see [Where the readings come from](#satellite-where-the-readings-come-from))
- Read access to the private `christianjbrown/*` package repositories this function depends on (Composer needs a GitHub token — see [CI & deployment](#rocket-ci--deployment))

:bulb: If you're on macOS and have [Homebrew](https://brew.sh/), PHP and Composer will install with `brew install composer`.



## :building_construction: Installation

```bash
git clone git@github.com:christianjbrown/cloud-run-function-smartthings-climate-php.git
cd cloud-run-function-smartthings-climate
composer install
```



## :gear: Configuration

Configuration is read entirely from environment variables.

| Variable | Required | Description |
| --- | --- | --- |
| `SMARTTHINGS_DATABASE_DSN` | ✅ | Doctrine DSN for the MySQL database holding the `smartthings_sensors` table. |
| `K_REVISION` | ✅ | Set automatically by the Cloud Run runtime; only needs setting yourself when running locally. |
| `REQUIRED_HEADER_KEY` | — | If set (with `REQUIRED_HEADER_VALUE`), requests must send this header to be served. |
| `REQUIRED_HEADER_VALUE` | — | Expected value for `REQUIRED_HEADER_KEY`. |
| `REQUIRED_ORIGIN` | — | Restricts responses to this CORS origin. |
| `USE_CACHE_TTL` | — | Seconds a fresh response may be cached (`Cache-Control`). |
| `USE_CACHE_BUT_REQUEST_TTL` | — | Seconds a cached response may be served while revalidating. |
| `USE_CACHE_IF_ERROR_TTL` | — | Seconds a cached response may be served if the origin errors. |
| `DEBUG` | — | Set to `true` for verbose error output. |

For local development, put these in a `.local.env` file in the project root (git-ignored). `composer start` exports it automatically:

```env
SMARTTHINGS_DATABASE_DSN=mysql://user:password@localhost/schema?unix_socket=/tmp/cloudsql/project:region:instance&driver=pdo_mysql
K_REVISION=local
```

Locally, the DSN's `unix_socket` typically points at a running
[Cloud SQL Auth Proxy](https://cloud.google.com/sql/docs/mysql/connect-auth-proxy) socket; in Cloud
Run the socket is `/cloudsql/<instance connection name>`, mounted by the deploy's
`--set-cloudsql-instances`.



## :computer: Usage

### Run locally

```bash
composer start
```

This serves the function at `http://localhost:8080` (override with `PORT`). Send it a request:

```bash
curl http://localhost:8080
```

### Response

```json
[
    {
        "name": "Bedroom Sensor",
        "roomName": "Bedroom",
        "temperatureValue": 19.5,
        "temperatureTimestamp": 1752580800,
        "temperatureStale": false,
        "humidityValue": 48,
        "humidityTimestamp": 1752580790,
        "humidityStale": false
    },
    {
        "name": "Living Room",
        "temperatureValue": 21.0,
        "temperatureTimestamp": 1752580800,
        "temperatureStale": false
    }
]
```

- The response is an array with one entry per device that reports temperature and/or humidity, sorted by `name`.
- `roomName` — the SmartThings room the device belongs to. Present only for devices that are assigned to a room.
- `temperatureValue` / `temperatureTimestamp` / `temperatureStale` — the latest temperature, the Unix time of that reading, and whether it is more than 24 hours old. These keys are present only for devices that report temperature.
- `humidityValue` / `humidityTimestamp` / `humidityStale` — the latest relative humidity (percent), the Unix time of that reading, and whether it is more than 24 hours old. Humidity carries its own timestamp and stale flag because SmartThings reports each measurement independently. These keys are present only for devices that report humidity.

Averages (overall and per-room) are left to the consumer — this function just returns the raw per-device readings.



## :satellite: Where the readings come from

SmartThings' cloud API went paid, so the readings now come from the house itself:

1. Edge drivers on the SmartThings hub forward every temperature and humidity reading over the LAN.
2. A small relay on the network collects them and, at most every few minutes, posts whatever changed to the `post-smartthings-readings` function.
3. That function writes each sensor's latest value (and its time) to `smartthings_sensors`, plus a house-average history row.

This function only reads `smartthings_sensors`, through the shared
[`christianbrown-database-orm`](https://github.com/christianjbrown/christianbrown-database-orm-php)
package. No SmartThings credentials anywhere. 🎉



## :test_tube: Tests & code style

```bash
composer test              # PHPUnit with coverage, then opens the HTML report
composer check-style       # PHPCS across src/ and tests/
composer check-style-diff  # PHPCS on changed files only
composer fix-style         # auto-fix style in src/ and tests/
composer fix-style-diff    # auto-fix changed files only
```

## :books: API documentation

The committed `openapi.yaml` is generated from the `#[OA\...]` attributes in `src/`
(`composer openapi:generate`). Dev-only [Redoc](https://redocly.com/redoc) tooling
(`@redocly/cli`) renders and lints it — it is separate from the PHP runtime and excluded
from both git and the GCP deploy, so it never affects the deployed function.

```bash
npm install            # one-time: installs the docs tooling (Node/npm)
npm run docs:preview   # live browser preview of openapi.yaml (local server)
npm run docs:build     # write a shareable static openapi.html (git-ignored build artifact)
npm run docs:lint      # lint openapi.yaml
```



## :rocket: CI & deployment

- **`.github/workflows/ci.yml`** runs on pushes and pull requests to `main`: `composer install`, PHPCS, PHPStan, PHPUnit with a 100% coverage floor on every metric, and an OpenAPI spec-drift check.
- **`.github/workflows/deploy.yml`** runs after CI passes on `main` (and not for commits that only change docs): deploys the Cloud Run function (`php85` runtime, `europe-west2`) via Workload Identity Federation, grants public (`allUsers`) invoker access on the underlying Cloud Run service, attaches the shared Cloud SQL instance (`--set-cloudsql-instances`) so the sensors table is reachable, then smoke-tests the deployed URL.

Both workflows install the private `christianjbrown/*` dependencies using a `COMPOSER_AUTH` repository secret — a Composer auth JSON containing a GitHub token with read access to those repos:

```json
{"github-oauth":{"github.com":"your-github-token"}}
```

The database DSN and request-gating values are supplied at deploy time from Google Secret Manager (see `deploy.yml`). The runtime service account needs `roles/cloudsql.client` on the project that owns the shared database.



## :package: Architecture

The entry point is `run()` in [`index.php`](index.php), which wires the pieces together:

- **`ConfigTransformer`** reads the environment into a `Config` (database DSN + request/caching config).
- **`EntityManagerFactory`** and **`SmartThingsSensorReader`** (from the shared ORM package) open the database and list every stored sensor.
- **`DataProvider`** turns each sensor into a `DeviceReading` with `SensorReadingBuilder`, which flags anything older than 24 hours as stale, and skips sensors with nothing to report. **`ErrorLoggingDataProvider`** logs anything that goes wrong in there.
- **`OutputTransformer`** sorts them and shapes the JSON response.
- **`CloudRunFunction`**, built by the library's `CloudRunFunctionFactory` (from [`christianjbrown/cloud-run-function-lib`](https://github.com/christianjbrown/cloud-run-function-lib-php)) handles the HTTP request/response, header/origin gating, and caching headers.



## :page_facing_up: License

Released under the [MIT License](LICENSE).
