<?php

namespace Cg\ComponentFramework\Support\Linker;

class LinkerDispatchResult
{
    public function __construct(
        public readonly LinkerResponse $response,
        public readonly int $revision,
        public readonly int $status = 200,
    ) {}
}
