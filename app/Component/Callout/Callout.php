<?php

namespace App\Component\Callout;

use App\Component\Alert\Alert;

class Callout extends Alert
{
    protected string $view = 'cg-component::Callout.CalloutView';

    protected string $kind = 'callout';
}
