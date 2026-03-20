# Notification Microservice — End-to-End Event Flow Walkthrough

> **Plan ID**: `notification-microservice` · **Task**: TASK-024 · **Audience**: Developers
> **Generated**: 2026-03-20

---

## 1. Overview

The Pizza Generals Notification Microservice is an event-driven system built on **Laravel 13** that processes three families of events via **NATS JetStream**:

| Event Family | Subject Pattern | Handler | Output |
|---|---|---|---|
| Notifications | `notification.v1.*` | `NotificationHandler` | DB record + Reverb WebSocket broadcast + FCM push |
| Emails | `email.v1.*` | `EmailHandler` | Queued Laravel Mailable |
| Change Logs | `change_log.v1.*` | `ChangeLogHandler` | DB audit-trail record |

A long-running Artisan command (`consume:notifications`) pulls messages from a NATS JetStream durable consumer, deserializes them into typed DTOs, and routes them through an `EventRouter` to the appropriate handler. A REST API layer exposes the persisted data to clients.

---

## 2. Architecture Diagram

```mermaid
sequenceDiagram
    participant Ext as External Service
    participant NATS as NATS JetStream
    participant Cmd as consume:notifications
    participant Consumer as NotificationsConsumer
    participant Router as EventRouter
    participant NE as NotificationEvent (DB)
    participant NH as NotificationHandler
    participant EH as EmailHandler
    participant CLH as ChangeLogHandler
    participant DB as Database
    participant Reverb as Laravel Reverb
    participant FCM as Firebase FCM
    participant Mail as Laravel Mail Queue
    participant API as REST API
    participant Client as API Client

    Ext->>NATS: Publish message (e.g. notification.v1.single)
    Cmd->>Consumer: consume(batchSize)
    Consumer->>NATS: Pull batch from durable consumer
    NATS-->>Consumer: Payload message(s)
    Consumer->>NE: Idempotency check (event_id)
    Consumer->>NE: Create/update record (status: pending)
    Consumer->>Router: route(subject, EventPayloadDTO)

    alt subject = notification.v1.*
        Router->>NH: handle(payload)
        NH->>DB: Notification::create() per user
        NH->>Reverb: broadcast(NewNotificationEvent)
        NH->>FCM: sendToTokens() (if MOBILE/BOTH)
    else subject = email.v1.*
        Router->>EH: handle(payload)
        EH->>Mail: Mail::to(recipient)->queue(GenericNotificationMail)
    else subject = change_log.v1.*
        Router->>CLH: handle(payload)
        CLH->>DB: ChangeLog::create()
    end

    Consumer->>NE: markProcessed() / markFailed()

    Client->>API: GET /api/notifications?user_id=1
    API->>DB: Query notifications table
    DB-->>API: Notification records
    API-->>Client: JSON response (paginated)
```

---

## 3. Prerequisites

| Service | Purpose | Required |
|---|---|---|
| **NATS Server** (with JetStream enabled) | Event bus for all messages | Yes |
| **Relational Database** (MySQL/PostgreSQL/SQLite) | Persistence for notifications, change logs, events, device tokens | Yes |
| **Redis** | Queue driver for email sending, Reverb scaling (optional) | Recommended |
| **Laravel Reverb** | WebSocket server for real-time notification broadcasting | Yes (for web channel) |
| **Firebase Project** | FCM push notifications to mobile devices | Only if `FIREBASE_FCM_ENABLED=true` |
| **SMTP / Mail Provider** | Sending emails via Laravel Mail | Yes (for email events) |

---

## 4. Environment Variables

### NATS

| Variable | Description | Default |
|---|---|---|
| `NATS_URL` | Full NATS connection URL | `nats://localhost:4222` |
| `NATS_HOST` | NATS server hostname (fallback if URL not set) | `localhost` |
| `NATS_PORT` | NATS server port (fallback if URL not set) | `4222` |
| `NATS_USER` | NATS authentication username | `null` |
| `NATS_PASS` | NATS authentication password | `null` |
| `NATS_TOKEN` | NATS authentication token | `null` |
| `NATS_STREAM` | JetStream stream name | `NOTIFICATIONS` |
| `NATS_CONSUMER_NAME` | Durable consumer name | `notification-consumer` |
| `NATS_TIMEOUT` | Connection timeout in seconds | `1.0` |
| `NATS_RECONNECT` | Enable automatic reconnection | `true` |

