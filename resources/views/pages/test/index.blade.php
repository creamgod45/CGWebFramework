@extends('layouts.base-ui-layout')
@section('body')
    <div class="container"
        @linker('test')
        @renderObject('test', ['render', 'state:read', 'state:write'])>
        <h1>可愛</h1>
        <input class="border-2 shadow-lg" name="keyword">
        <button class="border shadow rounded border-amber-500" @linkerBind([
            ['on' => 'click', 'call' => 'example', 'debounce' => 300, 'args' => 'keyword'],
        ])>linker test</button>
        <dvi>result: <p data-state-text="keyword"></p></dvi>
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
                data-linker-args='{"test": "test"}'>載入</button>
        <div id="load-form"></div>
    </div>
@endsection
