<?php

declare(strict_types=1);

namespace App\Domain\Knowledge\Export;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Exceptions\SensitiveArticleNotExportable;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\FolderTree;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;

/**
 * The one composer of the canonical AI export of a knowledge article (AI-01; D-12 to D-17, PD-23-3, PD-23-7, PD-23-16).
 *
 * The text is the line `---`, a YAML front matter, the line `---`, one empty line and then the stored Markdown body
 * byte for byte (D-13). Image references stay `kokpit-attachment:<uuid>`; no URL is built and no image row is read. The
 * front matter holds names instead of ids, machine values for the kind, severity, status and page type, the folder as a
 * list of segments and ISO-8601 times; `article_id` is the one id (D-14). Keys without a value are left out. The
 * metadata is dumped by Symfony's YAML dumper with no flags, so no title, name or affected system can break out of the
 * front matter or turn into a block scalar (D-14, research Pitfall 9).
 *
 * The text is deterministic for a given article state. Every later surface (a test, a future download) uses this
 * output and never composes its own.
 *
 * Only the Admin may export (D-15, D-18, PD-23-7): every other account, a Partner of the own client included, is
 * answered not found, because the `export` ability is checked before the sensitivity. So only the Admin can ever meet
 * {@see SensitiveArticleNotExportable}. An archived article exports (PD-23-16); an id that is not a UUID is not found
 * without a query.
 *
 * Sensitive content (SEC-04, D-15 and D-17 as amended 2026-12-03, review WR-04) is a sensitive article or incident and
 * every sub-page of a sensitive incident, an archived incident included; {@see isSensitiveContent()} is the one test of
 * it. The export is fail-closed: {@see handle()} refuses all of it. The one explicit opt-in is
 * ArticleMarkdownExport::handleAfterSensitiveWarning(), reserved for the confirm step of the panel action, which runs
 * only after the Admin has seen the warning. It composes the same canonical text. D-18 is unchanged for both.
 */
final class ArticleMarkdownExport
{
    /**
     * The export of content that is not sensitive; every caller but the confirmed panel action uses this.
     *
     * @throws ModelNotFoundException when the id is not a UUID, no article has it, or the actor may not export
     * @throws SensitiveArticleNotExportable when the content is sensitive (the Admin only reaches this)
     */
    public function handle(User $actor, string $articleId): string
    {
        return $this->compose($actor, $articleId, allowSensitive: false);
    }

    /**
     * The export of any article, sensitive content included. Its only caller is the confirm step of the panel action
     * Copy as Markdown for AI, after the Admin has seen the warning that sensitive content is being copied into an AI
     * tool. No other surface may call it. Every non-Admin is still answered not found, because the ability is checked
     * first.
     *
     * @throws ModelNotFoundException when the id is not a UUID, no article has it, or the actor may not export
     */
    public function handleAfterSensitiveWarning(User $actor, string $articleId): string
    {
        return $this->compose($actor, $articleId, allowSensitive: true);
    }

    /**
     * Whether the article is sensitive content: sensitive itself, or a sub-page of a sensitive incident. An archived
     * incident counts, because the panel exports archived content (PD-23-16) and the sub-page export carries the
     * reference of its incident.
     */
    public function isSensitiveContent(KnowledgeArticle $article): bool
    {
        if ($article->sensitive) {
            return true;
        }

        if ($article->kind !== ArticleKind::IncidentPage || $article->parent_id === null) {
            return false;
        }

        if ($article->relationLoaded('parent') && $article->parent !== null) {
            return $article->parent->sensitive;
        }

        return KnowledgeArticle::query()->withTrashed()->whereKey($article->parent_id)->where('sensitive', true)->exists();
    }

    /**
     * @throws ModelNotFoundException
     * @throws SensitiveArticleNotExportable
     */
    private function compose(User $actor, string $articleId, bool $allowSensitive): string
    {
        if (! Str::isUuid($articleId)) {
            throw $this->notFound($articleId);
        }

        $id = Str::lower($articleId);

        $article = KnowledgeArticle::query()
            ->withTrashed()
            ->with([
                'client' => static fn ($query) => $query->withTrashed(),
                'project' => static fn ($query) => $query->withTrashed(),
                'parent' => static fn ($query) => $query->withTrashed(),
                'tags',
            ])
            ->whereKey($id)
            ->first();

        if (! $article instanceof KnowledgeArticle) {
            throw $this->notFound($id);
        }

        // The ability first: a Partner never reaches the refusal below, so no non-Admin meets a 403 (D-18).
        if (Gate::forUser($actor)->denies('export', $article)) {
            throw $this->notFound($id);
        }

        if (! $allowSensitive && $this->isSensitiveContent($article)) {
            throw new SensitiveArticleNotExportable;
        }

        $frontMatter = Yaml::dump($this->metadata($article), 2, 2);

        return "---\n".$frontMatter."---\n\n".$article->body_md;
    }

