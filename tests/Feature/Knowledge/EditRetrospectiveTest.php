<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Filament\Resources\RetrospectiveResource;
use App\Filament\Resources\RetrospectiveResource\Pages\EditRetrospective;
use App\Filament\Resources\RetrospectiveResource\Pages\ListRetrospectives;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospective;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The edit screen of a retrospective (RETRO-02, D-17, D-19): four editors over the one stored body, saved through the
 * inherited article save. Every text is fictional; secret-shaped samples come only from SecretFixtures and images from
 * ImageFixtures, both assembled at runtime. Helpers carry the prefix `editRetrospective`, because Pest loads every test
 * file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function editRetrospectiveSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A project written through the domain Action.
 */
function editRetrospectiveProject(string $key = 'WEB', ?Client $client = null): Project
{
    return editRetrospectiveSystem(static fn (): Project => app(CreateProject::class)->handle($client ?? Client::factory()->create(), [
        'name' => 'Example web',
        'key' => $key,
        'billing_type' => 'hourly',
        'estimate_hours' => '4',
    ]));
}

/**
 * The four texts of a fictional retrospective.
 *
 * @return array<string, string>
 */
function editRetrospectiveTexts(): array
{
    return [
        'description' => "Example description line one\nExample description line two",
        'went_well' => 'Example went well text',
        'learned' => 'Example learned text',
        'do_better' => 'Example do better text',
    ];
}

/**
 * The text a body is stored as: the composed sections in the normalised form, which is what a save writes.
 *
 * @param  array<string, string>  $texts
 */
function editRetrospectiveStored(array $texts): string
{
    return app(MarkdownNormaliser::class)->normalise(RetrospectiveSections::compose($texts));
}

/**
 * A retrospective of a new project whose body holds the given sections, stored the way a save writes them.
 *
 * @param  array<string, string>|null  $texts
 */
function editRetrospectiveMake(?array $texts = null, string $key = 'WEB'): KnowledgeArticle
{
    return KnowledgeFixtures::retrospective(editRetrospectiveProject($key), [
        'title' => 'Example retrospective',
        'body_md' => editRetrospectiveStored($texts ?? editRetrospectiveTexts()),
    ]);
}

/**
 * The stored article row, archived ones included.
 */
