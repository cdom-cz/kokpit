<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ArticleKindColumns;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Enums\IncidentSeverity;
use App\Domain\Knowledge\Enums\IncidentStatus;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Models\KnowledgeArticleImage;
use App\Domain\Knowledge\Models\KnowledgeArticleVersion;
use App\Domain\Knowledge\Models\KnowledgeArticleVersionImage;
use App\Domain\Knowledge\Models\KnowledgeFolder;
use App\Domain\Knowledge\Support\IncidentTime;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Sequences\SequenceAllocator;
use App\Domain\Shared\Tags\TagType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Shared rows of the knowledge module for every test of Phases 18 and 19.
 *
 * The three models carry no fillable list (every content write is a forceFill inside the Knowledge Actions), so a
 * test that needs a row writes it here, inside a system run, instead of repeating the inserts. The text is
 * fictional. A secret-shaped sample never comes from this class: those are assembled at runtime by SecretFixtures.
 */
final class KnowledgeFixtures
{
    /**
     * An article with one version row for every number from 1 to its version_no, each carrying the title and body
     * of the article (the history of a fixture article is a copy of its current state, which is all a visibility
     * or listing test needs). The defaults are a general, non-sensitive article of the first version, edited now.
     *
     * @param  array<string, mixed>  $attributes  column overrides, written with forceFill
     */
    public static function article(array $attributes = [], ?User $author = null): KnowledgeArticle
    {
        return app(PartnerContext::class)->runAsSystem(static fn (): KnowledgeArticle => DB::transaction(static function () use ($attributes, $author): KnowledgeArticle {
            $article = new KnowledgeArticle;
            $article->forceFill([
                'kind' => ArticleKind::General,
                'title' => 'Example article',
                'body_md' => '',
                'version_no' => 1,
                'edited_at' => now(),
                'sensitive' => false,
                ...self::withIncidentDefaults($attributes),
            ])->save();

            $authorId = ($author ?? Canary::admin())->getKey();

            for ($number = 1; $number <= $article->version_no; $number++) {
                (new KnowledgeArticleVersion)->forceFill([
                    'article_id' => $article->getKey(),
                    'version_no' => $number,
                    'title' => $article->title,
                    'body_md' => $article->body_md,
                    'author_id' => $authorId,
                ])->save();
            }

            return $article;
        }));
    }

    /**
     * A shared article of a client (Phase 23): `article()` with the client set and `client_visible` true. The database
     * demands three things of a shared row, so the defaults satisfy all of them: a client (the CHECK on `client_id`),
     * kind general and not sensitive. A test of a state the CHECKs forbid (a shared sensitive or incident row) cannot
     * write it through this helper, it writes the row unshared. The given attributes win.
     *
     * @param  array<string, mixed>  $attributes  column overrides, written with forceFill
     */
    public static function shared(string $clientId, array $attributes = [], ?User $author = null): KnowledgeArticle
    {
        return self::article([
            'client_id' => $clientId,
            'client_visible' => true,
            ...$attributes,
        ], $author);
    }

    /**
     * The attributes of an incident row completed with the six incident columns the database requires (fictional
     * values); every attribute the caller gave wins. The number comes from the real sequence, so a fixture incident
     * never collides with one created through SaveArticle. Any other kind is returned unchanged. Must run inside a
     * transaction (the allocator refuses to run outside one).
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function withIncidentDefaults(array $attributes): array
    {
        $kind = $attributes['kind'] ?? ArticleKind::General;
        $kind = $kind instanceof ArticleKind ? $kind : ArticleKind::tryFrom((string) $kind);

        if ($kind !== ArticleKind::Incident) {
            return $attributes;
        }

        return [
            'incident_number' => array_key_exists('incident_number', $attributes)
                ? $attributes['incident_number']
                : app(SequenceAllocator::class)->next(ArticleKindColumns::INCIDENT_SEQUENCE),
            'occurred_at' => now(),
            'occurred_timezone' => IncidentTime::DEFAULT_ZONE,
            'severity' => IncidentSeverity::Sev3,
            'incident_status' => IncidentStatus::Open,
            'affected_system' => 'Example system',
            ...$attributes,
        ];
    }

    /**
     * An incident hub (Phase 21) with its number allocated from the real series, fictional metadata (occurred now in
     * UTC and 'Europe/Prague', severity sev3, status open, affected system 'Example system') and one version row.
     * Column overrides win, a given `incident_number` skips the allocation.
     *
     * @param  array<string, mixed>  $attributes  column overrides, written with forceFill
     */
    public static function incident(array $attributes = [], ?User $author = null): KnowledgeArticle
    {
        return self::article([
            'kind' => ArticleKind::Incident,
            'title' => 'Example incident',
            ...$attributes,
        ], $author);
    }

