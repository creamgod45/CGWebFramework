# Linker dual-mode implementation plan

Design source:
[`2026-09-01-linker-dual-mode-design.md`](2026-09-01-linker-dual-mode-design.md)

## Working rules

- Keep existing stateful behavior green after every phase.
- Write failing tests before production changes.
- Do not combine mode dispatch, lifetime, locking, and JavaScript refactoring in
  one commit.
- Use deterministic fake-store tests for race orchestration; keep real Redis
  concurrency test optional.
- Preserve unrelated user changes in the working tree.

## Phase 1: Test fixtures and mode contract

Files:

- create `app/Support/Linker/LinkerMode.php`;
- update `app/Http/LinkerComponents/LinkerComponent.php`;
- update `app/Support/Linker/LinkerRegistry.php`;
- create stateful/stateless probe components under `tests/Fixtures` or test-local
  classes;
- create `tests/Feature/LinkerModeTest.php`.

Tests first:

1. Existing component defaults to `Stateful`.
2. Stateless probe reports `Stateless`.
3. Registry rejects invalid/empty aliases as before.
4. Registry exposes resolved mode without instantiating component.
5. One alias cannot change mode during a process.

Implementation:

1. Add backed enum.
2. Add overridable static `mode()` defaulting to stateful.
3. Add registry mode lookup/validation.

Verify:

```bash
APP_URL=http://localhost OTEL_SDK_DISABLED=true php artisan test \
  tests/Feature/LinkerModeTest.php \
  tests/Feature/LinkerScaffoldTest.php
```

Commit target:

```text
feat: declare linker component transport mode
```

## Phase 2: Stateful lifecycle metadata

Files:

- update `config/linker.php`;
- update `.env.example`;
- update `app/Support/Linker/InstanceStore.php`;
- create `tests/Unit/LinkerInstanceLifetimeTest.php`.

Tests first using `Carbon::setTestNow()`:

1. New record contains created, renewed, idle expiry, and absolute expiry.
2. Renewal before 90 seconds preserves existing expiry.
3. Renewal at 90 seconds resets idle expiry.
4. Renewal never passes eight-hour cap.
5. Authorized validation touch changes expiry without changing revision/state.
6. Legacy record receives metadata on read without being discarded.
7. Expired metadata is rejected even if cache backend has not evicted record yet.

Implementation:

1. Add stateful idle, renew interval, maximum lifetime config.
2. Keep `LINKER_TTL_MINUTES` fallback.
3. Centralize record creation/normalization/renewal in InstanceStore.
4. Persist using record `expires_at` rather than always `now + ttl`.

Verify:

```bash
APP_URL=http://localhost OTEL_SDK_DISABLED=true php artisan test \
  tests/Unit/LinkerInstanceLifetimeTest.php \
  tests/Feature/TicketWizardTest.php
```

Commit target:

```text
feat: bound linker instance lifetime
```

## Phase 3: Atomic stateful dispatch

Files:

- update `app/Support/Linker/InstanceStore.php`;
- refactor `app/Http/Controllers/LinkerController.php`;
- create `app/Support/Linker/LinkerDispatchResult.php` only if needed to return
  response plus revision cleanly;
- create `tests/Feature/LinkerStatefulRaceTest.php`.

Tests first:

1. Same instance and same supplied revision: first contender succeeds, second
   returns conflict.
2. State/revision match winning request only.
3. Different instances use different lock keys.
4. Lock timeout returns service response and does not invoke component method.
5. Exception releases lock.
6. Validation renewal does not increment revision.
7. Policy and unknown method do not renew.

Implementation:

1. Add per-user/per-instance lock key.
2. Move read, alias/revision checks, hydration, dispatch, revision increment, and
   persistence into one lock callback.
3. Map lock wait timeout to service response.
4. Validate configured cache store supports atomic locks.

Explicit Redis integration test:

- enabled only with `LINKER_REDIS_INTEGRATION_TESTS=true`;
- start two worker processes behind a barrier;
- assert response statuses are one success and one conflict;
- assert final revision increments once.

Verify:

```bash
APP_URL=http://localhost OTEL_SDK_DISABLED=true php artisan test \
  tests/Feature/LinkerStatefulRaceTest.php \
  tests/Feature/LinkerRefererTest.php \
  tests/Feature/TicketWizardTest.php
```

Commit target:

```text
fix: make linker revision dispatch atomic
```

## Phase 4: Stateless token and mount

Files:

- create `app/Support/Linker/StatelessLinkerToken.php`;
- update `app/Support/Linker/LinkerAttributes.php`;
- update `config/linker.php` and `.env.example`;
- create `tests/Feature/LinkerStatelessMountTest.php`.

Tests first:

1. Stateless mount emits alias, mode, and signed URL.
2. Stateless mount emits no UUID/revision.
3. Stateless mount leaves InstanceStore empty.
4. Signed URL binds alias, user, standard expiry, and absolute expiry.
5. Stateful mount output remains compatible.
6. URL renewal respects idle and absolute limits.

Implementation:

1. Add stateless idle/maximum lifetime config.
2. Add token issuer and renewer.
3. Branch LinkerAttributes mount by registered component mode.

Verify:

```bash
APP_URL=http://localhost OTEL_SDK_DISABLED=true php artisan test \
  tests/Feature/LinkerStatelessMountTest.php \
  tests/Feature/LinkerBladeComponentTest.php
```

Commit target:

```text
feat: mount stateless linker capabilities
```

## Phase 5: Stateless HTTP endpoint

Files:

- create `app/Http/Requests/StatelessLinkerRequest.php`;
- create `app/Http/Controllers/StatelessLinkerController.php`;
- update `routes/web.php`;
- reuse/refactor common dispatch policy in `LinkerComponent`;
- create `tests/Feature/LinkerStatelessCallTest.php`.

Tests first:

1. Valid signed call succeeds without InstanceStore.
2. Expired and modified signatures return Linker expired JSON.
3. Signed user mismatch returns policy.
4. Route alias cannot be replaced through body.
5. Stateful alias on stateless endpoint returns policy.
6. Stateless alias on stateful endpoint returns policy.
7. Guest, referer, Computable, Authorize, Validate, and throttle contracts.
8. Successful and authorized-validation calls receive renewed URL.
9. Policy, unknown method, fatal, and invalid token receive no renewed URL.
10. Stateless component can perform transaction-backed DB write.
11. Same business `request_id` fixture produces one side effect.

Implementation:

1. Add signed route inside existing authenticated web group.
2. Validate signature manually in controller so expiry returns consistent JSON,
   not signed-middleware HTML.
3. Resolve alias from route only and assert Stateless mode.
4. Reuse dispatch order and LinkerResponse.
5. Append renewed URL to eligible responses.

Verify:

```bash
APP_URL=http://localhost OTEL_SDK_DISABLED=true php artisan test \
  tests/Feature/LinkerStatelessCallTest.php \
  tests/Feature/LinkerRefererTest.php
```

Commit target:

```text
feat: dispatch stateless linker calls
```

## Phase 6: Shared JavaScript transport

Files:

- refactor `resources/js/linker.js`;
- optionally create `resources/js/linker/transport.js`;
- create `tests/js/linker-transport.test.js`;
- update `package.json` with `test:js` using `node --test`.

Tests first:

1. Stateful transport sends global endpoint, instance, and revision.
2. Stateless transport sends signed host URL without instance/revision.
3. Same-host calls remain ordered.
4. Different-host calls run independently.
5. Renewed URL updates stateless host.
6. Network failure is reported and does not poison next queued call.
7. 419, 429, malformed JSON, and 500 normalize to defined Linker kinds.
8. Busy state clears on every outcome.
9. Pipeline throw runs later catch/always steps.

Implementation:

1. Replace queue Map with host-keyed WeakMap.
2. Extract request creation and response normalization.
3. Keep argument/state/pipeline behavior shared.
4. Update revision and signed URL conditionally.
5. Report fetch errors before returning fatal transport result.

Verify:

```bash
npm run test:js
npm run build
```

Commit target:

```text
feat: route linker calls by host transport mode
```

## Phase 7: Documentation and health checks

Files:

- update `docs/Linker/README.md`;
- update `docs/Linker/architecture.md`;
- update `scripts/linker-check.php` if present;
- update `app/Console/Commands/LinkerListCommand.php`;
- update `.env.example`.

Document:

- choosing stateful versus stateless;
- signed URL is not authorization;
- stateful lock requirement;
- stateless write/idempotency responsibility;
- expiry and reload behavior;
- deployment compatibility and legacy record handling.

Health checks:

1. Print each registered component mode.
2. Verify stateful cache store read/write and atomic lock.
3. Verify stateless route exists and token can be generated.
4. Detect invalid lifetime relationships.

Verify:

```bash
php artisan linker:list
APP_URL=http://localhost OTEL_SDK_DISABLED=true php artisan test
npm run test:js
npm run build
vendor/bin/pint --test
git diff --check
```

Commit target:

```text
docs: document linker transport modes
```

## Final review

Review specifically for:

- lock held across complete stateful mutation and persistence;
- no component class name exposed to client;
- signed alias/user/expiry cannot be replaced through body;
- no Stateless call writes InstanceStore;
- no JavaScript queue key collision;
- no silent fetch rejection;
- no renewal beyond absolute cap;
- no accidental auto-retry of write operations;
- existing stateful wire format remains accepted.