### Firebase (FCM)

| Variable | Description | Default |
|---|---|---|
| `FIREBASE_CREDENTIALS` | Absolute path to Firebase service account JSON file | `storage/app/firebase-credentials.json` |
| `FIREBASE_PROJECT_ID` | Firebase project ID | `null` |
| `FIREBASE_FCM_ENABLED` | Enable/disable FCM push notifications | `false` |

### Broadcasting (Reverb)

| Variable | Description | Default |
|---|---|---|
| `BROADCAST_CONNECTION` | Broadcasting driver — must be `reverb` for real-time notifications | `null` |
| `REVERB_APP_KEY` | Reverb application key | — |
| `REVERB_APP_SECRET` | Reverb application secret | — |
| `REVERB_APP_ID` | Reverb application ID | — |
| `REVERB_HOST` | Reverb hostname for client connections | — |
| `REVERB_PORT` | Reverb client port | `443` |
| `REVERB_SCHEME` | Reverb scheme (`https` or `http`) | `https` |
| `REVERB_SERVER_HOST` | Reverb server bind address | `0.0.0.0` |
| `REVERB_SERVER_PORT` | Reverb server bind port | `8080` |

### Mail

| Variable | Description | Default |
|---|---|---|
| `MAIL_MAILER` | Mail driver (`smtp`, `ses`, `mailgun`, etc.) | `log` |
| `MAIL_HOST` | SMTP host | — |
| `MAIL_PORT` | SMTP port | — |
| `MAIL_USERNAME` | SMTP username | — |
| `MAIL_PASSWORD` | SMTP password | — |
| `MAIL_FROM_ADDRESS` | Default "from" email address | — |
| `MAIL_FROM_NAME` | Default "from" name | — |

### Database & Queue

| Variable | Description | Default |
|---|---|---|
| `DB_CONNECTION` | Database driver (`mysql`, `pgsql`, `sqlite`) | `sqlite` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database connection details | — |
| `QUEUE_CONNECTION` | Queue driver — `database` or `redis` recommended for emails | `database` |

---

## 5. Getting Started

### 5.1 Install Dependencies

```bash
composer install
npm install
```

### 5.2 Configure Environment

```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env` and set at minimum:

```dotenv
# NATS
NATS_URL=nats://localhost:4222
NATS_STREAM=NOTIFICATIONS
NATS_CONSUMER_NAME=notification-consumer

# Broadcasting
BROADCAST_CONNECTION=reverb
REVERB_APP_KEY=your-reverb-key
REVERB_APP_SECRET=your-reverb-secret
REVERB_APP_ID=your-reverb-app-id
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http

# Firebase (optional)
FIREBASE_FCM_ENABLED=false
# FIREBASE_CREDENTIALS=/path/to/firebase-credentials.json
# FIREBASE_PROJECT_ID=your-project-id

# Database
DB_CONNECTION=sqlite
# DB_DATABASE=/absolute/path/to/database.sqlite

# Queue (for email sending)
QUEUE_CONNECTION=database
```

### 5.3 Run Migrations

```bash
php artisan migrate
```

This creates four tables: `notifications`, `change_logs`, `notification_events`, `device_tokens`.

### 5.4 Start Required Services

Open separate terminals for each long-running process:

**Terminal 1 — Laravel Reverb WebSocket Server:**
```bash
php artisan reverb:start
```

**Terminal 2 — NATS Notification Consumer:**
```bash
php artisan consume:notifications
```

The consumer auto-creates the JetStream stream (`NOTIFICATIONS`) and durable consumer (`notification-consumer`) if they don't exist.

