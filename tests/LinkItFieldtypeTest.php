<?php

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Rias\LinkIt\LinkItFieldtype;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Taxonomy;
use Statamic\Facades\Term;
use Statamic\Facades\User;
use Statamic\Fields\Field;

function linkItField(array $config = []): Field
{
    return new Field('link', ['type' => 'link_it', ...$config]);
}

/**
 * Validates a value the way a publish form does, through a blueprint field,
 * and returns the errors for that field.
 */
function linkItErrors(mixed $value, array $config = []): array
{
    $fields = Blueprint::make()
        ->setContents(['fields' => [['handle' => 'link', 'field' => ['type' => 'link_it', ...$config]]]])
        ->fields()
        ->addValues(['link' => $value]);

    try {
        $fields->validator()->validate();
    } catch (ValidationException $e) {
        return $e->errors()['link'] ?? [];
    }

    return [];
}

it('saves only known, filled keys', function () {
    $processed = linkItField()->fieldtype()->process([
        'type' => 'entry',
        'collection' => 'pages',
        'entry' => ['about'],
        'url' => '',
        'asset' => [],
        'newWindow' => false,
        'unknown' => 'value',
    ]);

    expect($processed)->toBe(['type' => 'entry', 'collection' => 'pages', 'entry' => ['about']])
        ->and(linkItField()->fieldtype()->process(null))->toBeNull();
});

it('shows the type and url in listings', function () {
    $fieldtype = linkItField()->fieldtype();

    expect($fieldtype->preProcessIndex(['type' => 'url', 'url' => 'https://example.com']))->toBe('Url: https://example.com')
        ->and($fieldtype->preProcessIndex(['url' => 'https://example.com']))->toBe(['url' => 'https://example.com']);
});

it('translates config instructions', function () {
    $instructions = (new LinkItFieldtype)->configFields()->all()->map->get('instructions')->filter();

    expect($instructions)->not->toBeEmpty()
        ->each->not->toStartWith('link-it::');
});

it('preloads the selected item in its own collection, container, or taxonomy only', function () {
    $this->actingAs(tap(User::make()->email('admin@example.com')->makeSuper())->save());

    Collection::make('pages')->save();
    Collection::make('posts')->save();
    Entry::make()->collection('pages')->id('about')->slug('about')->data(['title' => 'About'])->save();

    Taxonomy::make('tags')->save();
    Taxonomy::make('categories')->save();
    Term::make()->taxonomy('tags')->slug('news')->data(['title' => 'News'])->save();

    Storage::fake('files');
    Storage::disk('files')->put('brochure.pdf', 'pdf');
    AssetContainer::make('files')->disk('files')->save();
    AssetContainer::make('images')->disk('files')->save();

    $field = linkItField([
        'collections' => ['pages', 'posts'],
        'taxonomies' => ['tags', 'categories'],
        'containers' => ['files', 'images'],
    ]);

    // Returns the IDs each nested picker would show as selected, by section and handle.
    $selected = fn (mixed $value) => collect($field->setValue($value)->fieldtype()->preload())
        ->map(fn (array $section) => collect($section)->mapWithKeys(
            fn (array $item) => [$item['value'] => collect($item['meta']['data'])->pluck('id')->all()]
        )->all())
        ->all();

    $nothingSelected = [
        'collections' => ['pages' => [], 'posts' => []],
        'containers' => ['files' => [], 'images' => []],
        'taxonomies' => ['tags' => [], 'categories' => []],
    ];

    expect($selected(['type' => 'entry', 'collection' => 'pages', 'entry' => ['about']]))
        ->toBe(array_replace_recursive($nothingSelected, ['collections' => ['pages' => ['about']]]))
        ->and($selected(['type' => 'term', 'taxonomy' => 'tags', 'term' => ['tags::news']]))
        ->toBe(array_replace_recursive($nothingSelected, ['taxonomies' => ['tags' => ['tags::news']]]))
        ->and($selected(['type' => 'asset', 'container' => 'files', 'asset' => ['files::brochure.pdf']]))
        ->toBe(array_replace_recursive($nothingSelected, ['containers' => ['files' => ['files::brochure.pdf']]]))
        // A link saved with a type but no collection used to make the whole form fail.
        ->and($selected(['type' => 'entry']))->toBe($nothingSelected)
        ->and($selected(null))->toBe($nothingSelected);
});

it('validates urls', function (string $url) {
    expect(linkItErrors(['type' => 'url', 'url' => $url]))->toBe([]);
})->with(['https://example.com', 'https://example.com/a?b=c#d', '/contact', '/', '?page=2', '#top']);

it('rejects invalid urls', function (string $url) {
    expect(linkItErrors(['type' => 'url', 'url' => $url]))->toBe(['The URL format is invalid.']);
})->with(['example.com', 'contact', '/con tact', 'https://']);

it('validates email addresses', function () {
    expect(linkItErrors(['type' => 'email', 'url' => 'hi@example.com']))->toBe([])
        ->and(linkItErrors(['type' => 'email', 'url' => 'hi']))->toBe(['The Email must be a valid email address.']);
});

it('allows an empty url or email only when the field is optional', function (string $type, string $error) {
    expect(linkItErrors(['type' => $type]))->toBe([])
        ->and(linkItErrors(['type' => $type], ['required' => true]))->toBe([$error]);
})->with([
    'url' => ['url', 'The URL field is required.'],
    'email' => ['email', 'The Email field is required.'],
]);

it('requires a target for other types when the field is required', function () {
    expect(linkItErrors(['type' => 'entry', 'entry' => ['about']], ['required' => true]))->toBe([])
        ->and(linkItErrors(['type' => 'entry']))->toBe([])
        ->and(linkItErrors(['type' => 'entry'], ['required' => true]))->toBe(['The LinkIt field is required.']);
});
