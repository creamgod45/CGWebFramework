# Attribute Cheat Sheet

## Blade directives

| Directive | Where | Effect |
|---|---|---|
| `@renderObject('name', [...])` | Inside an opening tag | Permission boundary + namespace (`render` / `state:read` / `state:write`) |
| `@renderBlade(Controller::class, 'components', [...], '#target')` | Inside an opening tag | Render on click |
| `@renderAuto(Controller::class, 'components', [...])` | Inside an opening tag (needs `id`) | Render automatically after load |
| `@renderInline(Controller::class, [...])` | Between tags | Render in place on the server |
| `@cgEvent('name', [...])` | Inside an opening tag | Bind a CGEvent |
| `@linker('alias')` | Inside an opening tag | Linker mount point |
| `@linkerBind([...])` | Inside an opening tag | Several Linker triggers on one element |
| `@linkerRefSeed('ref', $seed)` | Inside the mount point | First-page data for `dom.repeat` |

## Client state `data-state-*`

| Attribute | Permission | Example |
|---|---|---|
| `data-state-init` | write | `"open=false tab=list"` |
| `data-state-bind` | write | `"keyword"` |
| `data-state-set` | write | `"tab=chart"` |
| `data-state-toggle` | write | `"open"` |
| `data-state-text` | read | `"matchCount"` / `"@cartCount"` |
| `data-state-show` | read | `"open"` / `"!open"` |
| `data-state-class` | read | `"open:is-open"` |
| `data-state-is` | read | `"step=2"` |
| `data-state-is-class` | read | `"step=2:is-current; step>2:is-done"` |

## renderBlade `data-render-*`

| Attribute | Effect |
|---|---|
| `data-cg-event="renderBlade"` | Trigger |
| `data-render-name` | Controller class (needs `CanRenderCallSafely`) |
| `data-render-method` | `components` / `isolated` / `toast` / `page` |
| `data-render-target` | Insertion selector |
| `data-param-*` | Params to send |

## Linker `data-linker-*`

| Attribute | Effect |
|---|---|
| `data-linker-call` | Method name |
| `data-linker-args` | `'{"id":3}'` / `form` / `keyword,tab` |
| `data-linker-value` | Merge the element's own value under this key |
| `data-linker-extra` | Fixed values merged last |
| `data-linker-on` | Trigger event |
| `data-linker-debounce` | Milliseconds |
| `data-linker-confirm` / `-danger` / `-title` / `-label` / `-target` | Confirmation |
| `data-linker-refresh-on-reconnect` | Re-fetch when the connection returns |
| `data-linker-ref-dom` / `-empty` / `-meta` / `-allow` | `dom.repeat` templates |

## PHP attributes

| Attribute | Where | Effect |
|---|---|---|
| `#[Computable(cache: false, seconds: 300)]` | Method | Exposed to the browser |
| `#[Validate([...])]` | Method | Argument rules; without it no arguments are received |
| `#[RequiresAuth]` | Class / method | Login required |
| `#[RequiresVerified]` | Class / method | Verified email required |
| `#[Authorize('ability', Model::class, arg: 'id')]` | Class / method | Gate / policy |

## LinkerComponent

| API | Effect |
|---|---|
| `public static string $alias` | The name used by the browser |
| `mode(): LinkerMode` | `Stateful` (default) / `Stateless` |
| `mount(array $params)` | When an instance is created |
| `get()` / `set()` / `forget()` | Server-side state |
| `ok($data)` / `service($msg)` | Responses |
| `LinkerResponse::validation()` / `policy()` | Failure responses |
| `->call()` / `->then()` / `->catch()` / `->always()` | Pipeline |
| `allowsRefererUrls()` | Restrict calling pages |
| `dump()` / `dd()` | Debugging |

## Events

| Event | `detail` |
|---|---|
| `cg:state` | `{ key, value, previous }` |
| `cg:rendered` | `{ root, … }` |
| `cg:error` | Exception |

## Commands

```bash
php artisan make:linker Order --dry-run
php artisan make:linker-action ui.spinner target:string on:bool?
php artisan linker:list --methods
php artisan linker:list --health
```
