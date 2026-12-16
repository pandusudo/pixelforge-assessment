# Reimagine

Reimagine is a Laravel 13, Vue 3, and Inertia application for generating images from prompts and optional reference images. Pixelforge generates the images, and OpenAI Moderation screens prompts before submission. Users can preview estimated costs, follow generation status in their history, download images, and top up simulated credits. Verified administrators can inspect generations, grant credits, and export reports.

[Open the live app](https://reimagine.pandusudo.xyz/)

## Quick start

Use PHP 8.3 or newer, Composer 2, Node.js 22 with npm, and PostgreSQL with the PHP `pdo_pgsql` extension. Install the PHP dependencies and create a local environment file from a fresh checkout.

```sh
composer install
cp .env.example .env
```

Create a PostgreSQL database, then update `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env`. Set the provider credentials for the workflows you want to exercise.

| Variable | Purpose |
| --- | --- |
| `APP_URL` | Application URL. The local default is `http://localhost:8000`. |
| `PIXELFORGE_API_KEY` | Authenticates generation submissions and status requests. |
| `PIXELFORGE_WEBHOOK_SECRET` | Verifies signatures on incoming Pixelforge webhooks. |
| `OPENAI_API_KEY` | Authenticates server-side prompt moderation requests. |
| `OPENAI_MODERATION_MODEL` | Moderation model. The default is `omni-moderation-latest`. |

Generate the application key for this checkout, apply the migrations, and start the development processes.

```sh
php artisan key:generate
php artisan migrate
npm ci
composer dev
```

`composer dev` starts the app server, Vite, queue listener, scheduler, and log viewer. Open [localhost:8000](http://localhost:8000), register, and verify your email before generating. With the default `MAIL_MAILER=log`, open the verification link from the application log output.

To receive webhooks locally, expose the app through a public HTTPS URL and configure `POST /webhooks/pixelforge` as the callback in Pixelforge. The local scheduler also polls for generation updates.

## Generation lifecycle

1. **Estimate.** Laravel sends Pixelforge pricing to Vue through Inertia. Vue calculates an estimate as the user types or changes the size, quality, or reference images. At submit time, Laravel fetches current pricing and recalculates the estimate. A changed estimate requires confirmation.
2. **Submit.** After prompt moderation passes, a database transaction checks the user's available credits and reserves the upper estimate. A queue job submits the generation to Pixelforge with the local `submission_id` as its idempotency key. Retries reuse that key.
3. **Synchronize.** Signed webhooks and scheduled status checks update the same provider state. The webhook event ID prevents processing duplicate deliveries. An older snapshot cannot move a completed generation back to an earlier status.
4. **Settle.** For a successful generation, the backend calculates the provider cost from the actual token usage and rates in the snapshot, then adds a 25% markup. Costs use integer units to preserve fractions of a cent. A failed generation costs zero and releases its reservation. History reads the resulting status, image, estimate, and actual cost.

### Prompt moderation

The backend sends the prompt text to OpenAI's `POST /v1/moderations` endpoint after validating the estimate and before reserving credits or queueing a generation. It checks the `sexual`, `sexual/minors`, `hate`, `hate/threatening`, and `violence/graphic` category flags.

A flagged category returns a `422` validation error on the prompt field. A missing API key, a failed moderation request, or an incomplete moderation response returns `503`. Both outcomes stop submission before any credits are reserved.

## Database structure

The dashed relationship is an application-level lookup on `generations.pixelforge_id` and `pixelforge_generation_states.id`. Provider snapshots can arrive before the application has linked the IDs.

| Table | Purpose | Keys and relationships |
| --- | --- | --- |
| `users` | Accounts, admin access, onboarding, and initial credit grants. | Primary key `id` and unique `email`. |
| `generations` | User requests, input settings, estimates, credit reservations, and retry or archive state. | Primary key `id` and foreign key `user_id` to `users.id`. The `submission_id` and `pixelforge_id` columns are nullable and unique. |
| `pixelforge_generation_states` | Latest accepted provider snapshot, status, provider cost, and actual user cost. | Primary key `id`, the Pixelforge generation ID. |
| `pixelforge_webhook_events` | Received event types, raw payloads, and receipt timestamps. | Primary key `id`, the Pixelforge event ID used for deduplication. |
| `credit_top_ups` | Simulated credit purchases. | Composite primary key `(user_id, purchase_id)` and foreign key `user_id` to `users.id`. |
| `admin_credit_grants` | Credit grants with the operator, recipient, amount, and reason. | Primary key `request_id`. Operator and recipient IDs have no foreign keys, so grant history survives account deletion. |

Available credits are the initial grant plus demo top-ups and admin grants, minus actual charges and active reservations. Estimates use microdollars, provider costs use nanodollars, and user charges and balances use quarter-nanodollars.

Supporting tables include `passkeys`, `password_reset_tokens`, and `sessions` for authentication, `cache` and `cache_locks` for caching and coordination, and `jobs`, `job_batches`, and `failed_jobs` for queues.

## Operations

| Component | Deployment requirement |
| --- | --- |
| Web app | Serve Laravel through `public/` over HTTPS. Set the production app URL, disable debug mode, and configure a mail transport for email verification. Run the database migrations and build frontend assets with `npm run build`. |
| Queue | Keep a supervised `php artisan queue:work` process running to submit and retry generations. |
| Scheduler | Run `php artisan schedule:run` every minute. Scheduled tasks reconcile provider status, recover submissions that missed the queue, and archive images. |
| Webhook | Register the public `/webhooks/pixelforge` callback with Pixelforge and configure its matching signing secret. |
| Image archive | Keep `storage/app/private/generation-images` writable and persistent. The app serves archived files through authenticated routes that check ownership. |

Grant admin access to an existing verified account with `php artisan admin:access grant <userId>`. The admin dashboard groups daily costs by submission date in UTC. Pixelforge usage groups them by completion date in UTC, so a generation that crosses midnight can appear on different days.

## Tests and checks

The PHP test suite uses in-memory SQLite. Enable the PHP `pdo_sqlite` extension before running it.

```sh
php artisan test
composer lint:check
composer types:check
npm run check
npm run types:check
```

Start with the [submission tests](tests/Feature/SubmitGenerationTest.php), [webhook tests](tests/Feature/PixelforgeWebhookTest.php), and [reconciliation tests](tests/Feature/ReconcilePixelforgeGenerationsTest.php) for examples of changed estimates, retry behavior, duplicate deliveries, and missing webhooks.
