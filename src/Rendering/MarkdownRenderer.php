<?php

namespace Wysio\Laravel\Rendering;

use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Markdown (CommonMark + GFM tables and strikethrough, like the editor) to HTML.
 * Raw HTML in the Markdown is escaped, as in the editor. The output is not yet
 * sanitised: Wysio::renderMarkdown() does that.
 *
 * @internal Not part of the public API (see API.md); may change in a minor release.
 */
final class MarkdownRenderer
{
    private ?GithubFlavoredMarkdownConverter $converter = null;

    public function toHtml(string $markdown): string
    {
        $this->converter ??= new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 64,
        ]);

        $html = $this->converter->convert($markdown)->getContent();

        // GFM strikethrough renders as <del>; the editor's strike mark is <s>. Raw HTML
        // in the Markdown is escaped, so every <del> and <pre> here comes from the converter.
        $html = str_replace(['<del>', '</del>'], ['<s>', '</s>'], $html);

        return preg_replace_callback('#<pre><code(?: class="[^"]*")?>(.*?)</code></pre>#s', self::codeBlock(...), $html) ?? $html;
    }

    /**
     * The editor has no code block: like its Markdown parser, a fenced or indented code
     * block becomes a paragraph with one inline code per line, separated by line breaks
     * (spaces and tabs kept as written, as in the editor).
     *
     * @param  array{0: string, 1: string}  $match
     */
    private static function codeBlock(array $match): string
    {
        $lines = explode("\n", preg_replace('/\n$/', '', $match[1]));

        return '<p>'.implode('<br>', array_map(
            fn (string $line) => $line === '' ? '' : '<code>'.$line.'</code>',
            $lines,
        )).'</p>';
    }
}
