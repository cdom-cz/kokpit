<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Exceptions\SensitiveArticleNotExportable;
use App\Domain\Knowledge\Export\ArticleMarkdownExport;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Actions\CreateProject;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The canonical AI export of a knowledge article (AI-01, SEC-04; D-12 to D-18, PD-23-3, PD-23-7, PD-23-16): the key order
 * and the per-kind fields of the front matter, names instead of ids, nothing internal, determinism, the body byte for
 * byte, values that cannot break out of the front matter, archived articles, every refusal and the one explicit opt-in
 * that exports sensitive content after the warning of the panel (amendment of 2026-12-03). The front matter is
 * parsed back with Symfony's YAML parser. Every name is fictional. Helpers carry the prefix `articleMarkdownExport`,
 * because Pest loads every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read or change what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function articleMarkdownExportSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The export of an article for the actor.
 */
function articleMarkdownExportRun(User $actor, KnowledgeArticle $article): string
{
    return app(ArticleMarkdownExport::class)->handle($actor, (string) $article->getKey());
}

/**
 * The export text split at the terminator line: the parsed front matter and the body that follows it.
 *
 * @return array{front: array<string, mixed>, body: string}
 */
function articleMarkdownExportSplit(string $text): array
{
    expect($text)->toStartWith("---\n");

    $end = strpos($text, "\n---\n\n", 3);

    expect($end)->not->toBeFalse();

    $parsed = Yaml::parse(substr($text, 4, (int) $end - 3));

    return ['front' => is_array($parsed) ? $parsed : [], 'body' => substr($text, (int) $end + 6)];
}

/**
 * What the callback throws, or null when it throws nothing.
 *
 * @param  Closure(): mixed  $callback
 */
function articleMarkdownExportThrown(Closure $callback): ?Throwable
{
    try {
        $callback();
    } catch (Throwable $thrown) {
        return $thrown;
    }

    return null;
}

/**
 * A project written through the domain Action.
 */
function articleMarkdownExportProject(Client $client, string $name = 'Obnova e-shopu'): Project
{
    return articleMarkdownExportSystem(static fn (): Project => app(CreateProject::class)->handle($client, [
        'name' => $name,
        'key' => 'EXP',
        'billing_type' => 'hourly',
        'estimate_hours' => '4',
    ]));
}

/**
 * Every shape of sensitive content with the incident reference its front matter carries: a sensitive article, hub and
 * sub-page, and the non-sensitive sub-pages of a sensitive hub, a live one and an archived one.
 *
 * @return array<string, array{0: KnowledgeArticle, 1: string|null}>
 */
function articleMarkdownExportSensitiveShapes(): array
{
    $hub = KnowledgeFixtures::incident(['title' => 'Únik hesel', 'body_md' => "Popis incidentu.\n", 'sensitive' => true]);
    $plainHub = KnowledgeFixtures::incident(['title' => 'Běžný incident']);
    $archivedHub = KnowledgeFixtures::incident(['title' => 'Starý únik', 'sensitive' => true]);

    $sensitivePage = KnowledgeFixtures::incidentPage($plainHub, IncidentPageType::Report, ['title' => 'Citlivé důkazy', 'body_md' => "Důkazy.\n", 'sensitive' => true]);
    $pageOfHub = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => 'Postup po úniku', 'body_md' => "Postup.\n"]);
    $pageOfArchivedHub = KnowledgeFixtures::incidentPage($archivedHub, IncidentPageType::Overview, ['title' => 'Přehled starého úniku', 'body_md' => "Přehled.\n"]);

    articleMarkdownExportSystem(static function () use ($archivedHub): void {
        $archivedHub->delete();
    });

    return [
        'sensitive general article' => [KnowledgeFixtures::article(['title' => 'Přístupové údaje', 'body_md' => "Text.\n", 'sensitive' => true]), null],
        'sensitive incident hub' => [$hub, $hub->incidentReference()],
        'sensitive sub-page' => [$sensitivePage, $plainHub->incidentReference()],
        'non-sensitive sub-page of a sensitive hub' => [$pageOfHub, $hub->incidentReference()],
        'non-sensitive sub-page of an archived sensitive hub' => [$pageOfArchivedHub, $archivedHub->incidentReference()],
    ];
}

/**
 * The values that must never break out of the front matter or change the body.
 *
 * @return list<string>
 */
