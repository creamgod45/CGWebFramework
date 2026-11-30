# Tutorials

Build complete modules from scratch, with every step explained.

| Tutorial | Uses | Time |
|---|---|---|
| [Searchable Customer List](./searchable-list) | Linker, renderBlade, state, `dom.repeat`, confirmation | 20 minutes |
| [Multi-step Wizard](./wizard) | Stateful Linker, server-side step guards, `data-state-is-class`, `catch` pipelines | 25 minutes |

Before starting, read the [Mental Model](/en/guide/mental-model) and make sure `composer run dev` runs.

Afterwards, compare with the real modules in the repo:

- `/customer/index`: `app/Http/LinkerComponents/CustomerLinker.php`
- `/ticket/index`: `app/Http/LinkerComponents/TicketLinker.php`
- `/budget/index`: `app/Http/LinkerComponents/BudgetLinker.php` (`dom.repeat` + seed)
