<?php

return [
    /*
     * Third-party or application components are registered explicitly. A file
     * appearing under app/Component never becomes public API by directory scan.
     *
     * 'money' => [
     *     'class' => App\Component\Money\Money::class,
     *     'label' => 'Money',
     *     'category' => 'content',
     *     'description' => 'Formats a monetary amount.',
     *     'tags' => ['currency'],
     *     'package' => 'acme/money-component',
     *     'since' => '1.0.0',
     * ],
     */
    'extensions' => [],

    /* The integrated catalog is a developer surface and returns 404 when off. */
    'showcase' => [
        'enabled' => (bool) env('CG_COMPONENT_SHOWCASE', env('APP_DEBUG', false)),
    ],
];