function editRetrospectiveRow(string $id): KnowledgeArticle
{
    return editRetrospectiveSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * The number of version rows of an article.
 */
function editRetrospectiveVersionCount(string $id): int
{
    return editRetrospectiveSystem(static fn (): int => KnowledgeArticleVersion::query()->where('article_id', $id)->count());
}

/**
 * The edit screen of a retrospective.
 */
function editRetrospectivePage(KnowledgeArticle $retrospective): Testable
{
    return Livewire::test(EditRetrospective::class, ['record' => $retrospective->getRouteKey()]);
}

/**
 * The edit URL of a retrospective.
 */
function editRetrospectiveUrl(KnowledgeArticle $retrospective): string
{
    return RetrospectiveResource::getUrl('edit', ['record' => $retrospective]);
}

/**
 * The view URL of a retrospective.
 */
function editRetrospectiveViewUrl(KnowledgeArticle $retrospective): string
{
    return RetrospectiveResource::getUrl('view', ['record' => $retrospective]);
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

it('fills the four editors, the title and the toggle from the stored body', function (): void {
    $texts = editRetrospectiveTexts();
    $retrospective = editRetrospectiveMake($texts);

    editRetrospectivePage($retrospective)
        ->assertFormSet([
            'title' => 'Example retrospective',
            'sensitive' => false,
            'section_description' => $texts['description'],
            'section_went_well' => $texts['went_well'],
            'section_learned' => $texts['learned'],
            'section_do_better' => $texts['do_better'],
        ])
        ->assertSee('Popis a výstup')
        ->assertSee('Co se povedlo')
        ->assertSee('Co jsme se naučili')
        ->assertSee('Co udělat lépe')
        ->assertSee('Verze 1');
});

it('saves a changed section as the next version of one composed body and shows the four headings in order', function (): void {
    $texts = editRetrospectiveTexts();
    $retrospective = editRetrospectiveMake($texts);

    editRetrospectivePage($retrospective)
        ->fillForm(['section_went_well' => 'Example changed went well text'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Článek byl uložen jako verze 2')
        ->assertRedirect(editRetrospectiveViewUrl($retrospective));

    $row = editRetrospectiveRow($retrospective->getKey());
    $expected = [...$texts, 'went_well' => 'Example changed went well text'];

    expect($row->version_no)->toBe(2)
        ->and($row->body_md)->toBe(editRetrospectiveStored($expected))
        ->and(RetrospectiveSections::parse((string) $row->body_md))->toBe($expected)
        ->and(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(2)
        ->and($row->project_id)->toBe($retrospective->project_id)
        ->and($row->client_id)->toBe($retrospective->client_id);

    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getRouteKey()])
        ->assertSeeInOrder(['Popis a výstup', 'Co se povedlo', 'Example changed went well text', 'Co jsme se naučili', 'Co udělat lépe']);
});

it('reports a save without a change as unchanged and writes no version', function (): void {
    $retrospective = editRetrospectiveMake();

    editRetrospectivePage($retrospective)
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Nic se nezměnilo, nová verze nevznikla.')
        ->assertRedirect(editRetrospectiveViewUrl($retrospective));

    expect(editRetrospectiveRow($retrospective->getKey())->version_no)->toBe(1)
        ->and(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(1);
});

it('refuses a save from a stale screen, keeps the typed sections and writes nothing', function (): void {
    $retrospective = editRetrospectiveMake();

    $first = editRetrospectivePage($retrospective);
    $second = editRetrospectivePage($retrospective);

    $first->fillForm(['section_learned' => 'Example learned text A'])
        ->call('save')
        ->assertNotified('Článek byl uložen jako verze 2');

    $second->fillForm(['section_learned' => 'Example learned text B', 'section_do_better' => 'Example do better text B'])
        ->call('save')
        ->assertNotified('Článek mezitím někdo změnil')
        ->assertNoRedirect()
        ->assertSet('data.section_learned', 'Example learned text B')
        ->assertSet('data.section_do_better', 'Example do better text B');

    $row = editRetrospectiveRow($retrospective->getKey());

    expect($row->version_no)->toBe(2)
        ->and(RetrospectiveSections::parse((string) $row->body_md)['learned'])->toBe('Example learned text A')
        ->and(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(2);
});

it('offers the edit action first in the header of an active retrospective and in its list row', function (): void {
    $retrospective = editRetrospectiveMake();

    $page = Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getRouteKey()])
        ->assertActionVisible('edit')
        ->assertActionHasUrl('edit', editRetrospectiveUrl($retrospective));

    $names = array_map(static fn (object $action): string => $action->getName(), array_values($page->instance()->getCachedHeaderActions()));

    expect($names[0])->toBe('edit');

    Livewire::test(ListRetrospectives::class)
        ->assertTableActionVisible('edit', $retrospective)
        ->assertTableActionHasUrl('edit', editRetrospectiveUrl($retrospective), $retrospective);
});

it('answers 404 on the edit URL of an archived retrospective and opens that of an active one', function (): void {
    $active = editRetrospectiveMake(null, 'AAA');
    $other = editRetrospectiveProject('BBB');
    $archived = KnowledgeFixtures::archived([
        'kind' => ArticleKind::Retrospective,
        'title' => 'Example archived retrospective',
        'client_id' => $other->client_id,
        'project_id' => $other->getKey(),
        'body_md' => editRetrospectiveStored(editRetrospectiveTexts()),
    ]);

    $this->get(editRetrospectiveUrl($active))->assertOk();
    $this->get(editRetrospectiveUrl($archived))->assertNotFound();

    $html = Livewire::test(ViewRetrospective::class, ['record' => $archived->getRouteKey()])->html();

    expect($html)->not->toContain('href="'.editRetrospectiveUrl($archived).'"');
});

it('answers a Partner with 403 on the edit URL, with and without a client, while the Admin opens it', function (): void {
    $client = Client::factory()->create();
    $retrospective = KnowledgeFixtures::retrospective(editRetrospectiveProject('PRT', $client), [
        'title' => Canary::canary('retrospective_edit_title'),
        'body_md' => editRetrospectiveStored(['description' => Canary::canary('retrospective_edit_body')]),
    ]);

    $this->get(editRetrospectiveUrl($retrospective))->assertOk();

    foreach ([Canary::partnerFor($client->getKey()), Canary::partnerFor(null)] as $partner) {
        $this->actingAs($partner);

        $content = (string) $this->get(editRetrospectiveUrl($retrospective))->assertForbidden()->getContent();

        expect($content)->not->toContain(Canary::canary('retrospective_edit_title'))
            ->and($content)->not->toContain(Canary::canary('retrospective_edit_body'));
    }
});