**Terminal 3 — Queue Worker (for email processing):**
```bash
php artisan queue:work
```

**Terminal 4 — Laravel Development Server (optional):**
```bash
php artisan serve
```

---

## 6. NATS Stream & Consumer Setup

### Automatic Setup

The `NatsClientFactory` automatically ensures the stream and consumer exist when the `consume:notifications` command starts:

1. **Stream**: Named by `NATS_STREAM` (default: `NOTIFICATIONS`), subscribing to subjects:
   - `notification.v1.>`
   - `email.v1.>`
   - `change_log.v1.>`

2. **Consumer**: A durable pull consumer named by `NATS_CONSUMER_NAME` (default: `notification-consumer`) attached to the stream.

### Manual Setup (NATS CLI)

If you prefer to pre-provision the stream and consumer:

```bash
# Create the stream
nats stream add NOTIFICATIONS \
  --subjects "notification.v1.>,email.v1.>,change_log.v1.>" \
  --storage file \
  --retention limits \
  --max-msgs=-1 \
  --max-bytes=-1 \
  --max-age=72h \
  --discard old

# Create the durable consumer
nats consumer add NOTIFICATIONS notification-consumer \
  --pull \
  --deliver all \
  --ack explicit \
  --max-deliver 3 \
  --filter ">"
```

### Publishing a Test Message

```bash
nats pub notification.v1.single '{
  "subject": "notification.v1.single",
  "data": {
    "user_ids": [1],
    "title": "Test Notification",
    "message": "Hello from NATS!",
    "type": "web",
    "data": {},
    "redirect_url": "/dashboard"
  },
  "meta": {
    "correlation_id": "test-001",
    "timestamp": "2026-03-20T12:00:00Z"
  }
}'
```

---

## 7. Event Subjects & Payloads

All NATS messages share a common envelope structure:

```json
{
  "subject": "<subject_string>",
  "data": { /* event-specific payload */ },
  "meta": {
    "correlation_id": "uuid-string",
    "timestamp": "2026-03-20T12:00:00Z"
  }
}
```

The `EventPayloadDTO::fromNatsMessage()` factory parses this envelope, determines the `EventType` from the `subject` prefix, and deserializes `data` into the appropriate inner DTO.

### 7.1 Notification Event (`notification.v1.*`)

**Subject examples**: `notification.v1.single`, `notification.v1.order_update`, `notification.v1.promo`

```json
{
  "subject": "notification.v1.order_update",
  "data": {
    "user_ids": [1, 2, 3],
    "title": "Order #1234 Updated",
    "message": "Your order status changed to 'preparing'.",
    "type": "both",
    "data": {
      "order_id": 1234,
      "status": "preparing"
    },
    "redirect_url": "/orders/1234"
  },
  "meta": {
    "correlation_id": "a1b2c3d4-e5f6-7890-abcd-ef1234567890",
    "timestamp": "2026-03-20T14:30:00Z"
  }
}
```

**`data` fields:**

| Field | Type | Required | Description |
|---|---|---|---|
| `user_ids` | `int[]` | Yes* | Target user IDs |
| `user_id` | `int` | Yes* | Single target user ID (alternative to `user_ids`) |
| `title` | `string` | Yes | Notification title |
| `message` / `body` | `string` | Yes | Notification body text |
| `type` | `string` | Yes | Channel: `web`, `mobile`, or `both` |
| `data` | `object` | No | Arbitrary payload data |
| `redirect_url` | `string` | No | URL to redirect on click |

*Provide either `user_ids` (array) or `user_id` (single).

**Processing flow:**
1. `NotificationHandler` iterates each `userId` and creates a `Notification` DB record.
2. If channel is `web` or `both`: dispatches `NewNotificationEvent` via Reverb on private channel `App.Models.User.{userId}` as event `notification.new`.
3. If channel is `mobile` or `both`: queries active `DeviceToken` records for the user and sends via `FirebaseMessagingService::sendToTokens()`.

