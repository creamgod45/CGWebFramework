<?php

namespace App\Http\Controllers;

use App\Support\DomTransport\DomTransportBenchmark;
use App\Support\DomTransport\DomTransportPolicy;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DomTransportBenchmarkController extends Controller
{
    public function __invoke(
        Request $request,
        DomTransportBenchmark $benchmark,
        DomTransportPolicy $policy,
    ): View {
        abort_unless(app()->environment('local', 'testing'), 404);

        $cases = $benchmark->caseNames();
        $case = $request->string('case')->toString() ?: 'blade-form';
        abort_unless(in_array($case, $cases, true), 404);
        $html = $benchmark->htmlForCase($case);
        $payloads = $benchmark->browserPayloads($html);
        $payloads['caseName'] = $case;
        $assessment = $policy->evaluate($html);

        return view('test.dom-transport-benchmark', [
            'case' => $case,
            'cases' => $cases,
            'payloads' => $payloads,
            'transportPolicy' => [
                'decision' => $assessment['decision']->value,
                'metrics' => $assessment['metrics']->toArray(),
                'reasons' => $assessment['reasons'],
            ],
        ]);
    }
}
