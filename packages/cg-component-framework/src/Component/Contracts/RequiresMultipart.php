<?php

namespace Cg\ComponentFramework\Component\Contracts;

/** 元件本身或其後代需要由 multipart/form-data 表單提交。 */
interface RequiresMultipart extends RenderableNode
{
    public function requiresMultipart(): bool;
}