### 7.2 Email Event (`email.v1.*`)

**Subject examples**: `email.v1.send`, `email.v1.welcome`, `email.v1.newsletter`

```json
{
  "subject": "email.v1.send",
  "data": {
    "recipients": ["user@example.com", "admin@example.com"],
    "subject": "Your Weekly Summary",
    "body": "<h1>Summary</h1><p>Here is your weekly report...</p>",
    "template": null,
    "template_data": {}
  },
  "meta": {
    "correlation_id": "b2c3d4e5-f6a7-8901-bcde-f12345678901",
    "timestamp": "2026-03-20T09:00:00Z"
  }
}
```

**`data` fields:**

| Field | Type | Required | Description |
|---|---|---|---|
| `recipients` | `string[]` | Yes* | Array of recipient email addresses |
| `email` | `string` | Yes* | Single recipient (alternative to `recipients`) |
| `subject` / `type` | `string` | Yes | Email subject line |
| `body` / `message` / `newsletter_content` | `string` | Yes | Email body (HTML supported) |
| `template` | `string` | No | Blade view name for custom template |
| `template_data` | `object` | No | Data passed to the Blade template |

*Provide either `recipients` (array) or `email` (single).

**Processing flow:**
1. `EmailHandler` creates a `GenericNotificationMail` mailable for each recipient.
2. The mailable uses the specified `template` Blade view if it exists, otherwise falls back to `emails.notification`.
3. Each email is queued via `Mail::to($recipient)->queue($mailable)`.

### 7.3 Change Log Event (`change_log.v1.*`)

**Subject examples**: `change_log.v1.user.updated`, `change_log.v1.order.created`

```json
{
  "subject": "change_log.v1.order.created",
  "data": {
    "user_id": 5,
    "entity_type": "order",
    "entity_id": 1234,
    "action": "created",
    "changes": {
      "status": { "from": null, "to": "pending" },
      "total": { "from": null, "to": 29.99 }
    },
    "message": "Order #1234 created by user 5",
    "metadata": {
      "ip_address": "192.168.1.1"
    }
  },
  "meta": {
    "correlation_id": "c3d4e5f6-a7b8-9012-cdef-123456789012",
    "timestamp": "2026-03-20T16:45:00Z"
  }
}
```

**`data` fields:**

| Field | Type | Required | Description |
|---|---|---|---|
| `user_id` | `int` | No | ID of the user who made the change |
| `entity_type` | `string` | No | Type of entity changed (derived from subject if absent) |
| `entity_id` | `int` | Yes | ID of the changed entity |
| `action` | `string` | No | Action performed (derived from subject if absent) |
| `changes` | `object` | No | Map of field changes with `from`/`to` values |
| `message` | `string` | No | Human-readable description |
| `metadata` | `object` | No | Additional context (IP, user agent, etc.) |

> **Note**: `entity_type` and `action` can be derived from the subject. For `change_log.v1.order.created`, `entity_type=order` and `action=created`.

**Processing flow:**
1. `ChangeLogHandler` creates a `ChangeLog` DB record with all fields.

---

## 8. API Reference

Base URL: `/api`

> **Note**: Authentication middleware is not yet configured. All endpoints are currently unguarded.

### 8.1 Notifications

#### List Notifications
```
GET /api/notifications?user_id={id}&status={status}&per_page={n}
```

| Parameter | Type | Required | Description |
|---|---|---|---|
| `user_id` | integer | Yes | Filter by user ID |
| `status` | string | No | `read`, `unread`, or `all` (default: `all`) |
| `per_page` | integer | No | Items per page, 1–100 (default: `15`) |

**Response** `200 OK`:
```json
{
  "data": [
    {
      "id": 1,
      "user_id": 1,
      "type": "notification.v1.order_update",
      "title": "Order #1234 Updated",
      "body": "Your order status changed to 'preparing'.",
      "data": {
        "order_id": 1234,
        "redirect_url": "/orders/1234"
      },
      "is_read": false,
      "read_at": null,
      "created_at": "2026-03-20T14:30:00Z"
    }
  ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "last_page": 3, "per_page": 15, "total": 42 }
}
```

