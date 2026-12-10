# Parcel Pickup Portal

A Laravel 12 and Vue 3 portal for BTIS2073 Information Security and Assurance. Administrators register parcels, mark them ready, and track email delivery. Recipients verify pickup using a reference and a six-digit code. Verification consumes the code and leaves the parcel ready for pickup.

## Local setup

1. Use PHP 8.2 or later with the PDO MySQL extension, Composer, a MySQL server, and a Node version supported by the locked Vite release. Vite 7 requires Node 20.19+ or 22.12+.
2. Install the existing locked dependencies.

   ```powershell
   composer install
   npm ci
   ```

3. If this is a new checkout, copy `.env.example` to `.env` and run `php artisan key:generate`. For an existing installation, keep its application key and merge the new portal settings into the existing environment file.
4. Create an empty MySQL database for a fresh installation. Set `DB_CONNECTION=mysql` and fill in the database connection settings in `.env`. Set `APP_URL` to the URL recipients can reach.
5. Generate a dedicated OTP secret and set `PARCEL_OTP_SECRET` to the resulting 64 hexadecimal characters. Keep the secret in your environment configuration.

   ```powershell
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

6. Set `MAIL_MAILER=smtp` and configure the SMTP host, port, authentication, and sender address. Use a local SMTP catcher for development. The default sample points to port 2525.
7. In the local environment, set `DEV_ADMIN_EMAIL` and `DEV_ADMIN_PASSWORD` to create a development administrator. Set the corresponding `DEV_SECURITY_ADMIN_*` values if you also need the reserved security role. Supply distinct email addresses and passwords of 12 to 72 bytes. Seeding skips an address already in the database.
8. Apply the additive migrations, seed the development user, and build the frontend.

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

The four domain tables coexist with Laravel's framework tables. Parcel status and parcel-scoped history indexes support the dashboard and resend queries. Foreign keys preserve parcel, OTP, and notification history. Registration time is the parcel's `created_at` value.

## Security and lifecycle

- Laravel sessions protect the admin area. The role middleware and parcel policy enforce access on the server. Login validates and rate-limits credentials, regenerates the session on success, and invalidates it on sign-out. State-changing requests use CSRF protection.
- A new parcel starts pending. Marking it ready sends a pickup announcement and a separate initial code. Cancellation invalidates unused codes. A recipient email change rotates the reference and sends a fresh code to the updated address if the parcel is ready.
- Pickup references contain 128 bits of randomness. OTPs use `random_int()` and preserve leading zeros. Storage contains an HMAC-SHA256 digest bound to the parcel and challenge ID. Verification uses constant-time comparison, a five-minute expiry, and five attempts per challenge.
- OTP generation, consumption, and parcel updates lock the parcel row first. Verification then locks the current challenge. A future pickup operation can lock the same parcel and call `OtpService::consumeForLockedParcel()` in its transaction. Commit a failed verification if its attempt counter should persist.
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

The test runs additive migrations and removes its own fixtures. Both workers attempt verification while another connection holds the parcel lock. The test requires exactly one successful consumption.
