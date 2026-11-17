<?php

namespace App\Support\DomTransport;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use InvalidArgumentException;
use MessagePack\MessagePack;

class DomTransportCodec
{
    public const VERSION = 1;

    public const ELEMENT = 0;

    public const TEXT = 1;

    public const COMMENT = 2;

    public const POINTER = 3;

    public const HTML_NAMESPACE = 0;

    public const SVG_NAMESPACE = 1;

    private readonly DomTransportDictionary $dictionary;

    public function __construct()
    {
        $this->dictionary = DomTransportDictionary::load();
    }

    /** @return list<int|string> */
    public function flat(string $html, bool $useDictionary = true): array
    {
        return $this->flatNodes($this->parse($html), $useDictionary);
    }

    /**
     * @return array{version: int, nodes: list<array<int, mixed>>}
     */
    public function nested(string $html, bool $useDictionary = true): array
    {
        return [
            'version' => self::VERSION,
            'nodes' => array_map(
                fn (DOMNode $node): array => $this->nestedNode($node, $useDictionary),
                $this->parse($html),
            ),
        ];
    }

    /**
     * @return array{version: int, dictionary: string, entry: list<int|string>, chunks: array<string, list<int|string>>}
     */
    public function chunked(
        string $html,
        int $maxDepth = 8,
        int $maxNodes = 256,
        bool $useDictionary = true,
    ): array {
        if ($maxDepth < 1 || $maxNodes < 1) {
            throw new InvalidArgumentException('Chunk depth and node limit must be positive.');
        }

        $pending = [];
        $nextChunkId = 1;
        $entry = $this->flatNodes(
            $this->parse($html),
            $useDictionary,
            $maxDepth,
            $maxNodes,
            $pending,
            $nextChunkId,
        );
        $chunks = [];

        while ($pending !== []) {
            [$chunkId, $node, $rootNamespace] = array_shift($pending);
            $chunks[$chunkId] = $this->flatNodes(
                [$node],
                $useDictionary,
                $maxDepth,
                $maxNodes,
                $pending,
                $nextChunkId,
                $rootNamespace,
            );
        }

        return [
            'version' => self::VERSION,
            'dictionary' => $this->dictionary->fingerprint,
            'entry' => $entry,
            'chunks' => $chunks,
        ];
    }

    public function messagePack(mixed $value): string
    {
        return MessagePack::pack($value);
    }

    /**
     * @return array{version: int, dictionary: string, flat: list<int|string>}
     */
    public function dictionaryPayload(string $html): array
    {
        return [
            'version' => self::VERSION,
            'dictionary' => $this->dictionary->fingerprint,
            'flat' => $this->flat($html, true),
        ];
    }

    public function unpack(string $payload): mixed
    {
        return MessagePack::unpack($payload);
    }

    /** @param list<mixed> $flat */
    public function isValidFlat(array $flat, bool $allowPointers = false): bool
    {
        if (
            count($flat) < 3
            || $flat[0] !== self::VERSION
            || ! is_int($flat[1])
            || $flat[1] < 0
            || ! in_array($flat[2], [self::HTML_NAMESPACE, self::SVG_NAMESPACE], true)
        ) {
            return false;
        }

        $index = 3;
        $pendingNodes = $flat[1];
        $length = count($flat);

        while ($pendingNodes > 0 && $index < $length) {
            $pendingNodes--;
            $marker = $flat[$index++];

            if ($marker === self::TEXT || $marker === self::COMMENT) {
                if (! isset($flat[$index]) || ! is_string($flat[$index])) {
                    return false;
                }
                $index++;

                continue;
            }

            if ($marker === self::POINTER) {
                if (! $allowPointers || ! isset($flat[$index]) || ! is_string($flat[$index])) {
                    return false;
                }
                $index++;

                continue;
            }

            if ($marker !== self::ELEMENT || ! isset($flat[$index + 1])) {
                return false;
            }

            $tag = $flat[$index++];
            $attributeCount = $flat[$index++];
            if (! self::isEncodedToken($tag) || ! is_int($attributeCount) || $attributeCount < 0) {
                return false;
            }

            for ($attribute = 0; $attribute < $attributeCount; $attribute++) {
                if (! isset($flat[$index + 1])) {
                    return false;
                }
                $name = $flat[$index++];
                $value = $flat[$index++];
                if ((! is_int($name) && ! is_string($name)) || ! is_string($value)) {
                    return false;
                }
            }

            if (! isset($flat[$index]) || ! is_int($flat[$index]) || $flat[$index] < 0) {
                return false;
            }
            $pendingNodes += $flat[$index++];
        }

        return $pendingNodes === 0 && $index === $length;
    }