#### Show Notification
```
GET /api/notifications/{id}
```

**Response** `200 OK`:
```json
{
  "data": {
    "id": 1,
    "user_id": 1,
    "type": "notification.v1.order_update",
    "title": "Order #1234 Updated",
    "body": "Your order status changed to 'preparing'.",
    "data": { "order_id": 1234, "redirect_url": "/orders/1234" },
    "is_read": false,
    "read_at": null,
    "created_at": "2026-03-20T14:30:00Z"
  }
}
```

#### Mark Notification as Read
```
PATCH /api/notifications/{id}/read
```

**Response** `200 OK`:
```json
{
  "data": {
    "id": 1,
    "user_id": 1,
    "type": "notification.v1.order_update",
    "title": "Order #1234 Updated",
    "body": "...",
    "data": {},
    "is_read": true,
    "read_at": "2026-03-20T15:00:00Z",
    "created_at": "2026-03-20T14:30:00Z"
  }
}
```

#### Mark All Notifications as Read
```
POST /api/notifications/read-all
```

| Parameter | Type | Required | Description |
|---|---|---|---|
| `user_id` | integer | Yes | User whose notifications to mark |

**Request Body**:
```json
{ "user_id": 1 }
```

**Response** `200 OK`:
```json
{
  "message": "Notifications marked as read.",
  "count": 12
}
```

### 8.2 Change Logs

#### List Change Logs
```
GET /api/change-logs?entity_type={type}&entity_id={id}&user_id={userId}&per_page={n}
```

| Parameter | Type | Required | Description |
|---|---|---|---|
| `entity_type` | string | No | Filter by entity type (e.g., `order`, `user`) |
| `entity_id` | integer | No | Filter by entity ID (requires `entity_type`) |
| `user_id` | integer | No | Filter by user who made the change |
| `per_page` | integer | No | Items per page, 1–100 (default: `15`) |

**Response** `200 OK`:
```json
{
  "data": [
    {
      "id": 1,
      "user_id": 5,
      "entity_type": "order",
      "entity_id": 1234,
      "action": "created",
      "changes": {
        "status": { "from": null, "to": "pending" }
      },
      "metadata": { "ip_address": "192.168.1.1" },
      "created_at": "2026-03-20T16:45:00Z"
    }
  ],
  "links": { "..." : "..." },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1 }
}
```

#### Show Change Log
```
GET /api/change-logs/{id}
```

**Response** `200 OK`:
```json
{
  "data": {
    "id": 1,
    "user_id": 5,
    "entity_type": "order",
    "entity_id": 1234,
    "action": "created",
    "changes": { "status": { "from": null, "to": "pending" } },
    "metadata": { "ip_address": "192.168.1.1" },
    "created_at": "2026-03-20T16:45:00Z"
  }
}
```

### 8.3 Emails

#### Send Email (Publish to NATS)
```
POST /api/emails/send
```

**Request Body**:
```json
{
  "recipients": ["user@example.com"],
  "subject": "Welcome!",
  "body": "<h1>Welcome</h1><p>Thanks for signing up.</p>",
  "template": null,
  "template_data": {}
}
```

| Field | Type | Required | Description |
|---|---|---|---|
| `recipients` | `string[]` | Yes | Email addresses (min 1, each must be valid email) |
| `subject` | string | Yes | Email subject line (max 255 chars) |
| `body` | string | Yes | Email body (HTML) |
| `template` | string | No | Blade template name |
| `template_data` | object | No | Data for the Blade template |

**Response** `202 Accepted`:
```json
{ "message": "Email event published." }
```

**Response** `503 Service Unavailable` (NATS connection failure):
```json
{ "message": "Failed to publish email event." }
```

> This endpoint publishes an `email.v1.send` event to NATS. The actual email is sent asynchronously by the consumer → `EmailHandler` → Laravel Mail queue.

