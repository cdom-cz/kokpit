<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Models\RetrospectiveTimeOverview;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Tasks\Actions\CreateTask;
use App\Domain\Tasks\Models\Task;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\ApiFixtures;
use Tests\Support\Canary;
use Tests\Support\CanaryRegistry;
use Tests\Support\KnowledgeFixtures;
use Tests\Support\McpHttp;

/*
 * MCP-02, MCP-07, MCP-08; D-13, D-14, D-16, D-20, D-22, PD-24-14, PD-24-15: the canary proof over every MCP tool.
 *
 * CanaryRegistry seeds, for two clients, the knowledge canaries of every visibility state and the CRM canaries. On top
 * of them this file seeds what the registry does not: per client one sensitive incident hub with a cause row, a timeline
 * row and a non-sensitive sub-page whose title and body carry a canary of their own (PD-24-15), an archived client, an
 * archived project and an archived task (and a project and a task whose parent is archived), a project whose
 * retrospective is sensitive, and one folder and one tag that hold a visible, a sensitive and an archived article. The
 * visible canaries are the control: an Admin token holding all four MCP abilities finds exactly them, with exact counts.
 * Everything else, the sensitive and archived knowledge, the sub-page and the id and reference of a sensitive hub, and
 * the archived CRM rows, must appear in no response of any tool: not as a hit, a count, a snippet, a name or an error
 * text. A read or write aimed by id at live sensitive content answers the one fixed sensitive text (owner decision of
 * 2026-12-03), at anything else hidden the one not-found text, and no write changes a row. A Partner token holding all
 * four abilities is refused 401 on every tool. Every text is a runtime canary and every value is fictional; helpers
 * carry the prefix `mcpCanary`, because Pest loads every test file into one namespace.
 */

beforeEach(function (): void {
    CanaryRegistry::prepare();

    // One token makes a few hundred calls; the limits of the REST API are not what this file proves (they are read at request time).
    config(['kokpit.api.rate_limit.read' => 1000000, 'kokpit.api.rate_limit.write' => 1000000]);

    mcpCanaryLog(reset: true);

    [$this->clientA, $this->clientB] = Canary::twoClients();
    $this->canaryA = Canary::canary('mcp_a');
    $this->canaryB = Canary::canary('mcp_b');

    foreach ([[$this->clientA, $this->canaryA], [$this->clientB, $this->canaryB]] as [$clientId, $canary]) {
        mcpCanarySeedFixtures($clientId, $canary);
    }

    $this->sides = [
        'a' => mcpCanarySeedSide($this->clientA, $this->canaryA),
        'b' => mcpCanarySeedSide($this->clientB, $this->canaryB),
    ];
    $this->folder = mcpCanarySeedFolder();
    $this->hidden = mcpCanaryHidden($this->sides, $this->folder);

    $this->admin = Canary::admin();
    $this->token = ApiFixtures::mcpToken($this->admin);
});

afterEach(function (): void {
    CanaryRegistry::cleanup();
});

/**
 * Runs the callback as the system, so the partner scope never hides a row the seeding or the proof wants to see.
 *
 * @template TReturn
 *
 * @param  Closure(): TReturn  $callback
 * @return TReturn
 */
function mcpCanarySystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * The log of every response of the current test: appended to by mcpCanaryCall(), emptied before each test.
 *
 * @param  array{label: string, raw: string, error: bool, text: string}|null  $entry
 * @return list<array{label: string, raw: string, error: bool, text: string}>
 */
function mcpCanaryLog(?array $entry = null, bool $reset = false): array
{
    /** @var list<array{label: string, raw: string, error: bool, text: string}> $log */
    static $log = [];

    if ($reset) {
        $log = [];
    }

    if ($entry !== null) {
        $log[] = $entry;
    }

    return $log;
}

/**
 * The raw content of a response, whether it is a JSON body or an event stream.
 */
function mcpCanaryRaw(TestResponse $response): string
{
    return $response->baseResponse instanceof StreamedResponse
        ? $response->streamedContent()
        : (string) $response->getContent();
}

/**
 * One tool call with the token of the test (or the given one), recorded in the log with its raw answer.
 *
 * @param  array<string, mixed>  $arguments
 */
function mcpCanaryCall(string $tool, array $arguments = [], ?string $token = null): TestResponse
{
    $response = McpHttp::call($token ?? test()->token, $tool, $arguments);

    mcpCanaryLog([
        'label' => $tool.' '.json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'raw' => mcpCanaryRaw($response),
        'error' => McpHttp::isError($response),
        'text' => McpHttp::isError($response) ? McpHttp::errorText($response) : '',
    ]);

    return $response;
}

/**
 * Writes the fixtures of the registry that this proof needs, in the order of the registry, for one client.
 */
function mcpCanarySeedFixtures(string $clientId, string $canary): void
{
    $wanted = [
        Client::class,
        Project::class,
        Task::class,
        KnowledgeArticle::class,
        KnowledgeArticleVersion::class,
        KnowledgeFolder::class,
        IncidentCause::class,
        IncidentTimelineEntry::class,
        IncidentAction::class,
        IncidentFollowUp::class,
        RetrospectiveTimeOverview::class,
    ];

    foreach (CanaryRegistry::fixtures() as $model => $fixture) {
        if (in_array($model, $wanted, true)) {
            $fixture($clientId, $canary);
        }
    }
}