    /**
     * @param  list<DOMNode>  $nodes
     * @param  list<array{0: string, 1: DOMNode, 2: int}>  $pendingChunks
     * @return list<int|string>
     */
    private function flatNodes(
        array $nodes,
        bool $useDictionary,
        ?int $maxDepth = null,
        ?int $maxNodes = null,
        array &$pendingChunks = [],
        int &$nextChunkId = 1,
        int $rootNamespace = self::HTML_NAMESPACE,
    ): array {
        $flat = [self::VERSION, count($nodes), $rootNamespace];
        $stack = [];
        $encodedNodes = 0;

        for ($index = count($nodes) - 1; $index >= 0; $index--) {
            $stack[] = [$nodes[$index], 0, $rootNamespace];
        }

        while ($stack !== []) {
            [$node, $depth, $parentNamespace] = array_pop($stack);

            if ($depth > 0 && (($maxDepth !== null && $depth >= $maxDepth) || ($maxNodes !== null && $encodedNodes >= $maxNodes))) {
                $chunkId = 'c'.$nextChunkId++;
                $flat[] = self::POINTER;
                $flat[] = $chunkId;
                $pendingChunks[] = [$chunkId, $node, $parentNamespace];

                continue;
            }

            $encodedNodes++;

            if ($node instanceof DOMText) {
                $flat[] = self::TEXT;
                $flat[] = $node->data;

                continue;
            }

            if ($node instanceof DOMComment) {
                $flat[] = self::COMMENT;
                $flat[] = $node->data;

                continue;
            }

            if (! $node instanceof DOMElement) {
                continue;
            }

            $tagName = $node->tagName;
            $lowercaseTagName = strtolower($tagName);
            $namespace = $lowercaseTagName === 'svg' || $parentNamespace === self::SVG_NAMESPACE
                ? self::SVG_NAMESPACE
                : self::HTML_NAMESPACE;
            $childNamespace = $lowercaseTagName === 'foreignobject'
                ? self::HTML_NAMESPACE
                : $namespace;

            $flat[] = self::ELEMENT;
            $flat[] = $useDictionary ? $this->dictionary->tagToken($tagName) : $tagName;
            $flat[] = $node->attributes->length;

            foreach ($node->attributes as $attribute) {
                $flat[] = $useDictionary ? $this->dictionary->attributeToken($attribute->name) : $attribute->name;
                $flat[] = $attribute->value;
            }

            $children = iterator_to_array($node->childNodes);
            $flat[] = count($children);

            for ($index = count($children) - 1; $index >= 0; $index--) {
                $stack[] = [$children[$index], $depth + 1, $childNamespace];
            }
        }

        return $flat;
    }

    private static function isEncodedToken(mixed $value): bool
    {
        return is_int($value) || is_string($value);
    }

    /** @return list<DOMNode> */
    private function parse(string $html): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div data-dom-transport-root="1">'.$html.'</div></body></html>',
            LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementsByTagName('div')->item(0);

        if (! $root instanceof DOMElement) {
            throw new InvalidArgumentException('Unable to parse HTML fragment.');
        }

        return iterator_to_array($root->childNodes);
    }

    /** @return array<int, mixed> */
    private function nestedNode(DOMNode $node, bool $useDictionary): array
    {
        if ($node instanceof DOMText) {
            return [self::TEXT, $node->data];
        }

        if ($node instanceof DOMComment) {
            return [self::COMMENT, $node->data];
        }

        if (! $node instanceof DOMElement) {
            return [self::TEXT, ''];
        }

        $attributes = [];
        foreach ($node->attributes as $attribute) {
            $attributes[] = [
                $useDictionary ? $this->dictionary->attributeToken($attribute->name) : $attribute->name,
                $attribute->value,
            ];
        }

        return [
            self::ELEMENT,
            $useDictionary ? $this->dictionary->tagToken($node->tagName) : $node->tagName,
            $attributes,
            array_map(
                fn (DOMNode $child): array => $this->nestedNode($child, $useDictionary),
                iterator_to_array($node->childNodes),
            ),
        ];
    }
}
