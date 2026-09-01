<?php

namespace App\Support\Linker;

enum LinkerMode: string
{
    case Stateful = 'stateful';
    case Stateless = 'stateless';
}