/**
 * The id of the article with the exact title, archived rows included.
 */
function mcpCanaryArticleId(string $title): string
{
    return (string) mcpCanarySystem(static fn (): mixed => KnowledgeArticle::query()->withTrashed()->where('title', $title)->firstOrFail()->getKey());
}

/**
 * Seeds the extras of one client and describes everything the proof needs about it: the visible and the hidden knowledge
 * (ids and needles), the sensitive hub with its rows and sub-page, and the CRM rows.
 *
 * @return array{
 *     canary: string,
 *     visible: array<string, string>,
 *     kinds: array<string, string>,
 *     hidden: array<string, string>,
 *     hub: array{id: string, reference: string, canary: string, page_id: string, page_canary: string, cause_id: string, timeline_id: string},
 *     crm: array{client_id: string, project_id: string, project_key: string, task_id: string, task_reference: string, hidden_clients: list<string>, hidden_projects: array<string, string>, hidden_tasks: array<string, string>, retro_project_key: string, retro_hidden_title: string},
 *     texts: list<string>,
 *     ids: list<string>
 * }
 */
function mcpCanarySeedSide(string $clientId, string $canary): array
{
    $titles = [
        'shared' => $canary,
        'unshared' => CanaryRegistry::articleStateTitle('unshared', $canary),
        'hidden_project' => CanaryRegistry::articleStateTitle('hidden_project', $canary),
        'incident' => CanaryRegistry::articleTitle(ArticleKind::Incident, $canary),
        'page' => CanaryRegistry::articleTitle(ArticleKind::IncidentPage, $canary),
        'retrospective' => CanaryRegistry::articleTitle(ArticleKind::Retrospective, $canary),
    ];
    $hiddenTitles = [
        'sensitive' => CanaryRegistry::articleStateTitle('sensitive', $canary),
        'archived' => CanaryRegistry::articleStateTitle('archived', $canary),
    ];

    // The sensitive incident hub, its rows and a sub-page that is not sensitive itself (PD-24-15).
    $hubCanary = Canary::canary('sens_hub');
    $pageCanary = Canary::canary('sens_page');
    $hub = KnowledgeFixtures::incident(['title' => $hubCanary.' incident', 'body_md' => $hubCanary.' body', 'sensitive' => true]);
    $page = KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => $pageCanary, 'body_md' => $pageCanary.' body']);

    [$cause, $timeline] = mcpCanarySystem(static function () use ($hub, $hubCanary): array {
        $cause = (new IncidentCause)->forceFill(['incident_id' => $hub->getKey(), 'state' => 'hypothesis', 'text' => $hubCanary.' cause']);
        $cause->save();

        $timeline = (new IncidentTimelineEntry)->forceFill(['incident_id' => $hub->getKey(), 'occurred_at' => now(), 'text' => $hubCanary.' timeline']);
        $timeline->save();

        return [$cause, $timeline];
    });

    // The CRM rows: an archived client with a live project and task, an archived project with a live task, an archived
    // task, and a live project whose retrospective is sensitive.
    $crm = mcpCanarySystem(static function () use ($clientId, $canary): array {
        $admin = Canary::admin();
        $makeProject = static function (string $owner, string $name): Project {
            $project = new Project(['name' => $name, 'key' => Canary::projectKey(), 'client_visible' => true]);
            $project->forceFill(['client_id' => $owner])->save();

            return $project;
        };
        $makeTask = static fn (Project $project, string $title): Task => app(CreateTask::class)->handle($admin, $project, ['title' => $title])->refresh();

        $project = Project::query()->where('client_id', $clientId)->where('name', $canary)->firstOrFail();
        $task = Task::query()->where('project_id', $project->getKey())->firstOrFail();

        $archivedClient = Client::factory()->create();
        $archivedClient->forceFill(['name' => $canary.' archived client'])->save();
        $orphanProject = $makeProject((string) $archivedClient->getKey(), $canary.' archived client project');
        $orphanTask = $makeTask($orphanProject, $canary.' archived client task');
        $archivedClient->delete();

        $archivedProject = $makeProject($clientId, $canary.' archived project');
        $archivedProjectTask = $makeTask($archivedProject, $canary.' archived project task');
        $archivedProject->delete();

        $archivedTask = $makeTask($project, $canary.' archived task');
        $archivedTask->delete();

        $retroProject = $makeProject($clientId, $canary.' retro project');

        return [
            'client_id' => $clientId,
            'project_id' => (string) $project->getKey(),
            'project_key' => (string) $project->key,
            'task_id' => (string) $task->getKey(),
            'task_reference' => (string) $task->reference,
            'hidden_clients' => [(string) $archivedClient->getKey()],
            'hidden_projects' => [(string) $orphanProject->key => (string) $orphanProject->getKey(), (string) $archivedProject->key => (string) $archivedProject->getKey()],
            'hidden_tasks' => [
                (string) $orphanTask->reference => (string) $orphanTask->getKey(),
                (string) $archivedProjectTask->reference => (string) $archivedProjectTask->getKey(),
                (string) $archivedTask->reference => (string) $archivedTask->getKey(),
            ],
            'retro_project' => $retroProject,
            'names' => [
                (string) $archivedClient->name,
                (string) $orphanProject->name,
                (string) $orphanTask->title,
                (string) $archivedProject->name,
                (string) $archivedProjectTask->title,
                (string) $archivedTask->title,
            ],
        ];
    });

    $retroHiddenTitle = $canary.' retro hidden';
    $retro = KnowledgeFixtures::retrospective($crm['retro_project'], ['title' => $retroHiddenTitle, 'body_md' => $retroHiddenTitle, 'sensitive' => true]);

    $visible = [];

    foreach ($titles as $label => $title) {
        $visible[$label] = mcpCanaryArticleId($title);
    }

    $hidden = [
        'sensitive' => mcpCanaryArticleId($hiddenTitles['sensitive']),
        'archived' => mcpCanaryArticleId($hiddenTitles['archived']),
        'retro_hidden' => (string) $retro->getKey(),
        'hub' => (string) $hub->getKey(),
        'hub_page' => (string) $page->getKey(),
    ];

    $reference = (string) $hub->incidentReference();

    return [
        'canary' => $canary,
        'visible' => $visible,
        'kinds' => ['shared' => 'general', 'unshared' => 'general', 'hidden_project' => 'general', 'incident' => 'incident', 'page' => 'incident_page', 'retrospective' => 'retrospective'],
        'hidden' => $hidden,
        'hub' => [
            'id' => (string) $hub->getKey(),
            'reference' => $reference,
            'canary' => $hubCanary,
            'page_id' => (string) $page->getKey(),
            'page_canary' => $pageCanary,
            'cause_id' => (string) $cause->getKey(),
            'timeline_id' => (string) $timeline->getKey(),
        ],
        'crm' => [
            'client_id' => $crm['client_id'],
            'project_id' => $crm['project_id'],
            'project_key' => $crm['project_key'],
            'task_id' => $crm['task_id'],
            'task_reference' => $crm['task_reference'],
            'hidden_clients' => $crm['hidden_clients'],
            'hidden_projects' => $crm['hidden_projects'],
            'hidden_tasks' => $crm['hidden_tasks'],
            'retro_project_key' => (string) $crm['retro_project']->key,
            'retro_hidden_title' => $retroHiddenTitle,
        ],
        'texts' => [
            ...array_values($hiddenTitles),
            $retroHiddenTitle,
            $hubCanary,
            $hubCanary.' cause',
            $pageCanary,
            $reference,
            ...$crm['names'],
            ...array_keys($crm['hidden_projects']),
            ...array_keys($crm['hidden_tasks']),
        ],
        'ids' => [
            ...array_values($hidden),
            $hub->getKey(),
            $page->getKey(),
            $cause->getKey(),
            ...$crm['hidden_clients'],
            ...array_values($crm['hidden_projects']),
            ...array_values($crm['hidden_tasks']),
        ],
    ];
}

