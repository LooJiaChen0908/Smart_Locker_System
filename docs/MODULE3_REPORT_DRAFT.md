# Module 3: Virtual Locker & Secure Pickup System — Project Report Draft

*Ready-to-use sections for the BTIS2073 Information Security and Assurance Project Report.*

---

## 3. System Functions (Module 3: Locker & Pickup System)

Module 3 completes the end-to-end smart parcel locker workflow by connecting parcel registration (Module 1) and one-time password verification (Module 2) to virtual locker inventory management, concurrency-safe locker assignment, and atomic recipient pickup release.

### 3.1 Virtual Locker Management (Administrator)
- **Inventory & Filtering (`GET /admin/lockers`):** Administrators (`role:admin`) view total, available, occupied, and maintenance locker metrics, search lockers by code or location, filter by status, and see which active parcel occupies each locker.
- **Locker Creation (`POST /admin/lockers`):** Administrators can register additional virtual locker bays with unique uppercase codes (e.g., `L-A01`–`L-C04`), physical zone location, compartment size (`small`, `medium`, `large`), and optional operational notes. Fifteen virtual lockers are pre-seeded idempotently via `LockerSeeder`.
- **Safe Status Management (`PATCH /admin/lockers/{locker}/status`):** Administrators can toggle unassigned lockers between `available` and `maintenance`. Manual status changes on `occupied` lockers are strictly blocked while an active parcel assignment exists, and unassigned lockers cannot be manually flagged `occupied` without an associated parcel.

### 3.2 Virtual Locker Assignment & Lifecycle Integration
- **Direct Locker Assignment (`POST /admin/parcels/{parcel}/assign-locker`):** Administrators can assign any `available` locker to a `pending` or `ready_for_pickup` parcel directly from the Parcel Details view.
- **Mark Ready Integration (`ParcelService::ready()`):** Marking a parcel ready preserves any pre-assigned locker, assigns an administrator-selected `locker_id`, or automatically allocates the next available virtual locker inside the same database transaction before sending pickup and OTP notifications.
- **Cancellation Auto-Release (`ParcelService::cancel()`):** Cancelling a `pending` or `ready_for_pickup` parcel atomically invalidates unused OTPs, marks the active locker assignment as `cancelled`, and returns the occupied locker to `available` for immediate reuse.
- **Customer Read-Only Visibility (`/customer/dashboard`):** Authenticated customers can see the read-only locker code and location for their own parcels whose status is `ready_for_pickup`, without exposing sensitive pickup references or OTP hashes.

### 3.3 Recipient Pickup & Secure Locker Release
- **Unified Pickup Endpoint (`GET /pickup` → `GET /verify`, `POST /verify`):** Recipients submit their 32-character pickup reference and 6-digit OTP on the verification portal.
- **Atomic Verification & Release (`PickupService::completePickup()`):** Within a single database transaction, the system locks the parcel, verifies and consumes the OTP via `OtpService::consumeForLockedParcel()`, transitions the parcel to `collected` with a `collected_at` timestamp, releases the locker assignment (`status = released`, `release_reason = collected`), and returns the locker to `available`.
- **One-Time Locker Release Confirmation (`GET /verify/success`):** Upon successful pickup, the unlocked locker code, location, tracking number, and collection timestamp are flashed once in the session (`session()->pull(...)`) and displayed to the recipient; refreshing or revisiting the URL redirects back to `/verify`.

---

## 4. Security Risks and Requirements (Module 3)

| Risk ID | Security Risk / Threat | Potential Impact | Security Requirement |
| --- | --- | --- | --- |
| **R3-1** | **Unauthorized Locker Tampering / Privilege Escalation** | Non-admin users (`customer`, `security_admin`, or unauthenticated guests) could view locker occupancy, put lockers into maintenance, or reassign lockers. | Enforce server-side RBAC (`auth`, `role:admin`, `LockerPolicy`, `ParcelPolicy::assignLocker`) on every locker management and assignment endpoint. |
| **R3-2** | **Race Conditions & Duplicate Locker Assignments** | Concurrent admin requests could assign two parcels to the same locker or two lockers to the same parcel, causing misdelivery or physical theft. | Enforce concurrency-safe row locking (`DB::transaction` + `lockForUpdate()`) plus database-level uniqueness constraints for active assignments. |
| **R3-3** | **Duplicate Pickup / Replay Attacks** | An attacker or accidental double-submission replaying a pickup request could re-trigger locker release after the locker has been reassigned to another recipient's parcel. | Atomically consume the OTP, mark the parcel `collected`, and release the locker in one locked transaction; reject any pickup request on non-ready parcels. |
| **R3-4** | **Reference & Parcel Status Enumeration** | Distinct error messages for "unknown reference", "already collected", "cancelled", or "wrong OTP" would leak parcel existence and lifecycle state to attackers. | Return an identical generic HTTP `422` error message across all failure conditions while still persisting failed OTP attempt counts. |
| **R3-5** | **Orphaned / Corrupted Locker State** | Manually toggling an occupied locker to `available` or `maintenance` would decouple locker inventory from active parcels and allow double-allocation. | Enforce a state-integrity safeguard blocking manual status changes on actively occupied lockers until the parcel is collected or cancelled. |
| **R3-6** | **Sensitive Data Leakage in Logs/URLs/Session** | Exposing OTPs or full pickup references in URLs, session flashes, or monitoring events increases credential theft risk. | Keep pickup confirmation in one-time server session flash (never in query strings) and emit only hashed/masked references in `ParcelPickupFailed` events. |