    /**
     * A sub-page of an incident hub: kind incident_page, its parent and the parent kind, the page type, no client or
     * project. The title defaults to 'Example {type}'.
     *
     * @param  array<string, mixed>  $attributes  column overrides, written with forceFill
     */
    public static function incidentPage(KnowledgeArticle $hub, IncidentPageType $type = IncidentPageType::Overview, array $attributes = []): KnowledgeArticle
    {
        return self::article([
            'kind' => ArticleKind::IncidentPage,
            'title' => 'Example '.$type->value,
            'parent_id' => $hub->getKey(),
            'parent_kind' => ArticleKind::Incident->value,
            'page_type' => $type,
            ...$attributes,
        ]);
    }

    /**
     * The retrospective of a project: kind retrospective with the client and the project of the project.
     *
     * @param  array<string, mixed>  $attributes  column overrides, written with forceFill
     */
    public static function retrospective(Project $project, array $attributes = []): KnowledgeArticle
    {
        return self::article([
            'kind' => ArticleKind::Retrospective,
            'title' => 'Example retrospective',
            'client_id' => $project->client_id,
            'project_id' => $project->getKey(),
            ...$attributes,
        ]);
    }

    /**
     * The same article, then archived (a soft delete).
     *
     * @param  array<string, mixed>  $attributes  column overrides, written with forceFill
     */
    public static function archived(array $attributes = [], ?User $author = null): KnowledgeArticle
    {
        $article = self::article($attributes, $author);

        app(PartnerContext::class)->runAsSystem(static function () use ($article): void {
            $article->delete();
        });

        return $article;
    }

    public static function folder(string $name = 'Example folder', ?KnowledgeFolder $parent = null): KnowledgeFolder
    {
        return app(PartnerContext::class)->runAsSystem(static function () use ($name, $parent): KnowledgeFolder {
            $folder = new KnowledgeFolder;
            $folder->forceFill(['name' => $name, 'parent_id' => $parent?->getKey()])->save();

            return $folder;
        });
    }

    /**
     * A chain of nested folders, one inside the other, named "{prefix} 1" to "{prefix} {depth}" (the first is a
     * root folder). Returns the folders from the root to the deepest one.
     *
     * @return list<KnowledgeFolder>
     *
     * @throws InvalidArgumentException when the depth is below 1
     */
    public static function folderChain(int $depth, string $prefix = 'Example level'): array
    {
        if ($depth < 1) {
            throw new InvalidArgumentException('A folder chain needs a depth of at least 1.');
        }

        return app(PartnerContext::class)->runAsSystem(static function () use ($depth, $prefix): array {
            $chain = [];
            $parentId = null;

            for ($level = 1; $level <= $depth; $level++) {
                $folder = new KnowledgeFolder;
                $folder->forceFill(['name' => "{$prefix} {$level}", 'parent_id' => $parentId])->save();

                $chain[] = $folder;
                $parentId = $folder->getKey();
            }

            return $chain;
        });
    }

    /**
     * An article built by article() and then given knowledge tags of the given names (the knowledge tag type, so
     * the tags stay apart from the client, project and task tags).
     *
     * @param  list<string>  $tags  the tag names
     * @param  array<string, mixed>  $attributes  column overrides of article(), written with forceFill
     */
    public static function taggedArticle(array $tags, array $attributes = []): KnowledgeArticle
    {
        $article = self::article($attributes);

        app(PartnerContext::class)->runAsSystem(static function () use ($article, $tags): void {
            $article->attachTags($tags, TagType::Knowledge->value);
        });

        return $article;
    }

