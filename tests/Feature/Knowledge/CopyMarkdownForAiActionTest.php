<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Export\ArticleMarkdownExport;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The action Kopírovat jako Markdown pro AI on the view screens of the knowledge center (AI-02, SEC-04; D-16, D-17,
 * D-18): the modal with the read-only preview of the canonical export, its wiring to the clipboard, the position of the
 * action in the header, the disabled state for a sensitive article and the refusals. Every name is fictional. Helpers
 * carry the prefix `copyMarkdownForAi`, because Pest loads every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read or change what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function copyMarkdownForAiSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A client with a fictional name.
 */
function copyMarkdownForAiClient(string $name = 'Example Client s.r.o.'): Client
{
    return copyMarkdownForAiSystem(static fn (): Client => Client::factory()->create(['name' => $name]));
}

/**
 * The body of the fictional article: Czech text, a trailing space, a tab and an image reference of the editor.
 */
function copyMarkdownForAiBody(): string
{
    return "## Postup obnovy\n\nNejdřív zkontrolujte službu. \n\n\todsazený řádek\n\n![Ukázka](kokpit-attachment:0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b)\n";
}

/**
 * A general article with a fictional Czech title and the body above.
 *
 * @param  array<string, mixed>  $attributes  column overrides
 */
function copyMarkdownForAiArticle(array $attributes = []): KnowledgeArticle
{
    return KnowledgeFixtures::article([
        'title' => 'Obnova databáze po výpadku',
        'body_md' => copyMarkdownForAiBody(),
        ...$attributes,
    ]);
}

/**
 * The export text split at the terminator line: the parsed front matter and the body that follows it.
 *
 * @return array{front: array<string, mixed>, body: string}
 */
function copyMarkdownForAiSplit(string $text): array
{
    expect($text)->toStartWith("---\n");

    $end = strpos($text, "\n---\n\n", 3);

    expect($end)->not->toBeFalse();

    $parsed = Yaml::parse(substr($text, 4, (int) $end - 3));

    return ['front' => is_array($parsed) ? $parsed : [], 'body' => substr($text, (int) $end + 6)];
}

/**
 * The names of the visible header actions the page renders, in order.
 *
 * @return list<string>
 */
function copyMarkdownForAiHeader(Testable $page): array
{
    return collect($page->instance()->getCachedHeaderActions())
        ->filter(static fn ($action): bool => $action instanceof Action && $action->isVisible())
        ->map(static fn (Action $action): string => (string) $action->getName())
        ->values()
        ->all();
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
});

it('fills the modal with exactly the canonical export of a general article', function (): void {
    $article = copyMarkdownForAiArticle();
    $expected = app(ArticleMarkdownExport::class)->handle($this->admin, (string) $article->getKey());

    $component = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->assertActionVisible('copyMarkdownForAi')
        ->assertActionHasLabel('copyMarkdownForAi', 'Kopírovat jako Markdown pro AI')
        ->mountAction('copyMarkdownForAi')
        ->assertActionMounted('copyMarkdownForAi')
        ->assertActionDataSet(['markdown' => $expected]);

    $markdown = $component->get('mountedActions.0.data.markdown');
    $parts = copyMarkdownForAiSplit($markdown);

    expect($markdown)->toBe($expected)
        ->and(array_key_first($parts['front']))->toBe('title')
        ->and($parts['front']['title'])->toBe('Obnova databáze po výpadku')
        ->and($parts['body'])->toBe(copyMarkdownForAiBody());
});

it('shows the heading, the description, the preview label and the copy button, with no submit action and no download', function (): void {
    $article = copyMarkdownForAiArticle();

    $component = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->mountAction('copyMarkdownForAi')
        ->assertMountedActionModalSee(['Markdown pro AI', 'Markdown s metadaty', 'Kopírovat', 'Zavřít'])
        ->assertMountedActionModalSeeHtml(['navigator.clipboard', 'mountedActions[0].data.markdown', 'readonly', 'rows="16"'])
        ->assertMountedActionModalDontSeeHtml(['download=', '/download']);

    $action = $component->instance()->getMountedAction();

    expect($action)->toBeInstanceOf(Action::class)
        ->and($action->getModalSubmitAction())->toBeNull()
        ->and($action->getModalCancelActionLabel())->toBe('Zavřít');
});

it('puts the action after the share action and before the archive action', function (): void {
    $client = copyMarkdownForAiClient();
    $article = copyMarkdownForAiArticle(['client_id' => $client->getKey()]);

    $page = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()]);

    expect(copyMarkdownForAiHeader($page))->toBe(['edit', 'shareWithClient', 'copyMarkdownForAi', 'archive']);
});

it('keeps symfony/yaml as a production requirement at a locked version', function (): void {
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true, flags: JSON_THROW_ON_ERROR);
    $lock = json_decode((string) file_get_contents(base_path('composer.lock')), true, flags: JSON_THROW_ON_ERROR);

    $locked = collect($lock['packages'])->firstWhere('name', 'symfony/yaml');

    expect($composer['require'])->toHaveKey('symfony/yaml')
        ->and($composer['require-dev'])->not->toHaveKey('symfony/yaml')
        ->and($locked)->not->toBeNull()
        ->and($locked['version'])->toStartWith('v8.');
});
