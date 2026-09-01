# renderBlade fresh render design

## Problem

Fragment fingerprint compares current server-rendered HTML with last server response. It does not prove live browser DOM still matches that response. Form input properties, client state, widgets, and `data-state-init` can diverge after insertion.

Reset, restart, and successful-save flows require a clean remount. Returning `unchanged` in those flows can preserve stale input or skip state initialization.

A remount alone is insufficient when bound client state still exists. `data-state-bind` treats stored state as authoritative and writes it into new DOM. Canonical form loads therefore need both state clearing and a fresh remount.

## Decision

Add explicit `fresh` flag to `render.fragment` pipeline actions. `fresh` means request must not send known fingerprint. Server therefore returns complete HTML and client replaces target normally.

`fresh` does not clear client state. Form mode switches, resets, and successful saves must run `state.clear` before fresh rendering when server HTML should become authoritative.

Fingerprint remains default for ordinary component refreshes, especially read-only lists and results.

## Data flow

1. Form flows clear their client state scope when server HTML should become authoritative.
2. Linker response emits `render.fragment` with `fresh: true`.
3. Linker action passes `force: true` into `renderBlade()`.
4. `renderBlade()` omits cached fingerprint when `force` is true.
5. Server renders and returns full HTML plus new fingerprint.
6. Client replaces DOM, runs scripts, binds events/state, and stores returned fingerprint.

## Fresh call sites

- Customer form after edit, reset, or successful save.
- Issue form after edit, reset, or successful save.
- Ticket server wizard after submit or restart.
- Ticket local wizard after successful submit.
- Other explicit form reset flows using `render.fragment`.

Read-only result refreshes keep fingerprint behavior.

## Tests

- JavaScript source regression check confirms `fresh` reaches `renderBlade({ force: true })`.
- PHP/source checks confirm reset/restart/save-success pipelines request `fresh`.
- Existing fingerprint feature tests must remain green.
