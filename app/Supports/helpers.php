<?php

if (! function_exists('includeFile')) {
    function includeFile(
        #[\JetBrains\PhpStorm\FileReference('routes/')]
        string $file, $path = ''): void
    {
        $file = basename($file);
        $joinPath = rtrim($path, '/') . '/' . $file;
        if (file_exists($joinPath)) include_once $joinPath;
    }
}