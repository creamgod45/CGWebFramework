<?php

namespace App\Enums;

enum FormSubmitType: string
{
    case FIT = 'fit';
    case FULL = 'full';

    case FIT_LINK = 'fit-link';

    case FULL_LINK = 'full-link';
}
