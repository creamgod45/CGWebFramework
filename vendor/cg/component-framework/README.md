# CG Component Framework

Composable Laravel UI primitives organized as `Component → Schema → Page → Cluster`.

## Install

```bash
composer require cg/component-framework
npm install @cg/component-framework
```

Import the browser runtime and Tailwind source from the npm package:

```js
import { bindComponents, bindState } from '@cg/component-framework';
import '@cg/component-framework/styles';

window.addEventListener('DOMContentLoaded', () => {
    bindState(document);       // data-state-* (modal open/close, dismissible alerts…)
    bindComponents(document);
});
```

For renderBlade and Linker as well, import the full runtime instead:

```js
import { boot, registerLinkerAction } from '@cg/component-framework/runtime';

window.addEventListener('DOMContentLoaded', () => boot(document));
```

and emit the endpoint configuration in your layout:

```blade
<html lang="en" @cgEndpoints>
<head>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @cgRuntime
```

The provider registers the renderBlade and Linker routes, the Blade directives
(`@renderObject`, `@renderBlade`, `@renderAuto`, `@renderInline`, `@cgEvent`,
`@modal*`, `@linker`, `@linkerBind`, `@linkerRefSeed`) and the built-in Linker
actions. Register your own Linker components and actions in an application
provider with `LinkerRegistry::registerMany()` and `LinkerAction::defineMany()`,
keeping the `// make:linker` and `// make:linker-action` marker comments so the
generators can write to them:

```bash
php artisan make:linker Order
php artisan make:linker-action ui.spinner target:string 'on:bool?'
php artisan linker:list
```

The Linker endpoint requires an authenticated user.

The Laravel provider is auto-discovered. Inspect the explicit public catalog with:

```bash
php artisan component:list
php artisan component:list --json
```

Package version: `0.1.0`.
