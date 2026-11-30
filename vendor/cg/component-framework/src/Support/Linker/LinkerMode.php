<?php

namespace Cg\ComponentFramework\Support\Linker;

enum LinkerMode: string
{
    case Stateful = 'stateful';
    case Stateless = 'stateless';
}