### 8.4 Device Tokens

#### Register Device Token
```
POST /api/device-tokens
```

**Request Body**:
```json
{
  "user_id": 1,
  "token": "fcm-device-token-string",
  "platform": "android"
}
```

| Field | Type | Required | Description |
|---|---|---|---|
| `user_id` | integer | Yes | User ID (must exist in `users` table) |
| `token` | string | Yes | FCM device token (max 500 chars) |
| `platform` | string | Yes | `ios`, `android`, or `web` |

**Response** `201 Created`:
```json
{
  "data": {
    "id": 1,
    "user_id": 1,
    "platform": "android",
    "is_active": true,
    "created_at": "2026-03-20T10:00:00Z"
  }
}
```

> Uses `updateOrCreate` on the `token` field — re-registering an existing token updates the `user_id` and `platform`.

#### Deactivate Device Token
```
DELETE /api/device-tokens/{id}
```

**Response** `200 OK`:
```json
{ "message": "Device token deactivated." }
```

> Sets `is_active = false` instead of deleting the record.

---

## 9. Consumer Command

### Usage

```bash
php artisan consume:notifications [--batch-size=10]
```

| Option | Default | Description |
|---|---|---|
| `--batch-size` | `10` | Number of messages to fetch per NATS pull batch |

### Behavior

1. **Startup**: Creates a `NatsClientFactory`, connects to NATS, ensures the JetStream stream and durable consumer exist.
2. **Pull Loop**: Fetches messages in batches using `Consumer::handle()` with:
   - `setBatching($batchSize)` — messages per pull
   - `setExpires(5.0)` — pull request timeout (seconds)
   - `setDelay(0.5)` — delay between empty batches
   - `setIterations(PHP_INT_MAX)` — run indefinitely
3. **Per Message**:
   - Computes `event_id` as `md5(rawJson + replyTo)` for idempotency.
   - Checks if a `NotificationEvent` with this `event_id` is already `processed` — skips if so.
   - Creates/updates a `NotificationEvent` record with `status: pending`.
   - Deserializes the raw JSON via `EventPayloadDTO::fromNatsMessage()`.
   - Routes through `EventRouter::route()` to the matching handler.
   - On success: marks the event as `processed`.
   - On failure: marks the event as `failed` with the error message.
4. **Auto-ACK**: Messages are automatically acknowledged on successful handling (third parameter `true` in `Consumer::handle()`).

### Signal Handling

The command registers POSIX signal handlers (requires `pcntl` extension):

- **`SIGTERM`**: Calls `$consumer->shutdown()` — sets `running = false`, loop exits after current message.
- **`SIGINT`** (Ctrl+C): Same as `SIGTERM`.

Graceful shutdown ensures the current message finishes processing before the consumer exits.

### Running in Production

```bash
# Supervised process (e.g., systemd, supervisord)
php artisan consume:notifications --batch-size=25
```

Example **Supervisor** configuration:

```ini
[program:notification-consumer]
command=php /path/to/artisan consume:notifications --batch-size=25
autostart=true
autorestart=true
stopwaitsecs=30
stopsignal=SIGTERM
stdout_logfile=/var/log/notification-consumer.log
stderr_logfile=/var/log/notification-consumer-error.log
```

---

## 10. Component Reference

### DTOs (`app/DTOs/`)

| Class | Responsibility |
|---|---|
| `NotificationChannel` | String-backed enum: `web`, `mobile`, `both` |
| `EventType` | String-backed enum: `notification`, `email`, `change_log`. Provides `subjectPrefix()` and `fromSubject()` for mapping NATS subjects to types. |
| `NotificationPayloadDTO` | Readonly DTO for notification event data. Supports `user_id` (single) or `user_ids` (array). Factory: `fromArray()`. |
| `EmailPayloadDTO` | Readonly DTO for email event data. Supports `email` (single) or `recipients` (array). Factory: `fromArray()`. |
| `ChangeLogPayloadDTO` | Readonly DTO for change log event data. Derives `entity_type` and `action` from subject if not in payload. Factory: `fromArray()`. |
| `EventPayloadDTO` | Wrapper DTO containing event metadata and a typed inner payload. Factory: `fromNatsMessage()` parses JSON and routes to the correct inner DTO. |

