# Production readiness checklist

This repository does not select a hosting provider. Complete this checklist with the operator responsible for the chosen platform. Do not copy production credentials into this repository or into support logs.

## Application and domain

- Provision a supported PHP runtime for the versions in `composer.lock`, Composer, and Node.js for the Vite asset build.
- Configure the production domain and HTTPS at the hosting provider. Set `APP_URL` to the canonical HTTPS origin and verify renewal and redirect behavior before accepting customers.
- Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_LOCALE=fr`, `APP_FALLBACK_LOCALE=en`, `APP_TIMEZONE=UTC`, and `APP_NAME` using the approved platform name. Keep the application key, database credentials, Stripe keys, webhook secret, CJ token, mail credentials, and object-storage credentials in the provider's secret store.
- Set or provision `APP_KEY` once for the environment and preserve it across releases. Do not regenerate it on an existing environment: encrypted CJ credentials and other encrypted values depend on it.
- Build frontend assets from the lockfile with `npm ci` and `npm run build`. Install PHP dependencies from `composer.lock` with `composer install --no-dev --prefer-dist --optimize-autoloader`.

## Database and release sequence

- Use the selected, supported MySQL or PostgreSQL service for production. Do not use SQLite as the production database, and run the stock-concurrency integration tests against the selected database engine before launch.
- Use a separate database for each environment. Before a release, verify the target connection and take a restorable backup. Review pending migrations and their lock/availability impact.
- Apply only additive, reviewed migrations as part of the controlled release process with `php artisan migrate --force`. Never use `migrate:fresh`, `db:wipe`, or destructive rollback commands against a live database.
- Confirm applied migrations with `php artisan migrate:status`. Keep schema migration and application release ordering compatible with the hosting platform's zero-downtime strategy.
- Configure durable cache, session, and queue backends appropriate for the selected topology. The `.env.example` database-backed defaults are not a capacity or high-availability recommendation.

## Payments, sellers, and fulfillment

- Keep `STRIPE_CURRENCY=eur` and `STRIPE_PLATFORM_FEE_PERCENT=10` aligned with the approved payment configuration. Do not change currency on existing orders or infer who bears Stripe fees without an approved contract.
- Store Stripe secret, publishable, and webhook-signing credentials only in the environment secret store. Configure Stripe to send signed events to the HTTPS `/stripe/webhook` endpoint; verify delivery, retries, duplicate-event behavior, and reconciliation in Stripe's test mode before enabling live payments.
- Verify official-store classification, independent seller Connect accounts, payout readiness, refund and dispute handling, and delivery-proof controls with finance and operations. No Connect transfer should be released without valid delivery proof and the application's reconciliation checks.
- Keep CJ supplier purchase operations disabled unless an authorized person has reviewed the workflow and explicitly approved each order. Confirm that catalogue synchronization cannot replace manually maintained customer-facing prices, content, images, or local inventory.
- Configure and verify destinations, local delivery rates, capacity, available days, and express eligibility with the operator. Do not promise delivery windows until operational capacity is confirmed.

## Storage, mail, queues, and schedule

- Configure the public disk only for intentionally public assets such as the site logo. Configure private invoice, delivery-proof, and other sensitive documents on a private disk or S3-compatible bucket with public access blocked. Verify access controls and URL behavior from the deployed application.
- If the public disk uses local storage, run `php artisan storage:link` on the application host. Do not create a public link for the private document disk. Confirm the hosting platform's persistent-volume behavior before relying on local uploads.
- Configure an authenticated production mail transport and sender identity. Send test messages only after the operator approves the destination. Administrators can edit text-only templates for contact-submission and guest-order-confirmation messages; recipients remain controlled by the existing business flows.
- Contact-form mail attempts have a durable status history and admin-only replay for failed deliveries. Sending is synchronous, guest order confirmations still expose only their existing sent timestamp, and there is no shared queue-backed delivery/replay center; verify SMTP behavior and operational retry procedures before launch.
- Run queue workers under the provider's process supervisor if queued notifications or jobs are enabled. Monitor failed jobs and restart workers after deployment with `php artisan queue:restart`.
- If scheduled tasks are enabled, configure the provider scheduler or run `php artisan schedule:run` every minute. Confirm scheduled commands and their overlap behavior before enabling them.

## Backups, monitoring, and acceptance

- Back up the database and all required public/private storage on a defined retention schedule. Perform and record a restore drill in an isolated environment before launch.
- Collect application and worker logs without secrets or payment credentials. Configure alerts for failed jobs, repeated webhook failures, storage errors, database availability, and application health at `/up`.
- Have the responsible people approve legal documents, company and seller disclosures, tax details, moderation procedures, refund/fee policies, delivery terms, and customer-support contact information before publishing or taking payments.
- After configuration, run the full automated suite and the targeted external acceptance checks in non-production. Do not declare production ready until the chosen database's concurrency behavior, Stripe test-mode lifecycle, mail, storage, delivery operations, legal content, backups, and monitoring have been verified by their owners.

## Current implementation boundaries

- The admin user screen supports user search, profile edits, roles, store association display, suspension/reactivation, and actor/change history. Account state is enforced on web requests; administrators cannot edit their own role or disable their own account. A database lock row serializes administrator changes to protect the last active administrator.
- Contact-page settings and supported email-template text edits are actor-audited. The email-template variables are allow-listed and rendered as escaped text. Contact notification attempts are logged with a safe generic failure message; SMTP delivery remains synchronous, and the same attempt ledger/replay feature does not cover every email type.
- Locale and timezone remain environment-managed; the Stripe currency and 10% platform commission are not editable through general site settings. Confirm them against the approved commercial configuration.
- No live Stripe, CJ, SMTP, object-storage, or production-database validation has been performed by this work.
- A targeted update of eight locked PHP packages was completed after `composer audit` found advisories; the post-update `composer audit` reports no security vulnerability advisories. `npm audit --omit=dev` previously reported zero production advisories. Re-run both audits against the exact release artifact before launch.
- No local MySQL server/client was available. All migrations were exercised on a disposable SQLite database only; this does not verify MySQL locking or production-engine compatibility.
- Legal identity, seller disclosures, tax, mediation, and contractual content still require owner/legal approval before publication. Empty or draft legal content is not evidence of compliance.

For the release gate and rollback/restore checklist, see [`DEPLOYMENT_CHECKLIST.md`](DEPLOYMENT_CHECKLIST.md).

## Release commands

Run these only in the intended deployment environment, after a backup and release review:

```sh
composer install --no-dev --prefer-dist --optimize-autoloader
npm ci
npm run build
php artisan migrate:status
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
```

For local public storage only, run `php artisan storage:link` on the host. Configure the scheduler and supervised queue workers in the hosting platform rather than leaving interactive shell commands running.
