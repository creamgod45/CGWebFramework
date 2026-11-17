# Linker stateful/stateless dual-mode design

> Historical design proposal. See the [Linker architecture](../Linker/architecture.md) and [site endpoint reference](../site-endpoints.md) for the implemented routes and payloads.

## Problem

Linker currently mounts every component as a server-side instance. Rendering
`@linker('alias')` creates a UUID and writes component state plus revision into
Cache for 30 minutes. This is necessary for wizards, drafts, and any interaction
whose trusted state must survive between calls.

Pure server calculations and request-scoped operations do not need that state.
Creating a Cache record for them adds runtime registrations, abandoned records,
and expiry handling without providing useful consistency.

The current optimistic revision check also has a race: two PHP requests can read
the same revision before either writes. Both pass the check and the last write
wins. The JavaScript queue prevents this inside one page, but cannot protect
multiple tabs, devices, retries, or direct HTTP clients.

## Decision

Support two explicit Linker modes while keeping one component registry, response
format, dispatcher policy, and declarative frontend API.

- **Stateful** remains the default. It uses UUID, Cache state, revision checking,
  sliding idle expiry, and an atomic per-instance lock.
- **Stateless** creates no InstanceStore record. It uses a user- and
  component-bound temporary signed URL, then creates a fresh component object for
  each call.

Both modes may perform reads or writes. Linker secures and transports the call;
database transaction, row locking, unique constraints, and business idempotency
remain responsibilities of the called method.

Components declare mode. Pages continue using `@linker('alias')`; pages cannot
silently change a component's consistency model.

## Component contract

```php
enum LinkerMode: string
{
    case Stateful = 'stateful';
    case Stateless = 'stateless';
}

abstract class LinkerComponent
{
    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateful;
    }
}
```

A stateless component overrides `mode()`:

```php
final class CalculatorLinker extends LinkerComponent
{
    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }
}
```

The registry validates the declared mode during provider boot. An alias always
has one mode. Using the same alias as stateful on one page and stateless on
another is forbidden.

## Mount output

Stateful mount keeps the existing DOM contract:

```html
<div data-linker="ticket"
     data-linker-mode="stateful"
     data-linker-instance="uuid"
     data-linker-rev="3">
```

Stateless mount writes no Cache record:

```html
<div data-linker="calculator"
     data-linker-mode="stateless"
     data-linker-url="/linker/stateless/calculator?...signature...">
```

`data-linker-mode` may be omitted for existing stateful HTML during migration;
JavaScript treats a host with `data-linker-instance` as stateful.

## Routes and request schemas

Use separate endpoints. This prevents an optional `instance/rev/token` request
shape from growing mode-confusion branches.

```text
POST /linker/call/{component?}         stateful; existing route/body contract
POST /linker/stateless/{component}     stateless; signed route
```

Stateful request:

```json
{
  "component": "ticket",
  "instance": "uuid",
  "rev": 3,
  "method": "next",
  "args": {}
}
```

Stateless request:

```json
{
  "method": "calculate",
  "args": {
    "request_id": "optional business idempotency uuid"
  }
}
```

Stateless component alias comes only from the signed route. A body field cannot
replace it.

## Stateless token

`StatelessLinkerToken` generates a Laravel temporary signed route containing:

- component alias;
- authenticated user id;
- standard signed-route expiry;
- absolute capability expiry.

Default proposal:

```text
idle signed URL lifetime: 30 minutes
absolute capability lifetime: 8 hours
```

Each accepted successful call returns a renewed URL. Renewal uses
`min(now + idle lifetime, absolute expiry)`. No Cache record is needed because
the signed absolute timestamp travels inside the URL and cannot be modified
without invalidating the signature.

Validation failures may also receive a renewed URL because they represent a
recognized, authorized user action. Policy, unknown-method, signature, user,
mode, fatal, and throttling failures do not renew it.

The server clock decides validity when the request arrives. A request accepted
before expiry may finish after expiry; its response still cannot renew beyond
the absolute limit.

## Stateless validation flow