### Event Consume Pipeline (`app/Services/EventConsume/`)

| Class | Responsibility |
|---|---|
| `NatsClientFactory` | Creates configured `Basis\Nats\Client` instances. Ensures JetStream stream and durable consumer exist. Provides `healthCheck()` for connectivity testing. |
| `EventRouter` | Holds registered `HandlerInterface` instances. Routes events by iterating handlers and calling `supports(subject)`, then delegates to the first match. |
| `HandlerInterface` | Contract: `handle(EventPayloadDTO): void` and `supports(string $subject): bool`. |
| `AbstractHandler` | Base class implementing `supports()` via `$subjectPrefix` string prefix match. |
| `NotificationsConsumer` | Long-running pull loop. Manages idempotency via `NotificationEvent` model, deserializes messages, routes through `EventRouter`, handles errors and shutdown. |

### Handlers

| Class | Subject Prefix | Responsibility |
|---|---|---|
| `NotificationHandler` | `notification.v1.` | Persists `Notification` per user, broadcasts `NewNotificationEvent` via Reverb (web/both channels), pushes via FCM (mobile/both channels). |
| `EmailHandler` | `email.v1.` | Queues a `GenericNotificationMail` per recipient via `Mail::to()->queue()`. |
| `ChangeLogHandler` | `change_log.v1.` | Persists a `ChangeLog` record to the database. |

### Supporting Services

| Class | Responsibility |
|---|---|
| `FirebaseMessagingService` | Wraps `kreait/firebase-php` Messaging. Guarded by `FIREBASE_FCM_ENABLED` flag. Provides `sendToToken()` and `sendToTokens()`. Logs errors without crashing the consumer. |
| `NewNotificationEvent` | Laravel broadcast event implementing `ShouldBroadcastNow`. Broadcasts on private channel `App.Models.User.{userId}` as event `notification.new`. |
| `GenericNotificationMail` | Laravel Mailable. Uses a custom Blade `template` if provided and the view exists, otherwise falls back to `emails.notification`. |

### Models (`app/Models/`)

| Model | Table | Key Features |
|---|---|---|
| `Notification` | `notifications` | Scopes: `forUser()`, `unread()`, `read()`. Method: `markAsRead()`. Casts: `data` → array, `read_at` → datetime. |
| `ChangeLog` | `change_logs` | Scopes: `forEntity()`, `byAction()`. Casts: `changes` → array, `metadata` → array. |
| `NotificationEvent` | `notification_events` | Idempotency record. Scopes: `pending()`, `failed()`. Methods: `markProcessed()`, `markFailed()`. Unique on `event_id`. |
| `DeviceToken` | `device_tokens` | Scopes: `active()`, `forPlatform()`. Unique on `token`. `is_active` boolean for soft-deactivation. |

### Service Provider

`AppServiceProvider` registers these singletons:

| Binding | Resolution |
|---|---|
| `NatsClientFactory` | `NatsClientFactory::fromConfig()` |
| `FirebaseMessagingService` | `FirebaseMessagingService::fromConfig(logger)` |
| `EventRouter` | New instance with `[NotificationHandler, EmailHandler, ChangeLogHandler]` |
| `NotificationsConsumer` | Auto-resolved singleton |

---

## 11. Troubleshooting

### Consumer won't connect to NATS

**Symptom**: `consume:notifications` exits immediately with a connection error.

**Checks**:
1. Verify NATS is running: `nats server check connection`
2. Verify `NATS_URL` in `.env` is correct and reachable from the app host.
3. If using auth, ensure `NATS_USER`/`NATS_PASS` or `NATS_TOKEN` are set.
4. Ensure JetStream is enabled on the NATS server (`jetstream` in `nats-server.conf`).

### No real-time notifications via Reverb

