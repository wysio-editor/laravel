<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Wysio\Laravel\Casts\WysioHtml;

class CastPost extends Model
{
    protected $table = 'posts';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['body' => WysioHtml::class];
    }
}

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

    Schema::create('posts', function (Blueprint $table) {
        $table->id();
        $table->text('body')->nullable();
    });
});

it('sanitises on set and stores the sanitised HTML', function () {
    $post = CastPost::create(['body' => '<p onclick="x()">Hi <script>alert(1)</script><a href="javascript:alert(1)">l</a></p>']);

    expect($post->body)->toBe('<p>Hi <a>l</a></p>')
        ->and($post->getAttributes()['body'])->toBe('<p>Hi <a>l</a></p>')
        ->and(CastPost::query()->toBase()->value('body'))->toBe('<p>Hi <a>l</a></p>');
});

it('returns the stored HTML on get', function () {
    CastPost::query()->insert(['body' => '<p class="wysio-align-center">Stored</p>']);

    expect(CastPost::first()->body)->toBe('<p class="wysio-align-center">Stored</p>');
});

it('keeps editor HTML intact', function () {
    $html = '<h2 class="wysio-align-center">T</h2><p><strong>b</strong> <span class="wysio-color-red">r</span></p>';

    expect(CastPost::create(['body' => $html])->fresh()->body)->toBe($html);
});

it('allows null', function () {
    expect(CastPost::create(['body' => null])->fresh()->body)->toBeNull();
});

it('accepts Stringable values', function () {
    expect(CastPost::make(['body' => new HtmlString('<p>x<script></script></p>')])->body)->toBe('<p>x</p>');
});

it('is not dirty when re-set to the same sanitised value', function () {
    $post = CastPost::create(['body' => '<p>Same</p>']);
    $post->body = '<p>Same</p>';

    expect($post->isDirty('body'))->toBeFalse();
});

it('rejects values that are not strings', function () {
    CastPost::make(['body' => ['type' => 'doc']]);
})->throws(InvalidArgumentException::class, 'expects an HTML string, array given');
