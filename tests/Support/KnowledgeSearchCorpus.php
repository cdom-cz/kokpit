<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\IncidentAction;
use App\Domain\Knowledge\Models\IncidentCause;
use App\Domain\Knowledge\Models\IncidentFollowUp;
use App\Domain\Knowledge\Models\IncidentTimelineEntry;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;

/**
 * Fictional knowledge corpora of the Phase 22 search tests (R-22-01-8). Every text is invented; the Czech sentences
 * are a pangram and generic server vocabulary. Each method writes its rows through KnowledgeFixtures and returns them
 * under names, so a test can name the row it expects.
 */
final class KnowledgeSearchCorpus
{
    /**
     * The tracer corpus: the article titled with the pangram horse, an article whose body holds "konfigurace
     * serveru" and an article that matches neither.
     *
     * @return array{horse: KnowledgeArticle, config: KnowledgeArticle, other: KnowledgeArticle}
     */
    public static function czech(): array
    {
        $author = Canary::admin();

        return [
            'horse' => KnowledgeFixtures::article([
                'title' => 'Příliš žluťoučký kůň',
                'body_md' => 'Rychlá liška skáče přes líné psy.',
            ], $author),
            'config' => KnowledgeFixtures::article([
                'title' => 'Example server notes',
                'body_md' => 'Nastavení a konfigurace serveru včetně sítě.',
            ], $author),
            'other' => KnowledgeFixtures::article([
                'title' => 'Example unrelated article',
                'body_md' => 'Nothing about the animal here.',
            ], $author),
        ];
    }

    /**
     * One article that holds the word only in its title and one that repeats it 50 times only in its body. The
     * body-only article is the newer one, so neither recency nor a single occurrence can explain the order.
     *
     * @return array{title: KnowledgeArticle, body: KnowledgeArticle}
     */
    public static function titleVersusBody(string $word): array
    {
        $author = Canary::admin();

        return [
            'title' => KnowledgeFixtures::article([
                'title' => $word.' reference sheet',
                'body_md' => 'Short unrelated body text.',
                'edited_at' => now()->subDays(2),
            ], $author),
            'body' => KnowledgeFixtures::article([
                'title' => 'Example long notes',
                'body_md' => implode(' ', array_fill(0, 50, $word)),
                'edited_at' => now(),
            ], $author),
        ];
    }

    /**
     * Articles that all match the word, with distinct change times: the first one is the newest, each next one is a
     * minute older.
     *
     * @return list<KnowledgeArticle>
     */
    public static function many(int $count, string $word): array
    {
        $author = Canary::admin();
        $base = now();
        $articles = [];

        for ($number = 1; $number <= $count; $number++) {
            $articles[] = KnowledgeFixtures::article([
                'title' => $word.' entry '.$number,
                'body_md' => 'Fictional body '.$number.'.',
                'edited_at' => $base->copy()->subMinutes($number),
            ], $author);
        }

        return $articles;
    }

    /**
     * One row of every kind that carries the word, and two that must never be found: an archived article and a
     * sub-page of an archived hub.
     *
     * @return array{general: KnowledgeArticle, hub: KnowledgeArticle, page: KnowledgeArticle, retrospective: KnowledgeArticle, archived: KnowledgeArticle, archivedHub: KnowledgeArticle, orphanPage: KnowledgeArticle}
     */
    public static function allKinds(string $word): array
    {
        $author = Canary::admin();
        $context = app(PartnerContext::class);

        $project = $context->runAsSystem(static function (): Project {
            $client = Client::factory()->create();

            return Project::factory()->create(['client_id' => $client->id]);
        });

        $hub = KnowledgeFixtures::incident(['title' => $word.' incident hub'], $author);
        $archivedHub = KnowledgeFixtures::incident(['title' => $word.' archived hub'], $author);
        $orphanPage = KnowledgeFixtures::incidentPage($archivedHub, IncidentPageType::Report, ['title' => $word.' page of an archived hub']);

        $context->runAsSystem(static function () use ($archivedHub): void {
            $archivedHub->delete();
        });

        return [
            'general' => KnowledgeFixtures::article(['title' => $word.' general article'], $author),
            'hub' => $hub,
            'page' => KnowledgeFixtures::incidentPage($hub, IncidentPageType::Runbook, ['title' => $word.' incident sub-page']),
            'retrospective' => KnowledgeFixtures::retrospective($project, ['title' => $word.' retrospective']),
            'archived' => KnowledgeFixtures::archived(['title' => $word.' archived article', 'kind' => ArticleKind::General], $author),
            'archivedHub' => $archivedHub,
            'orphanPage' => $orphanPage,
        ];
    }