```mermaid
sequenceDiagram
    autonumber
    participant V as Blade view
    participant T as StatelessLinkerToken
    participant B as Browser/linker.js
    participant M as Auth/CSRF/Throttle
    participant C as Stateless controller
    participant R as Registry/Dispatcher
    participant P as Authorize/Validate
    participant D as Database/services

    V->>T: issue(alias, user, absolute expiry)
    T-->>V: temporary signed URL
    V-->>B: data-linker-url
    B->>M: POST URL + method + args
    M->>C: authenticated request
    C->>C: verify signature, expiry, user, alias

    alt invalid or expired token
        C-->>B: expired
    else valid token
        C->>R: resolve alias and assert Stateless mode
        R->>P: referer → Computable → Authorize → Validate
        alt denied
            P-->>B: policy
        else invalid args
            P-->>B: validation + optional renewed URL
        else accepted
            P->>D: query, transaction, or service call
            D-->>P: result
            P-->>C: LinkerResponse
            C->>T: renew within absolute expiry
            C-->>B: response + next URL
            B->>B: replace data-linker-url
        end
    end
```

Validation layers remain ordered:

1. authenticated web route;
2. CSRF middleware;
3. rate limit;
4. signed URL integrity and expiry;
5. signed user id equals authenticated user;
6. signed route alias;
7. registry entry exists and declares stateless mode;
8. referer allowlist;
9. `#[Computable]` method exposure;
10. `#[Authorize]` policy;
11. `#[Validate]` argument validation;
12. method-owned transaction and idempotency.

Signed URL is a scoped capability. It does not replace authentication, CSRF, or
business policy.

## Stateful lifetime

Stateful records gain lifecycle metadata:

```php
[
    'alias' => 'ticket',
    'state' => [],
    'rev' => 3,
    'created_at' => 1788230400,
    'renewed_at' => 1788230400,
    'expires_at' => 1788232200,
    'absolute_expires_at' => 1788259200,
]
```

Default proposal:

```text
idle TTL: 30 minutes
minimum renewal interval: 90 seconds
absolute lifetime: 8 hours
```

When renewal is due, set
`expires_at = min(now + idle TTL, absolute_expires_at)`. Do not add 60 seconds
to the old expiry; that makes an actively used instance eventually expire.

Successful calls always persist state and revision. Recognized, authorized
validation failures renew lifetime without incrementing revision. Policy,
unknown-method, conflict, fatal, and expired responses do not renew.

## Stateful atomic revision

Move stateful `read → compare rev → dispatch → persist` into one per-instance
Cache lock.

```mermaid
sequenceDiagram
    participant A as Request A rev=3
    participant B as Request B rev=3
    participant L as Instance lock
    participant S as InstanceStore

    A->>L: acquire instance lock
    B->>L: wait
    A->>S: read rev=3
    A->>A: dispatch
    A->>S: write rev=4
    A->>L: release
    B->>L: acquire
    B->>S: read rev=4
    B->>B: supplied 3 != stored 4
    B-->>B: conflict
    B->>L: release
```

Lock key includes user id and instance UUID. Different instances remain
parallel. Lock wait timeout returns a service response instead of fatal. Lock
duration must cover dispatch and persistence; timeout values become Linker
configuration.

The cache store must support Laravel atomic locks. Configuration validation and
`linker:list`/health checks must fail clearly when a stateful store lacks lock
support.

## Stateless concurrency and writes

Stateless has no Linker revision because no Linker state exists. Multiple valid
calls may execute. This is correct for calculations and reads.

For writes:

- transaction protects multi-step database changes;
- row lock or optimistic model version protects concurrent edits;
- unique constraint protects domain uniqueness;
- optional `request_id` plus business idempotency record protects non-repeatable
  effects such as payments, emails, or external jobs.

Linker must not pretend a browser queue provides server consistency. Calls from
another tab, device, retrying proxy, or direct client bypass that queue.

## JavaScript transport

Keep argument collection, confirmation, response state writes, failure handling,
and pipeline execution shared.

Transport selection uses host attributes:

```text
stateful host  → global stateful endpoint + instance + rev
stateless host → host data-linker-url + method + args
```

Replace the string-keyed queue Map with `WeakMap<Element, Promise>`:

- same host remains serialized;
- different hosts remain parallel;
- stateful and stateless hosts never collide;
- removed DOM hosts do not remain in a global Map.

Stateless responses replace `host.dataset.linkerUrl` when a renewed URL exists.
Stateful responses continue updating revision only when numeric `rev` is present.

Normalize transport errors before `handleFailure`:

```text
401/403 policy response       → policy
invalid/expired signed URL    → expired
419 CSRF/session expiry       → expired
429 throttle                  → service
non-JSON or 5xx               → fatal
network exception             → report + fatal transport result
```

`aria-busy` is removed in `finally`. A rejected fetch cannot poison the host
queue; the next call still runs. Pipeline action exceptions remain reported,
switch the pipeline into failed state, and allow later `catch`/`always` steps.

## Mode interaction and failure matrix

