<?php

namespace App\Support\DomTransport;

enum DomTransportDecision: string
{
    case Passthrough = 'passthrough';
    case InlineHtml = 'inline-html';
    case MarkedChunks = 'marked-chunks';
    case VirtualizationRequired = 'virtualization-required';
    case Rejected = 'rejected';
}