    /**
     * The front matter map in its fixed key order, optional keys left out when they have no value.
     *
     * @return array<string, mixed>
     */
    private function metadata(KnowledgeArticle $article): array
    {
        $metadata = [
            'title' => $article->title,
            'kind' => $article->kind->value,
        ];

        $folder = $this->folderSegments($article);

        if ($folder !== []) {
            $metadata['folder'] = $folder;
        }

        $tags = $this->tagNames($article);

        if ($tags !== []) {
            $metadata['tags'] = $tags;
        }

        if ($article->client !== null) {
            $metadata['client'] = (string) $article->client->name;
        }

        if ($article->project !== null) {
            $metadata['project'] = (string) $article->project->name;
        }

        $metadata['edited_at'] = $article->edited_at->utc()->format(DATE_ATOM);
        $metadata['version'] = $article->version_no;
        $metadata['article_id'] = (string) $article->getKey();

        if ($article->kind === ArticleKind::Incident) {
            $metadata = [...$metadata, ...$this->incidentFields($article)];
        }

        if ($article->kind === ArticleKind::IncidentPage) {
            if ($article->page_type !== null) {
                $metadata['page_type'] = $article->page_type->value;
            }

            $hub = $article->parent?->incidentReference();

            if ($hub !== null) {
                $metadata['incident'] = $hub;
            }
        }

        return $metadata;
    }

    /**
     * The incident fields of a hub: its number, severity, status, the time in its own zone, the zone and the affected
     * system when one is filled.
     *
     * @return array<string, mixed>
     */
    private function incidentFields(KnowledgeArticle $article): array
    {
        $fields = [];

        $reference = $article->incidentReference();

        if ($reference !== null) {
            $fields['incident'] = $reference;
        }

        if ($article->severity !== null) {
            $fields['severity'] = $article->severity->value;
        }

        if ($article->incident_status !== null) {
            $fields['status'] = $article->incident_status->value;
        }

        if ($article->occurred_at !== null) {
            $fields['occurred_at'] = $this->inZone($article->occurred_at, $article->occurred_timezone)->format(DATE_ATOM);
        }

        if ($article->occurred_timezone !== null) {
            $fields['occurred_timezone'] = $article->occurred_timezone;
        }

        if ($article->affected_system !== null && $article->affected_system !== '') {
            $fields['affected_system'] = $article->affected_system;
        }

        return $fields;
    }

    /**
     * The moment in the stored zone; an unknown zone falls back to UTC, so the text is always composed.
     */
    private function inZone(CarbonImmutable $moment, ?string $zone): CarbonImmutable
    {
        if ($zone === null) {
            return $moment->utc();
        }

        try {
            return $moment->setTimezone($zone);
        } catch (InvalidArgumentException) {
            return $moment->utc();
        }
    }

    /**
     * The folder names from the root down, empty when the article has no folder.
     *
     * @return list<string>
     */
    private function folderSegments(KnowledgeArticle $article): array
    {
        if ($article->folder_id === null) {
            return [];
        }

        $node = FolderTree::load()->node((string) $article->folder_id);

        return $node === null ? [] : array_map(strval(...), $node['path']);
    }

    /**
     * The names of the knowledge tags in a fixed order.
     *
     * @return list<string>
     */
    private function tagNames(KnowledgeArticle $article): array
    {
        $names = [];

        foreach ($article->tags as $tag) {
            if ($tag instanceof Tag && $tag->type === TagType::Knowledge->value) {
                $names[] = (string) $tag->name;
            }
        }

        sort($names, SORT_STRING);

        return $names;
    }

    /**
     * @return ModelNotFoundException<Model>
     */
    private function notFound(string $id): ModelNotFoundException
    {
        return (new ModelNotFoundException)->setModel(KnowledgeArticle::class, [$id]);
    }
}
