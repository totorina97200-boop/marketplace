# Controlled deployment checklist

Use this checklist only after the application owner has selected a hosting provider and the operations, finance, legal, and support owners have approved their responsibilities. It is not a deployment authorization. Never place production secrets or customer data in this repository.

## Release gates

- [ ] **1. Release scope:** Confirm the exact source revision, reviewed change set, and release owner; do not deploy an unreviewed worktree.
- [ ] **2. Runtime:** Confirm the PHP version and required extensions from `composer.lock`, Composer 2.x, and a supported Node.js version.
- [ ] **3. Dependencies:** Install the locked PHP and npm dependencies; review `composer audit` and `npm audit` findings and resolve or formally accept them before launch.
- [ ] **4. Assets:** Build from the lockfile with `npm ci` and `npm run build`; verify the resulting Vite manifest is included in the release artifact.
- [ ] **5. Environment mode:** Set `APP_ENV=production` and `APP_DEBUG=false`; confirm debug pages and verbose error output are unavailable.
- [ ] **6. Application key:** Provision `APP_KEY` using the provider's secret store and preserve it across releases; do not regenerate an existing environment key.
- [ ] **7. DNS and HTTPS:** Confirm the owner-approved domain, DNS, HTTPS certificate, canonical `APP_URL`, secure cookies, and redirect behavior.
- [ ] **8. Trusted proxy and ingress:** Configure only the actual provider proxy ranges and ingress rules; do not trust arbitrary forwarded headers.
- [ ] **9. Database selection:** Select supported MySQL or PostgreSQL for production; configure a separate database and identity per environment. SQLite is not a production substitute.
- [ ] **10. Schema review:** Review every pending additive migration, foreign key, index, lock, expected runtime, and deployment ordering before applying it.
- [ ] **11. Backup gate:** Take a provider-supported database backup and verify that the backup is restorable before any schema change.
- [ ] **12. Concurrency gate:** Run stock reservation and last-admin concurrency tests against the selected database engine using a dedicated isolated test database; SQLite results do not prove row-lock behavior.
- [ ] **13. Cache and locks:** Choose a shared durable cache/lock backend appropriate for all app instances; validate lock behavior and cache invalidation.
- [ ] **14. Sessions:** Configure a shared production session backend, secure cookie attributes, lifetime, and logout/session-revocation behavior.
- [ ] **15. Queues and scheduler:** Configure supervised workers and scheduler processes only for features actually queued/scheduled; monitor failed jobs and worker restarts. Do not assume synchronous mail is queue-backed.
- [ ] **16. Mail:** Configure an authenticated provider and approved sender identity. Test delivery, bounces, suppression, and recipient handling with an owner-approved test address; do not use live customer addresses for acceptance tests.
- [ ] **17. Public storage:** Confirm the public disk contains only intentionally public assets and run `php artisan storage:link` on the host only when the chosen storage topology requires it.
- [ ] **18. Private storage:** Confirm invoices, delivery evidence, and other private files use a private disk/bucket with public access blocked; verify authorized download and cross-user denial.
- [ ] **19. Stripe test mode:** Verify signed webhook delivery, duplicate/retry behavior, payments, partial/full refunds, disputes, balances, and Connect transfers only in Stripe test mode before considering live keys.
- [ ] **20. Finance approval:** Confirm the 10% platform commission, official-store no-transfer behavior, fee allocation, refund policy, and delivery-proof payout gate with the finance owner; do not infer contractual treatment of Stripe fees.
- [ ] **21. CJ approval:** Keep supplier orders behind explicit human approval. Test catalog synchronization with mocks or a non-production account; confirm manual customer-facing prices/content and local stock are preserved.
- [ ] **22. Legal and customer operations:** Obtain owner/legal approval of company identity, seller notices, terms, privacy/cookies, tax, mediation, returns/refunds, delivery promises, and support contacts before publishing.
- [ ] **23. Observability and acceptance:** Configure secret-safe logs and alerts for health, database, storage, queue failures, webhook errors, and payment reconciliation. Complete desktop/mobile/tablet smoke checks and owner sign-off before launch.

## Migration, rollback, and restore procedure

1. Verify the target environment and database identity through the provider console; do not rely on a shell's implicit defaults.
2. Take and verify a restorable backup of the database and required private/public storage. Record the backup identifier in the release record, not in source control.
3. Review `php artisan migrate:status` and the migration diff in the intended environment. Never use `migrate:fresh`, `db:wipe`, or an unreviewed destructive rollback on production.
4. Apply only reviewed migrations with `php artisan migrate --force` as an explicit release step.
5. If the application release fails, stop new traffic or roll traffic back to the last compatible application artifact. Do not automatically reverse a migration that may have accepted new writes.
6. If data recovery is required, restore the provider backup to an isolated recovery target first, validate application compatibility and data integrity, then follow the provider's approved recovery process.
7. Record the release, backup, migration status, restore drill result, alerts, and operator approvals in the organization's change system.

## Unverified items for this repository

- A targeted update of eight locked PHP packages was completed after advisories were found; the post-update `composer audit` reports no security vulnerability advisories. `npm audit --omit=dev` previously reported zero production advisories. Re-run both audits against the exact release artifact.
- No provider, production domain, mail provider, database engine, retention schedule, backup mechanism, monitoring service, or rollback target is selected here.
- No local MySQL executable/server was available for isolated engine validation; the isolated SQLite migration run does not establish row-lock or production-driver behavior.
- This work has not executed a production migration, Stripe live request, CJ request/order, SMTP delivery, backup, restore, or deployment.
- The project has editable safe text for two email templates, but mail delivery remains synchronous and does not have a durable queue/replay ledger.
- The current PHP dependency audit is clean, but the exact release artifact and its complete operational environment still require owner verification.
