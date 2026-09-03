<?php

namespace App\Support\DomTransport;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;

class DomTransportAnalyzer
{
    public function analyze(
        string $html,
        string $containerAttribute = 'data-dom-chunk-container',
        string $itemAttribute = 'data-dom-chunk-item',
    ): DomTransportMetrics {
        $root = $this->parse($html);
        $elements = 0;
        $nodes = 0;
        $maxDepth = 0;
        $maxChildren = 0;
        $chunkContainers = 0;
        $chunkItems = 0;
        $stack = [];

        foreach (array_reverse(iterator_to_array($root->childNodes)) as $node) {
            $stack[] = [$node, 1, false];
        }

        while ($stack !== []) {
            [$node, $depth, $parentIsChunkContainer] = array_pop($stack);
            $nodes++;
            $maxDepth = max($maxDepth, $depth);

            if (! $node instanceof DOMElement) {
                continue;
            }

            $elements++;
            $isChunkContainer = $node->hasAttribute($containerAttribute);
            if ($isChunkContainer) {
                $chunkContainers++;
            }
            if ($parentIsChunkContainer && $node->hasAttribute($itemAttribute)) {
                $chunkItems++;
            }

            $children = iterator_to_array($node->childNodes);
            $maxChildren = max($maxChildren, count($children));

            foreach (array_reverse($children) as $child) {
                $stack[] = [$child, $depth + 1, $isChunkContainer];
            }
        }

        return new DomTransportMetrics(
            sourceBytes: strlen($html),
            elements: $elements,
            nodes: $nodes,
            maxDepth: $maxDepth,
            maxChildren: $maxChildren,
            chunkContainers: $chunkContainers,
            chunkItems: $chunkItems,
        );
    }

    public function parse(string $html): DOMElement
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="dom-transport-analysis-root">'.$html.'</div></body></html>',
            LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('dom-transport-analysis-root');

        if ($loaded === false || ! $root instanceof DOMElement) {
            throw new InvalidArgumentException('Unable to parse DOM transport HTML.');
        }

        return $root;
    }
}
