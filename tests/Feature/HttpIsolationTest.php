<?php

use Illuminate\Support\Facades\Http;

it('prevents stray HTTP requests in feature tests', function () {
    expect(Http::preventingStrayRequests())->toBeTrue();
});
