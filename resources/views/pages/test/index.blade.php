@php use App\Enums\FormSubmitType; @endphp
@extends('layouts.base-ui-layout')
@section('body')
    <div class="container max-w-[90vw] mx-auto p-4"
            @linker('test')
            @renderObject('test', ['render', 'state:read', 'state:write'])>
        <div class="mb-6 flex flex-wrap gap-3">
            <a href="{{ route('test.stateless-transfer') }}"
               class="inline-flex rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                開啟 Stateless 跨倉調貨 Demo
            </a>
            <a href="{{ route('test.dom-transport-pos') }}"
               class="inline-flex rounded-lg bg-lime-600 px-4 py-2 text-sm font-semibold text-white hover:bg-lime-500">
                開啟 Binary Stream POS Demo
            </a>
        </div>
        <x-forms.input-text label="名稱" name="keyword" />
        <x-forms.submit :type="FormSubmitType::FIT"
                        :submit="false" @linkerBind([['on' => 'click', 'call' => 'example', 'debounce' => 300, 'args' => 'keyword']])>
            linker test111
        </x-forms.submit>
        <div>result: <p data-state-text="keyword"></p></div>
        <hr>
        <x-forms.input-number label="結果" name="number"
                step="1" min="0"
                data-linker-call="pow"
                data-linker-on="blur"
                data-linker-debounce="400"
                data-linker-args="number" />
        <p data-state-text="output"></p>
        <hr>
        <x-forms.submit :type="FormSubmitType::FIT"
                :submit="false"
                data-linker-call="loadTestSpec1"
                data-linker-on="click"
                data-linker-debounce="400"
                data-linker-args='keyword'>載入 Form</x-forms.submit>
        <div id="load-form"></div>
    </div>
@endsection
