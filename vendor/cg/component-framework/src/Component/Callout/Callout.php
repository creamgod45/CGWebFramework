<?php

namespace Cg\ComponentFramework\Component\Callout;

use Cg\ComponentFramework\Component\Alert\Alert;

class Callout extends Alert
{
    protected string $view = 'cg-component::Callout.CalloutView';

    protected string $kind = 'callout';
}