/**
 * Seeds one folder and one knowledge tag that hold a visible, a sensitive and an archived article, so a count of the
 * folder or of the tag that included a hidden article would be 3 and not 1.
 *
 * @return array{canary: string, folder_id: string, folder_name: string, tag_name: string, visible: string, hidden: array<string, string>, titles: list<string>}
 */
function mcpCanarySeedFolder(): array
{
    $canary = Canary::canary('mcp_folder');
    $folder = KnowledgeFixtures::folder('Example canary folder');
    $tag = 'Example canary tag';
    $base = ['folder_id' => $folder->getKey()];

    $visible = KnowledgeFixtures::taggedArticle([$tag], [...$base, 'title' => $canary.' visible', 'body_md' => $canary.' visible']);
    $sensitive = KnowledgeFixtures::taggedArticle([$tag], [...$base, 'title' => $canary.' sensitive', 'body_md' => $canary.' sensitive', 'sensitive' => true]);
    $archived = KnowledgeFixtures::taggedArticle([$tag], [...$base, 'title' => $canary.' archived', 'body_md' => $canary.' archived']);

    mcpCanarySystem(static function () use ($archived): void {
        $archived->delete();
    });

    return [
        'canary' => $canary,
        'folder_id' => (string) $folder->getKey(),
        'folder_name' => 'Example canary folder',
        'tag_name' => $tag,
        'visible' => (string) $visible->getKey(),
        'hidden' => ['sensitive' => (string) $sensitive->getKey(), 'archived' => (string) $archived->getKey()],
        'titles' => [$canary.' sensitive', $canary.' archived'],
    ];
}

/**
 * What no response of any tool may hold: every text and id of the hidden canaries of both sides, and the hidden articles
 * of the folder.
 *
 * @param  array<string, array<string, mixed>>  $sides
 * @param  array<string, mixed>  $folder
 * @return array{texts: list<string>, ids: list<string>}
 */
