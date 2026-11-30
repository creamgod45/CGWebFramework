@foreach($menus as $value)
    @php
        $hasChildren = ! empty($value['children']);
        $isActive = $value['isActive'] ?? false;
        // MenuViewComposer::RENDERABLE 有列的項目才走 render-blade 換頁，
        // 其餘保持一般連結（見該常數的註解）
        $render = $value['render'] ?? null;
    @endphp
    <div class="flyout-menu-item">
        <a href="{{ $value['url'] }}"
           @class([
                'flyout-menu-title' => true,
                'is-active' => $isActive,
           ])
           @if($render)
               @cgEvent('menuNavigate', [
                   'render-name' => $render['controller'],
                   'params' => $render['params'] ?? [],
               ])
           @endif
           @if($isActive) aria-current="page" @endif
           @if($hasChildren) aria-haspopup="true" @endif>
            <span>{{ $value['name'] }}</span>
            @if($hasChildren)
                <svg class="flyout-menu-caret" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" clip-rule="evenodd"
                          d="M5.22 7.22a.75.75 0 0 1 1.06 0L10 10.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.28a.75.75 0 0 1 0-1.06Z"/>
                </svg>
            @endif
        </a>

        @if($hasChildren)
            <div class="flyout-menu-children">
                @include('components.layout.menu-item', ['menus' => $value['children']])
            </div>
        @endif
    </div>
@endforeach
