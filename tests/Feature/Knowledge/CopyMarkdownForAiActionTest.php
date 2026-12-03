<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Export\ArticleMarkdownExport;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\IncidentPageResource\Pages\ViewIncidentPage;
use App\Filament\Resources\IncidentResource\Pages\ViewIncident;
use App\Filament\Resources\KnowledgeArticleResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use App\Filament\Resources\RetrospectiveResource;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospective;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\Canary;
use Tests\Support\ClickHandlerHtml;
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
        ->assertMountedActionModalSeeHtml(['kokpitCopyText($el', 'data-kokpit-copy-source', 'readonly', 'rows="16"'])
        ->assertMountedActionModalDontSeeHtml(['mountedActions[0]'])
        ->assertMountedActionModalDontSeeHtml(['download=', '/download']);

    $action = $component->instance()->getMountedAction();

    expect($action)->toBeInstanceOf(Action::class)
        ->and($action->getModalSubmitAction())->toBeNull()
        ->and($action->getModalCancelActionLabel())->toBe('Zavřít');
});

it('puts Kopírovat in the modal footer on the line of Zavřít', function (): void {
    $article = copyMarkdownForAiArticle();

    $component = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->mountAction('copyMarkdownForAi')
        ->assertMountedActionModalSee(['Kopírovat', 'Zavřít']);

    $footer = $component->instance()->getMountedAction()->getVisibleModalFooterActions();

    expect(array_keys($footer))->toBe(['copyMarkdownForAiToClipboard', 'cancel'])
        ->and($footer['copyMarkdownForAiToClipboard']->getLabel())->toBe('Kopírovat')
        ->and($footer['copyMarkdownForAiToClipboard']->getColor())->toBe('primary')
        ->and($footer['copyMarkdownForAiToClipboard']->getLivewireClickHandler())->toBeNull()
        ->and($footer['copyMarkdownForAiToClipboard']->getAlpineClickHandler())->toStartWith('kokpitCopyText($el')
        ->and($footer['cancel']->getLabel())->toBe('Zavřít');
});

it('gives the Kopírovat button a click expression that an HTML parser reads whole', function (): void {
    $article = copyMarkdownForAiArticle();

    $component = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->mountAction('copyMarkdownForAi');

    $footer = $component->instance()->getMountedAction()->getVisibleModalFooterActions();
    $button = ClickHandlerHtml::button($component->getMountedActionModalHtml(), ['writeText', 'kokpitCopyText']);

    expect($button)->not->toBeNull()
        ->and(ClickHandlerHtml::problems($button))->toBe([])
        ->and($button['value'])->toBe($footer['copyMarkdownForAiToClipboard']->getAlpineClickHandler());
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

it('offers the action on the view screens of an incident hub, an incident sub-page and a retrospective, each filled with the export', function (): void {
    $hub = KnowledgeFixtures::incident(['title' => 'Výpadek platební brány']);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => 'Postup obnovy']);
    $client = copyMarkdownForAiClient();
    $project = copyMarkdownForAiSystem(static fn (): Project => app(CreateProject::class)->handle($client, [
        'name' => 'Obnova e-shopu',
        'key' => 'CPY',
        'billing_type' => 'hourly',
        'estimate_hours' => '4',
    ]));
    $retrospective = KnowledgeFixtures::retrospective($project, ['title' => 'Zpětný pohled na obnovu']);

    $cases = [
        [ViewIncident::class, $hub, ['edit', 'editDetails', 'copyMarkdownForAi', 'archive']],
        [ViewIncidentPage::class, $page, ['edit', 'copyMarkdownForAi', 'archive']],
        [ViewRetrospective::class, $retrospective, ['edit', 'copyMarkdownForAi', 'archive']],
    ];

    foreach ($cases as [$screen, $article, $header]) {
        $expected = app(ArticleMarkdownExport::class)->handle($this->admin, (string) $article->getKey());

        $component = Livewire::test($screen, ['record' => $article->getKey()]);

        expect(copyMarkdownForAiHeader($component))->toBe($header);

        $component
            ->assertActionVisible('copyMarkdownForAi')
            ->mountAction('copyMarkdownForAi')
            ->assertActionMounted('copyMarkdownForAi')
            ->assertActionDataSet(['markdown' => $expected]);
    }
});