function articleMarkdownExportHostile(): array
{
    return [
        '---',
        'key: value',
        '- item',
        '*anchor',
        '&ref',
        '!tag',
        '#comment',
        'yes',
        'null',
        '~',
        "it's quoted",
        'say "hello"',
        '{a: b}',
        '[1, 2]',
        "next\u{0085}line",
        "line\u{2028}separator",
        "paragraph\u{2029}separator",
        "no\u{00A0}break",
        "tab\there",
        "control\u{0001}char",
        'Příliš žluťoučký kůň úpěl ďábelské ódy',
    ];
}

beforeEach(function (): void {
    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
});

it('composes the front matter of a general article in the fixed key order with names, a folder list and sorted tags', function (): void {
    $client = articleMarkdownExportSystem(static fn (): Client => Client::factory()->create(['name' => 'Příkladná firma s.r.o.']));
    $project = articleMarkdownExportProject($client);
    $folders = KnowledgeFixtures::folderChain(2);
    $edited = CarbonImmutable::parse('2026-03-14 08:30:15', 'UTC');

    $article = KnowledgeFixtures::taggedArticle(['Zebra', 'alfa', 'Beta'], [
        'title' => 'Obnova databáze po výpadku',
        'body_md' => "Popis postupu.\n",
        'folder_id' => $folders[1]->getKey(),
        'client_id' => $client->getKey(),
        'project_id' => $project->getKey(),
        'version_no' => 3,
        'edited_at' => $edited,
    ]);

    $front = articleMarkdownExportSplit(articleMarkdownExportRun($this->admin, $article))['front'];

    expect(array_keys($front))->toBe(['title', 'kind', 'folder', 'tags', 'client', 'project', 'edited_at', 'version', 'article_id'])
        ->and($front['title'])->toBe('Obnova databáze po výpadku')
        ->and($front['kind'])->toBe('general')
        ->and($front['folder'])->toBe(['Example level 1', 'Example level 2'])
        ->and($front['tags'])->toBe(['Beta', 'Zebra', 'alfa'])
        ->and($front['client'])->toBe('Příkladná firma s.r.o.')
        ->and($front['project'])->toBe('Obnova e-shopu')
        ->and($front['edited_at'])->toBe('2026-03-14T08:30:15+00:00')
        ->and($front['version'])->toBe(3)
        ->and($front['article_id'])->toBe((string) $article->getKey());
});

it('leaves out every optional key of a bare general article', function (): void {
    $article = KnowledgeFixtures::article(['title' => 'Holý článek', 'body_md' => "Text.\n"]);

    $front = articleMarkdownExportSplit(articleMarkdownExportRun($this->admin, $article))['front'];

    expect(array_keys($front))->toBe(['title', 'kind', 'edited_at', 'version', 'article_id']);
});

it('adds the incident fields of a hub after the article id, the time in its own zone', function (): void {
    $hub = KnowledgeFixtures::incident([
        'title' => 'Výpadek platební brány',
        'incident_number' => 7,
        'occurred_at' => CarbonImmutable::parse('2026-03-14 08:30:00', 'UTC'),
        'occurred_timezone' => 'Europe/Prague',
        'severity' => IncidentSeverity::Sev2,
        'incident_status' => IncidentStatus::Resolved,
        'affected_system' => 'Platební brána',
    ]);

    $front = articleMarkdownExportSplit(articleMarkdownExportRun($this->admin, $hub))['front'];

    expect(array_keys($front))->toBe(['title', 'kind', 'edited_at', 'version', 'article_id', 'incident', 'severity', 'status', 'occurred_at', 'occurred_timezone', 'affected_system'])
        ->and($front['kind'])->toBe('incident')
        ->and($front['incident'])->toBe('INC-0007')
        ->and($front['severity'])->toBe('sev2')
        ->and($front['status'])->toBe('resolved')
        ->and($front['occurred_at'])->toBe('2026-03-14T09:30:00+01:00')
        ->and($front['occurred_timezone'])->toBe('Europe/Prague')
        ->and($front['affected_system'])->toBe('Platební brána');
});

it('adds the page type and the incident reference of the hub to an incident sub-page', function (): void {
    $hub = KnowledgeFixtures::incident(['incident_number' => 12]);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => 'Postup obnovy']);

    $front = articleMarkdownExportSplit(articleMarkdownExportRun($this->admin, $page))['front'];

    expect(array_keys($front))->toBe(['title', 'kind', 'edited_at', 'version', 'article_id', 'page_type', 'incident'])
        ->and($front['kind'])->toBe('incident_page')
        ->and($front['page_type'])->toBe('runbook')
        ->and($front['incident'])->toBe('INC-0012');
});

