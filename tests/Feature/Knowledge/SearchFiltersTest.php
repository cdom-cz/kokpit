<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Queries\SearchFilters;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use Filament\Facades\Filament;
use Illuminate\Support\Str;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The validated filters of the knowledge search page (SRCH-03; D-14, D-17, T-22-13, T-22-15): a value that is not valid
 * is left out without a message, so a forged id of the URL or of the Livewire payload changes nothing and tells nothing
 * about what exists. Every name below is fictional. Helpers carry the prefix `searchFilters`, because Pest loads every
 * test file into one namespace.
 */

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(Canary::admin());
});

/**
 * The id of the tag of the name and type, created when missing, in a system run.
 */
function searchFiltersTagId(string $name, TagType $type = TagType::Knowledge): string
{
    return app(PartnerContext::class)->runAsSystem(static fn (): string => (string) Tag::findOrCreate($name, $type->value)->getKey());
}

/**
 * A fictional client and one of its projects, written in a system run.
 *
 * @return array{client: Client, project: Project}
 */
function searchFiltersParties(string $clientName, string $projectName): array
{
    return app(PartnerContext::class)->runAsSystem(static function () use ($clientName, $projectName): array {
        $client = Client::factory()->create(['name' => $clientName]);
        $project = Project::factory()->create(['client_id' => $client->id, 'name' => $projectName]);

        return ['client' => $client, 'project' => $project];
    });
}

describe('the kind', function (): void {
    it('accepts one kind as a string or a list, once each, in the order of the kinds', function (): void {
        expect(SearchFilters::fromInput(['kind' => 'incident'])->kinds)->toBe([ArticleKind::Incident])
            ->and(SearchFilters::fromInput(['kind' => ['retrospective', 'general', 'general']])->kinds)->toBe([ArticleKind::General, ArticleKind::Retrospective])
            ->and(SearchFilters::fromInput(['kind' => ['incident_page']])->listsSubPages())->toBeTrue()
            ->and(SearchFilters::fromInput(['kind' => ['incident']])->listsSubPages())->toBeFalse();
    });

    it('drops an unknown value, a number and a nested array', function (): void {
        expect(SearchFilters::fromInput(['kind' => ['no_such_kind', 7, ['incident'], null]])->kinds)->toBe([])
            ->and(SearchFilters::fromInput(['kind' => 42])->kinds)->toBe([])
            ->and(SearchFilters::fromInput([])->isEmpty())->toBeTrue();
    });
});

describe('the tags', function (): void {
    it('keeps the ids of knowledge tags and drops free text, an unknown id and the id of a client tag', function (): void {
        $knowledge = searchFiltersTagId('example-tag-alpha');
        $client = searchFiltersTagId('example-tag-client', TagType::Client);

        $filters = SearchFilters::fromInput(['tag' => ['not-a-uuid', (string) Str::uuid(), $client, $knowledge, ['nested'], 7, $knowledge]]);

        expect($filters->tagIds)->toBe([$knowledge])
            ->and(SearchFilters::fromInput(['tag' => $knowledge])->tagIds)->toBe([$knowledge])
            ->and(SearchFilters::fromInput(['tag' => strtoupper($knowledge)])->tagIds)->toBe([$knowledge])
            ->and(SearchFilters::fromInput(['tag' => 'free text'])->tagIds)->toBe([])
            ->and(SearchFilters::fromInput(['tag' => $client])->tagIds)->toBe([]);
    });

    it('keeps at most 20 tags', function (): void {
        $ids = [];

        foreach (range(1, 25) as $number) {
            $ids[] = searchFiltersTagId('example-bulk-tag-'.$number);
        }

        expect(SearchFilters::MAX_TAGS)->toBe(20)
            ->and(SearchFilters::fromInput(['tag' => $ids])->tagIds)->toBe(array_slice($ids, 0, 20));
    });
});