---

## 5. Security Features Implemented (Module 3)

1. **Layered Role-Based Access Control (RBAC):** All administrative locker routes sit behind Laravel's `auth` and `role:admin` middleware and are further protected by Form Request authorization and Eloquent policies (`LockerPolicy`, `ParcelPolicy::assignLocker`). Unauthorized roles (`security_admin`, `customer`, `null`) receive `403 Forbidden`, and guests are redirected to `/login`.
2. **Database-Level Unique-Active Invariants:** The `locker_assignments` table uses nullable `UNIQUE` columns (`active_locker_id`, `active_parcel_id`). Active rows populate both columns with the locker and parcel IDs, whereas released/cancelled rows set them to `NULL`. Because both MySQL and SQLite allow multiple `NULL` values while enforcing uniqueness on non-`NULL` values, duplicate active assignments are impossible even outside application code, while preserving full audit history.
3. **Canonical Row-Locking Order (Deadlock Prevention):** All transactional service operations (`LockerService`, `ParcelService`, `PickupService`) execute inside `DB::transaction(..., 3)` using pessimistic `lockForUpdate()` in a strict canonical table order: **`parcels` → `lockers` → `locker_assignments` → `parcel_otps`**. This prevents race conditions and avoids circular-wait deadlocks.
4. **Atomic Pickup with Persistent Failed-Attempt Tracking:** `PickupService::completePickup()` locks the parcel first and calls `OtpService::consumeForLockedParcel()`. If verification fails, the transaction commits cleanly so the incremented OTP failure counter is persisted (enforcing lockout after 5 attempts) while leaving the locker `occupied`. If verification succeeds, OTP consumption, parcel collection, and locker release succeed or roll back atomically.
5. **Anti-Enumeration Responses:** Unknown references, pending/cancelled/already-collected parcels, expired codes, and wrong OTPs all return the exact same HTTP `422` JSON payload, protected by IP- and reference-scoped rate limiting (`throttle:otp.verify`).
6. **One-Time Session Flash Confirmation:** Locker release confirmation data (`locker_code`, `locker_location`, `tracking_number`, `collected_at`) is stored in a one-time session flash consumed via `session()->pull()`, preventing replayable confirmation URLs or shoulder-surfing on shared kiosks.
7. **Sanitized Security Event Hooks (Member 4 Readiness):** `LockerAssigned`, `LockerReleased`, `ParcelPickupCompleted`, and `ParcelPickupFailed` events are dispatched after commit (never exposing plaintext OTPs or full pickup references), cleanly decoupling Module 3 from Member 4's security monitoring module.

---

## 6. Testing and Results (Module 3)

Automated feature tests were executed using PHPUnit 11.5 on PHP 8.4 with an isolated in-memory SQLite database (`RefreshDatabase`) and Laravel `Mail::fake()`, alongside a full Vite 7 production asset build (`npm run build`).