function mcpCanaryHidden(array $sides, array $folder): array
{
    $texts = [...$folder['titles']];
    $ids = array_values($folder['hidden']);

    foreach ($sides as $side) {
        $texts = [...$texts, ...$side['texts']];
        $ids = [...$ids, ...$side['ids']];
    }

    return ['texts' => array_values(array_unique($texts)), 'ids' => array_values(array_unique($ids))];
}

/**
 * The expected error text of a read or write aimed at a hidden id, by the label the id was seeded with: live sensitive
 * content answers the fixed sensitive text; the archived articles, and every other hidden id, answer not found.
 *
 * @param  array<string, array<string, mixed>>  $sides
 * @param  array<string, mixed>  $folder
 * @return array<string, string>
 */
function mcpCanaryExpected(array $sides, array $folder): array
{
    $sensitive = __('mcp.errors.sensitive', ['action' => __('knowledge.export.action')]);
    $missing = __('api.errors.not_found');
    $expected = [];

    foreach ([...array_column($sides, 'hidden'), $folder['hidden']] as $hidden) {
        foreach ($hidden as $label => $id) {
            $expected[$id] = match ($label) {
                'sensitive', 'retro_hidden', 'hub', 'hub_page' => $sensitive,
                'archived' => $missing,
            };
        }
    }

    return $expected;
}

/**
 * Fails when any response of the log holds a hidden text or id.
 *
 * @param  list<string>  $needles
 */
function mcpCanaryAssertNoLeak(array $needles): void
{
    $log = mcpCanaryLog();

    expect($log)->not->toBe([]);

    foreach ($log as $entry) {
        foreach ($needles as $needle) {
            expect(str_contains($entry['raw'], $needle))->toBeFalse("the answer of [{$entry['label']}] must not contain [{$needle}]");
        }
    }
}

/**
 * The ids of the items of a list answer.
 *
 * @return list<string>
 */
function mcpCanaryIds(TestResponse $response): array
{
    $items = McpHttp::structured($response)['items'] ?? [];

    return array_values(array_map(static fn (array $item): string => (string) ($item['article_id'] ?? $item['id']), is_array($items) ? $items : []));
}

/**
 * A value of an answer, for an `and()` chain that must not fail on a missing key.
 */
function mcpCanaryTotal(TestResponse $response): int
{
    return (int) (McpHttp::structured($response)['total'] ?? -1);
}

/**
 * The ids of the visible knowledge of both sides and of the folder, optionally of one kind only.
 *
 * @param  array<string, array<string, mixed>>  $sides
 * @return list<string>
 */
function mcpCanaryVisibleIds(array $sides, array $folder, ?string $kind = null): array
{
    $ids = [];

    foreach ($sides as $side) {
        foreach ($side['visible'] as $label => $id) {
            if ($kind === null || $side['kinds'][$label] === $kind) {
                $ids[] = $id;
            }
        }
    }

    if ($kind === null || $kind === 'general') {
        $ids[] = $folder['visible'];
    }

    sort($ids);

    return $ids;
}

/**
 * Every table a tool of the server can write to, as one hash of its rows, so any change of a row shows.
 *
 * @return array<string, string>
 */
function mcpCanarySnapshot(): array
{
    $hashes = [];

    foreach (['knowledge_articles', 'knowledge_article_versions', 'incident_causes', 'incident_timeline_entries', 'incident_actions', 'incident_follow_ups', 'tasks', 'task_comments', 'projects', 'clients', 'tags', 'activity_log', 'api_idempotency_keys'] as $table) {
        $hashes[$table] = md5((string) json_encode(DB::table($table)->orderBy('id')->get()));
    }

    return $hashes;
}

/**
 * The arguments of one call of every tool, aimed at visible canaries of side A, for the refusal of a Partner token.
 *
 * @param  array<string, mixed>  $side
 * @return array<string, array<string, mixed>>
 */
function mcpCanaryArguments(array $side): array
{
    $id = $side['visible']['shared'];

    return [
        'get_article' => ['article_id' => $id],
        'search_knowledge' => ['query' => $side['canary']],
        'list_recent' => [],
        'list_folders_and_tags' => [],
        'create_article' => ['title' => 'Example created article', 'body' => 'Example body'],
        'update_article' => ['article_id' => $id, 'base_version' => 1, 'base_redaction_no' => 0, 'title' => 'Example changed title'],
        'create_tag' => ['name' => 'Example tag'],
        'create_incident' => [
            'title' => 'Example created incident',
            'body' => 'Example body',
            'occurred_at' => '2026-11-30T21:15:00+01:00',
            'occurred_timezone' => 'Europe/Prague',
            'severity' => 'sev2',
            'incident_status' => 'open',
            'affected_system' => 'Example system',
        ],
        'add_incident_row' => ['hub_id' => $side['visible']['incident'], 'list' => 'causes', 'state' => 'hypothesis', 'text' => 'Example cause'],
        'update_incident_row' => ['hub_id' => $side['visible']['incident'], 'list' => 'causes', 'row_id' => (string) Str::uuid(), 'text' => 'Example change'],
        'remove_incident_row' => ['hub_id' => $side['visible']['incident'], 'list' => 'causes', 'row_id' => (string) Str::uuid()],
        'add_incident_page' => ['hub_id' => $side['visible']['incident'], 'page_type' => 'report'],
        'open_retrospective' => ['project' => $side['crm']['project_key']],
        'list_clients' => [],
        'get_client' => ['client' => $side['crm']['client_id']],
        'list_projects' => [],
        'get_project' => ['project' => $side['crm']['project_key']],
        'list_tasks' => [],
        'get_task' => ['task' => $side['crm']['task_reference']],
        'create_task' => ['project' => $side['crm']['project_key'], 'title' => 'Example created task'],
        'update_task' => ['task' => $side['crm']['task_reference'], 'title' => 'Example changed task'],
        'add_task_comment' => ['task' => $side['crm']['task_reference'], 'body' => 'Example comment'],
    ];
}