| Situation | Expected behavior | Risk |
|---|---|---|
| Same stateful host, rapid events | JS queue serializes | common, low after queue |
| Same stateful UUID, two requests | server lock; one succeeds, stale one conflicts | uncommon, high without lock |
| Different stateful UUIDs | execute in parallel | common |
| Same stateless host, rapid events | JS queue serializes | common |
| Same signed URL, multiple clients | all valid calls may execute | expected; business layer owns dedupe |
| Stateless token renewal race | both renewed URLs valid within same absolute cap | harmless |
| Stateful alias on stateless endpoint | policy response | mode-confusion defense |
| Stateless alias on stateful endpoint | policy response | mode-confusion defense |
| Signed URL copied to another user | signed user mismatch; policy | authorization defense |
| Token expires while page stays open | warning; user reloads/remounts | expected after absolute cap |
| Fetch/pipeline JavaScript error | report; clear busy; queue continues | UX/diagnostics |

## Testing

### Pest unit and feature tests

- Stateful mount creates InstanceStore record and emits UUID/revision.
- Stateless mount emits signed URL and creates no InstanceStore record.
- Valid signed request dispatches registered stateless component.
- Expired, modified, wrong-user, and wrong-alias signatures fail.
- Stateful and stateless aliases cannot cross endpoints.
- Referer, `#[Computable]`, `#[Authorize]`, and `#[Validate]` behave identically
  in both modes.
- Stateful stale revision returns conflict.
- Stateful same-revision contenders under one lock yield one success and one
  conflict.
- Different stateful instances do not share a lock.
- Lock timeout returns service and leaves state/revision unchanged.
- Stateful lifetime renewal observes 90-second interval and 8-hour cap.
- Authorized validation failure renews without revision increment.
- Stateless renewal never exceeds signed absolute expiry.
- Same stateless URL can execute concurrent pure calls without shared state.
- Stateless idempotent write fixture creates one database side effect for the
  same `request_id`.
- Transaction failure rolls back and returns fatal without leaking details.
- Existing Linker tests remain unchanged and green.

Deterministic unit tests cover lock orchestration with a fake lock/store. An
optional Redis integration test may spawn two workers and assert the same final
revision. It is skipped when the dedicated Redis test store is unavailable.

### JavaScript tests

Use Node's built-in `node:test`; do not add a test framework solely for this
change. Extract transport/queue decisions into importable functions where
needed.

- Calls on one host preserve order.
- Calls on different hosts do not wait for each other.
- Stateful request includes instance/rev; stateless request uses signed URL and
  excludes them.
- Renewed stateless URL replaces host URL.
- First network failure is reported and second queued call still runs.
- 419, 429, malformed JSON, and 500 normalize correctly.
- Pipeline action error runs matching `catch` and all `always` steps.
- `aria-busy` clears for success, failure, and exception.

Pest may verify server-rendered attributes and HTTP contracts. It must not use
source-string assertions as a substitute for JavaScript behavior tests.

## Configuration

```dotenv
LINKER_STATEFUL_IDLE_MINUTES=30
LINKER_STATEFUL_RENEW_INTERVAL_SECONDS=90
LINKER_STATEFUL_MAX_LIFETIME_MINUTES=480
LINKER_STATEFUL_LOCK_SECONDS=60
LINKER_STATEFUL_LOCK_WAIT_SECONDS=3

LINKER_STATELESS_IDLE_MINUTES=30
LINKER_STATELESS_MAX_LIFETIME_MINUTES=480
```

Existing `LINKER_TTL_MINUTES` remains a deprecated fallback for the stateful
idle value during migration.

## Backward compatibility and rollout

1. Add mode enum/config/token/lock abstractions without changing current DOM.
2. Make existing aliases explicitly or implicitly stateful; run existing tests.
3. Add atomic stateful controller path and lifetime metadata migration-on-read.
4. Add stateless mount and endpoint.
5. Refactor JavaScript queue/transport with stateful compatibility tests.
6. Add one stateless calculator probe and full HTTP tests.
7. Add race and JavaScript tests.
8. Update Linker architecture, README, health checks, and `.env.example`.

Old records lacking lifecycle metadata are treated as stateful records created at
first read, capped by the new maximum lifetime from that moment. Deployment does
not require flushing active instances.

## Non-goals

- Stateless mode does not guarantee read-only behavior.
- Stateless mode does not provide global idempotency automatically.
- Browser queue is not a database lock.
- Signed URL is not a replacement for policy or CSRF.
- This change does not auto-remount a component after absolute expiry.
