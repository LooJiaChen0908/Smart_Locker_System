# Handover Guide for Member 4 (Security Monitoring, Audit Logging & Detection)

This document summarizes everything added in **Module 3 (Locker & Pickup System)** so Member 4 can pull cleanly and attach audit logging, brute-force/suspicious-activity monitoring, and the `security_admin` dashboard without editing Module 3 code.

---

## 1. Commands to Run After `git pull`

Run the following commands from the repository root:

```powershell
composer install
npm ci
php artisan migrate
php artisan db:seed --class=LockerSeeder
npm run build
php artisan test
```

> **Notes:**
> - `LockerSeeder` is idempotent (`firstOrCreate`-style check by locker `code`) and is also called inside `DatabaseSeeder`. Running `php artisan db:seed --class=LockerSeeder` safely seeds 15 virtual lockers (`L-A01`–`L-A05`, `L-B01`–`L-B06`, `L-C01`–`L-C04`) without modifying existing users or locker states.
> - Existing migrations (`2026_12_10_000001` through `2026_12_10_000004`) were **not** modified.

---

## 2. Additive Database Schema

Two additive migrations were introduced:

1. **`database/migrations/2026_12_18_000001_create_lockers_table.php` (`lockers`)**
   - Columns: `id`, `code` (`UNIQUE`), `location`, `size` (`small` | `medium` | `large`), `status` (`available` | `occupied` | `maintenance`, indexed), `notes` (nullable), `created_at`, `updated_at`.
2. **`database/migrations/2026_12_18_000002_create_locker_assignments_table.php` (`locker_assignments`)**
   - Columns: `id`, `locker_id` (FK → `lockers`), `parcel_id` (FK → `parcels`), `assigned_by` (nullable FK → `users`), `status` (`active` | `released` | `cancelled`, indexed), `active_locker_id` (nullable `UNIQUE`), `active_parcel_id` (nullable `UNIQUE`), `assigned_at`, `released_at` (nullable), `release_reason` (`collected` | `parcel_cancelled`), `created_at`, `updated_at`.
   - Composite indexes: `['locker_id', 'status']`, `['parcel_id', 'status']`.
   - **History retention:** Assignments are never deleted on release or cancellation; `active_locker_id` and `active_parcel_id` are cleared to `NULL` so Member 4 can query full historical locker usage.

---

## 3. Routes Added / Updated

| Method | URI | Name | Middleware / Access | Purpose |
| --- | --- | --- | --- | --- |
| `GET` | `/pickup` | `pickup.redirect` | Public | Redirects to `/verify` |
| `POST` | `/verify` | `otp.verify` | `throttle:otp.verify` | Upgraded to full atomic pickup & locker release via `PickupService` |
| `GET` | `/verify/success` | `otp.success` | Public (one-time session flash) | Shows released locker code, location, and collection timestamp once |
| `GET` | `/admin/lockers` | `lockers.index` | `auth`, `role:admin` | Virtual locker inventory, status counts, and filters |
| `POST` | `/admin/lockers` | `lockers.store` | `auth`, `role:admin` | Create a new virtual locker |
| `PATCH` | `/admin/lockers/{locker}/status` | `lockers.status` | `auth`, `role:admin` | Toggle `available` ↔ `maintenance` (blocked when `occupied`) |
| `POST` | `/admin/parcels/{parcel}/assign-locker` | `parcels.assign-locker` | `auth`, `role:admin` | Assign an available locker to an editable parcel |

**Preserved for Member 4:**
- `security_admin` role and `GET /admin` (`page === 'reserved'`) remain untouched.
- `RoleMiddleware` and `LockerPolicy` continue to return `403 Forbidden` if `security_admin` attempts admin parcel/locker mutations.
- Central rate limiters (`login`, `otp.verify`, `otp.resend`) remain in `app/Providers/AppServiceProvider.php`.

---

## 4. Domain Events (Extensibility Hooks for Member 4)

Module 3 emits four lightweight Laravel domain events (with **no listeners or audit tables yet**). All mutating success events are dispatched inside `DB::afterCommit()` so rolled-back transactions never produce false audit entries:

| Event Class | Public Readonly Properties | Dispatched When |
| --- | --- | --- |
| `App\Events\LockerAssigned` | `LockerAssignment $assignment`, `Locker $locker`, `Parcel $parcel`, `?int $actorId` | A locker is assigned manually or via `ParcelService::ready()` |
| `App\Events\LockerReleased` | `LockerAssignment $assignment`, `Locker $locker`, `Parcel $parcel`, `string $reason` (`collected` \| `parcel_cancelled`) | A locker is released via recipient pickup or parcel cancellation |
| `App\Events\ParcelPickupCompleted` | `Parcel $parcel`, `?Locker $locker`, `CarbonInterface $collectedAt` | A recipient completes pickup and the parcel transitions to `collected` |
| `App\Events\ParcelPickupFailed` | `string $referenceHash`, `string $maskedReference`, `string $reason`, `?int $parcelId`, `?string $ipAddress`, `CarbonInterface $occurredAt` | Any failed pickup attempt (`unknown_reference`, `already_collected`, `parcel_not_ready`, `invalid_or_expired_otp`) |

> **Security Guarantee on `ParcelPickupFailed`:**
> - Plaintext OTP codes and full pickup references are **never** attached to the event.
> - `$referenceHash` is `hash('sha256', $normalizedReference)` so Member 4 can correlate repeated attacks against the same reference without storing raw secrets.
> - `$maskedReference` shows only the first 4 and last 4 characters (e.g. `A1B2...9E0F`, or `INVALID`).

### Example Listener Registration (for Member 4)

```php
// In App\Providers\AppServiceProvider::boot() or dedicated EventServiceProvider
Event::listen(ParcelPickupFailed::class, LogFailedPickupAttempt::class);
Event::listen(ParcelPickupCompleted::class, LogParcelCollection::class);
Event::listen(LockerAssigned::class, LogLockerAssignment::class);
Event::listen(LockerReleased::class, LogLockerRelease::class);
```

---

## 5. Existing Code & Test Note

- **1-line test update:** In `tests/Feature/OtpFlowTest.php` (line 51, inside `test_correct_code_is_consumed_once_and_parcel_stays_ready`), the status assertion was updated from `Parcel::READY` to `Parcel::COLLECTED` because `POST /verify` now completes the pickup lifecycle.
- **Untouched components:** `OtpService::verify()`, `ParcelPickupMail`, `tests/Feature/ConcurrentOtpVerificationTest.php`, and all Member 1 / Member 2 migrations remain completely intact.