it('lets the Admin read every visible canary with exact counts, so the refusals below are not vacuous', function (): void {
    foreach ($this->sides as $side) {
        foreach ($side['visible'] as $label => $id) {
            $response = mcpCanaryCall('get_article', ['article_id' => $id]);

            expect([$label => McpHttp::isError($response)])->toBe([$label => false])
                ->and([$label => str_contains(McpHttp::text($response), $side['canary'])])->toBe([$label => true]);
        }

        $found = mcpCanaryCall('search_knowledge', ['query' => $side['canary']]);
        $ids = mcpCanaryIds($found);
        $expected = array_values($side['visible']);
        sort($ids);
        sort($expected);

        expect($ids)->toBe($expected)
            ->and(mcpCanaryTotal($found))->toBe(6);
    }

    $recent = mcpCanaryCall('list_recent');

    // The shared, unshared and hidden-project general articles, the hub and the retrospective of each side, and the visible article of the folder.
    expect(mcpCanaryTotal($recent))->toBe(11)
        ->and(mcpCanaryTotal(mcpCanaryCall('list_recent', ['kind' => ['incident_page']])))->toBe(2);

    $clients = mcpCanaryCall('list_clients');
    $names = array_map(static fn (array $item): string => (string) $item['name'], McpHttp::structured($clients)['items']);
    sort($names);
    $expectedNames = [$this->canaryA, $this->canaryB];
    sort($expectedNames);

    expect($names)->toBe($expectedNames)
        ->and(mcpCanaryTotal($clients))->toBe(2)
        ->and(mcpCanaryTotal(mcpCanaryCall('list_tasks')))->toBe(2)
        ->and(mcpCanaryTotal(mcpCanaryCall('list_projects')))->toBe(6);
});

it('returns no sensitive or archived knowledge canary from search_knowledge for any needle and any kind filter', function (): void {
    $kindFilters = [[], ['general'], ['incident'], ['incident_page'], ['retrospective'], ['general', 'incident', 'incident_page', 'retrospective']];

    foreach ($this->hidden['texts'] as $needle) {
        foreach ($kindFilters as $kinds) {
            $arguments = $kinds === [] ? ['query' => $needle] : ['query' => $needle, 'kind' => $kinds];
            $response = mcpCanaryCall('search_knowledge', $arguments);

            expect(McpHttp::isError($response))->toBeFalse()
                ->and(mcpCanaryTotal($response))->toBe(0, "search for [{$needle}] with ".json_encode($kinds))
                ->and(mcpCanaryIds($response))->toBe([]);
        }
    }

    // The bare canary finds the visible knowledge of its side per kind and never a hidden article of it.
    foreach ($this->sides as $side) {
        foreach (['general' => 3, 'incident' => 1, 'incident_page' => 1, 'retrospective' => 1] as $kind => $count) {
            $response = mcpCanaryCall('search_knowledge', ['query' => $side['canary'], 'kind' => [$kind]]);

            expect(mcpCanaryTotal($response))->toBe($count, "the visible {$kind} canaries of the side");
        }
    }

    mcpCanaryAssertNoLeak([...$this->hidden['texts'], ...$this->hidden['ids']]);
});

it('lists only the visible knowledge in list_recent for every kind filter and every page, and counts no hidden article', function (): void {
    $kindFilters = [
        'all' => [],
        'general' => ['general'],
        'incident' => ['incident'],
        'incident_page' => ['incident_page'],
        'retrospective' => ['retrospective'],
        'every kind' => ['general', 'incident', 'incident_page', 'retrospective'],
    ];

    foreach ($kindFilters as $label => $kinds) {
        $first = mcpCanaryCall('list_recent', $kinds === [] ? [] : ['kind' => $kinds]);
        $lastPage = (int) (McpHttp::structured($first)['last_page'] ?? 1);
        $found = mcpCanaryIds($first);

        for ($page = 2; $page <= $lastPage; $page++) {
            $found = [...$found, ...mcpCanaryIds(mcpCanaryCall('list_recent', $kinds === [] ? ['page' => $page] : ['kind' => $kinds, 'page' => $page]))];
        }

        // The page after the last one is empty and holds nothing.
        $beyond = mcpCanaryCall('list_recent', $kinds === [] ? ['page' => $lastPage + 1] : ['kind' => $kinds, 'page' => $lastPage + 1]);

        $expected = match ($label) {
            // The lists without a query show no sub-page unless the kind filter asks for it (PD-22-1).
            'all' => array_values(array_diff(mcpCanaryVisibleIds($this->sides, $this->folder, null), mcpCanaryVisibleIds($this->sides, $this->folder, 'incident_page'))),
            'every kind' => mcpCanaryVisibleIds($this->sides, $this->folder, null),
            default => mcpCanaryVisibleIds($this->sides, $this->folder, $kinds[0]),
        };

        sort($found);
        sort($expected);

        expect($found)->toBe($expected, "list_recent with the kind filter [{$label}]")
            ->and(mcpCanaryTotal($first))->toBe(count($expected))
            ->and(mcpCanaryIds($beyond))->toBe([]);
    }

    mcpCanaryAssertNoLeak([...$this->hidden['texts'], ...$this->hidden['ids']]);
});

