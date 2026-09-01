@php use App\Enums\FormSubmitType; @endphp
@extends('layouts.base-ui-layout')
@section('body')
    <div class="container"
            @linker('test')
            @renderObject('test', ['render', 'state:read', 'state:write'])>
        <x-forms.input-text label="名稱" name="keyword"></x-forms.input-text>
        <x-forms.submit :type="FormSubmitType::FULL"
                        :submit="false" @linkerBind([['on' => 'click', 'call' => 'example', 'debounce' => 300, 'args' => 'keyword']])>
            linker test111
        </x-forms.submit>
        <div>result: <p data-state-text="keyword"></p></div>
        <hr>
        <input class="border-2 shadow-lg" type="number" name="number"
               data-linker-call="pow"
               data-linker-on="blur"
               data-linker-debounce="400"
               data-linker-args="number">

        <p data-state-text="output"></p>
        <hr>
        <button class="border shadow rounded border-amber-500"
                data-linker-call="loadTestSpec1"
                data-linker-on="click"
                data-linker-debounce="400"
                data-linker-args='{"test": "test"}'>載入
        </button>
        <div id="load-form"></div>
    </div>
@endsection