describe('the folder', function (): void {
    it('gives no folder for an unknown folder, an array and free text', function (): void {
        KnowledgeFixtures::folderChain(2);

        foreach ([(string) Str::uuid(), ['x'], [(string) Str::uuid()], 'not-a-uuid', 7, null] as $forged) {
            $filters = SearchFilters::fromInput(['folder' => $forged]);

            expect($filters->folderId)->toBeNull()
                ->and($filters->folderIds)->toBe([])
                ->and($filters->isEmpty())->toBeTrue();
        }
    });

    it('takes the folder and every subfolder from the folder tree', function (): void {
        $chain = KnowledgeFixtures::folderChain(3);
        $other = KnowledgeFixtures::folder('Example other root');
        $ids = array_map(static fn ($folder): string => (string) $folder->getKey(), $chain);

        $root = SearchFilters::fromInput(['folder' => $ids[0]]);
        $middle = SearchFilters::fromInput(['folder' => $ids[1]]);

        expect($root->folderId)->toBe($ids[0])
            ->and($root->folderIds)->toEqualCanonicalizing($ids)
            ->and($middle->folderIds)->toEqualCanonicalizing([$ids[1], $ids[2]])
            ->and($root->folderIds)->not->toContain((string) $other->getKey());
    });
});

describe('the client and the project', function (): void {
    it('drops an unknown client, an array and free text', function (): void {
        searchFiltersParties('Example client', 'Example project');

        foreach ([(string) Str::uuid(), ['x'], 'not-a-uuid', 7] as $forged) {
            expect(SearchFilters::fromInput(['client' => $forged])->clientId)->toBeNull();
        }
    });

    it('drops a project of another client and keeps the client', function (): void {
        $first = searchFiltersParties('Example client one', 'Example project one');
        $second = searchFiltersParties('Example client two', 'Example project two');

        $filters = SearchFilters::fromInput(['client' => $first['client']->id, 'project' => $second['project']->id]);

        expect($filters->clientId)->toBe($first['client']->id)
            ->and($filters->projectId)->toBeNull();
    });

    it('keeps a project of the client, and a project without a client', function (): void {
        $parties = searchFiltersParties('Example client', 'Example project');

        $with = SearchFilters::fromInput(['client' => $parties['client']->id, 'project' => $parties['project']->id]);
        $without = SearchFilters::fromInput(['project' => $parties['project']->id]);

        expect($with->projectId)->toBe($parties['project']->id)
            ->and($without->clientId)->toBeNull()
            ->and($without->projectId)->toBe($parties['project']->id)
            ->and(SearchFilters::fromInput(['project' => (string) Str::uuid()])->projectId)->toBeNull()
            ->and(SearchFilters::fromInput(['project' => ['x']])->projectId)->toBeNull();
    });

    it('keeps an archived client and an archived project', function (): void {
        $parties = searchFiltersParties('Example archived client', 'Example archived project');

        app(PartnerContext::class)->runAsSystem(static function () use ($parties): void {
            $parties['project']->delete();
            $parties['client']->delete();
        });

        $filters = SearchFilters::fromInput(['client' => $parties['client']->id, 'project' => $parties['project']->id]);

        expect($filters->clientId)->toBe($parties['client']->id)
            ->and($filters->projectId)->toBe($parties['project']->id);
    });
});

describe('the shape for the URL', function (): void {
    it('is empty without a filter and lists every valid value as a string for the URL', function (): void {
        $tag = searchFiltersTagId('example-tag-beta');
        $chain = KnowledgeFixtures::folderChain(1);
        $parties = searchFiltersParties('Example client', 'Example project');

        $filters = SearchFilters::fromInput([
            'kind' => ['general'],
            'tag' => [$tag],
            'folder' => (string) $chain[0]->getKey(),
            'client' => $parties['client']->id,
            'project' => $parties['project']->id,
        ]);

        expect(SearchFilters::none()->isEmpty())->toBeTrue()
            ->and(SearchFilters::none()->toUrl())->toBe(['kind' => [], 'tag' => [], 'folder' => null, 'client' => null, 'project' => null])
            ->and($filters->isEmpty())->toBeFalse()
            ->and($filters->toUrl())->toBe([
                'kind' => ['general'],
                'tag' => [$tag],
                'folder' => (string) $chain[0]->getKey(),
                'client' => $parties['client']->id,
                'project' => $parties['project']->id,
            ]);
    });
});
