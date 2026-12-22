# PayKing

PayKing is an independent digital finance platform built on Laravel 10. It provides customers with a unified Naira wallet, domestic bank transfers, utility bill payments, gift card sales, crypto-to-cash settlement, identity verification (KYC), and real-time push notifications.

## Supported Features

- **Wallet & Transfers**
  - Customer Naira wallet with ledger tracking and transaction history (including PDF export).
  - Virtual account funding and domestic bank transfers/withdrawals.
  - Secure in-app peer-to-peer wallet transfers with idempotency and transaction PIN protection.
  - Beneficiary management.
- **Bill Payments**
  - Airtime top-ups.
  - Mobile data bundles.
  - Electricity bill payments (meter verification and vending).
  - Cable TV subscriptions (smartcard verification and vending).
- **Gift Card Sales**
  - Sell supported gift cards with category/subcategory rate lookup, transaction processing, and wallet settlement.
- **Crypto to Cash**
  - Supported crypto asset & network listing, live exchange rate calculation, deposit address generation, deposit intent tracking, and automated Naira wallet settlement.
- **Identity Verification (KYC)**
  - Tiered KYC onboarding (Tier 1, Tier 2, Tier 3) with BVN, NIN, and Driver's License verification.
- **Push Notifications & Platform Communications**
  - Firebase Cloud Messaging (FCM) push notifications, device token registration, broadcast announcements, and transactional email alerts.
- **Security & Administration**
  - Transaction PIN, new-device transaction limits, fraud checks, idempotency middleware, webhook signature verification, audit logging, and an admin dashboard with role-based permissions.

## Supported Provider Integrations

| Domain | Providers |
| --- | --- |
| Wallet & Bank Transfers | **Safe Haven**, **Nomba** |
| Bill Payments | **VTpass**, **Sugo (Sogo Africa)** |
| Gift Card Sales | **Breet** (and manual review workflow) |
| Crypto to Cash | **Breet**, **Sugo (Sogo Africa)** |
| Identity Verification (KYC) | **Dojah** |
| Push Notifications | **Firebase Cloud Messaging (FCM)** |
| Media Storage | **Cloudinary** |

## Technology Stack

- **Backend:** PHP 8.1+, Laravel 10, Laravel Sanctum
- **Database:** MySQL 8+ (SQLite supported for isolated automated tests)
- **Cache, Queue & Sessions:** Redis (`predis/predis`)
- **Permissions:** Spatie Laravel Permission
- **Push Notifications:** `kreait/firebase-php`, `laravel-notification-channels/fcm`
- **PDF Generation:** `barryvdh/laravel-dompdf`
- **Admin UI:** Blade, Yajra DataTables, Vite

## System Requirements

- PHP `>= 8.1` with extensions: `bcmath`, `curl`, `mbstring`, `openssl`, `pdo_mysql`, `zip`, `zlib`
- Composer 2+
- Node.js 18+ and NPM
- MySQL 8.0+ (or MariaDB 10.6+)
- Redis 6+

## Local Development Setup & Installation

1. **Clone / open the repository**
   ```bash
   cd /path/to/payking
   ```

2. **Install dependencies**
   ```bash
   composer install
   npm install
   ```

3. **Configure environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Ensure `DB_DATABASE`, `REDIS_HOST`, `APP_URL`, `ADMIN_DOMAIN`, and `API_DOMAIN` point to an isolated PayKing environment.

4. **Database setup & migrations**
   Create an empty database (e.g., `payking`), then run:
   ```bash
   php artisan migrate
   php artisan db:seed
   ```
   > **Note for duplicated databases:** A dedicated cleanup migration (`2026_12_19_000001_drop_removed_feature_tables_for_payking.php`) is included to drop tables exclusively belonging to removed features. Always take a full backup before running it on an existing database.

5. **Build frontend assets**
   ```bash
   npm run build
   ```

## Environment Configuration

Configure the following groups in `.env` (see `.env.example` for the complete template):

- **Application:** `APP_NAME=PayKing`, `APP_ENV`, `APP_URL`, `ADMIN_DOMAIN`, `API_DOMAIN`
- **Database & Redis:** `DB_*`, `REDIS_*`, `CACHE_DRIVER`, `QUEUE_CONNECTION`, `SESSION_DRIVER`
- **Mail:** `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`
- **Safe Haven:** `SAFE_HAVEN_BASE_URL`, `SAFE_HAVEN_CLIENT_ID`, `SAFE_HAVEN_CLIENT_ASSERTION`, `SAFE_HAVEN_ACCOUNT_NUMBER`
- **Nomba:** `NOMBA_BASE_URL`, `NOMBA_CLIENT_ID`, `NOMBA_CLIENT_SECRET`, `NOMBA_ACCOUNT_ID`, `NOMBA_WEBHOOK_SECRET`
- **VTpass:** `VTPASS_BASE_URL`, `VTPASS_API_KEY`, `VTPASS_PUBLIC_KEY`, `VTPASS_SECRET_KEY`
- **Sugo:** `SOGO_BASE_URL`, `SOGO_PUBLIC_KEY`, `SOGO_SECRET_KEY`, `SOGO_SIGNATURE`
- **Breet:** `BREET_BASE_URL`, `BREET_APP_ID`, `BREET_APP_SECRET`, `BREET_ENV`, `BREET_WEBHOOK_SECRET`, `BREET_WEBHOOK_VERIFY_IP`, `BREET_WEBHOOK_ALLOWED_IPS`
- **Dojah:** `DOJAH_BASE_URL`, `DOJAH_APP_ID`, `DOJAH_SEC_KEY`, `DOJAH_PUB_KEY`
- **Firebase / FCM:** `FCM_SERVER_KEY`, `FIREBASE_CREDENTIALS`, `FIREBASE_CREDENTIALS_BASE64`
- **Media & Auth:** `CLOUDINARY_*`, `GOOGLE_CLIENT_ID`

