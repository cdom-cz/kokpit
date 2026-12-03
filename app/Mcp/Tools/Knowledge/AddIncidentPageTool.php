<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Knowledge;

use App\Domain\Identity\ApiAbility;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\AddIncidentPage;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Enums\ArticleKind;
use App\Domain\Knowledge\Enums\IncidentPageType;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Mcp\Support\ArticleReader;
use App\Mcp\Support\ArticleWriteInput;
use App\Mcp\Support\IdempotentToolCall;
use App\Mcp\Support\KokpitTool;
use App\Mcp\Support\ToolErrors;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * add_incident_page (Phase 24, MCP-03, D-09, D-10, D-12, D-14, D-15, PD-24-13, PD-24-15): adds a typed sub-page to a
 * visible incident hub through {@see AddIncidentPage}, the panel's Action, and stores the optional Markdown body and the
 * sensitive mark through {@see ArticleWriteInput::forUpdate()} and {@see SaveArticle::update()} in the same
 * transaction, so the secret guard, the version row and the activity log apply unchanged.
 *
 * The hub resolves through {@see ArticleReader}. An id that does not resolve to a visible incident hub changes nothing
 * and is answered by {@see ToolErrors::hiddenArticle()}: the fixed sensitive text for live sensitive content of any
 * kind, the one not-found text for an archived, unknown or malformed id and for a visible article that is no incident
 * hub (D-14 as amended 2026-12-03, PD-24-15). A body that the guard refuses rolls the
 * page back with it: no page is left behind (D-15, the acknowledgment is a constant false). A sub-page takes no
 * classification: it inherits its place from the hub.
 *
 * The optional idempotency_key makes a retried call safe (D-12, PD-24-7): see {@see IdempotentToolCall}.
 */
#[Name('add_incident_page')]
#[Description('Add a typed sub-page to an incident. The body is Markdown. A body that looks like it contains a secret refuses the whole call and no page is created. Returns the id and the version numbers that update_article needs.')]
#[IsReadOnly(false)]
#[IsDestructive(false)]
final class AddIncidentPageTool extends KokpitTool
{
    public static function requiredAbility(): ApiAbility
    {
        return ApiAbility::KnowledgeWrite;
    }

    public static function isWrite(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'hub_id' => $schema->string()
                ->format('uuid')
                ->description('The UUID of the incident to add the page to, as returned by get_article, search_knowledge or list_recent.')
                ->required(),
            'page_type' => $schema->string()
                ->enum(array_column(IncidentPageType::cases(), 'value'))
                ->description('The type of the page. Several pages of one type are allowed.')
                ->required(),
            'title' => $schema->string()
                ->description('The title of the page, 1 to 200 characters. Omit for the default title of the type.'),
            'body' => $schema->string()
                ->description('The page text as Markdown. May be empty. A text that looks like a secret (a key, a token, a password) is refused.'),
            'mark_sensitive' => $schema->boolean()
                ->description('true marks the page sensitive: this server then leaves it out of search and lists and refuses to read or change it; there is no way to clear the mark here.'),
            'idempotency_key' => $schema->string()
                ->min(1)
                ->max(255)
                ->description('Optional. Repeat the same key with the same arguments to retry safely: the first result is returned and no second page is created. 1 to 255 visible ASCII characters, no spaces.'),
        ];
    }

    protected function run(Request $request, User $actor): Response|ResponseFactory
    {
        $validated = $request->validate([
            'hub_id' => ['required', 'string'],
            'page_type' => ['required', 'string', 'in:'.implode(',', array_column(IncidentPageType::cases(), 'value'))],
            'title' => ['nullable', 'string'],
            'body' => ['nullable', 'string'],
            'mark_sensitive' => ['nullable', 'boolean'],
            'idempotency_key' => ['nullable', 'string'],
        ]);

        $hub = app(ArticleReader::class)->visible($validated['hub_id']);

        if (! $hub instanceof KnowledgeArticle || $hub->kind !== ArticleKind::Incident) {
            return ToolErrors::hiddenArticle($validated['hub_id']);
        }

        $body = is_string($validated['body'] ?? null) ? $validated['body'] : '';
        $sensitive = filter_var($validated['mark_sensitive'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $data = app(IdempotentToolCall::class)->run($actor, 'add_incident_page', $validated, static function () use ($actor, $hub, $validated, $body, $sensitive): array {
            // The page and its first text are one change: a body that the guard refuses leaves no page behind.
            $page = DB::transaction(static function () use ($actor, $hub, $validated, $body, $sensitive): KnowledgeArticle {
                // Refreshed, so the numbers the save below expects are the stored ones (the new row has database defaults).
                $page = app(AddIncidentPage::class)->handle($actor, $hub, $validated['page_type'], $validated['title'] ?? null)->refresh();

                if ($body === '' && ! $sensitive) {
                    return $page;
                }

                $input = ArticleWriteInput::forUpdate($page, ['body' => $body, 'mark_sensitive' => $sensitive]);

                return app(SaveArticle::class)->update($actor, $page, $input, $page->version_no, $page->redaction_no, acknowledge: false)->article;
            });

            return [
                'article_id' => $page->getKey(),
                'kind' => ArticleKind::IncidentPage->value,
                'page_type' => $validated['page_type'],
                'hub_id' => $hub->getKey(),
                'version' => $page->version_no,
                'redaction_no' => $page->redaction_no,
            ];
        });

        return $this->result($data);
    }
}