    /**
     * An incident hub with one row in each of the four row tables, each row carrying its own fictional word (D-01).
     * The hub title and body hold none of the words, so a hit can only come from a row. The rows are written through
     * the models in a system run, the way a fixture does; the database triggers then build the search document.
     *
     * The keys of `$words` are `cause`, `timeline`, `action`, `follow_up` and `details` (the details of the follow-up);
     * a missing key gets a default word.
     *
     * @param  array<string, string>  $words
     * @return array{hub: KnowledgeArticle, cause: IncidentCause, timeline: IncidentTimelineEntry, action: IncidentAction, follow_up: IncidentFollowUp}
     */
    public static function hubWithRows(array $words = []): array
    {
        $words = [
            'cause' => 'quokkacause',
            'timeline' => 'quokkatimeline',
            'action' => 'quokkaaction',
            'follow_up' => 'quokkafollowup',
            'details' => 'quokkadetails',
            ...$words,
        ];

        $hub = KnowledgeFixtures::incident(['title' => 'Example row-text hub', 'body_md' => 'Short unrelated body text.'], Canary::admin());

        return app(PartnerContext::class)->runAsSystem(static function () use ($hub, $words): array {
            $cause = new IncidentCause;
            $cause->forceFill([
                'incident_id' => $hub->getKey(),
                'state' => 'hypothesis',
                'text' => 'Example cause: '.$words['cause'],
            ])->save();

            $timeline = new IncidentTimelineEntry;
            $timeline->forceFill([
                'incident_id' => $hub->getKey(),
                'occurred_at' => now(),
                'text' => 'Example timeline entry: '.$words['timeline'],
            ])->save();

            $action = new IncidentAction;
            $action->forceFill([
                'incident_id' => $hub->getKey(),
                'text' => 'Example action taken: '.$words['action'],
                'taken_at' => null,
            ])->save();

            $followUp = new IncidentFollowUp;
            $followUp->forceFill([
                'incident_id' => $hub->getKey(),
                'title' => 'Example follow-up: '.$words['follow_up'],
                'details' => 'Example details: '.$words['details'],
                'status' => 'open',
            ])->save();

            return [
                'hub' => $hub,
                'cause' => $cause,
                'timeline' => $timeline,
                'action' => $action,
                'follow_up' => $followUp,
            ];
        });
    }

    /**
     * Three general articles whose bodies hold a path, a config include in a fenced block and a command with a flag.
     * The parser keeps each path or flag as one token, so only the substring leg finds a fragment of them (D-06).
     *
     * @return array{env: KnowledgeArticle, nginx: KnowledgeArticle, grep: KnowledgeArticle}
     */
    public static function technical(): array
    {
        $author = Canary::admin();

        return [
            'env' => KnowledgeFixtures::article([
                'title' => 'Example environment file',
                'body_md' => 'Copy the template to /Users/example/projects/app/.env.example before the first start.',
            ], $author),
            'nginx' => KnowledgeFixtures::article([
                'title' => 'Example web server config',
                'body_md' => "Add the include line:\n\n```\ninclude /etc/nginx/nginx.conf;\n```\n",
            ], $author),
            'grep' => KnowledgeFixtures::article([
                'title' => 'Example log search',
                'body_md' => "Count the matches with\n\n```\ngrep --max-count=5 -rn \"TODO\" src/\n```\n",
            ], $author),
        ];
    }
}