it('counts no hidden article in the folders and tags of list_folders_and_tags', function (): void {
    $response = mcpCanaryCall('list_folders_and_tags');
    $structured = McpHttp::structured($response);

    $folders = array_values(array_filter($structured['folders'], fn (array $folder): bool => $folder['id'] === $this->folder['folder_id']));
    $tags = array_values(array_filter($structured['tags'], fn (array $tag): bool => $tag['name'] === $this->folder['tag_name']));

    expect(McpHttp::isError($response))->toBeFalse()
        ->and($folders)->toHaveCount(1)
        ->and($folders[0]['count'])->toBe(1)
        ->and($tags)->toHaveCount(1)
        ->and($tags[0]['count'])->toBe(1);

    // Both lookups are filters of the other tools: the folder and the tag narrow to the visible article only.
    $byFolder = mcpCanaryCall('search_knowledge', ['query' => $this->folder['canary'], 'folder' => $this->folder['folder_id']]);
    $byTag = mcpCanaryCall('list_recent', ['tag' => [$tags[0]['id']]]);

    expect(mcpCanaryIds($byFolder))->toBe([$this->folder['visible']])
        ->and(mcpCanaryIds($byTag))->toBe([$this->folder['visible']]);

    mcpCanaryAssertNoLeak([...$this->hidden['texts'], ...$this->hidden['ids']]);
});

it('refuses get_article on every hidden id, sensitive content with its own text and the rest as not found', function (): void {
    $expected = mcpCanaryExpected($this->sides, $this->folder);

    // The control: both answers are really exercised, the sensitive hub and its non-sensitive sub-page included.
    expect(array_unique(array_values($expected)))->toHaveCount(2);

    foreach ($this->hidden['ids'] as $id) {
        $response = mcpCanaryCall('get_article', ['article_id' => $id]);

        expect([$id => McpHttp::isError($response)])->toBe([$id => true])
            ->and([$id => McpHttp::errorText($response)])->toBe([$id => $expected[$id] ?? __('api.errors.not_found')]);
    }

    foreach ($this->sides as $side) {
        // The sub-page itself is not sensitive; it is hidden only through its hub, on every path (PD-24-15).
        $page = mcpCanarySystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($side['hub']['page_id']));

        expect($page->sensitive)->toBeFalse()
            ->and($page->kind)->toBe(ArticleKind::IncidentPage)
            ->and((string) $page->parent_id)->toBe($side['hub']['id']);

        foreach ([[$side['hub']['page_canary'], ['incident_page']], [$side['hub']['page_canary'], []], [$side['hub']['reference'], ['incident']], [$side['hub']['canary'], []]] as [$query, $kinds]) {
            $arguments = $kinds === [] ? ['query' => $query] : ['query' => $query, 'kind' => $kinds];

            expect(mcpCanaryTotal(mcpCanaryCall('search_knowledge', $arguments)))->toBe(0);
        }
    }

    // The hub id and the hub reference appear in no response of the whole run.
    $needles = [];

    foreach ($this->sides as $side) {
        $needles = [...$needles, $side['hub']['id'], $side['hub']['reference'], $side['hub']['page_id'], $side['hub']['cause_id'], $side['hub']['timeline_id']];
    }

    mcpCanaryAssertNoLeak([...$needles, ...$this->hidden['texts'], ...$this->hidden['ids']]);
});

/**
 * Every write tool aimed at every hidden knowledge canary, logging each answer.
 *
 * @return list<string> the label of each call that was not answered as expected: the sensitive text for sensitive content,
 *                      the not-found text for anything else, or for the project with a hidden retrospective the same
 *                      answer as for a visible one (no id, created false)
 */
