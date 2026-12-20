# Smart Parcel & Locker Pickup Web Portal

A Laravel 12 and Vue 3 project for BTIS2073 Information Security and Assurance. Run the application from the repository root. The separate `Module1_Admin_Parcel_Management` folder is an earlier module snapshot.

## Portal walkthrough

1. Sign in as a parcel administrator at `/login`. Register a parcel with the test customer's email. Choose an available virtual locker or let **Mark ready for pickup** assign one. With no free locker, the parcel stays pending.
2. Check **Notification history**. Both the announcement and the six-digit code email include the pickup location and reference. In a local Mailpit setup, use SMTP port 2525 and open http://127.0.0.1:8025 to read captured mail. Mailpit does not forward it to a real mailbox.
3. At the pickup location, open **Verify Pickup** at `/verify`. Enter the reference and latest code. A customer signed in at `/customer/dashboard` can instead select their own ready parcel to fill the reference automatically.
4. Successful verification consumes the code, marks the parcel collected and frees the virtual locker in one transaction. The read-only receipt can be refreshed in the same session for five minutes. **Close receipt** clears it immediately. The customer and parcel administrator can view the released locker in the parcel history.
5. Sign in separately as a security administrator at `/admin` to review sign-ins, pickup events, locker changes, failed requests, alerts and temporary blocks. Only the security role can release a block. The parcel administrator manages parcels, notifications and lockers.

The lockers simulate the pickup process. The portal has no connection to physical locks.

## Local setup

1. Use PHP 8.2 or later with the PDO MySQL extension, Composer, a MySQL server, and a Node version supported by the locked Vite release. Vite 7 requires Node 20.19+ or 22.12+.
2. Install the existing locked dependencies.

   ```powershell
   composer install
   npm ci
   ```

