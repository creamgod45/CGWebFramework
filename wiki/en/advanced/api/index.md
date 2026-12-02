# API Dictionary

Every public class and method in cg-components: parameter types, defaults, return types, allowed values and inheritance. Generated from source by reflection, so it always matches the code.

## How to read it

- **Signatures** use PHP syntax: `color(string $color)`. Parameters with defaults are optional.
- Methods returning `static` chain fluently, e.g. `Button::make('Save')->color('primary')->size('lg')`.
- **Constants** list the values a method accepts; `COLORS` is what `color()` takes. Anything else throws `InvalidArgumentException`.
- `Closure` in a type means you can pass a function that is evaluated at render time.
- Classes marked "not extendable" are `final`: extend them through config or their register methods instead of subclassing.
- Namespaces are the package ones (`Cg\ComponentFramework\`); inside this repository's source they are `App\`.

## Pages

| Page | Contents |
|---|---|
| [Core Classes](./core) | 18: base classes, contracts, Schema/Page/Cluster, Catalog, chart drivers |
| [Component Classes](./components) | 61 public Catalog components |
| [Helper Nodes](./helpers) | 16 helper nodes (Column, Tab, Step…) |
| [Method Index](./methods) | 447 method names A–Z |

## Class index A–Z

| Class | Kind | Page |
|---|---|---|
| [`Accordion`](./components#accordion) | class | Component Classes |
| [`AccordionItem`](./helpers#accordionitem) | class | Helper Nodes |
| [`Action`](./core#action) | abstract class | Core Classes |
| [`ActionComponent`](./core#actioncomponent) | interface | Core Classes |
| [`Actions`](./core#actions) | final class | Core Classes |
| [`Alert`](./components#alert) | class | Component Classes |
| [`Avatar`](./components#avatar) | class | Component Classes |
| [`Badge`](./components#badge) | class | Component Classes |
| [`BreadcrumbItem`](./helpers#breadcrumbitem) | class | Helper Nodes |
| [`Breadcrumbs`](./components#breadcrumbs) | class | Component Classes |
| [`Button`](./components#button) | class | Component Classes |
| [`ButtonGroup`](./components#buttongroup) | class | Component Classes |
| [`Callout`](./components#callout) | class | Component Classes |
| [`Card`](./components#card) | class | Component Classes |
| [`Carousel`](./components#carousel) | class | Component Classes |
| [`CarouselSlide`](./helpers#carouselslide) | class | Helper Nodes |
| [`Chart`](./components#chart) | class | Component Classes |
| [`ChartDriverManager`](./core#chartdrivermanager) | final class | Core Classes |
| [`ChartSeries`](./helpers#chartseries) | final class | Helper Nodes |
| [`Checkbox`](./components#checkbox) | class | Component Classes |
| [`Cluster`](./core#cluster) | class | Core Classes |
| [`ColorPicker`](./components#colorpicker) | class | Component Classes |
| [`Column`](./helpers#column) | class | Helper Nodes |
| [`ColumnGroup`](./helpers#columngroup) | class | Helper Nodes |
| [`Combobox`](./components#combobox) | class | Component Classes |
| [`ComboboxOption`](./helpers#comboboxoption) | class | Helper Nodes |
| [`Component`](./core#component) | abstract class | Core Classes |
| [`ComponentCatalog`](./core#componentcatalog) | final class | Core Classes |
| [`ComponentCategory`](./core#componentcategory) | enum | Core Classes |
| [`ComponentDefinition`](./core#componentdefinition) | final class | Core Classes |
| [`DateInput`](./components#dateinput) | class | Component Classes |
| [`DatePicker`](./components#datepicker) | class | Component Classes |
| [`Drawer`](./components#drawer) | class | Component Classes |
| [`DropdownMenu`](./components#dropdownmenu) | class | Component Classes |
| [`Entries`](./core#entries) | final class | Core Classes |
| [`Field`](./core#field) | abstract class | Core Classes |
| [`FieldComponent`](./core#fieldcomponent) | interface | Core Classes |
| [`FieldSet`](./components#fieldset) | class | Component Classes |
| [`File`](./components#file) | class | Component Classes |
| [`FileUpload`](./components#fileupload) | class | Component Classes |
| [`Footer`](./components#footer) | class | Component Classes |
| [`Form`](./core#form) | final class | Core Classes |
| [`Header`](./components#header) | class | Component Classes |
| [`Heading`](./components#heading) | class | Component Classes |
| [`Hero`](./components#hero) | class | Component Classes |
| [`Icon`](./components#icon) | class | Component Classes |
| [`Image`](./components#image) | class | Component Classes |
| [`ItemList`](./components#itemlist) | class | Component Classes |
| [`Label`](./components#label) | class | Component Classes |
| [`Link`](./components#link) | class | Component Classes |
| [`ListItem`](./helpers#listitem) | class | Helper Nodes |
| [`Modal`](./components#modal) | class | Component Classes |
| [`Navigation`](./components#navigation) | class | Component Classes |
| [`NavigationItem`](./helpers#navigationitem) | class | Helper Nodes |
| [`Node`](./core#node) | abstract class | Core Classes |
| [`Page`](./core#page) | class | Core Classes |
| [`Pagination`](./components#pagination) | class | Component Classes |
| [`Popover`](./components#popover) | class | Component Classes |
| [`ProgressBar`](./components#progressbar) | class | Component Classes |
| [`ProgressIndicator`](./components#progressindicator) | class | Component Classes |
| [`Quote`](./components#quote) | class | Component Classes |
| [`RadioButton`](./components#radiobutton) | class | Component Classes |
| [`Rating`](./components#rating) | class | Component Classes |
| [`RenderableNode`](./core#renderablenode) | interface | Core Classes |
| [`RequiresMultipart`](./core#requiresmultipart) | interface | Core Classes |
| [`RichTextEditor`](./components#richtexteditor) | class | Component Classes |
| [`Schema`](./core#schema) | class | Core Classes |
| [`SearchInput`](./components#searchinput) | class | Component Classes |
| [`SegmentedControl`](./components#segmentedcontrol) | class | Component Classes |
| [`Select`](./components#select) | class | Component Classes |
| [`Separator`](./components#separator) | class | Component Classes |
| [`Skeleton`](./components#skeleton) | class | Component Classes |
| [`SkipLink`](./components#skiplink) | class | Component Classes |
| [`Slider`](./components#slider) | class | Component Classes |
| [`Sound`](./components#sound) | class | Component Classes |
| [`SoundSource`](./helpers#soundsource) | class | Helper Nodes |
| [`SoundTrack`](./helpers#soundtrack) | class | Helper Nodes |
| [`Spinner`](./components#spinner) | class | Component Classes |
| [`Stack`](./components#stack) | class | Component Classes |
| [`Step`](./helpers#step) | class | Helper Nodes |
| [`Stepper`](./components#stepper) | class | Component Classes |
| [`Tab`](./helpers#tab) | class | Helper Nodes |
| [`Table`](./components#table) | class | Component Classes |
| [`Tabs`](./components#tabs) | class | Component Classes |
| [`TextArea`](./components#textarea) | class | Component Classes |
| [`TextInput`](./components#textinput) | class | Component Classes |
| [`Toast`](./components#toast) | class | Component Classes |
| [`Toggle`](./components#toggle) | class | Component Classes |
| [`Tooltip`](./components#tooltip) | class | Component Classes |
| [`TreeNode`](./helpers#treenode) | class | Helper Nodes |
| [`TreeView`](./components#treeview) | class | Component Classes |
| [`Video`](./components#video) | class | Component Classes |
| [`VideoSource`](./helpers#videosource) | class | Helper Nodes |
| [`VideoTrack`](./helpers#videotrack) | class | Helper Nodes |
| [`VisuallyHidden`](./components#visuallyhidden) | class | Component Classes |

---

<small>Generated from source by `scripts/wiki-components/generate.php` via reflection. Do not edit by hand.</small>