function mcpCanaryKnowledgeWrites(): array
{
    $failed = [];
    $targets = [];
    $expected = mcpCanaryExpected(test()->sides, test()->folder);

    foreach (test()->sides as $side) {
        $targets = [...$targets, ...array_values($side['hidden']), ...array_values(test()->folder['hidden'])];
    }

    foreach (test()->sides as $side) {
        foreach (array_values(array_unique($targets)) as $id) {
            $calls = [
                ['update_article', ['article_id' => $id, 'base_version' => 1, 'base_redaction_no' => 0, 'title' => 'Example changed title']],
                ['add_incident_page', ['hub_id' => $id, 'page_type' => 'report', 'body' => 'Example page body']],
                ['add_incident_row', ['hub_id' => $id, 'list' => 'causes', 'state' => 'hypothesis', 'text' => 'Example cause']],
                ['update_incident_row', ['hub_id' => $id, 'list' => 'causes', 'row_id' => $side['hub']['cause_id'], 'text' => 'Example change']],
                ['remove_incident_row', ['hub_id' => $id, 'list' => 'causes', 'row_id' => $side['hub']['cause_id']]],
                ['remove_incident_row', ['hub_id' => $id, 'list' => 'timeline', 'row_id' => $side['hub']['timeline_id']]],
            ];

            foreach ($calls as [$tool, $arguments]) {
                $response = mcpCanaryCall($tool, $arguments);

                if (! McpHttp::isError($response) || McpHttp::errorText($response) !== $expected[$id]) {
                    $failed[] = $tool.' '.$id;
                }
            }
        }

        // An archived project and the project of an archived client are not selectable.
        foreach (array_keys($side['crm']['hidden_projects']) as $key) {
            $response = mcpCanaryCall('open_retrospective', ['project' => $key]);

            if (! McpHttp::isError($response) || McpHttp::errorText($response) !== __('api.errors.not_found')) {
                $failed[] = 'open_retrospective '.$key;
            }
        }

        // A project whose live retrospective is sensitive is answered like one with a visible retrospective (D-14, same-answer):
        // no error, created false and no id, version or redaction number of the hidden article.
        $response = mcpCanaryCall('open_retrospective', ['project' => $side['crm']['retro_project_key']]);
        $answer = McpHttp::isError($response) ? [] : McpHttp::structured($response);

        if (array_keys($answer) !== ['kind', 'project_id', 'created', 'sections'] || $answer['kind'] !== 'retrospective' || $answer['created'] !== false) {
            $failed[] = 'open_retrospective '.$side['crm']['retro_project_key'];
        }
    }

    return $failed;
}

it('refuses every knowledge write aimed at a hidden canary and changes no row', function (): void {
    $before = mcpCanarySnapshot();

    expect(mcpCanaryKnowledgeWrites())->toBe([])
        ->and(mcpCanarySnapshot())->toBe($before);

    mcpCanaryAssertNoLeak([...$this->hidden['texts'], ...$this->hidden['ids']]);
});

it('keeps the visible control of the writes: the same tools do write to a visible canary', function (): void {
    $side = $this->sides['a'];
    $before = mcpCanarySnapshot();

    $response = mcpCanaryCall('add_incident_row', ['hub_id' => $side['visible']['incident'], 'list' => 'causes', 'state' => 'hypothesis', 'text' => 'Example added cause']);
    $page = mcpCanaryCall('add_incident_page', ['hub_id' => $side['visible']['incident'], 'page_type' => 'report']);

    expect(McpHttp::isError($response))->toBeFalse()
        ->and(McpHttp::isError($page))->toBeFalse()
        ->and(mcpCanarySnapshot())->not->toBe($before);
});

it('returns no archived CRM canary from any CRM read tool and counts only the visible rows', function (): void {
    foreach ($this->sides as $side) {
        $crm = $side['crm'];

        // The control: the visible rows of the side are found by the bare canary.
        expect(mcpCanaryTotal(mcpCanaryCall('list_clients', ['name' => $side['canary']])))->toBe(1)
            ->and(mcpCanaryTotal(mcpCanaryCall('list_projects', ['name' => $side['canary']])))->toBe(3)
            ->and(mcpCanaryTotal(mcpCanaryCall('list_tasks', ['name' => $side['canary']])))->toBe(1);

        foreach ($side['texts'] as $needle) {
            foreach (['list_clients', 'list_projects', 'list_tasks'] as $tool) {
                $response = mcpCanaryCall($tool, ['name' => $needle]);

                expect(McpHttp::isError($response))->toBeFalse()
                    ->and(mcpCanaryTotal($response))->toBe(0, "{$tool} for [{$needle}]");
            }
        }

        foreach ($crm['hidden_clients'] as $id) {
            $response = mcpCanaryCall('get_client', ['client' => $id]);

            expect(McpHttp::isError($response))->toBeTrue()
                ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'))
                ->and(mcpCanaryTotal(mcpCanaryCall('list_projects', ['client' => $id])))->toBe(0);
        }

        foreach ($crm['hidden_projects'] as $key => $id) {
            foreach ([$key, $id] as $reference) {
                $response = mcpCanaryCall('get_project', ['project' => $reference]);

                expect(McpHttp::isError($response))->toBeTrue()
                    ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'))
                    ->and(mcpCanaryTotal(mcpCanaryCall('list_tasks', ['project' => $reference])))->toBe(0);
            }
        }

        foreach ($crm['hidden_tasks'] as $reference => $id) {
            foreach ([$reference, $id] as $value) {
                $response = mcpCanaryCall('get_task', ['task' => $value]);

                expect(McpHttp::isError($response))->toBeTrue()
                    ->and(McpHttp::errorText($response))->toBe(__('api.errors.not_found'));
            }
        }
    }

    // Both sides: no archived client, project or task is listed, whatever the page.
    $clients = mcpCanaryCall('list_clients');
    $projects = mcpCanaryCall('list_projects');
    $tasks = mcpCanaryCall('list_tasks');

    expect(mcpCanaryTotal($clients))->toBe(2)
        ->and(mcpCanaryTotal($projects))->toBe(6)
        ->and(mcpCanaryTotal($tasks))->toBe(2);

    mcpCanaryAssertNoLeak([...$this->hidden['texts'], ...$this->hidden['ids']]);
});

