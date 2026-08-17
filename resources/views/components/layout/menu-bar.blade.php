<nav class="flyout-menu" aria-label="{{ __('view.menu.main') }}">
    <div class="flyout-menu-list">
        @include('components.layout.menu-item', ['menus' => $menus])
    </div>

    <div class="flyout-menu-select">
        {{-- __locale__ 由 selectLanguage.js 換成選到的語系 --}}
        <select data-cg-event="selectLanguage"
                aria-label="{{ __('view.menu.language') }}"
                data-url="{{ route('locale.switch', ['locale' => '__locale__']) }}">
            @foreach($locales as $locale)
                <option value="{{ $locale }}" @selected(app()->getLocale() === $locale)>
                    {{ __('view.locales.'.$locale) }}
                </option>
            @endforeach
        </select>
    </div>
</nav>