3. If this is a new checkout, copy `.env.example` to `.env` and run `php artisan key:generate`. For an existing installation, keep its application key and merge the new portal settings into the existing environment file.
4. Create an empty MySQL database and configure `DB_CONNECTION=mysql` plus the connection settings in `.env`. Alternatively, for a local SQLite demo enable PDO SQLite, create `database/database.sqlite`, set `DB_CONNECTION=sqlite` and set `DB_DATABASE` to its absolute path with forward slashes. Set `APP_URL` to the address used to open the portal.
5. Generate a dedicated OTP secret and set `PARCEL_OTP_SECRET` to the resulting 64 hexadecimal characters. Keep the secret in your environment configuration.

   ```powershell
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

6. Set `MAIL_MAILER=smtp` and configure the SMTP host, port, authentication, and sender address. Use a local SMTP catcher for development. The default sample points to port 2525.
7. For local development, configure all three pairs in `.env`. Use distinct addresses and private passwords of 12 to 72 bytes. Existing accounts are left unchanged. Blank pairs skip the corresponding role.

   | Role | Email | Password |
   | --- | --- | --- |
   | Parcel administrator | `DEV_ADMIN_EMAIL` | `DEV_ADMIN_PASSWORD` |
   | Security administrator | `DEV_SECURITY_ADMIN_EMAIL` | `DEV_SECURITY_ADMIN_PASSWORD` |
   | Customer | `DEV_CUSTOMER_EMAIL` | `DEV_CUSTOMER_PASSWORD` |

8. Apply migrations, seed the accounts and 15 virtual lockers, then build and serve the portal. For an existing local install, preserve the database, keys and `.env`. Add the missing settings and run the same steps.

   ```powershell
   php artisan migrate
   php artisan db:seed
   npm run build
   php artisan serve
   ```

Open `/` for the homepage, `/login` for administrative sign-in, and `/verify` for recipient verification. If using XAMPP Apache, point the virtual host's document root at the project's `public` directory.

## Source layout

| Location | Responsibility |
| --- | --- |
| `routes/web.php` | Public and administrative routes, session middleware, and throttles |
| `app/Http` | Controllers, form requests, and role middleware |
| `app/Policies/ParcelPolicy.php` | Parcel authorization and permitted state transitions |
| `app/Services` | Parcel lifecycle, OTP transactions, and email delivery |
| `app/Models` and `database/migrations` | Domain relationships, schema, and indexes |
| `resources/js` and `resources/views` | Vue screens, Blade entry point, and email template |
| `tests/Feature` | Authentication, parcels, OTPs, notifications, and the concurrency check |

## Database design

```mermaid
erDiagram
    USERS ||--o{ PARCELS : registers
    PARCELS ||--o{ PARCEL_OTPS : generates
    PARCELS ||--o{ NOTIFICATION_LOGS : has
    PARCEL_OTPS |o--o{ NOTIFICATION_LOGS : references

    PARCELS ||--o{ LOCKER_ASSIGNMENTS : uses
    LOCKERS ||--o{ LOCKER_ASSIGNMENTS : stores
    USERS |o--o{ LOCKER_ASSIGNMENTS : assigns

    LOCKERS {
        bigint id PK
        varchar code UK
        varchar location
        varchar size
        varchar status
    }

    LOCKER_ASSIGNMENTS {
        bigint id PK
        bigint locker_id FK
        bigint parcel_id FK
        bigint assigned_by FK
        bigint active_locker_id UK
        bigint active_parcel_id UK
        varchar status
        timestamp assigned_at
        timestamp released_at
        varchar release_reason
    }

    SECURITY_LOGS {
        bigint id PK
        varchar event
        varchar severity
        varchar ip
        bigint actor_id
        bigint parcel_id
        bigint locker_id
        varchar reason
        timestamp created_at
    }

    SECURITY_BLOCKS {
        bigint id PK
        varchar ip
        varchar scope
        timestamp expires_at
    }

    USERS {
        bigint id PK
        varchar name
        varchar email UK
        varchar password
        varchar role "nullable for existing accounts"
        varchar remember_token
        timestamp created_at
        timestamp updated_at
    }

    PARCELS {
        bigint id PK
        bigint registered_by FK
        varchar tracking_number UK
        varchar pickup_reference UK
        varchar recipient_name
        varchar recipient_email
        varchar recipient_phone "nullable"
        text description "nullable"
        varchar status
        timestamp ready_at
        timestamp collected_at
        timestamp cancelled_at
        timestamp created_at
        timestamp updated_at
    }

    PARCEL_OTPS {
        bigint id PK
        bigint parcel_id FK
        uuid challenge_id UK
        char otp_hash
        int attempts
        int max_attempts
        timestamp expires_at
        timestamp used_at
        timestamp invalidated_at
        timestamp created_at
        timestamp updated_at
    }

    NOTIFICATION_LOGS {
        bigint id PK
        bigint parcel_id FK
        bigint parcel_otp_id FK "nullable"
        varchar channel
        varchar type
        varchar recipient_email
        varchar status
        text failure_reason
        timestamp sent_at
        timestamp created_at
        timestamp updated_at
    }
```

Unique active parcel and locker IDs prevent duplicate assignments. Releasing a locker clears those two keys while preserving assignment history. Security logs retain identifiers for audit. Blocks are unique per IP and scope (login or pickup).

## Security and lifecycle

- Laravel sessions protect the admin area. The role middleware and parcel policy enforce access on the server. Login validates and rate-limits credentials, regenerates the session on success, and invalidates it on sign-out. State-changing requests use CSRF protection.
- A new parcel starts pending. Marking it ready sends a pickup announcement and a separate initial code. Cancellation invalidates unused codes. A recipient email change rotates the reference and sends a fresh code to the updated address if the parcel is ready.
- Pickup references contain 128 bits of randomness. OTPs use `random_int()` and preserve leading zeros. Storage contains an HMAC-SHA256 digest bound to the parcel and challenge ID. Verification uses constant-time comparison, a five-minute expiry, and five attempts per challenge.
- The parcel row is locked before assignment, verification, retry or cancellation. Ready parcels require an active locker for pickup. A successful pickup cannot be replayed. Cancellation frees the locker and invalidates the code. After a parcel becomes ready its tracking number is locked. Cancel and register a corrected parcel if needed.
- If an email fails, the parcel details show a warning. Check the recipient and SMTP settings. Use **Resend pickup email** to issue one complete message with a fresh code. This shares the public resend limits and invalidates the previous code. A sent status records acceptance by the mail transport.
- Security monitoring records a cluster alert after five failures from an IP in the same scope within ten minutes. Fifteen failures in that window trigger a 15-minute block for that scope. The dashboard supports filtering and audited early release. Logs omit plain codes, references and passwords.
- Resend requires a 60-second cooldown and allows three replacements per parcel in a rolling 15-minute window. Notification history preserves that limit across OTP replacement and recipient email changes. Public verification and resend also have IP limits and return generic results for well-formed unknown references.
- Delivery occurs after commit. The resend endpoint defers SMTP work until after the HTTP response on runtimes that support response flushing. The portal records pending, sent, or failed with a fixed failure message. The destination and delivery status are retained. Plaintext codes stay in memory until delivery and appear in the recipient email only. The ready announcement and code email both link to the verification page without embedding code or reference in the URL.
- For an HTTPS deployment, use `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and a shared rate-limit cache across application instances. Keep the database and SMTP credentials out of Git. Rotating the OTP secret invalidates existing codes, which recipients can replace through resend.

## Tests

Run the standard feature suite with the in-memory SQLite database and Laravel Mail fakes.

```powershell
php artisan test
```

The two-process concurrency test needs MySQL because it exercises row locks. Create a dedicated test database called `parcel_portal_test`. In a fresh terminal, set the connection details for that database and run the integration test.

```powershell
$env:DB_CONNECTION = 'mysql'
$env:DB_DATABASE = 'parcel_portal_test'
$env:PARCEL_MYSQL_TEST = '1'
php artisan test --filter ConcurrentOtpVerificationTest
```

The test runs additive migrations and removes its own fixtures. Both workers attempt verification while another connection holds the parcel lock. The test requires exactly one successful consumption. Run this test in a separate terminal and use only the dedicated test database.