it('carries the client and project names of a retrospective', function (): void {
    $client = articleMarkdownExportSystem(static fn (): Client => Client::factory()->create(['name' => 'Příkladná firma s.r.o.']));
    $project = articleMarkdownExportProject($client, 'Obnova e-shopu');
    $retrospective = KnowledgeFixtures::retrospective($project, ['title' => 'Zpětný pohled na obnovu']);

    $front = articleMarkdownExportSplit(articleMarkdownExportRun($this->admin, $retrospective))['front'];

    expect(array_keys($front))->toBe(['title', 'kind', 'client', 'project', 'edited_at', 'version', 'article_id'])
        ->and($front['kind'])->toBe('retrospective')
        ->and($front['client'])->toBe('Příkladná firma s.r.o.')
        ->and($front['project'])->toBe('Obnova e-shopu');
});

it('never exports a flag, a search column, an attachment URL or an internal id', function (): void {
    $client = articleMarkdownExportSystem(static fn (): Client => Client::factory()->create());
    $project = articleMarkdownExportProject($client);
    $folder = KnowledgeFixtures::folderChain(1)[0];

    $general = KnowledgeFixtures::article([
        'title' => 'Sdílený článek',
        'body_md' => "![Ukázka](kokpit-attachment:0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b)\n",
        'folder_id' => $folder->getKey(),
        'client_id' => $client->getKey(),
        'project_id' => $project->getKey(),
        'client_visible' => true,
    ]);
    $hub = KnowledgeFixtures::incident();
    $page = KnowledgeFixtures::incidentPage($hub);

    foreach ([[$general, [$client->getKey(), $project->getKey(), $folder->getKey()]], [$page, [$hub->getKey()]]] as [$article, $ids]) {
        $text = articleMarkdownExportRun($this->admin, $article);

        foreach (['sensitive', 'client_visible', 'search_', '/knowledge/attachments/', ...$ids] as $forbidden) {
            expect($text)->not->toContain((string) $forbidden);
        }

        expect(substr_count($text, (string) $article->getKey()))->toBe(1);
    }

    expect(articleMarkdownExportRun($this->admin, $general))->toContain('kokpit-attachment:0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b');
});

it('is deterministic and appends the stored body byte for byte', function (): void {
    $body = "Úvod s koncovými mezerami  \n\n\todsazený řádek\n\n```php\necho 'x';\n```\n\n![Ukázka](kokpit-attachment:0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b)\nKonec bez nového řádku  ";
    $article = KnowledgeFixtures::article(['title' => 'Přesný text', 'body_md' => $body]);

    $first = articleMarkdownExportRun($this->admin, $article);
    $second = articleMarkdownExportRun($this->admin, $article);

    expect($second)->toBe($first)
        ->and(articleMarkdownExportSplit($first)['body'])->toBe($body)
        ->and($first)->toEndWith("\n\n".$body);
});

it('keeps hostile titles, client names, affected systems, folders and tags inside the front matter', function (): void {
    $body = "Tělo článku zůstává.\n---\nklíč: hodnota\n";

    foreach (articleMarkdownExportHostile() as $value) {
        $client = articleMarkdownExportSystem(static fn (): Client => Client::factory()->create(['name' => $value]));
        $folder = KnowledgeFixtures::folder($value);

        $hub = KnowledgeFixtures::incident([
            'title' => $value,
            'body_md' => $body,
            'client_id' => $client->getKey(),
            'affected_system' => $value,
        ]);
        $general = KnowledgeFixtures::taggedArticle([$value], [
            'title' => $value,
            'body_md' => $body,
            'client_id' => $client->getKey(),
            'folder_id' => $folder->getKey(),
        ]);

        $hubParts = articleMarkdownExportSplit(articleMarkdownExportRun($this->admin, $hub));
        $generalParts = articleMarkdownExportSplit(articleMarkdownExportRun($this->admin, $general));

        expect($hubParts['front']['title'])->toBe($value)
            ->and($hubParts['front']['client'])->toBe($value)
            ->and($hubParts['front']['affected_system'])->toBe($value)
            ->and($hubParts['front']['kind'])->toBe('incident')
            ->and($hubParts['body'])->toBe($body)
            ->and($generalParts['front']['title'])->toBe($value)
            ->and($generalParts['front']['client'])->toBe($value)
            ->and($generalParts['front']['folder'])->toBe([$value])
            ->and($generalParts['front']['tags'])->toBe([$value])
            ->and($generalParts['front']['kind'])->toBe('general')
            ->and($generalParts['body'])->toBe($body);
    }
});

