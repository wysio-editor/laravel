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

        return $this->converter->convert($markdown)->getContent();
    }
}
