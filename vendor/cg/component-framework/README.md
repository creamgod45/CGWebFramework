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

The Laravel provider is auto-discovered. Inspect the explicit public catalog with:

```bash
php artisan component:list
php artisan component:list --json
```

Package version: `0.1.0`.