    /**
     * An article with a history chosen by the test: version rows 1 to n carry the given titles and bodies, and
     * the article itself holds the title and body of the last entry at version_no n (those three columns win
     * over the same keys of $attributes, so the article never disagrees with its history). An entry may name
     * `restored_from` (the number of the version it restores) for the version marker of the history tab.
     *
     * @param  list<array{title: string, body: string, restored_from?: int}>  $versions  oldest first
     * @param  array<string, mixed>  $attributes  column overrides, written with forceFill
     *
     * @throws InvalidArgumentException when the list is empty
     */
    public static function articleWithVersions(array $versions, array $attributes = [], ?User $author = null): KnowledgeArticle
    {
        if ($versions === []) {
            throw new InvalidArgumentException('An article history needs at least one version.');
        }

        $versions = array_values($versions);

        return app(PartnerContext::class)->runAsSystem(static function () use ($versions, $attributes, $author): KnowledgeArticle {
            $latest = $versions[array_key_last($versions)];

            $article = new KnowledgeArticle;
            $article->forceFill([
                'kind' => ArticleKind::General,
                'edited_at' => now(),
                'sensitive' => false,
                ...$attributes,
                'title' => $latest['title'],
                'body_md' => $latest['body'],
                'version_no' => count($versions),
            ])->save();

            $authorId = ($author ?? Canary::admin())->getKey();

            foreach ($versions as $index => $version) {
                (new KnowledgeArticleVersion)->forceFill([
                    'article_id' => $article->getKey(),
                    'version_no' => $index + 1,
                    'title' => $version['title'],
                    'body_md' => $version['body'],
                    'author_id' => $authorId,
                    'restored_from_version_no' => $version['restored_from'] ?? null,
                ])->save();
            }

            return $article;
        });
    }

    /**
     * One image row of an article (a pending one when the article is null) with the real facts of a 2 x 1 PNG made
     * with GD at runtime (no file of bytes is committed): file name `screenshot-example.png`, image/png, its width,
     * height, size and sha256. When `$withObject` is true the same bytes are put on the default disk at the
     * `storagePath()` of the row, so a route or a cleanup under test finds a real object. Column overrides win over
     * the defaults, the object path is taken from the row as it ends up.
     *
     * @param  array<string, mixed>  $attributes  column overrides, written with forceFill
     */
    public static function image(?KnowledgeArticle $article, User $uploader, array $attributes = [], bool $withObject = true): KnowledgeArticleImage
    {
        $bytes = self::pngBytes();

        return app(PartnerContext::class)->runAsSystem(static function () use ($article, $uploader, $attributes, $withObject, $bytes): KnowledgeArticleImage {
            $image = new KnowledgeArticleImage;
            $image->forceFill([
                'article_id' => $article?->getKey(),
                'uploaded_by' => $uploader->getKey(),
                'file_name' => 'screenshot-example.png',
                'mime_type' => 'image/png',
                'width' => 2,
                'height' => 1,
                'size_bytes' => strlen($bytes),
                'sha256' => hash('sha256', $bytes),
                ...$attributes,
            ])->save();

            if ($withObject) {
                Storage::disk()->put($image->storagePath(), $bytes);
            }

            return $image;
        });
    }

    /**
     * An image of an article together with the reference from its current version, the state a save leaves behind when
     * the current text names the image. A Partner can only ever reach such an image of a shared article.
     *
     * @param  array<string, mixed>  $attributes  column overrides of image()
     */
    public static function shownImage(KnowledgeArticle $article, User $uploader, array $attributes = [], bool $withObject = true): KnowledgeArticleImage
    {
        $image = self::image($article, $uploader, $attributes, $withObject);

        $version = app(PartnerContext::class)->runAsSystem(static fn (): KnowledgeArticleVersion => KnowledgeArticleVersion::query()
            ->where('article_id', $article->getKey())
            ->where('version_no', $article->version_no)
            ->firstOrFail());

        self::reference($version, $image);

        return $image;
    }

    /**
     * One reference row: the stored version names the image. The row carries the article of the version, so the
     * composite keys of the database hold only when both belong to the same article.
     */
    public static function reference(KnowledgeArticleVersion $version, KnowledgeArticleImage $image): KnowledgeArticleVersionImage
    {
        return app(PartnerContext::class)->runAsSystem(static function () use ($version, $image): KnowledgeArticleVersionImage {
            $reference = new KnowledgeArticleVersionImage;
            $reference->forceFill([
                'version_id' => $version->getKey(),
                'image_id' => $image->getKey(),
                'article_id' => $version->article_id,
            ])->save();

            return $reference;
        });
    }

    /**
     * The bytes of a 2 x 1 truecolor PNG, encoded by GD.
     *
     * @throws RuntimeException when GD cannot make the image
     */
    private static function pngBytes(): string
    {
        $canvas = imagecreatetruecolor(2, 1);

        if ($canvas === false) {
            throw new RuntimeException('GD could not create the fixture image.');
        }

        ob_start();
        imagepng($canvas);
        $bytes = (string) ob_get_clean();

        if ($bytes === '') {
            throw new RuntimeException('GD could not encode the fixture image.');
        }

        return $bytes;
    }
}
