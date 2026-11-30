# @linkerBind Blade component support design

## Problem

`@linkerBind([...])` works inside native HTML opening tags but breaks inside Blade
component tags such as `<x-forms.submit>`. Laravel compiles component tags before
custom directives and only recognizes its built-in `@class` and `@style`
statements there. The component opening tag remains uncompiled while its closing
tag becomes `@endComponentClass`, producing an unexpected `endif` parse error.

Requiring every component to accept and render a dedicated linker prop would make
linker behavior depend on component implementation. Existing directive syntax
must work without component-specific changes whenever the component forwards its
normal `$attributes` bag.

## Decision

Add a narrow Blade compilation bridge for `@linkerBind` used inside `<x-*>`
opening and self-closing tags.

Before Laravel compiles component tags, the bridge replaces each component-level
`@linkerBind(expression)` with a valid bound `data-linker-bind` attribute carrying
a unique placeholder. After component tag compilation, a precompiler replaces
that placeholder with a call that validates the original expression and returns
its JSON value. Native HTML uses keep the existing directive path unchanged.

Do not replace Laravel's `BladeCompiler` or `ComponentTagCompiler`. That would
couple application code to complete framework compiler internals and increase
upgrade risk.

## Components

- A linker Blade component bridge scans templates, tracks Blade component opening
  tags, parses balanced directive expressions, and owns placeholder replacement.
- `LinkerServiceProvider` registers the bridge's prepare and precompile hooks next
  to the existing directives.
- `LinkerAttributes` exposes one shared binding-value method. Existing `bind()`
  wraps that value for native HTML; component attributes receive the value through
  Laravel's normal attribute bag escaping.

## Constraints

- Preserve exact `<x-name @linkerBind([...])>` syntax.
- Support paired and self-closing Blade components.
- Allow variables, nested arrays, closures or comparisons, and either quote style
  inside the PHP expression.
- Ignore native HTML, Blade comments, and verbatim blocks.
- Require component to forward `{{ $attributes }}`, matching normal Blade
  attribute behavior. Components that intentionally discard attributes remain
  unchanged.
- Avoid `eval`, vendor patches, and per-component edits.

## Error handling

Malformed or unterminated `@linkerBind` expressions fail during Blade compilation
with a linker-specific message. Valid expressions continue using existing runtime
validation messages for empty bindings, unknown keys, invalid events, invalid
methods, and duplicate bindings.

## Tests

- Existing native HTML directive output remains unchanged.
- Paired and self-closing anonymous components compile and render
  `data-linker-bind`.
- Component attributes preserve variables, nested arrays, comparison operators,
  and mixed quote styles.
- Multiple component directives in one template do not share placeholders.
- Blade comments and verbatim examples remain untouched.
- Malformed component-level directives produce a clear compilation exception.
- The reported `resources/views/pages/test/index.blade.php` case renders without a
  PHP parse error.
