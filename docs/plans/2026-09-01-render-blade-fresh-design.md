# renderBlade fresh render design

## Problem

Fragment fingerprint compares current server-rendered HTML with last server response. It does not prove live browser DOM still matches that response. Form input properties, client state, widgets, and `data-state-init` can diverge after insertion.

Reset, restart, and successful-save flows require a clean remount. Returning `unchanged` in those flows can preserve stale input or skip state initialization.

## Decision

Add explicit `fresh` flag to `render.fragment` pipeline actions. `fresh` means request must not send known fingerprint. Server therefore returns complete HTML and client replaces target normally.

Fingerprint remains default for ordinary component refreshes, especially read-only lists and results.

## Data flow

1. Linker response emits `render.fragment` with `fresh: true`.
2. Linker action passes `force: true` into `renderBlade()`.
3. `renderBlade()` omits cached fingerprint when `force` is true.
4. Server renders and returns full HTML plus new fingerprint.
5. Client replaces DOM, runs scripts, binds events/state, and stores returned fingerprint.

## Fresh call sites

- Customer form after reset or successful save.
- Issue form after reset or successful save.
- Ticket server wizard after submit or restart.
- Ticket local wizard after successful submit.
- Other explicit form reset flows using `render.fragment`.

Read-only result refreshes keep fingerprint behavior.

## Tests

- JavaScript source regression check confirms `fresh` reaches `renderBlade({ force: true })`.
- PHP/source checks confirm reset/restart/save-success pipelines request `fresh`.
- Existing fingerprint feature tests must remain green.

