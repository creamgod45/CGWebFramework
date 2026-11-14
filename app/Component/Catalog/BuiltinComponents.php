<?php

namespace App\Component\Catalog;

use App\Component\Accordion\Accordion;
use App\Component\Alert\Alert;
use App\Component\Avatar\Avatar;
use App\Component\Badge\Badge;
use App\Component\Breadcrumbs\Breadcrumbs;
use App\Component\Button\Button;
use App\Component\ButtonGroup\ButtonGroup;
use App\Component\Callout\Callout;
use App\Component\Card\Card;
use App\Component\Carousel\Carousel;
use App\Component\Chart\Chart;
use App\Component\Checkbox\Checkbox;
use App\Component\ColorPicker\ColorPicker;
use App\Component\Combobox\Combobox;
use App\Component\DateInput\DateInput;
use App\Component\DatePicker\DatePicker;
use App\Component\Drawer\Drawer;
use App\Component\DropdownMenu\DropdownMenu;
use App\Component\FieldSet\FieldSet;
use App\Component\File\File;
use App\Component\FileUpload\FileUpload;
use App\Component\Footer\Footer;
use App\Component\Header\Header;
use App\Component\Heading\Heading;
use App\Component\Hero\Hero;
use App\Component\Icon\Icon;
use App\Component\Image\Image;
use App\Component\ItemList\ItemList;
use App\Component\Label\Label;
use App\Component\Link\Link;
use App\Component\Modal\Modal;
use App\Component\Navigation\Navigation;
use App\Component\Pagination\Pagination;
use App\Component\Popover\Popover;
use App\Component\ProgressBar\ProgressBar;
use App\Component\ProgressIndicator\ProgressIndicator;
use App\Component\Quote\Quote;
use App\Component\RadioButton\RadioButton;
use App\Component\Rating\Rating;
use App\Component\RichTextEditor\RichTextEditor;
use App\Component\SearchInput\SearchInput;
use App\Component\SegmentedControl\SegmentedControl;
use App\Component\Select\Select;
use App\Component\Separator\Separator;
use App\Component\Skeleton\Skeleton;
use App\Component\SkipLink\SkipLink;
use App\Component\Slider\Slider;
use App\Component\Sound\Sound;
use App\Component\Spinner\Spinner;
use App\Component\Stack\Stack;
use App\Component\Stepper\Stepper;
use App\Component\Table\Table;
use App\Component\Tabs\Tabs;
use App\Component\TextArea\TextArea;
use App\Component\TextInput\TextInput;
use App\Component\Toast\Toast;
use App\Component\Toggle\Toggle;
use App\Component\Tooltip\Tooltip;
use App\Component\TreeView\TreeView;
use App\Component\Video\Video;
use App\Component\VisuallyHidden\VisuallyHidden;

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
     *
     * @var list<array{string, class-string<\App\Component\Component>, string, ComponentCategory, list<string>?}>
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
