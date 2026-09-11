<?php

namespace App\Schema;

use App\Component\Contracts\ActionComponent;

final class Actions extends Schema
{
    protected string $schemaType = 'actions';

    protected function acceptedComponent(): string
    {
        return ActionComponent::class;
    }
}