it('answers not found for every CRM write aimed at an archived row and changes no row', function (): void {
    $before = mcpCanarySnapshot();
    $failed = [];

    foreach ($this->sides as $side) {
        $crm = $side['crm'];

        foreach ([...array_keys($crm['hidden_tasks']), ...array_values($crm['hidden_tasks'])] as $task) {
            foreach ([['update_task', ['task' => $task, 'title' => 'Example changed task']], ['add_task_comment', ['task' => $task, 'body' => 'Example comment']]] as [$tool, $arguments]) {
                $response = mcpCanaryCall($tool, $arguments);

                if (! McpHttp::isError($response) || McpHttp::errorText($response) !== __('api.errors.not_found')) {
                    $failed[] = $tool.' '.$task;
                }
            }
        }

        foreach ([...array_keys($crm['hidden_projects']), ...array_values($crm['hidden_projects'])] as $project) {
            $response = mcpCanaryCall('create_task', ['project' => $project, 'title' => 'Example created task']);

            if (! McpHttp::isError($response) || McpHttp::errorText($response) !== __('api.errors.not_found')) {
                $failed[] = 'create_task '.$project;
            }
        }
    }

    expect($failed)->toBe([])
        ->and(mcpCanarySnapshot())->toBe($before);

    mcpCanaryAssertNoLeak([...$this->hidden['texts'], ...$this->hidden['ids']]);
});

it('holds no canary value in any error text of the run, the visible canaries and the ids it was called with included', function (): void {
    // Every kind of refusal of the run: hidden reads, hidden writes and a malformed reference.
    foreach ($this->hidden['ids'] as $id) {
        mcpCanaryCall('get_article', ['article_id' => $id]);
    }

    mcpCanaryKnowledgeWrites();

    foreach ($this->sides as $side) {
        mcpCanaryCall('get_task', ['task' => $side['crm']['task_reference'].'9']);
        mcpCanaryCall('get_client', ['client' => 'not-a-uuid']);
        mcpCanaryCall('update_article', ['article_id' => $side['visible']['shared'], 'base_version' => 99, 'base_redaction_no' => 0, 'title' => 'Example changed title']);
        mcpCanaryCall('add_incident_row', ['hub_id' => $side['visible']['incident'], 'list' => 'causes', 'state' => 'hypothesis']);
        mcpCanaryCall('add_task_comment', ['task' => $side['crm']['task_reference'].'9', 'body' => 'Example comment']);
    }

    $errors = array_values(array_filter(mcpCanaryLog(), static fn (array $entry): bool => $entry['error']));

    expect(count($errors))->toBeGreaterThan(40);

    $needles = [$this->canaryA, $this->canaryB, ...$this->hidden['texts'], ...$this->hidden['ids']];

    foreach ($this->sides as $side) {
        $needles = [...$needles, ...array_values($side['visible']), $side['crm']['client_id'], $side['crm']['project_id'], $side['crm']['task_id'], $side['crm']['task_reference']];
    }

    foreach ($errors as $entry) {
        foreach ($needles as $needle) {
            expect(str_contains($entry['raw'], $needle))->toBeFalse("the error of [{$entry['label']}] must not contain [{$needle}]");
        }
    }
});

it('refuses every tool to a Partner access token with 401 and leaks no canary', function (): void {
    $partner = Canary::partnerFor($this->clientA);
    $token = ApiFixtures::mcpToken($partner);
    $arguments = mcpCanaryArguments($this->sides['a']);
    $before = mcpCanarySnapshot();

    expect($arguments)->toHaveCount(22);

    foreach ($arguments as $tool => $toolArguments) {
        $response = McpHttp::call($token, $tool, $toolArguments);

        expect([$tool => $response->getStatusCode()])->toBe([$tool => 401]);

        $raw = mcpCanaryRaw($response);

        foreach ([$this->canaryA, $this->canaryB, ...$this->hidden['texts'], ...$this->hidden['ids']] as $needle) {
            expect(str_contains($raw, $needle))->toBeFalse("the 401 of {$tool} must not contain [{$needle}]");
        }
    }

    expect(mcpCanarySnapshot())->toBe($before);

    // The control: the same calls with an Admin token are not refused, so the 401 above is the Partner's alone.
    $admin = mcpCanaryCall('get_article', $arguments['get_article']);

    expect(McpHttp::isError($admin))->toBeFalse();
});
