<?php

use Illuminate\Support\Facades\Storage;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Modifiers\Modify;

beforeEach(function () {
    Collection::make('pages')->routes('/{slug}')->save();
    Entry::make()->collection('pages')->id('about')->slug('about')->data(['title' => 'About us'])->save();

    Taxonomy::make('tags')->save();
    Term::make()->taxonomy('tags')->slug('news')->data(['title' => 'News'])->save();

    Storage::fake('assets', ['url' => '/assets']);
    Storage::disk('assets')->put('brochure.pdf', 'pdf');
    AssetContainer::make('assets')->disk('assets')->save();
});

function linkIt(mixed $link, array $params = []): mixed
{
    return Modify::value($link)->link_it($params)->fetch();
}

it('renders a link with every optional attribute', function () {
    $link = [
        'type' => 'url',
        'url' => 'https://example.com',
        'append' => '#top',
        'text' => 'Example',
        'title' => 'Example title',
        'aria' => 'Read about Example',
    ];

    expect(linkIt($link, ['button']))->toBe(
        "<a href='https://example.com#top' target='_SELF' title='Example title' aria-label='Read about Example'  class='button'>Example</a>"
    );
});

it('opens links in a new window when asked', function () {
    expect(linkIt(['type' => 'url', 'url' => 'https://example.com', 'newWindow' => true], ['target']))->toBe('_BLANK')
        ->and(linkIt(['type' => 'url', 'url' => 'https://example.com'], ['target']))->toBe('_SELF');
});

it('prefixes email and phone links', function () {
    expect(linkIt(['type' => 'email', 'url' => 'hi@example.com']))
        ->toBe("<a href='mailto:hi@example.com' target='_SELF'  class=''>hi@example.com</a>")
        ->and(linkIt(['type' => 'tel', 'url' => '+3212345678'], ['prefix']))->toBe('tel:')
        ->and(linkIt(['type' => 'url', 'url' => 'https://example.com'], ['prefix']))->toBe('');
});

it('returns single parts of a link', function () {
    $link = ['type' => 'url', 'url' => 'https://example.com', 'title' => 'Title', 'aria' => 'Aria'];

    expect(linkIt($link, ['url']))->toBe('https://example.com')
        ->and(linkIt($link, ['text']))->toBe('https://example.com')
        ->and(linkIt($link, ['title']))->toBe('Title')
        ->and(linkIt($link, ['aria']))->toBe('Aria')
        ->and(linkIt(['type' => 'url'], ['title']))->toBe('')
        ->and(linkIt(['type' => 'url'], ['aria']))->toBe('');
});

it('links to an entry', function () {
    $link = ['type' => 'entry', 'entry' => ['about']];

    expect(linkIt($link, ['url']))->toBe('/about')
        ->and(linkIt($link, ['text']))->toBe('About us');
});

it('links to a term', function () {
    $link = ['type' => 'term', 'term' => ['tags::news']];

    expect(linkIt($link, ['url']))->toBe('/tags/news')
        ->and(linkIt($link, ['text']))->toBe('news');
});

it('links to an asset', function () {
    $link = ['type' => 'asset', 'asset' => ['assets::brochure.pdf']];

    expect(linkIt($link, ['url']))->toBe('/assets/brochure.pdf')
        ->and(linkIt($link, ['text']))->toBe('brochure');
});

it('renders nothing for content that no longer exists', function (array $link) {
    expect(linkIt($link, ['url']))->toBe('')
        ->and(linkIt($link, ['text']))->toBe('');
})->with([
    'entry' => [['type' => 'entry', 'entry' => ['deleted']]],
    'term' => [['type' => 'term', 'term' => ['tags::deleted']]],
    'asset' => [['type' => 'asset', 'asset' => ['assets::deleted.pdf']]],
]);

it('returns values without a type unchanged', function () {
    expect(linkIt(['url' => 'https://example.com']))->toBe(['url' => 'https://example.com']);
});