it('exports an archived article for the Admin', function (): void {
    $article = KnowledgeFixtures::archived(['title' => 'Archivovaný článek', 'body_md' => "Starý text.\n"]);

    $parts = articleMarkdownExportSplit(articleMarkdownExportRun($this->admin, $article));

    expect($parts['front']['title'])->toBe('Archivovaný článek')
        ->and($parts['body'])->toBe("Starý text.\n");
});

it('refuses a sensitive article with an authorisation exception', function (): void {
    foreach (articleMarkdownExportSensitiveShapes() as $shape => [$article]) {
        $thrown = articleMarkdownExportThrown(fn (): string => articleMarkdownExportRun($this->admin, $article));

        expect($thrown)->toBeInstanceOf(SensitiveArticleNotExportable::class, $shape)
            ->and($thrown)->toBeInstanceOf(AuthorizationException::class, $shape)
            ->and($thrown->getMessage())->not->toContain($article->title)->not->toContain((string) $article->getKey());
    }
});

it('exports every shape of sensitive content only through the opt-in, byte for byte with the hub reference', function (): void {
    foreach (articleMarkdownExportSensitiveShapes() as $shape => [$article, $reference]) {
        $text = app(ArticleMarkdownExport::class)->handleAfterSensitiveWarning($this->admin, (string) $article->getKey());
        $parts = articleMarkdownExportSplit($text);

        expect($parts['front']['title'])->toBe($article->title, $shape)
            ->and($parts['front']['article_id'])->toBe((string) $article->getKey(), $shape)
            ->and($parts['front']['incident'] ?? null)->toBe($reference, $shape)
            ->and($parts['body'])->toBe($article->body_md, $shape)
            ->and($text)->toEndWith("\n\n".$article->body_md);
    }

    $plain = KnowledgeFixtures::article(['title' => 'Běžný článek', 'body_md' => 'Text bez konce řádku  ']);

    expect(app(ArticleMarkdownExport::class)->handleAfterSensitiveWarning($this->admin, (string) $plain->getKey()))
        ->toBe(articleMarkdownExportRun($this->admin, $plain));
});

it('calls the opt-in from one file of the application only', function (): void {
    // Assembled here, so this test never counts itself in a wider search.
    $call = '->'.'handleAfterSensitiveWarning(';
    $callers = collect(File::allFiles(app_path()))
        ->filter(static fn (SplFileInfo $file): bool => $file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), $call))
        ->map(static fn (SplFileInfo $file): string => Str::after($file->getPathname(), app_path().DIRECTORY_SEPARATOR))
        ->values()
        ->all();

    expect($callers)->toBe(['Filament/Resources/KnowledgeArticleResource/Concerns/ArticleScreens.php']);
});

it('answers an unknown id and an id that is not a UUID with not found', function (): void {
    foreach ([Str::uuid()->toString(), 'not-a-uuid', '', '1; drop table knowledge_articles'] as $id) {
        expect(fn (): string => app(ArticleMarkdownExport::class)->handle($this->admin, $id))->toThrow(ModelNotFoundException::class)
            ->and(fn (): string => app(ArticleMarkdownExport::class)->handleAfterSensitiveWarning($this->admin, $id))->toThrow(ModelNotFoundException::class);
    }
});

it('answers every non-Admin with not found, never with a 403, for every article state', function (): void {
    $client = articleMarkdownExportSystem(static fn (): Client => Client::factory()->create());

    $articles = [
        ...array_column(articleMarkdownExportSensitiveShapes(), 0),
        KnowledgeFixtures::shared($client->getKey(), ['title' => 'Sdílený článek']),
        KnowledgeFixtures::article(['title' => 'Nesdílený článek', 'client_id' => $client->getKey()]),
        KnowledgeFixtures::article(['title' => 'Citlivý článek', 'client_id' => $client->getKey(), 'sensitive' => true]),
        KnowledgeFixtures::article(['title' => 'Článek bez klienta']),
    ];

    $actors = [
        Canary::partnerFor($client->getKey()),
        Canary::partnerFor(null),
        Canary::userWithoutRole($client->getKey()),
        Canary::userWithoutRole(null),
    ];

    foreach ($actors as $actor) {
        $this->actingAs($actor);

        foreach ($articles as $article) {
            $calls = [
                fn (): string => articleMarkdownExportRun($actor, $article),
                fn (): string => app(ArticleMarkdownExport::class)->handleAfterSensitiveWarning($actor, (string) $article->getKey()),
            ];

            foreach ($calls as $call) {
                $thrown = articleMarkdownExportThrown($call);

                expect($thrown)->toBeInstanceOf(ModelNotFoundException::class)
                    ->and($thrown)->not->toBeInstanceOf(AuthorizationException::class);
            }
        }
    }
});
