<?php

use Wysio\Laravel\Facades\Wysio;

it('puts each block on its own line', function () {
    $html = '<h2>Title</h2><p>One <strong>two</strong><br>three</p><ul><li><p>a</p></li><li><p>b</p></li></ul><hr><blockquote><p>q</p></blockquote>';

    expect(Wysio::toText($html))->toBe("Title\nOne two\nthree\na\nb\nq");
});

it('decodes entities and collapses whitespace', function () {
    expect(Wysio::toText("<p>  5 &lt; 6 &amp;&nbsp;&nbsp;7   &quot;x&quot; </p>\n\n<p></p>"))->toBe('5 < 6 & 7 "x"');
});

it('separates table cells', function () {
    expect(Wysio::toText('<table><tbody><tr><th><p>a</p></th><td><p>b</p></td></tr></tbody></table>'))->toBe("a\nb");
});

it('never includes script or style contents', function () {
    expect(Wysio::toText('<p>ok</p><script>alert(1)</script><style>p{}</style>'))->toBe('ok');
});

it('renders Markdown to sanitised HTML', function () {
    expect(Wysio::renderMarkdown("# Hi\n\n**b** [x](javascript:alert(1)) <b>raw</b>"))
        ->toBe('<h1>Hi</h1><p><strong>b</strong> <a>x</a> &lt;b&gt;raw&lt;/b&gt;</p>');
});

it('renders GFM tables and strikethrough', function () {
    $html = Wysio::renderMarkdown("| a | b |\n| --- | --- |\n| 1 | ~~2~~ |");

    expect(str_replace("\n", '', $html))
        ->toBe('<table><thead><tr><th><p>a</p></th><th><p>b</p></th></tr></thead><tbody><tr><td><p>1</p></td><td><p><s>2</s></p></td></tr></tbody></table>');
});

it('renders code blocks as the editor does: a paragraph of inline code lines', function (string $markdown, string $editorHtml) {
    // Expected values: the editor's getHTML() after setContent($markdown, { format: 'markdown' }).
    expect(str_replace([">\n<", '<br />', '&#61;'], ['><', '<br>', '='], trim(Wysio::renderMarkdown($markdown))))->toBe($editorHtml);
})->with([
    'fenced, after a paragraph' => [
        "**Stack trace:**\n```\n#0 app/Foo.php(12)\n#1 {main}\n```",
        '<p><strong>Stack trace:</strong></p><p><code>#0 app/Foo.php(12)</code><br><code>#1 {main}</code></p>',
    ],
    'with a language, an empty line and markup' => [
        "```php\na < b\n\n  indented\n```",
        '<p><code>a &lt; b</code><br><br><code>  indented</code></p>',
    ],
    'indented' => ["    indented code\n    line 2", '<p><code>indented code</code><br><code>line 2</code></p>'],
    'in a list item' => ["- item\n\n  ```\n  x\n  ```", '<ul><li><p>item</p><p><code>x</code></p></li></ul>'],
    'spaces and tabs kept' => ["```\nx  =   1\n\ty\n```", "<p><code>x  =   1</code><br><code>\ty</code></p>"],
]);
