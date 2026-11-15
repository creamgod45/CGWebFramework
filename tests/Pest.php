<?php

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

require_once __DIR__.'/Support/regression.php';

pest()->extend(TestCase::class)
    ->beforeEach(function (): void {
        Http::preventStrayRequests();
    })
    ->in('Feature');
