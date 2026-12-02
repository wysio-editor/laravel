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
        ->toBe("<h1>Hi</h1>\n<p><strong>b</strong> <a>x</a> &lt;b&gt;raw&lt;/b&gt;</p>\n");
});

it('renders GFM tables and strikethrough', function () {
    $html = Wysio::renderMarkdown("| a | b |\n| --- | --- |\n| 1 | ~~2~~ |");

    expect(str_replace("\n", '', $html))
        ->toBe('<table><thead><tr><th>a</th><th>b</th></tr></thead><tbody><tr><td>1</td><td><s>2</s></td></tr></tbody></table>');
});
