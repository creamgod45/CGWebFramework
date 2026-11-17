@php
    $renderItems = function (array $nodes, int $level = 1) use (&$renderItems, $single, $groupName) {
        $html = '<ul class="cg-navigation__list" data-navigation-level="'.$level.'">';

        foreach ($nodes as $item) {
            $component = $item['component'];
            $hasChildren = $item['children'] !== [];
            $classes = ['cg-navigation__item', 'is-current' => $item['current'], 'is-disabled' => $item['disabled']];
            $html .= '<li '.$component->attributesHtml(['class' => $classes], ['data-navigation-item'])
                .' data-navigation-item="'.e($item['key']).'" '.$component->interactionAttributes().'>';

            if ($hasChildren) {
                $name = $single && $level === 1 ? ' name="'.e($groupName).'"' : '';
                $open = $item['expanded'] ? ' open' : '';
                $html .= '<details class="cg-navigation__branch"'.$name.$open.'>';
                $html .= '<summary class="cg-navigation__summary">';
                if ($item['icon'] !== null) $html .= $item['icon']->toHtml();
                $html .= '<span class="cg-navigation__text"><span class="cg-navigation__label">'.e($item['label']).'</span>';
                if ($item['description'] !== null) $html .= '<span class="cg-navigation__description">'.e($item['description']).'</span>';
                $html .= '</span>';
                if ($item['badge'] !== null) $html .= '<span class="cg-navigation__badge">'.e($item['badge']).'</span>';
                $html .= '<span class="cg-navigation__indicator" aria-hidden="true">›</span></summary>';
                $html .= $renderItems($item['children'], $level + 1).'</details>';
            } else {
                $tag = $item['url'] !== null && ! $item['disabled'] ? 'a' : 'span';
                $href = $tag === 'a' ? ' href="'.e($item['url']).'"' : '';
                $current = $item['current'] ? ' aria-current="page"' : '';
                $disabled = $item['disabled'] ? ' aria-disabled="true"' : '';
                $html .= '<'.$tag.' class="cg-navigation__link"'.$href.$current.$disabled.'>';
                if ($item['icon'] !== null) $html .= $item['icon']->toHtml();
                $html .= '<span class="cg-navigation__text"><span class="cg-navigation__label">'.e($item['label']).'</span>';
                if ($item['description'] !== null) $html .= '<span class="cg-navigation__description">'.e($item['description']).'</span>';
                $html .= '</span>';
                if ($item['badge'] !== null) $html .= '<span class="cg-navigation__badge">'.e($item['badge']).'</span>';
                $html .= '</'.$tag.'>';
            }

            $html .= '</li>';
        }

        return $html.'</ul>';
    };
@endphp

<nav {!! $component->attributesHtml(['class' => ['cg-navigation', 'cg-navigation--'.$orientation]], ['data-component', 'aria-label']) !!}
     data-component="navigation" aria-label="{{ $label }}"
     {!! $component->interactionAttributes() !!}>
    {!! $renderItems($items) !!}
</nav>
