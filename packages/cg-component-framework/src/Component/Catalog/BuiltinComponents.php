<?php

namespace Cg\ComponentFramework\Component\Catalog;

use Cg\ComponentFramework\Component\Accordion\Accordion;
use Cg\ComponentFramework\Component\Alert\Alert;
use Cg\ComponentFramework\Component\Avatar\Avatar;
use Cg\ComponentFramework\Component\Badge\Badge;
use Cg\ComponentFramework\Component\Breadcrumbs\Breadcrumbs;
use Cg\ComponentFramework\Component\Button\Button;
use Cg\ComponentFramework\Component\ButtonGroup\ButtonGroup;
use Cg\ComponentFramework\Component\Callout\Callout;
use Cg\ComponentFramework\Component\Card\Card;
use Cg\ComponentFramework\Component\Carousel\Carousel;
use Cg\ComponentFramework\Component\Chart\Chart;
use Cg\ComponentFramework\Component\Checkbox\Checkbox;
use Cg\ComponentFramework\Component\ColorPicker\ColorPicker;
use Cg\ComponentFramework\Component\Combobox\Combobox;
use Cg\ComponentFramework\Component\DateInput\DateInput;
use Cg\ComponentFramework\Component\DatePicker\DatePicker;
use Cg\ComponentFramework\Component\Drawer\Drawer;
use Cg\ComponentFramework\Component\DropdownMenu\DropdownMenu;
use Cg\ComponentFramework\Component\FieldSet\FieldSet;
use Cg\ComponentFramework\Component\File\File;
use Cg\ComponentFramework\Component\FileUpload\FileUpload;
use Cg\ComponentFramework\Component\Footer\Footer;
use Cg\ComponentFramework\Component\Header\Header;
use Cg\ComponentFramework\Component\Heading\Heading;
use Cg\ComponentFramework\Component\Hero\Hero;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Image\Image;
use Cg\ComponentFramework\Component\ItemList\ItemList;
use Cg\ComponentFramework\Component\Label\Label;
use Cg\ComponentFramework\Component\Link\Link;
use Cg\ComponentFramework\Component\Modal\Modal;
use Cg\ComponentFramework\Component\Navigation\Navigation;
use Cg\ComponentFramework\Component\Pagination\Pagination;
use Cg\ComponentFramework\Component\Popover\Popover;
use Cg\ComponentFramework\Component\ProgressBar\ProgressBar;
use Cg\ComponentFramework\Component\ProgressIndicator\ProgressIndicator;
use Cg\ComponentFramework\Component\Quote\Quote;
use Cg\ComponentFramework\Component\RadioButton\RadioButton;
use Cg\ComponentFramework\Component\Rating\Rating;
use Cg\ComponentFramework\Component\RichTextEditor\RichTextEditor;
use Cg\ComponentFramework\Component\SearchInput\SearchInput;
use Cg\ComponentFramework\Component\SegmentedControl\SegmentedControl;
use Cg\ComponentFramework\Component\Select\Select;
use Cg\ComponentFramework\Component\Separator\Separator;
use Cg\ComponentFramework\Component\Skeleton\Skeleton;
use Cg\ComponentFramework\Component\SkipLink\SkipLink;
use Cg\ComponentFramework\Component\Slider\Slider;
use Cg\ComponentFramework\Component\Sound\Sound;
use Cg\ComponentFramework\Component\Spinner\Spinner;
use Cg\ComponentFramework\Component\Stack\Stack;
use Cg\ComponentFramework\Component\Stepper\Stepper;
use Cg\ComponentFramework\Component\Table\Table;
use Cg\ComponentFramework\Component\Tabs\Tabs;
use Cg\ComponentFramework\Component\TextArea\TextArea;
use Cg\ComponentFramework\Component\TextInput\TextInput;
use Cg\ComponentFramework\Component\Toast\Toast;
use Cg\ComponentFramework\Component\Toggle\Toggle;
use Cg\ComponentFramework\Component\Tooltip\Tooltip;
use Cg\ComponentFramework\Component\TreeView\TreeView;
use Cg\ComponentFramework\Component\Video\Video;
use Cg\ComponentFramework\Component\VisuallyHidden\VisuallyHidden;

final class BuiltinComponents
{
    /** @return list<ComponentDefinition> */
    public static function definitions(): array
    {
        return array_map(
            static fn (array $definition): ComponentDefinition => new ComponentDefinition(
                id: $definition[0],
                componentClass: $definition[1],
                label: $definition[2],
                category: $definition[3],
                tags: $definition[4] ?? [],
            ),
            self::COMPONENTS,
        );
    }

