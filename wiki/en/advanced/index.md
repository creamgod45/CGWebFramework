# Advanced

Once the basics are familiar, these pages cover what real modules run into.

| Topic | What it solves |
|---|---|
| [Tables](./table) | Filament-style data tables: Eloquent / Query Builder / Collection / array / Paginator sources, filters, grouping, summaries, Excel-like formulas, column groups, transposing, cursor pagination, drag reordering and responsive stacking — all usable without JavaScript |
| [Tables: Hidden Templates & Repeats](./table-repeat) | Send lists as data, not HTML: put one hidden template row on the page and let Linker's built-in `dom.repeat` copy it |
| [Triggers & Listeners](./triggers) | Which events trigger a call, debouncing, several triggers per element, confirmation, re-fetch on reconnect, listening to `cg:*` events |
| [Charts (amCharts)](./chart) | The `Chart` component, loading and updating data through Linker, synced zoom, exports |
| [Artisan Commands](./commands) | `make:linker`, `make:linker-action`, `linker:list`, debug dumps |
| [Governing Actions](./actions) | The action table is a capability list: registration, types, adding custom actions, limits and review |
| [Execution Order](./timing) | Call queues, revs and locks, state before pipeline, then/catch/always, the re-scan order after a render |
| [cg-components API Dictionary](./api/) | Signatures, parameter types, defaults, return types, allowed values and inheritance for every component and core class, plus a method index |

Appendix: [Attribute Cheat Sheet](./reference).
