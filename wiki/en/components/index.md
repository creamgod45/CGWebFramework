# Components

The framework ships **61 components**, composed in PHP and rendered to HTML on the server. Every component implements `Htmlable`, so you can echo it in Blade or nest it inside a Schema, Page or Cluster.

## In thirty seconds

Build nodes in a controller or page class:

```php
use Cg\ComponentFramework\Component\Button\Button;
use Cg\ComponentFramework\Component\Card\Card;
use Cg\ComponentFramework\Component\TextInput\TextInput;
use Cg\ComponentFramework\Page\Page;
use Cg\ComponentFramework\Schema\Form;

$page = Page::make('Contact us')
    ->key('contact')
    ->schemas([
        Form::make([
            Card::make('Leave a message')->body([
                TextInput::make('email', 'Email')->type('email')->required(),
                Button::make('Send')->type('submit')->color('primary'),
            ]),
        ])->action('/contact'),
    ]);

return view('page', ['page' => $page]);
```

Echo it in Blade:

```blade
{{ $page }}
```

::: tip Namespace
Examples use the package namespace `Cg\ComponentFramework\` (starter project, Composer install). Inside this repository's source the namespace is `App\`, e.g. `App\Component\Card\Card`.
:::

## How the pieces fit

| Layer | Class | Purpose |
|---|---|---|
| Component | `Card`、`Button`… | A single UI element |
| Schema | `Form`、`Entries`、`Actions` | A group of components: a form (renders `<form>`), plain entries, an action bar |
| Page | `Page` | One page made of schemas |
| Cluster | `Cluster` | A group of pages (e.g. several views of one feature) |

Strings are HTML-escaped by default; only an `HtmlString` or another component is treated as trusted HTML.

## All components

### [Primitives](./primitive)

The smallest building blocks: icons, headings, images, labels and layout.

| Component | ID | Description |
|---|---|---|
| [Icon](./primitive#icon) | `icon` | Built-in SVG icon. Without a label it is treated as decorative and hidden from screen readers. |
| [Heading](./primitive#heading) | `heading` | Heading text; the semantic level (h1–h6) and the visual size are set independently. |
| [Image](./primitive#image) | `image` | Image with required alt text; supports dimensions, object-fit and eager loading. |
| [Badge](./primitive#badge) | `badge` | Small status label for categories, states or counts. |
| [Label](./primitive#label) | `label` | Form label; binds to a field id, marks required fields, or can be visually hidden. |
| [Separator](./primitive#separator) | `separator` | Divider line with an optional centered label; horizontal or vertical. |
| [Stack](./primitive#stack) | `stack` | Layout container that arranges children by direction, gap and alignment. |

### [Actions](./action)

Things users click. All share the action methods (color, size, icon, modal toggles, Linker calls).

| Component | ID | Description |
|---|---|---|
| [Button](./action#button) | `button` | Button. Submits forms, toggles client state, opens/closes modals, or calls a Linker method. |
| [ButtonGroup](./action#buttongroup) | `button-group` | Groups several buttons or links, optionally attached together. |
| [DropdownMenu](./action#dropdownmenu) | `dropdown-menu` | Dropdown menu that tucks secondary actions behind one button. |
| [Link](./action#link) | `link` | Link that can look like a button; supports new tab, download and rel. |

### [Form Fields](./field)

Form inputs. All share the field methods (label, helper text, errors, required, disabled, client state).

| Component | ID | Description |
|---|---|---|
| [Checkbox](./field#checkbox) | `checkbox` | Checkbox with configurable checked and unchecked values. |
| [ColorPicker](./field#colorpicker) | `color-picker` | Color picker with optional preset swatches. |
| [Combobox](./field#combobox) | `combobox` | Searchable select, suited to long option lists. |
| [DateInput](./field#dateinput) | `date-input` | Native browser date/time field (date, datetime-local, time, month, week). |
| [DatePicker](./field#datepicker) | `date-picker` | Custom calendar picker with display format and first day of week. |
| [FileUpload](./field#fileupload) | `file-upload` | File upload field with type, size and count limits. Makes its Form multipart automatically. |
| [RadioButton](./field#radiobutton) | `radio-button` | Radio button. Share one name across the group and give each a different value. |
| [Rating](./field#rating) | `rating` | Star rating field. |
| [RichTextEditor](./field#richtexteditor) | `rich-text-editor` | WYSIWYG editor; submitted HTML is sanitized on the server. |
| [SearchInput](./field#searchinput) | `search-input` | Search box with optional clear and submit buttons. |
| [SegmentedControl](./field#segmentedcontrol) | `segmented-control` | Segmented control for a few mutually exclusive options shown side by side. |
| [Select](./field#select) | `select` | Native select. A nested array in the options becomes an option group (optgroup). |
| [Slider](./field#slider) | `slider` | Range slider with min/max, step and unit. |
| [TextArea](./field#textarea) | `text-area` | Multi-line text field. |
| [TextInput](./field#textinput) | `text-input` | Single-line input supporting HTML types such as email, password and number. |
| [Toggle](./field#toggle) | `toggle` | Switch; semantically a checkbox, suited to settings that apply immediately. |

### [Data](./data)

Structured data: tables, charts, tabs, accordions, lists and trees.

| Component | ID | Description |
|---|---|---|
| [Chart](./data#chart) | `chart` | Chart (amCharts by default): line, bar, pie, Gantt and more. See Advanced → Charts for details. |
| [Accordion](./data#accordion) | `accordion` | Accordion. single() keeps only one panel open at a time. |
| [ItemList](./data#itemlist) | `item-list` | List of items, each with optional description, meta, icon and link. |
| [Table](./data#table) | `table` | Filament-style data table: feed it Eloquent, Query Builder, a Collection, an array or a Paginator; supports search, filters, sorting, grouping, summaries, Excel-like formulas, column groups, toggleable/collapsible columns and stacking on narrow screens. See [Advanced: Tables](../advanced/table). |
| [Tabs](./data#tabs) | `tabs` | Tabs; switching is client-side state and makes no request. |
| [TreeView](./data#treeview) | `tree-view` | Tree with expandable nodes and single or multiple selection. |

### [Feedback](./feedback)

Telling users what happened: alerts, callouts and toasts.

| Component | ID | Description |
|---|---|---|
| [Alert](./feedback#alert) | `alert` | Inline alert message; can be dismissible and carry action buttons. |
| [Callout](./feedback#callout) | `callout` | Highlighted block for notes, caveats or reminders. |
| [Toast](./feedback#toast) | `toast` | Floating notification that disappears after a few seconds. |

### [Navigation](./navigation)

Moving between pages: breadcrumbs, menus and pagination.

| Component | ID | Description |
|---|---|---|
| [Breadcrumbs](./navigation#breadcrumbs) | `breadcrumbs` | Breadcrumb trail; mark the last item with current(). |
| [Navigation](./navigation#navigation) | `navigation` | Navigation menu with nested items, badges and horizontal/vertical layout. |
| [Pagination](./navigation#pagination) | `pagination` | Pagination that takes a Laravel paginator directly. |

### [Status & Progress](./status)

Progress and loading states.

| Component | ID | Description |
|---|---|---|
| [ProgressBar](./status#progressbar) | `progress-bar` | Progress bar with optional value and unit. |
| [ProgressIndicator](./status#progressindicator) | `progress-indicator` | Circular progress indicator with a custom range. |
| [Skeleton](./status#skeleton) | `skeleton` | Loading placeholder skeleton. |
| [Spinner](./status#spinner) | `spinner` | Spinning loading indicator. |
| [Stepper](./status#stepper) | `stepper` | Step indicator showing progress through a flow. |

### [Content & Media](./content)

Content and media: cards, avatars, carousels, files, quotes, audio and video.

| Component | ID | Description |
|---|---|---|
| [Avatar](./content#avatar) | `avatar` | Avatar. Falls back to initials without an image; supports a presence status. |
| [Card](./content#card) | `card` | Card, the most common content container: title, description, body, actions and image. |
| [Carousel](./content#carousel) | `carousel` | Carousel with autoplay, looping and fade effect. |
| [File](./content#file) | `file` | File download card showing name, size, type and modified time. |
| [Quote](./content#quote) | `quote` | Quotation with author and source. |
| [Sound](./content#sound) | `sound` | Audio player with multiple sources, text tracks and a transcript. |
| [Video](./content#video) | `video` | Video player with poster, text tracks and playback options. |

### [Overlays](./overlay)

Interfaces that float above the page: modals, drawers, popovers and tooltips.

| Component | ID | Description |
|---|---|---|
| [Drawer](./overlay#drawer) | `drawer` | Side drawer. openButton() creates the trigger; the drawer itself must also be on the page. |
| [Modal](./overlay#modal) | `modal` | Dialog. Opening is client-side state with no request; openButton() creates the trigger. |
| [Popover](./overlay#popover) | `popover` | Floating content shown on click; can hold any component. |
| [Tooltip](./overlay#tooltip) | `tooltip` | Short hint text shown on hover or focus. |

### [Page Structure](./structure)

Page skeleton: header, footer, hero and field groups.

| Component | ID | Description |
|---|---|---|
| [FieldSet](./structure#fieldset) | `field-set` | Field group (fieldset) that puts related fields under one legend, optionally in columns. |
| [Footer](./structure#footer) | `footer` | Page footer for copyright, links and actions. |
| [Header](./structure#header) | `header` | Page header with brand, navigation and actions; can be sticky. |
| [Hero](./structure#hero) | `hero` | Hero section: large title, description, media and primary call to action. |

### [Accessibility](./accessibility)

Accessibility helpers.

| Component | ID | Description |
|---|---|---|
| [SkipLink](./accessibility#skiplink) | `skip-link` | "Skip to main content" link, visible only on keyboard focus. |
| [VisuallyHidden](./accessibility#visuallyhidden) | `visually-hidden` | Text hidden on screen but read by screen readers. |

## Common methods

- `key(?string $key = null)`：Stable identifier; must be unique among siblings. Modals, tabs and similar use it for client state.
- `visible(Closure|bool $condition = true)`：Conditional rendering; accepts a Closure.
- `hidden(Closure|bool $condition = true)`：The inverse of visible.
- `class(array|string $classes)`：Adds CSS classes to the root element.
- `attributes(array $attributes)`：Sets HTML attributes on the root element.
- `view(string $view)`：Swaps in your own Blade view (overrides one component's HTML).
- `renderObject(string $name, array $allow = ['render'])`：Marks the node as a renderBlade object and grants capabilities (e.g. state:read).
- `linker(string $alias, array $params = [])`：Binds the node to a Linker component.

::: details Other methods
- `attribute(string $name, mixed $value = true)`
- `renderAuto(string $controller, string $method = 'components', array $params = [], array $extra = [])`
- `renderBlade(string $controller, string $method = 'components', array $params = [], ?string $target = null, array $extra = [])`
- `stateless(string $alias)`
:::

## Shared action methods

Applies to Button, Link and DropdownMenu.

- `color(string $color)`：Color: neutral · primary · success · warning · danger · info.
- `size(string $size)`：Size: sm · md · lg.
- `variant(string $variant)`：Style: solid · outline · ghost.
- `icon(Icon|Closure|string|null $icon, string $position = 'before')`：Icon; position is before or after.
- `iconOnly(?string $accessibleLabel = null)`：Icon only; the label goes to screen readers.
- `disabled(Closure|bool $condition = true)`：Disables the action.
- `opensModal(string $key)`：Opens the modal/drawer with that key.
- `closesModal(string $key)`：Closes the modal/drawer with that key.
- `stateSet(string $key, mixed $value)`：Writes a client state value on click.
- `stateToggle(string $key)`：Toggles a boolean client state value on click.
- `linkerCall(string $method, array|string|null $args = null, array $extra = [], array|string|null $confirm = null, string $on = 'click', ?int $debounce = null, bool $prevent = true)`：Calls a Linker method on click (args, confirmation, debounce).

## Shared field methods

Applies to every component in Form Fields. The first argument, `name`, is the submitted field name.

- `label(Htmlable|Closure|string|null $label)`：Field label.
- `helperText(Closure|string|null $text)`：Helper text below the field.
- `error(Closure|string|null $message, string $bag = 'default')`：Error message; Laravel validation errors are picked up automatically.
- `required(Closure|bool $condition = true)`：Required.
- `disabled(Closure|bool $condition = true)`：Disabled (not submitted).
- `readOnly(Closure|bool $condition = true)`：Read-only (still submitted).
- `id(?string $id)`：Custom id; derived from name by default.
- `state(string $key)`：Binds the value to a client state key (renderBlade state).
- `live(string $method, array|string|null $args = null, ?int $debounce = 300, array $extra = [])`：Calls a Linker method when the value changes (300 ms debounce by default).

::: details Other methods
- `errorBag(string $bag)`
- `linkerCall(string $method, array|string|null $args = null, array $extra = [], array|string|null $confirm = null, string $on = 'click', ?int $debounce = null, bool $prevent = true)`
:::

## Related commands

```bash
php artisan component:list
php artisan component:list --json
```

To add your own components or override built-in ones, see "Overriding the framework" in the starter README.

---

<small>Generated from source by `scripts/wiki-components/generate.php`; every example is rendered as part of the build.</small>