**Symptom**: Notifications persist to DB but WebSocket clients don't receive events.

**Checks**:
1. Ensure `BROADCAST_CONNECTION=reverb` in `.env` (not `null`).
2. Verify Reverb is running: `php artisan reverb:start`.
3. Check `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_APP_ID` are set.
4. The `AppServiceProvider::boot()` logs a warning if `BROADCAST_CONNECTION` is `null` — check `storage/logs/laravel.log`.
5. Ensure the frontend subscribes to the correct private channel: `App.Models.User.{userId}` listening for event `notification.new`.

### FCM push notifications not sending

**Symptom**: Mobile users don't receive push notifications.

**Checks**:
1. Ensure `FIREBASE_FCM_ENABLED=true` in `.env`.
2. Verify `FIREBASE_CREDENTIALS` points to a valid service account JSON file.
3. Verify `FIREBASE_PROJECT_ID` is set correctly.
4. Ensure the user has active device tokens registered via `POST /api/device-tokens`.
5. Check logs for `FCM send failed` messages.
6. Ensure the notification channel is `mobile` or `both` (not `web`).

### Emails not being sent

**Symptom**: Email events are consumed but no emails arrive.

**Checks**:
1. Ensure the queue worker is running: `php artisan queue:work`.
2. Verify `MAIL_MAILER` is set to a real driver (not `log`).
3. Check SMTP credentials (`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`).
4. Verify the Blade template exists if `template` is specified in the payload — otherwise the handler falls back to `emails.notification`.
5. Check `failed_jobs` table for queue failures.

### Duplicate events / messages processed twice

**Symptom**: Same notification appears multiple times in the database.

**Explanation**: The consumer implements idempotency via the `notification_events` table. Each message gets an `event_id` (MD5 of raw JSON + reply subject). If a record with that `event_id` and `status=processed` already exists, the message is skipped.

**Checks**:
1. Verify the `notification_events` table has a unique index on `event_id`.
2. If duplicates still occur, the same logical event may be published with different JSON serializations (e.g., different key ordering). Ensure publishers produce deterministic JSON.

### Consumer crashes and messages re-deliver

**Symptom**: Consumer exits mid-processing, and the same messages get re-delivered.

**Explanation**: JetStream re-delivers unacknowledged messages. The consumer auto-ACKs on success. If the consumer crashes before ACK, the message will be re-delivered — the idempotency check in `NotificationEvent` prevents duplicate processing.

**Resolution**: Run the consumer under a process supervisor (Supervisor, systemd) with `autorestart=true` and `stopsignal=SIGTERM` for graceful shutdown.

### API returns 422 Validation Error

**Common causes**:
- `GET /api/notifications` — missing required `user_id` parameter.
- `POST /api/emails/send` — `recipients` must be an array of valid email addresses.
- `POST /api/device-tokens` — `user_id` must exist in `users` table; `platform` must be `ios`, `android`, or `web`.

---

## 12. Verification Checklist

Use this checklist to validate the end-to-end flow is working:

- [ ] NATS server is running with JetStream enabled
- [ ] `php artisan migrate` completes without errors
- [ ] `php artisan reverb:start` starts the WebSocket server
- [ ] `php artisan consume:notifications` starts and logs `NATS consumer started`
- [ ] Publishing a `notification.v1.single` message via `nats pub` creates a record in the `notifications` table
- [ ] The `notification_events` table shows the event as `processed`
- [ ] `GET /api/notifications?user_id=1` returns the persisted notification
- [ ] Publishing an `email.v1.send` message triggers a queued email (check `jobs` table or mail log)
- [ ] Publishing a `change_log.v1.user.updated` message creates a record in the `change_logs` table
- [ ] `POST /api/emails/send` returns `202 Accepted` and the event appears in the consumer logs
- [ ] `POST /api/device-tokens` registers a token; subsequent notifications to that user attempt FCM delivery
- [ ] Sending `SIGTERM` to the consumer process results in a graceful shutdown message
