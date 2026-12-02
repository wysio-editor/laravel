<?php

namespace Wysio\Laravel\Rendering;

use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Markdown (CommonMark + GFM tables and strikethrough, like the editor) to HTML.
 * Raw HTML in the Markdown is escaped, as in the editor. The output is not yet
 * sanitised: Wysio::renderMarkdown() does that.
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
        // in the Markdown is escaped, so every <del> here comes from the converter.
        return str_replace(['<del>', '</del>'], ['<s>', '</s>'], $html);
    }
}