Never commit real credentials, service account JSON files, or secrets to version control.

## Queue Worker Configuration

PayKing uses queued jobs for push notifications, virtual account provisioning, webhook reconciliation, and bill transaction polling. Run a queue worker in production (e.g., via Supervisor):

```bash
php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
```

## Scheduled Tasks

Add the Laravel scheduler cron entry:

```cron
* * * * * cd /path/to/payking && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled tasks in `app/Console/Kernel.php`:
- `ProcessPendingBillTransaction` (every minute)
- `sugo:reconcile-webhooks` (every 5 minutes)
- `payment:reconcile-webhooks` (every 5 minutes)
- `devices:lift-restrictions` (hourly)
- `crypto:expire-intents` (hourly)
- `logs:archive` (daily)

## Push Notification Setup

1. Provide Firebase service account credentials via `FIREBASE_CREDENTIALS` (file path) or `FIREBASE_CREDENTIALS_BASE64`, or manage credentials through the Admin Dashboard at `/admin/push-notification/settings`.
2. Mobile/web clients register device tokens via `POST /api/auth/save-token`.
3. Notifications are dispatched asynchronously via `SendPushNotificationJob` and `SendBroadcastPushJob`.

## Webhook Configuration

Configure provider webhooks to point to:

- **Nomba:** `POST /api/webhook/nomba`
- **Safe Haven:** `GET /api/webhook/safehaven`
- **VTpass:** `POST /api/webhook/verify-vtu-bills`
- **Dojah (KYC):** `POST /api/webhook/kyc`
- **Sugo:** `POST /api/webhook/sogo`
- **Breet:** `POST /api/webhook/breet`

## Testing

Run the automated test suite using isolated testing configuration:

```bash
php artisan test
```

Ensure tests run against an isolated test database and mocked/fake HTTP providers so no live financial transactions, emails, or push notifications are triggered.

## Security Considerations

- **Idempotency:** Financial write endpoints enforce the `idempotency:true` middleware to prevent duplicate debits.
- **Webhook Verification:** Provider webhooks verify cryptographic signatures and/or IP allowlists before mutating balances.
- **Device & Tier Controls:** New-device transaction caps, account tier limits, and transaction PIN verification protect outgoing funds.
- **Sensitive Data Redaction:** Transaction logs redact sensitive payload fields (`ScrubSensitiveTransactionPayloads`).
- **Logging Channels:** Dedicated daily log channels (`payment`, `bills`, `fraud`, `kyc`, `account_manager`, `web3Logger`, `cryptoToCash`, `giftcard`) separate operational and security audit trails.

## Project Structure

```text
app/
├── Console/Commands/       # Reconciliation, log archival, device restriction & crypto intent commands
├── Events/                 # Account registration, Nomba verification, push notifications
├── Helpers/                # Domain loggers (Payment, Bill, Fraud, KYC, GiftCard, CryptoToCash, Web3), WalletLocking
├── Http/
│   ├── Controllers/v1/     # Auth, Bill, Crypto, KYC, Notification, Payment, Transaction, Admin, Webhook
│   ├── Middleware/         # Idempotency, tier limits, admin auth, verified account
│   ├── Requests/           # Form validation classes
│   └── Resources/          # API response transformers
├── Jobs/                   # Queued push notifications, Nomba account creation, bill polling
├── Listeners/              # Event handlers
├── Mail/                   # Transactional and broadcast mailables
├── Models/                 # Eloquent models for users, wallets, transactions, KYC, gift cards, crypto-to-cash
├── Notifications/          # Email, database, and FCM notification classes
└── Services/               # Safe Haven, Nomba, VTpass, Sugo, Breet, Dojah, FCM, Vending & Transaction services
config/                     # Application, services, logging, mail, queue, and provider configs
database/                   # Migrations, seeders, and factories
resources/views/            # Admin dashboard Blade views, email templates, PDF templates
routes/                     # api.php, admin.php, web.php, console.php, channels.php
tests/                      # Feature and unit test suites
```
