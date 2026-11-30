<?php

namespace Cg\ComponentFramework\Component\Catalog;

final class ComponentVisualSnapshot
{
    public const PAGES = ['overview', 'fields', 'interactions', 'catalog'];

    public function __construct(private readonly ComponentShowcase $showcase) {}

    /** @return array{manifest: array<string, mixed>, pages: array<string, string>} */
    public function generate(): array
    {
        $pages = [];
        $hashes = [];

        foreach (self::PAGES as $page) {
            $html = $this->normalize($this->showcase->make($page, '/component-catalog')->toHtml());
            $pages[$page] = $html;
            $hashes[$page.'.html'] = hash('sha256', $html);
        }

        $css = (string) file_get_contents(resource_path('css/app.css'));
        $marker = '/* --------------------------------------------------------------------------'.PHP_EOL
            .' * CG composable component framework';
        $offset = strpos($css, $marker);
        $componentCss = $offset === false ? '' : substr($css, $offset);

        $manifest = [
            'schema' => 1,
            'pages' => $hashes,
            'componentCss' => hash('sha256', $componentCss),
        ];

        return [
            'manifest' => $manifest + [
                'checksum' => hash('sha256', (string) json_encode(
                    $manifest,
                    JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
                )),
            ],
            'pages' => $pages,
        ];
    }

    private function normalize(string $html): string
    {
        $html = str_replace(["\r\n", "\r"], "\n", $html);
        $html = preg_replace('/[ \t]+$/m', '', $html) ?? $html;

        return trim($html).PHP_EOL;
    }
}
