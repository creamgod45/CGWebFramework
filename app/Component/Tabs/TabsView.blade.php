<div {!! $component->attributesHtml(
         ['class' => ['cg-tabs', 'cg-tabs--'.$orientation]],
         ['id', 'data-component', 'data-tabs', 'data-tabs-active', 'data-tabs-activation'],
     ) !!}
     id="{{ $domId }}" data-component="tabs" data-tabs="{{ $stateKey }}"
     data-tabs-active="{{ $activeTab }}" data-tabs-activation="{{ $activation }}"
     {!! $component->interactionAttributes() !!}>
    <div class="cg-tabs__list" role="tablist" aria-label="{{ $label }}"
         aria-orientation="{{ $orientation }}">
        @foreach($tabs as $tab)
            @php
                $selected = $tab['key'] === $activeTab;
                $tabId = $domId.'-tab-'.$tab['key'];
                $panelId = $domId.'-panel-'.$tab['key'];
            @endphp
            <button type="button" class="cg-tabs__tab @if($selected) is-active @endif"
                    id="{{ $tabId }}" role="tab" data-tab-value="{{ $tab['key'] }}"
                    aria-controls="{{ $panelId }}" aria-selected="{{ $selected ? 'true' : 'false' }}"
                    tabindex="{{ $selected ? '0' : '-1' }}" @disabled($tab['disabled'])>
                @if($tab['icon'] !== null){!! $tab['icon']->toHtml() !!}@endif
                <span>{{ $tab['label'] }}</span>
            </button>
        @endforeach
    </div>

    <div class="cg-tabs__panels">
        @foreach($tabs as $tab)
            @php
                $selected = $tab['key'] === $activeTab;
                $tabId = $domId.'-tab-'.$tab['key'];
                $panelId = $domId.'-panel-'.$tab['key'];
            @endphp
            <section {!! $tab['component']->attributesHtml(
                         ['class' => ['cg-tabs__panel']],
                         ['id', 'role', 'data-tab-panel', 'aria-labelledby', 'tabindex', 'hidden'],
                     ) !!}
                     id="{{ $panelId }}" role="tabpanel" data-tab-panel="{{ $tab['key'] }}"
                     aria-labelledby="{{ $tabId }}" tabindex="0" @if(! $selected) hidden @endif
                     {!! $tab['component']->interactionAttributes() !!}>
                {!! $tab['content']->toHtml() !!}
            </section>
        @endforeach
    </div>
</div>
