<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Images\ImagePipeline;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeArticleVersionImage;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Filament\Resources\KnowledgeArticleResource\Pages\EditKnowledgeArticle;
use App\Filament\Resources\RetrospectiveResource;
use App\Filament\Resources\RetrospectiveResource\Pages\EditRetrospective;
use App\Filament\Resources\RetrospectiveResource\Pages\ListRetrospectives;
use App\Filament\Resources\RetrospectiveResource\Pages\ViewRetrospective;
use Filament\Facades\Filament;
use Filament\Forms\Components\MarkdownEditor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\ImageFixtures;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\SecretFixtures;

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
    Storage::fake();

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

/**
 * The guard callouts of the rendered page (heading, body text and findings), as one string. The editor state sits in
 * the Livewire snapshot of the page, so only the callouts are cut out before a search for a secret.
 */
function editRetrospectiveCalloutHtml(string $html): string
{
    preg_match_all('#<[^>]*data-kokpit-guard.*?</ul>#s', $html, $matches);

    return implode("\n", $matches[0]);
}

/**
 * The number of `secret_acknowledged` activity rows, read without the Partner scope.
 */
function editRetrospectiveAcknowledgments(): int
{
    return editRetrospectiveSystem(static fn (): int => Activity::query()->where('event', 'secret_acknowledged')->count());
}

dataset('retrospective section refusals', [
    'a fixed heading in Co jsme se naučili' => ['learned', "Example text before\n## Co se povedlo\nExample text after", 'Sekce nesmí obsahovat řádek s nadpisem některé sekce.'],
    'an unclosed fence in Co se povedlo' => ['went_well', "Example text before\n```php\necho 'example';", 'Sekce obsahuje neuzavřený blok kódu. Uzavřete ho.'],
    'a NUL byte in Co udělat lépe' => ['do_better', "Example text\0with a NUL byte", 'Text obsahuje neplatný znak (NUL). Odstraňte ho a uložte znovu.'],
]);

