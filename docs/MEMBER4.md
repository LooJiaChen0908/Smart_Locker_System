# Security monitoring and abuse prevention

This module extends the team's Laravel 12 portal at commit 3099c2c. Use the original README for PHP, MySQL, Node and mail settings. Module 3's current POST /verify consumes the OTP, completes pickup and releases the locker in the same transaction.

## Integrate

1. Back up your development database. Keep its current APP_KEY and PARCEL_OTP_SECRET. Never put .env or real credentials in Git.
2. Install the locked dependencies with `composer install` and `npm ci`. Run `php artisan migrate`. This adds security_logs and security_blocks. No reset or fresh migration is necessary.
3. For a local instance only, set unique DEV_SECURITY_ADMIN_EMAIL and DEV_SECURITY_ADMIN_PASSWORD (12–72 bytes), then run `php artisan db:seed`. The existing seeder skips addresses already registered.
4. Run `npm run build` and `php artisan serve`. Sign in via /login and open /admin. Only security_admin receives the security view. Admin continues to receive the parcel dashboard.
5. With the application root as the working directory run `php artisan test`. If vendor is a Windows junction, set `$env:APP_BASE_PATH=$PWD.Path` in PowerShell first. The separate MySQL concurrency test requires a dedicated empty parcel_portal_test database and the README's opt-in settings. Never point tests at a live database.

## Behaviour

The existing login throttle is 20/min per IP and 5/min per normalized email and IP. Verification allows 30/min per IP and 20 per reference in 15 minutes. Resend allows 10/min per IP plus the original cooldown and replacement rules. Failure counters operate separately for login and pickup. Laravel's cache starts a ten-minute fixed window on the first failure. Failure five raises a high alert. Failure fifteen sets a 15-minute database block and clears that counter. A block affects the next request in that scope. A successful request does not clear the window. Rate-limited requests are recorded, not counted as bad credentials. Use shared cache and configure trusted proxies explicitly behind a reverse proxy.

SecurityMonitor consumes Laravel auth events, HTTP outcomes and four Module 3 events. It never serializes a request or OTP. The security blade payload is selected server-side. SecurityController aggregates UTC hourly counts, filters and paginates history, and handles POST /admin/security/blocks/{id}/release with role checks, CSRF, throttling and row locking. A release retains the target IP and operator ID. Old limits and consumed OTPs remain in effect.

## Test and demonstration

Use synthetic data only. In an isolated local test, filter the log to high severity, inspect failure.cluster and block.started, check the affected action, then remove a test block and confirm block.released in the log. The captured screenshots are from a real local run. Current counts change as users sign in and out. To reproduce the controls without changing demo records, run `php artisan test --filter=SecurityMonitorTest`.

## Deployment limits

Scope is classroom demonstration. Alert counts are indicators. Shared IPs can cause false positives and distributed attempts may evade IP rules. The log contains personal data such as IPs. Define retention and secure backups before deployment. Expired blocks stop applying automatically, but old rows remain. Audit insert failure is logged separately. A cache or block database outage can interrupt protection or requests. There is no external notification service for security alerts. Existing generic responses reduce explicit disclosure but timing equivalence has not been established.

## Review safeguards

Role eligibility is checked inside the authentication attempt. An ineligible account cannot produce a successful login entry. Browser sign-in limits provide a return link and retry interval. JSON callers retain the 429 response. Restricted dashboard responses disallow caching.

The release form submits the expiry displayed when the dashboard loaded. A stale submission cannot remove a renewed block with the same row ID. If writing the release audit fails, the transaction rolls back the deletion. The normal refresh control keeps current filters. All ten monitoring feature tests are in tests/Feature/SecurityMonitorTest.php.