| Test ID | Test Suite & Case | Security / Functional Focus | Expected Outcome | Result |
| --- | --- | --- | --- | --- |
| **TC-3.1** | `LockerManagementTest::test_locker_routes_enforce_admin_rbac` | RBAC enforcement | Guests redirected (`302 /login`); `security_admin`, `customer`, and roleless users receive `403` on all locker endpoints. | **PASS** |
| **TC-3.2** | `LockerManagementTest::test_admin_can_list_filter_create_and_toggle_locker_status` | Locker CRUD & filtering | Admin creates lockers (unique uppercase code), filters by code/status, and toggles `available` ↔ `maintenance`. | **PASS** |
| **TC-3.3** | `LockerManagementTest::test_occupied_locker_cannot_be_manually_switched_and_unassigned_cannot_be_marked_occupied` | State integrity safeguard | Manual status change on an `occupied` locker and manual `occupied` flag on an unassigned locker return `422` validation errors. | **PASS** |
| **TC-3.4** | `LockerManagementTest::test_locker_seeder_is_idempotent_and_creates_15_virtual_lockers` | Idempotent seeding | Seeding creates 15 virtual lockers; re-seeding does not duplicate rows or overwrite existing statuses. | **PASS** |
| **TC-3.5** | `LockerAssignmentTest::test_admin_can_assign_available_locker_and_duplicates_are_prevented` | Duplicate assignment prevention | Assigning an occupied locker, assigning a maintenance locker, or assigning a second locker to an already-assigned parcel all fail with `422`; `LockerAssigned` dispatched on success. | **PASS** |
| **TC-3.6** | `LockerAssignmentTest::test_database_unique_active_columns_block_duplicate_active_assignments` | Schema-level invariant | Direct duplicate active insert throws `UniqueConstraintViolationException`. | **PASS** |
| **TC-3.7** | `LockerAssignmentTest::test_ready_auto_assigns_locker_and_cancel_releases_it_for_reuse` | `ready()` & `cancel()` integration | `ready()` auto-assigns an available locker (fails cleanly when none remain); `cancel()` releases the locker to `available` and clears unique active columns for reuse. | **PASS** |
| **TC-3.8** | `LockerAssignmentTest::test_cancelled_or_collected_parcel_cannot_be_assigned_a_locker` | Terminal state protection | Assigning a locker to a `collected` or `cancelled` parcel is rejected (`403`) and locker remains `available`. | **PASS** |
| **TC-3.9** | `ParcelPickupTest::test_pickup_redirect_route_points_to_verify` | Route usability | `GET /pickup` redirects cleanly to `/verify`. | **PASS** |
| **TC-3.10** | `ParcelPickupTest::test_normal_pickup_consumes_otp_marks_collected_releases_locker_and_allows_reuse` | End-to-end pickup & reuse | Customer sees read-only locker code; valid pickup consumes OTP, sets `collected` + `collected_at`, releases locker to `available`, shows one-time confirmation, and permits immediate locker reuse. | **PASS** |
| **TC-3.11** | `ParcelPickupTest::test_duplicate_pickup_is_blocked_and_does_not_release_reassigned_locker` | Duplicate pickup prevention | Replaying pickup after collection returns generic `422`, preserves original `collected_at`, does not release the locker reassigned to another parcel, and emits sanitized `ParcelPickupFailed`. | **PASS** |
| **TC-3.12** | `ParcelPickupTest::test_failed_otp_attempts_persist_locker_stays_occupied_and_anti_enumeration_holds` | Anti-enumeration & attempt lockout | Failed attempts persist up to 5-attempt lockout; wrong OTP, pending parcel, already-collected parcel, and unknown reference return identical `422` JSON responses while locker stays `occupied`. | **PASS** |
| **TC-REG** | Full regression suite (`AdminAccessTest`, `ParcelManagementTest`, `OtpFlowTest`, `PortalPagesTest`, `ExampleTest`) | Backward compatibility | All Module 1 & Module 2 tests pass alongside Module 3 (**30 passed, 1 optional MySQL concurrency test skipped, 276 assertions**). | **PASS** |

---

## 7. Limitations and Future Improvements (Module 3)

### Current Limitations
1. **Virtual Locker Simulation:** Locker compartments and unlocking actions are simulated in software rather than interfaced with physical IoT solenoid relays or door-closed reed sensors.
2. **Manual Reassignment Flow:** Once a parcel is assigned to a locker, changing it to a different locker currently requires cancelling or completing pickup; a dedicated admin "reassign locker" workflow is not yet exposed.
3. **Uncollected Parcel Expiry:** There is no scheduled background job to automatically flag or release lockers occupied by overdue uncollected parcels (e.g., after 72 hours).
4. **Concurrency Test Environment:** SQLite in-memory testing verifies transactional correctness and unique-key invariants, while multi-connection `SELECT ... FOR UPDATE` lock contention requires running the MySQL integration environment (`PARCEL_MYSQL_TEST=1`).

### Recommended Future Improvements
1. **IoT Hardware Relay Integration:** Connect `LockerReleased` events to a signed MQTT/TLS microcontroller gateway with door-status telemetry to verify physical door closure before returning a locker to `available`.
2. **Overdue Parcel Scheduler:** Add a Laravel scheduled command to notify recipients of aging parcels and alert administrators when a locker exceeds its maximum hold duration.
3. **Size-Aware Auto-Assignment:** Capture parcel dimensions (`small` / `medium` / `large`) at registration so `ParcelService::ready()` automatically matches parcels to appropriately sized lockers.
4. **Audit & Anomaly Integration (Member 4):** Attach persistent listeners to `LockerAssigned`, `LockerReleased`, `ParcelPickupCompleted`, and `ParcelPickupFailed` to feed the `security_admin` dashboard with brute-force alerts and locker access trails.