it('refuses a section that cannot be composed under its own editor and saves nothing', function (string $section, string $text, string $message): void {
    $retrospective = editRetrospectiveMake();
    $stored = editRetrospectiveRow($retrospective->getKey())->body_md;

    editRetrospectivePage($retrospective)
        ->fillForm(['section_'.$section => $text])
        ->call('save')
        ->assertHasFormErrors(['section_'.$section])
        ->assertSee($message)
        ->assertNoRedirect()
        ->assertSet('data.section_'.$section, $text)
        ->assertNotNotified();

    expect(editRetrospectiveRow($retrospective->getKey())->body_md)->toBe($stored)
        ->and(editRetrospectiveRow($retrospective->getKey())->version_no)->toBe(1)
        ->and(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(1);
})->with('retrospective section refusals');

it('refuses a body over the limit under the longest section, also when only the headings push it over', function (): void {
    $retrospective = editRetrospectiveMake();
    $message = 'Retrospektiva je příliš dlouhá; zkraťte některou sekci.';

    // The texts together are over the limit: the cheap check before the parser refuses it.
    editRetrospectivePage($retrospective)
        ->fillForm([
            'section_description' => str_repeat('a', intdiv(KnowledgeArticle::MAX_BODY_LENGTH, 2) + 20),
            'section_learned' => str_repeat('b', intdiv(KnowledgeArticle::MAX_BODY_LENGTH, 2) + 10),
        ])
        ->call('save')
        ->assertHasFormErrors(['section_description'])
        ->assertSee($message);

    // The texts alone are within the limit, the composed body with its headings is not: the save path refuses it.
    editRetrospectivePage($retrospective)
        ->fillForm([
            'section_description' => 'Example short text',
            'section_went_well' => '',
            'section_learned' => '',
            'section_do_better' => str_repeat('c', KnowledgeArticle::MAX_BODY_LENGTH - 10),
        ])
        ->call('save')
        ->assertHasFormErrors(['section_do_better'])
        ->assertSee($message);

    expect(editRetrospectiveRow($retrospective->getKey())->version_no)->toBe(1)
        ->and(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(1);
});

it('shows the refusal of a section in the preview instead of a preview', function (): void {
    $retrospective = editRetrospectiveMake();

    editRetrospectivePage($retrospective)
        ->fillForm(['section_learned' => "Example text\n## Co udělat lépe"])
        ->set('activeTab', 'preview')
        ->assertSee('Co jsme se naučili: Sekce nesmí obsahovat řádek s nadpisem některé sekce.')
        ->fillForm(['section_learned' => 'Example fixed text'])
        ->assertSee('Example fixed text')
        ->assertDontSee('Sekce nesmí obsahovat');
});

it('refuses a Blocking secret in a section and names the section and the line inside it', function (): void {
    $retrospective = editRetrospectiveMake();
    $stored = editRetrospectiveRow($retrospective->getKey())->body_md;
    $secret = SecretFixtures::stripeLiveSecret();
    $text = SecretFixtures::bodyWith($secret, 2);

    $page = editRetrospectivePage($retrospective)
        ->fillForm(['section_learned' => $text])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSee('Text obsahuje tajný údaj a nelze ho uložit')
        ->assertSee('Token Stripe — sekce „Co jsme se naučili“, řádek 2')
        ->assertDontSee('Uložit článek i přesto')
        ->assertSet('data.section_learned', $text)
        ->assertNotNotified();

    $callouts = editRetrospectiveCalloutHtml($page->html());

    expect($callouts)->toContain('role="alert"')
        ->and($page->instance()->canSaveAnyway())->toBeFalse()
        ->and(editRetrospectiveRow($retrospective->getKey())->body_md)->toBe($stored)
        ->and(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(1);

    foreach (SecretFixtures::needles($secret) as $needle) {
        expect($callouts)->not->toContain($needle);
    }
});

it('names the first section for a finding on its first line', function (): void {
    $retrospective = editRetrospectiveMake();

    editRetrospectivePage($retrospective)
        ->fillForm(['section_description' => SecretFixtures::bodyWith(SecretFixtures::awsAccessKey(), 1)])
        ->call('save')
        ->assertSee('Přístupový klíč AWS — sekce „Popis a výstup“, řádek 1');

    expect(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(1);
});

it('offers save anyway for an Ambiguous finding, saves exactly the refused texts and marks the retrospective sensitive', function (): void {
    $retrospective = editRetrospectiveMake();
    $text = SecretFixtures::bodyWith(SecretFixtures::passwordAssignment(), 2);

    $page = editRetrospectivePage($retrospective)
        ->fillForm(['section_do_better' => $text])
        ->call('save')
        ->assertSee('Text může obsahovat tajný údaj')
        ->assertSee('Možné heslo (password=) — sekce „Co udělat lépe“, řádek 2')
        ->assertSee('Uložit článek i přesto')
        ->assertNotNotified();

    expect(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(1)
        ->and(editRetrospectiveAcknowledgments())->toBe(0);

    $page->call('saveAnyway')
        ->assertHasNoFormErrors()
        ->assertNotified('Článek byl uložen jako verze 2 a označen jako citlivý');

    $row = editRetrospectiveRow($retrospective->getKey());

    expect($row->version_no)->toBe(2)
        ->and($row->sensitive)->toBeTrue()
        ->and(RetrospectiveSections::parse((string) $row->body_md)['do_better'])->toBe($text)
        ->and(editRetrospectiveAcknowledgments())->toBe(1);
});

it('voids the acknowledgment when any section changes and scans the new texts again', function (): void {
    $retrospective = editRetrospectiveMake();

    $page = editRetrospectivePage($retrospective)
        ->fillForm(['section_do_better' => SecretFixtures::bodyWith(SecretFixtures::passwordAssignment(), 2)])
        ->call('save')
        ->assertSee('Uložit článek i přesto');

    // Another section changes: the same finding stands, but nothing is acknowledged.
    $page->fillForm(['section_went_well' => 'Example changed went well text'])
        ->call('saveAnyway')
        ->assertSee('Možné heslo (password=) — sekce „Co udělat lépe“, řádek 2');

    expect(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(1)
        ->and(editRetrospectiveAcknowledgments())->toBe(0);

    // The refused section changes to another finding: the acknowledgment never carries over.
    $page->call('save')
        ->assertSee('Uložit článek i přesto');

    $page->fillForm(['section_do_better' => SecretFixtures::bodyWith(SecretFixtures::highEntropyString(), 4)])
        ->call('saveAnyway')
        ->assertSee('Dlouhý náhodný řetězec — sekce „Co udělat lépe“, řádek 4');

    expect(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(1)
        ->and(editRetrospectiveAcknowledgments())->toBe(0);
});

it('does not parse an over-long text for the acknowledgment and answers with the length error', function (): void {
    $retrospective = editRetrospectiveMake();

    $page = editRetrospectivePage($retrospective)
        ->fillForm(['section_do_better' => SecretFixtures::bodyWith(SecretFixtures::passwordAssignment(), 2)])
        ->call('save')
        ->assertSee('Uložit článek i přesto');

    $page->fillForm([
        'section_description' => str_repeat('a', intdiv(KnowledgeArticle::MAX_BODY_LENGTH, 2) + 20),
        'section_do_better' => str_repeat('b', intdiv(KnowledgeArticle::MAX_BODY_LENGTH, 2) + 10),
    ])
        ->call('saveAnyway')
        ->assertHasFormErrors(['section_description']);

    expect(editRetrospectiveVersionCount($retrospective->getKey()))->toBe(1)
        ->and(editRetrospectiveAcknowledgments())->toBe(0);
});

it('keeps the finding wording of the general article screen unchanged', function (): void {
    $article = KnowledgeFixtures::article(['title' => 'Example guarded article', 'body_md' => 'Example plain text']);

    $html = Livewire::test(EditKnowledgeArticle::class, ['record' => $article->getRouteKey()])
        ->fillForm(['body' => SecretFixtures::bodyWith(SecretFixtures::stripeLiveSecret(), 4)])
        ->call('save')
        ->assertSee('Token Stripe — řádek 4')
        ->html();

    expect(editRetrospectiveCalloutHtml($html))->not->toContain('sekce');
});

/**
 * The text of the secret notice of the images (D-05).
 */
function editRetrospectiveImageNotice(): string
{
    return 'Obrázek může obsahovat tajné údaje a jeho obsah nejde automaticky zkontrolovat. Pokud ano, označte článek jako citlivý.';
}

/**
 * The Markdown editors of the edit screen, in form order.
 *
 * @return list<MarkdownEditor>
 */
function editRetrospectiveEditors(Testable $page): array
{
    return array_values(array_filter(
        $page->instance()->form->getFlatComponents(),
        static fn (object $component): bool => $component instanceof MarkdownEditor,
    ));
}

/**
 * Stores a fictional PNG as the upload of the edit screen, the way the editor script does, and returns the answer.
 *
 * @return array<string, mixed>
 */
function editRetrospectiveUpload(Testable $page): array
{
    $answer = null;

    $page
        ->set('imageUpload', UploadedFile::fake()->createWithContent('screenshot-example.png', ImageFixtures::png()))
        ->call('storeImageUpload')
        ->assertReturned(static function (mixed $value) use (&$answer): bool {
            $answer = $value;

            return true;
        });

    assert(is_array($answer));

    return $answer;
}

it('renders four Markdown editors that each carry every attribute of the general editor and no file attachments', function (): void {
    $page = editRetrospectivePage(editRetrospectiveMake());
    $editors = editRetrospectiveEditors($page);

    expect(array_map(static fn (MarkdownEditor $editor): string => $editor->getName(), $editors))
        ->toBe(['section_description', 'section_went_well', 'section_learned', 'section_do_better']);

    foreach ($editors as $editor) {
        $buttons = array_merge(...array_map(array_values(...), $editor->getToolbarButtons()));

        expect($editor->hasFileAttachments())->toBeFalse()
            ->and($buttons)->not->toContain('attachFiles')
            ->and($editor->getExtraAttributes())->toMatchArray(RetrospectiveResource::editorAttributes());
    }

    $html = $page->html();

    foreach ([
        'data-kokpit-task-list' => 'Seznam úkolů',
        'data-kokpit-image' => 'Vložit obrázek',
        'data-kokpit-image-uploading' => 'Nahrávám obrázek…',
        'data-kokpit-image-done' => 'Obrázek byl vložen',
        'data-kokpit-image-accept' => 'image/png,image/jpeg,image/webp,image/gif',
    ] as $name => $value) {
        expect(substr_count($html, $name.'="'.$value.'"'))->toBeGreaterThanOrEqual(4);
    }

    expect(substr_count($html, 'data-kokpit-image-max-bytes="'.ImagePipeline::MAX_UPLOAD_BYTES.'"'))->toBeGreaterThanOrEqual(4);
});

it('shows the secret notice of the images only after the first stored upload', function (): void {
    $page = editRetrospectivePage(editRetrospectiveMake())
        ->assertDontSee(editRetrospectiveImageNotice())
        ->assertDontSeeHtml('data-kokpit-image-notice');

    editRetrospectiveUpload($page);

    $page->assertSee(editRetrospectiveImageNotice())->assertSeeHtml('data-kokpit-image-notice');
});

it('stores an image of the screen as pending and binds it to the retrospective with the save that names it in a section', function (): void {
    $retrospective = editRetrospectiveMake();
    $page = editRetrospectivePage($retrospective);

    $answer = editRetrospectiveUpload($page);

    expect($answer['ok'])->toBeTrue()
        ->and($answer['reference'])->toBe('![screenshot-example](kokpit-attachment:'.$answer['id'].')');

    $pending = editRetrospectiveSystem(static fn (): KnowledgeArticleImage => KnowledgeArticleImage::query()->findOrFail($answer['id']));

    expect($pending->article_id)->toBeNull();

    $page->fillForm(['section_do_better' => 'Example text with an image '.$answer['reference']])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Článek byl uložen jako verze 2');

    $bound = editRetrospectiveSystem(static fn (): KnowledgeArticleImage => KnowledgeArticleImage::query()->findOrFail($answer['id']));
    $references = editRetrospectiveSystem(static fn (): array => KnowledgeArticleVersionImage::query()
        ->where('article_id', $retrospective->getKey())
        ->with('version')
        ->get()
        ->all());

    expect($bound->article_id)->toBe($retrospective->getKey())
        ->and($references)->toHaveCount(1)
        ->and($references[0]->image_id)->toBe($answer['id'])
        ->and($references[0]->version->version_no)->toBe(2)
        ->and(RetrospectiveSections::parse((string) editRetrospectiveRow($retrospective->getKey())->body_md)['do_better'])
        ->toBe('Example text with an image '.$answer['reference']);

    Livewire::test(ViewRetrospective::class, ['record' => $retrospective->getRouteKey()])->assertSee('Co udělat lépe');
});
