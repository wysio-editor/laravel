<?php

namespace Wysio\Laravel\Rendering;

use JsonException;

/**
 * A ProseMirror JSON document as the editor produces it ({"type": "doc", "content": [...]}).
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
final class JsonDocument
{
    /** Deeper nesting is rejected (the editor never gets close; this bounds recursion). */
    public const MAX_DEPTH = 64;

    /** Nodes that count as content even without text. */
    public const MEDIA_NODES = ['image'];

    /** Block nodes whose text ends with a line break. */
    private const BLOCK_NODES = [
        'paragraph', 'heading', 'blockquote', 'list_item', 'table_row', 'horizontal_rule',
        'bullet_list', 'ordered_list', 'table',
    ];

    /** @param  array<string, mixed>  $doc */
    private function __construct(public readonly array $doc) {}

    /**
     * Parses a document from a JSON string or a decoded array. Returns null when it is
     * not a well-formed document: every node an object with a string `type`, `content`
     * a list of nodes, `text` a string.
     */
    public static function parse(array|string $json): ?self
    {
        if (is_string($json)) {
            try {
                $json = json_decode($json, true, self::MAX_DEPTH * 2 + 2, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                return null;
            }
        }

        if (! is_array($json) || ($json['type'] ?? null) !== 'doc' || ! self::validNode($json, 0)) {
            return null;
        }

        return new self($json);
    }

    /** The document's text, with a line break after each block. */
    public function text(): string
    {
        $text = '';
        $this->walk($this->doc, function (array $node, bool $leaving) use (&$text) {
            if ($leaving) {
                if (in_array($node['type'], self::BLOCK_NODES, true)) {
                    $text .= "\n";
                }
            } elseif ($node['type'] === 'text') {
                $text .= $node['text'] ?? '';
            } elseif ($node['type'] === 'hard_break') {
                $text .= "\n";
            }
        });

        return PlainText::normalize($text);
    }

    /** Whether the document has text or media (images). */
    public function hasContent(): bool
    {
        $found = false;
        $this->walk($this->doc, function (array $node, bool $leaving) use (&$found) {
            if (! $leaving && (in_array($node['type'], self::MEDIA_NODES, true)
                || ($node['type'] === 'text' && trim($node['text'] ?? '') !== ''))) {
                $found = true;
            }
        });

        return $found;
    }

    /** @param  callable(array<string, mixed>, bool): void  $visit  Called on entering and leaving each node. */
    private function walk(array $node, callable $visit): void
    {
        $visit($node, false);
        foreach ($node['content'] ?? [] as $child) {
            $this->walk($child, $visit);
        }
        $visit($node, true);
    }

    private static function validNode(mixed $node, int $depth): bool
    {
        if ($depth > self::MAX_DEPTH || ! is_array($node) || ! is_string($node['type'] ?? null)) {
            return false;
        }

        if (array_key_exists('text', $node) && ! is_string($node['text'])) {
            return false;
        }

        if (! array_key_exists('content', $node)) {
            return true;
        }

        if (! is_array($node['content']) || ! array_is_list($node['content'])) {
            return false;
        }

        foreach ($node['content'] as $child) {
            if (! self::validNode($child, $depth + 1)) {
                return false;
            }
        }

        return true;
    }
}
