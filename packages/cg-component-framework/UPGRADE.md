# Upgrade from the application namespace

Version `0.1.0` is the first standalone package artifact. Prepare the migration in one branch and switch each complete Component → Schema → Page → Cluster graph as a unit.

## Build and install the local artifact

```bash
php artisan component:package --force --package-version=0.1.0
composer config repositories.cg-framework path ./build/component-framework
composer require cg/component-framework:@dev
```

For browser assets, publish the generated npm directory to a registry or install it through the workspace mechanism used by the host application.

## Namespace migration

Change framework imports while leaving application controllers, models and business Linkers in `App`:

```php
// Before
use App\Component\Card\Card;
use App\Schema\Entries;
use App\Page\Page;

// After
use Cg\ComponentFramework\Component\Card\Card;
use Cg\ComponentFramework\Schema\Entries;
use Cg\ComponentFramework\Page\Page;
```

Do not mix nodes from both namespaces inside one collection. Their class names differ, so Schema, Page and Cluster correctly reject cross-generation objects at the runtime type boundary.

Remove `App\Providers\ComponentServiceProvider` from `bootstrap/providers.php` when enabling package discovery. The legacy and package providers expose the same Blade namespace, Catalog alias and Artisan command and must not boot together.

## Browser assets

Replace individual binder imports with the package entrypoint:

```js
import { bindComponents, bindState } from '@cg/component-framework';
import '@cg/component-framework/styles';

window.addEventListener('DOMContentLoaded', () => bindComponents(document));
```

Call the exported `bindState(document)` before `bindComponents(document)` when the host application uses CG render-object state. Dynamically inserted fragments continue to initialize through `cg:rendered`.

## Configuration and verification

Publish configuration only when application extensions are needed:

```bash
php artisan vendor:publish --tag=cg-component-config
php artisan component:list --json
```

Before removing old `App` imports, run the component PHP suite, JavaScript tests and production asset build. Catalog IDs and `cg-*` DOM/CSS tokens remain stable across this migration.
