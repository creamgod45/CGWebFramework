# Trust Boundaries

The first step in security practice is being clear about **what you can trust and what you can't**. This framework draws that line in very explicit places.

```mermaid
flowchart LR
    subgraph Untrusted["Untrusted (the user can change anything)"]
        DOM["HTML attributes<br/>data-linker-* / data-state-*<br/>@renderObject allow lists"]
        ST[("Client state")]
        ARGS["Linker args<br/>renderBlade params"]
        REF["Referer"]
    end

    subgraph Trusted["Trusted (only PHP can change it)"]
        REG["LinkerRegistry aliases"]
        COMP["#[Computable] method list"]
        ATTR["#[RequiresAuth] #[Authorize] #[Validate]"]
        INST[("Stateful instance state")]
        ACT["Action table"]
        WL["CanRenderCallSafely allow list"]
    end

    DOM --> ARGS
    ST --> ARGS
    ARGS -->|"re-validated at every layer"| ATTR
    ATTR --> COMP
    COMP <--> INST

    style Untrusted fill:#fee2e2,stroke:#b91c1c
    style Trusted fill:#dcfce7,stroke:#15803d
```

## Four principles

### 1. Everything sent by the browser is user input

`data-linker-args`, `data-linker-extra`, `data-param-*`, form fields, client state: the user can change all of them in DevTools. On the server:

- A Linker method without `#[Validate]` receives no arguments at all (deny unless declared).
- renderBlade's `params.*` are only guaranteed to be scalars of length ≤ 2048; business rules are checked in `renderCallSafely()`.
- An id in `extra` must still pass `#[Authorize]` or a policy.

### 2. What can be called is a list, not a directory

| List | Where | Why it's manual |
|---|---|---|
| Linker components | `LinkerServiceProvider::registerComponents()` | Dropping a file into a folder shouldn't open a door |
| Callable methods | Methods marked `#[Computable]` | `grep '#\[Computable'` is your attack surface |
| Browser actions | `registerActions()` + `actions.js` | The most the server can make the browser do |
| renderBlade controllers | Controllers using `CanRenderCallSafely` | The trait is the allow list |

### 3. Business state never leaves the server

In Stateful mode, `$this->set('step', 2)` lives in the server cache; the browser only has the uuid and rev. The `step` the browser sees is just a **display value** returned by `ok(['step' => 2])`. Changing it doesn't affect what the server decides.

Client state only holds things where "changing it makes the screen look odd at worst". The test:

> If the user changes this value in DevTools, what's the worst that happens?

### 4. The server never sends code

- Linker returns named actions, not JS strings. There is no eval path, so CSP doesn't need `unsafe-eval`.
- A chart `hook()` can only reference a name registered on the front end; it can't send code.
- Error messages are fixed text (language files). Server exceptions, SQL and paths never reach the screen.

## Development-time boundaries vs security mechanisms

| Thing | Security mechanism? | Its value |
|---|---|---|
| `@renderObject` allow list | ❌ | The template is the truth; catches slips |
| `allowsRefererUrls()` | ❌ (shrinks the surface) | Stops other sites embedding your endpoint |
| Stateless signed URL | ❌ (integrity + expiry) | Proves the capability wasn't tampered with or expired |
| `#[RequiresAuth]` / `#[Authorize]` / policies | ✅ | The real gatekeeping |
| `#[Validate]` | ✅ | Argument shape |
| CSRF | ✅ | Cross-site requests |

Next: [Server-side Checks](./server) → [Front End & XSS](./client) → [Deployment & Operations](./deployment) → [Review Checklist](./checklist).