    /**
     * Every public top-level component is explicit here. Adding a PHP file does not
     * silently publish a new framework API; registration remains visible in review.
     */
    private const COMPONENTS = [
        ['icon', Icon::class, 'Icon', ComponentCategory::Primitive, ['svg', 'symbol']],
        ['heading', Heading::class, 'Heading', ComponentCategory::Primitive, ['title', 'typography']],
        ['image', Image::class, 'Image', ComponentCategory::Primitive, ['media', 'picture']],
        ['badge', Badge::class, 'Badge', ComponentCategory::Primitive, ['tag', 'label']],
        ['label', Label::class, 'Label', ComponentCategory::Primitive, ['form']],
        ['separator', Separator::class, 'Separator', ComponentCategory::Primitive, ['divider']],
        ['stack', Stack::class, 'Stack', ComponentCategory::Primitive, ['layout']],

        ['button', Button::class, 'Button', ComponentCategory::Action],
        ['button-group', ButtonGroup::class, 'ButtonGroup', ComponentCategory::Action],
        ['dropdown-menu', DropdownMenu::class, 'DropdownMenu', ComponentCategory::Action],
        ['link', Link::class, 'Link', ComponentCategory::Action],

        ['checkbox', Checkbox::class, 'Checkbox', ComponentCategory::Field],
        ['color-picker', ColorPicker::class, 'ColorPicker', ComponentCategory::Field],
        ['combobox', Combobox::class, 'Combobox', ComponentCategory::Field],
        ['date-input', DateInput::class, 'DateInput', ComponentCategory::Field],
        ['date-picker', DatePicker::class, 'DatePicker', ComponentCategory::Field],
        ['file-upload', FileUpload::class, 'FileUpload', ComponentCategory::Field],
        ['radio-button', RadioButton::class, 'RadioButton', ComponentCategory::Field],
        ['rating', Rating::class, 'Rating', ComponentCategory::Field],
        ['rich-text-editor', RichTextEditor::class, 'RichTextEditor', ComponentCategory::Field],
        ['search-input', SearchInput::class, 'SearchInput', ComponentCategory::Field],
        ['segmented-control', SegmentedControl::class, 'SegmentedControl', ComponentCategory::Field],
        ['select', Select::class, 'Select', ComponentCategory::Field],
        ['slider', Slider::class, 'Slider', ComponentCategory::Field],
        ['text-area', TextArea::class, 'TextArea', ComponentCategory::Field],
        ['text-input', TextInput::class, 'TextInput', ComponentCategory::Field],
        ['toggle', Toggle::class, 'Toggle', ComponentCategory::Field],

        ['chart', Chart::class, 'Chart', ComponentCategory::Data, ['amcharts', 'graph', 'gantt', 'pie', 'dashboard']],
        ['accordion', Accordion::class, 'Accordion', ComponentCategory::Data],
        ['item-list', ItemList::class, 'ItemList', ComponentCategory::Data, ['list']],
        ['table', Table::class, 'Table', ComponentCategory::Data],
        ['tabs', Tabs::class, 'Tabs', ComponentCategory::Data],
        ['tree-view', TreeView::class, 'TreeView', ComponentCategory::Data, ['tree']],

        ['alert', Alert::class, 'Alert', ComponentCategory::Feedback],
        ['callout', Callout::class, 'Callout', ComponentCategory::Feedback],
        ['toast', Toast::class, 'Toast', ComponentCategory::Feedback, ['notification']],

        ['breadcrumbs', Breadcrumbs::class, 'Breadcrumbs', ComponentCategory::Navigation],
        ['navigation', Navigation::class, 'Navigation', ComponentCategory::Navigation, ['menu']],
        ['pagination', Pagination::class, 'Pagination', ComponentCategory::Navigation, ['pager']],

        ['progress-bar', ProgressBar::class, 'ProgressBar', ComponentCategory::Status],
        ['progress-indicator', ProgressIndicator::class, 'ProgressIndicator', ComponentCategory::Status],
        ['skeleton', Skeleton::class, 'Skeleton', ComponentCategory::Status, ['loading']],
        ['spinner', Spinner::class, 'Spinner', ComponentCategory::Status, ['loading']],
        ['stepper', Stepper::class, 'Stepper', ComponentCategory::Status, ['workflow']],

        ['avatar', Avatar::class, 'Avatar', ComponentCategory::Content],
        ['card', Card::class, 'Card', ComponentCategory::Content],
        ['carousel', Carousel::class, 'Carousel', ComponentCategory::Content],
        ['file', File::class, 'File', ComponentCategory::Content, ['download']],
        ['quote', Quote::class, 'Quote', ComponentCategory::Content],
        ['sound', Sound::class, 'Sound', ComponentCategory::Content, ['audio']],
        ['video', Video::class, 'Video', ComponentCategory::Content, ['media']],

        ['drawer', Drawer::class, 'Drawer', ComponentCategory::Overlay],
        ['modal', Modal::class, 'Modal', ComponentCategory::Overlay, ['dialog']],
        ['popover', Popover::class, 'Popover', ComponentCategory::Overlay],
        ['tooltip', Tooltip::class, 'Tooltip', ComponentCategory::Overlay],

        ['field-set', FieldSet::class, 'FieldSet', ComponentCategory::Structure],
        ['footer', Footer::class, 'Footer', ComponentCategory::Structure],
        ['header', Header::class, 'Header', ComponentCategory::Structure],
        ['hero', Hero::class, 'Hero', ComponentCategory::Structure],

        ['skip-link', SkipLink::class, 'SkipLink', ComponentCategory::Accessibility],
        ['visually-hidden', VisuallyHidden::class, 'VisuallyHidden', ComponentCategory::Accessibility],

        // make:component
    ];
}