it('shows the action disabled with its reason for a sensitive article and never mounts it or puts the export into the page', function (): void {
    $article = copyMarkdownForAiArticle(['title' => 'Přístupové údaje', 'sensitive' => true]);

    $component = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->assertActionVisible('copyMarkdownForAi')
        ->assertActionDisabled('copyMarkdownForAi')
        ->mountAction('copyMarkdownForAi')
        ->assertActionNotMounted('copyMarkdownForAi')
        ->assertDontSee('article_id:');

    $action = KnowledgeArticleResource::copyMarkdownForAiAction()->record($article);

    expect($component->instance()->mountedActions)->toBe([])
        ->and($action->getTooltip())->toBe('Citlivé články se do exportů pro AI nezařazují.')
        ->and(KnowledgeArticleResource::copyMarkdownForAiAction()->record(copyMarkdownForAiArticle())->getTooltip())->toBeNull();
});

it('sends the danger notification and opens no modal when the article became sensitive after the page rendered', function (): void {
    $article = copyMarkdownForAiArticle(['title' => 'Obnova databáze po výpadku']);
    $page = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()]);

    // The screen holds this instance: not sensitive, so the action is offered and runs.
    $stale = copyMarkdownForAiSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->findOrFail($article->getKey()));

    copyMarkdownForAiSystem(static function () use ($article): void {
        KnowledgeArticle::query()->whereKey($article->getKey())->firstOrFail()->forceFill(['sensitive' => true])->save();
    });

    $action = KnowledgeArticleResource::copyMarkdownForAiAction()->livewire($page->instance())->record($stale);
    $schema = Schema::make($page->instance());

    expect(fn () => $action->mount(['schema' => $schema, 'form' => $schema]))->toThrow(Halt::class);

    Notification::assertNotified('Export není možný');
});

it('exports an archived article for the Admin', function (): void {
    $article = copyMarkdownForAiArticle(['title' => 'Archivovaný článek']);
    $expected = app(ArticleMarkdownExport::class)->handle($this->admin, (string) $article->getKey());

    copyMarkdownForAiSystem(static function () use ($article): void {
        KnowledgeArticle::query()->whereKey($article->getKey())->firstOrFail()->delete();
    });

    Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->assertActionVisible('copyMarkdownForAi')
        ->mountAction('copyMarkdownForAi')
        ->assertActionDataSet(['markdown' => $expected]);
});

it('does not offer the action to a Partner, a Partner without a client or a user without a role', function (): void {
    $client = copyMarkdownForAiClient();
    $article = copyMarkdownForAiArticle(['client_id' => $client->getKey()]);

    foreach ([Canary::partnerFor($client->getKey()), Canary::partnerFor(null), Canary::userWithoutRole(null)] as $user) {
        $this->actingAs($user);

        expect(KnowledgeArticleResource::copyMarkdownForAiAction()->record($article)->isVisible())->toBeFalse()
            ->and(RetrospectiveResource::copyMarkdownForAiAction()->record($article)->isVisible())->toBeFalse();
    }
});

it('aborts the fill with 404 for every non-Admin, a forged mount included', function (): void {
    $client = copyMarkdownForAiClient();
    $article = copyMarkdownForAiArticle(['client_id' => $client->getKey()]);
    $page = Livewire::test(ViewKnowledgeArticle::class, ['record' => $article->getRouteKey()]);
    $schema = Schema::make($page->instance());

    foreach ([Canary::partnerFor($client->getKey()), Canary::partnerFor(null), Canary::userWithoutRole(null)] as $user) {
        $this->actingAs($user);

        $action = KnowledgeArticleResource::copyMarkdownForAiAction()->livewire($page->instance())->record($article);

        expect(fn () => $action->mount(['schema' => $schema, 'form' => $schema]))->toThrow(NotFoundHttpException::class);
    }
});

it('has a Czech text for every key of the modal', function (): void {
    foreach (['action', 'heading', 'description', 'label', 'copy', 'copied', 'close', 'disabled_tooltip', 'refused_title', 'refused_body'] as $key) {
        $full = 'knowledge.export.'.$key;

        expect(__($full))->toBeString()->not->toBe($full)->not->toBe('');
    }
});
