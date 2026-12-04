<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeArticleResource\Concerns;

use App\Domain\Clients\Models\Client;
use App\Domain\Identity\Models\User;
use App\Domain\Knowledge\Actions\ArchiveArticle;
use App\Domain\Knowledge\Actions\ArticleClassification;
use App\Domain\Knowledge\Actions\RestoreArticle;
use App\Domain\Knowledge\Actions\ShareArticle;
use App\Domain\Knowledge\Actions\SharingHiddenReason;
use App\Domain\Knowledge\Actions\StopSharingArticle;
use App\Domain\Knowledge\Exceptions\RetrospectiveAlreadyLive;
use App\Domain\Knowledge\Exceptions\SensitiveArticleNotExportable;
use App\Domain\Knowledge\Exceptions\SharingNotAllowed;
use App\Domain\Knowledge\Export\ArticleMarkdownExport;
use App\Domain\Knowledge\Guard\Severity;
use App\Domain\Knowledge\Images\ImagePipeline;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Queries\ArticleImages;
use App\Domain\Knowledge\Queries\FolderTree;
use App\Domain\Knowledge\Support\KnowledgeMarkdown;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Projects\Models\Project;
use App\Domain\Shared\Database\CzechCollation;
use App\Domain\Shared\Models\Tag;
use App\Domain\Shared\Tags\TagType;
use App\Filament\Resources\ClientResource;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\RetrospectiveResource;
use App\Filament\Support\CopyToClipboardAction;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Width;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Livewire\Component as LivewireComponent;

/**
 * The screen helpers every knowledge resource shares: the edit, archive and restore actions, the preview of an unsaved
 * body, the body editor, the Psaní and Náhled tabs, the classification section with or without the folder, the callouts
 * of the secret guard and the classification line of the view screen (R-21-02-1).
 *
 * Every URL inside it is built with `static::getUrl()`, never `self::`, so a second resource that uses the trait gets
 * its own routes; the general article resource, the incident resources and the retrospective resource all use it.
 *
 * @phpstan-require-extends Resource
 */
trait ArticleScreens
{
    /**
     * The body editor: the toolbar of D-07, no file attachments of Filament's own, a changed text drops the refusal of
     * the secret guard, and the texts and limits of the editor script as data attributes. The task-list button is
     * added by resources/js/knowledge-editor.js after the ordered-list button: Filament's toolbar has no such name.
     */
    public static function editorField(string $name, string $label): MarkdownEditor
    {
        return MarkdownEditor::make($name)
            ->label($label)
            ->toolbarButtons([
                ['bold', 'italic', 'link'],
                ['heading'],
                ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
                ['table'],
                ['undo', 'redo'],
            ])
            ->fileAttachments(false)
            // A changed body drops the refusal: the next save scans the new text again (SEC-03).
            ->afterStateUpdated(static function (LivewireComponent $livewire): void {
                if ($livewire instanceof SecretGuardForm) {
                    $livewire->clearGuardFindings();
                }
            })
            ->maxLength(KnowledgeArticle::MAX_BODY_LENGTH)
            ->minHeight('24rem')
            ->extraAttributes(static::editorAttributes());
    }

    /**
     * The texts and limits of the editor script travel as data attributes, so the script holds no Czech words and no
     * number of its own (resources/js/knowledge-editor.js, image flow).
     *
     * @return array<string, string>
     */
    public static function editorAttributes(): array
    {
        return [
            'data-kokpit-task-list' => __('knowledge.editor.task_list'),
            'data-kokpit-image' => __('knowledge.images.editor.insert'),
            'data-kokpit-image-uploading' => __('knowledge.images.editor.uploading'),
            'data-kokpit-image-done' => __('knowledge.images.editor.done'),
            'data-kokpit-image-error-title' => __('knowledge.images.errors.title'),
            'data-kokpit-image-too-large' => __('knowledge.images.errors.too_large'),
            'data-kokpit-image-failed' => __('knowledge.images.errors.failed'),
            'data-kokpit-image-max-bytes' => (string) ImagePipeline::MAX_UPLOAD_BYTES,
            'data-kokpit-image-accept' => 'image/png,image/jpeg,image/webp,image/gif',
        ];
    }

    /**
     * The tabs Psaní and Náhled around the given editor fields. The preview reads the state of the field `body`: it is
     * not live, typing sends no request and the text travels with the next call, which is the tab switch, a save or the
     * save-anyway button.
     *
     * @param  array<Component>  $fields
     */
    public static function editorTabs(array $fields): Tabs
    {
        return Tabs::make()
            ->key('editor')
            ->livewireProperty('activeTab')
            ->tabs([
                'write' => Tab::make(__('knowledge.tabs.write'))
                    ->schema($fields),
                'preview' => Tab::make(__('knowledge.tabs.preview'))
                    ->schema([
                        Html::make(static fn (Get $get, ?Model $record): HtmlString => static::previewHtml(
                            $get('body'),
                            $record instanceof Model ? (string) $record->getKey() : null,
                        )),
                    ]),
            ]);
    }

    /**
     * The Zařazení section: the folder (left out for an incident, PD-4), the knowledge tags and the client and project
     * links of the article (ORG-03, ORG-04, D-04, D-06). The tags are the plain Filament tags input bound to the form
     * state, not the Spatie plugin input: the plugin writes tags on its own, outside the save transaction, while
     * SaveArticle must write them together with the content. Only the client select is live (it clears the project);
     * every other field of the section, like the editor, sends no request while the Admin types.
     */
    protected static function classificationSection(bool $withFolder = true): Section
    {
        $fields = [];

        if ($withFolder) {
            $fields[] = Select::make('folder_id')
                ->label(__('knowledge.links.folder'))
                ->placeholder(__('knowledge.links.folder_placeholder'))
                ->options(static function (): array {
                    $tree = FolderTree::load();
                    $options = [];

                    foreach ($tree->nodes() as $node) {
                        $options[$node['id']] = (string) $tree->pathLabel($node['id']);
                    }

                    return $options;
                })
                ->searchable()
                ->native(false);
        }

        return Section::make(__('knowledge.links.section'))
            ->columns(['md' => 2])
            ->schema([
                ...$fields,
                TagsInput::make('tags')
                    ->label(__('knowledge.tags.label'))
                    ->helperText(__('knowledge.tags.helper'))
                    // Only the knowledge vocabulary is suggested; a client, project or task tag never shows up here.
                    ->suggestions(static fn (): array => Tag::getWithType(TagType::Knowledge->value)
                        ->pluck('name')
                        ->map(static fn (mixed $name): string => (string) $name)
                        ->values()
                        ->all())
                    ->splitKeys(['Enter', ','])
                    ->nestedRecursiveRules(['max:'.ArticleClassification::MAX_TAG_LENGTH]),
                Select::make('client_id')
                    ->label(__('knowledge.links.client'))
                    ->placeholder(__('knowledge.links.client_placeholder'))
                    ->options(static fn (?KnowledgeArticle $record, Get $get): array => static::classificationClientOptions($record, $get('client_id')))
                    ->searchable()
                    ->native(false)
                    // A save that changes or removes the client ends the sharing (D-04, D-07): said only while shared.
                    ->helperText(static fn (?KnowledgeArticle $record): ?string => $record?->client_visible === true
                        ? trans()->string('knowledge.sharing.helper_client')
                        : null)
                    ->live()
                    ->afterStateUpdated(static function (Get $get, Set $set): void {
                        static::classificationClientChanged($get, $set);
                    }),
                Select::make('project_id')
                    ->label(__('knowledge.links.project'))
                    ->placeholder(__('knowledge.links.project_placeholder'))
                    ->disabled(static fn (Get $get): bool => static::classificationId($get('client_id')) === null)
                    ->helperText(static fn (Get $get): ?string => static::classificationId($get('client_id')) === null
                        ? trans()->string('knowledge.links.project_needs_client')
                        : null)
                    ->options(static fn (?KnowledgeArticle $record, Get $get): array => static::classificationProjectOptions(
                        $record,
                        static::classificationId($get('client_id')),
                        $get('project_id'),
                    ))
                    ->searchable()
                    ->native(false),
            ]);
    }

    /**
     * A project of another client is cleared when the client changes or is cleared (D-06).
     */
    protected static function classificationClientChanged(Get $get, Set $set): void
    {
        $projectId = static::classificationId($get('project_id'));

        if ($projectId === null) {
            return;
        }

        $clientId = static::classificationId($get('client_id'));

        if ($clientId === null || ! Project::query()->withTrashed()->whereKey($projectId)->where('client_id', $clientId)->exists()) {
            $set('project_id', null);
        }
    }

    /**
     * A non-empty string is an id; anything else is "nothing chosen".
     */
    protected static function classificationId(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The clients an article may be linked to: not archived, in Czech order. The stored client stays offered while it
     * is the chosen one, even when it was archived since.
     *
     * @return array<string, string>
     */
    protected static function classificationClientOptions(?KnowledgeArticle $record, mixed $current): array
    {
        $options = [];

        foreach (CzechCollation::orderBy(Client::query(), 'clients.name')->orderBy('clients.id')->get(['clients.id', 'clients.name']) as $client) {
            $options[(string) $client->id] = (string) $client->name;
        }

        $stored = $record?->client_id;

        if ($stored !== null && $current === $stored && ! array_key_exists($stored, $options)) {
            $name = Client::query()->withTrashed()->whereKey($stored)->value('name');

            if (is_string($name)) {
                $options[$stored] = $name;
            }
        }

        return $options;
    }

    /**
     * The selectable projects of the chosen client as "KEY · name"; none without a client. The stored project stays
     * offered while it is the chosen one.
     *
     * @return array<string, string>
     */
    protected static function classificationProjectOptions(?KnowledgeArticle $record, ?string $clientId, mixed $current): array
    {
        $options = [];

        if ($clientId === null) {
            return $options;
        }

        $query = Project::query()->selectable()->where('projects.client_id', $clientId);

        foreach (CzechCollation::orderBy($query, 'projects.name')->orderBy('projects.id')->get(['projects.id', 'projects.key', 'projects.name']) as $project) {
            $options[(string) $project->id] = $project->key.' · '.$project->name;
        }

        $stored = $record?->project_id;

        if ($stored !== null && $current === $stored && ! array_key_exists($stored, $options)) {
            $project = Project::query()->withTrashed()->whereKey($stored)->where('client_id', $clientId)->first(['id', 'key', 'name']);

            if ($project instanceof Project) {
                $options[$stored] = $project->key.' · '.$project->name;
            }
        }

        return $options;
    }

    /**
     * One callout of the secret guard: visible while the page reports findings of its severity, announced to assistive
     * technology and focusable so the page can bring it into view. The finding lines come from the page.
     *
     * @param  'blocking'|'ambiguous'  $kind
     */
    protected static function guardCallout(Severity $severity, string $color, Heroicon $icon, string $kind): Callout
    {
        return Callout::make(trans()->string('knowledge.guard.'.$kind.'_heading'))
            ->description(trans()->string('knowledge.guard.'.$kind.'_body'))
            ->color($color)
            ->icon($icon)
            ->extraAttributes(['role' => 'alert', 'data-kokpit-guard' => '', 'tabindex' => '-1'])
            ->footer([
                View::make('filament.knowledge.guard-findings')
                    ->viewData(static fn (LivewireComponent $livewire): array => [
                        'lines' => $livewire instanceof SecretGuardForm ? $livewire->guardFindingLines($severity) : [],
                    ]),
            ])
            ->visible(static fn (LivewireComponent $livewire): bool => $livewire instanceof SecretGuardForm && $livewire->hasGuardFindings($severity));
    }

    /**
     * The preview of an unsaved body: the normalised text, as SaveArticle will store it, rendered by the one renderer
     * inside the prose view of the view screen, so the preview and the saved article are identical (D-06). It never
     * scans for secrets and never writes.
     *
     * The images of the preview are the edited article's own and the signed-in Admin's pending uploads, never another
     * article's (D-13 and its amendment): the create screen passes no article id, so only the pending uploads show.
     */
    public static function previewHtml(mixed $body, ?string $articleId = null): HtmlString
    {
        $text = is_string($body) ? $body : '';
        $markdown = app(KnowledgeMarkdown::class);

        // The input is bounded before anything parses it: the normaliser runs a full CommonMark parse itself, so a text
        // over the renderer's limit goes to the renderer unnormalised, whose plain branch shows it escaped without
        // parsing. Such a text can never be stored (ArticleInput refuses it), so parity with the view screen is intact.
        if (mb_strlen($text) > KnowledgeMarkdown::MAX_INPUT_LENGTH) {
            $html = $markdown->render($text);
        } else {
            $normalised = app(MarkdownNormaliser::class)->normalise($text);
            $actorId = auth()->id();

            $html = $markdown->render($normalised, app(ArticleImages::class)->forBody(
                $normalised,
                $articleId,
                is_string($actorId) ? $actorId : null,
            ));
        }

        return new HtmlString(view('filament.knowledge.prose', [
            'html' => $html,
            'emptyText' => __('knowledge.empty.preview'),
            'emptyActionUrl' => null,
            'emptyActionLabel' => null,
        ])->render());
    }

    /**
     * The Filament loading indicator that shows while a tab switch is on its way to the server. Livewire hides it
     * until the request starts; inline styles only, because the panel theme does not compile utility classes.
     */
    protected static function previewLoadingIndicator(): HtmlString
    {
        return new HtmlString(
            '<div wire:loading.flex wire:target="activeTab" role="status" style="justify-content:center;padding:0.5rem 0;">'
            .Blade::render('<x-filament::loading-indicator style="width:1.5rem;height:1.5rem;" />')
            .'</div>',
        );
    }

    /**
     * What the second meta row of the view screen shows: the folder path with its list link, the client and project
     * with their links, and the knowledge tag names. An archived client or project stays shown, as it stays linked.
     * A value that is not set is null (the tags: empty).
     *
     * @return array{folderPath: string|null, folderUrl: string|null, clientName: string|null, clientUrl: string|null, projectLabel: string|null, projectUrl: string|null, tags: list<string>}
     */
    protected static function classificationMeta(KnowledgeArticle $record): array
    {
        $record->loadMissing([
            'client' => static fn ($query) => $query->withTrashed(),
            'project' => static fn ($query) => $query->withTrashed(),
            'tags',
        ]);

        $folderPath = $record->folder_id === null ? null : FolderTree::load()->pathLabel($record->folder_id);
        $client = $record->client;
        $project = $record->project;

        return [
            'folderPath' => $folderPath,
            'folderUrl' => $folderPath === null ? null : static::getUrl('index', ['folder' => $record->folder_id]),
            'clientName' => $client?->name,
            'clientUrl' => $client === null ? null : ClientResource::getUrl('view', ['record' => $client]),
            'projectLabel' => $project === null ? null : $project->key.' · '.$project->name,
            'projectUrl' => $project === null ? null : ProjectResource::getUrl('view', ['record' => $project]),
            'tags' => array_values($record->tags
                ->where('type', TagType::Knowledge->value)
                ->pluck('name')
                ->map(static fn (mixed $name): string => (string) $name)
                ->all()),
        ];
    }

    /**
     * The edit action of a row and of the view header (KB-02): a link to the own edit screen, never a modal, so the
     * only write path stays SaveArticle::update(). An archived article has no edit screen (restore first), so
     * the action is hidden for it. The caller adds `iconButton()` for a row; the header shows the label.
     */
    public static function editAction(EditAction $action): EditAction
    {
        return $action
            ->label(__('knowledge.actions.edit'))
            ->tooltip(__('knowledge.actions.edit'))
            ->url(static fn (Model $record): string => static::getUrl('edit', ['record' => $record]))
            ->hidden(static fn (Model $record): bool => $record instanceof KnowledgeArticle && $record->trashed());
    }

    /**
     * The share action of the view header (SHARE-01, D-01 to D-03): a confirmation that names the client, then the one
     * write path of the sharing, outside SaveArticle. It is offered only while ShareArticle::canBeShared() holds (a
     * general article with a client link, not sensitive, not archived) and the flag is still off, and only to an
     * account that may open this resource (the Admin). The Action rechecks everything on the locked row: an article
     * that stopped qualifying meanwhile is refused with a notification that names no title, client or id.
     */
    public static function shareAction(): Action
    {
        return Action::make('shareWithClient')
            ->label(__('knowledge.sharing.share_action'))
            ->icon(Heroicon::OutlinedShare)
            ->color('gray')
            ->requiresConfirmation()
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedShare)
            ->modalHeading(__('knowledge.sharing.share_heading'))
            // A hidden project or an archived client does not forbid sharing; the dialog then says why nothing shows yet.
            ->modalDescription(static function (Model $record): string {
                $reason = $record instanceof KnowledgeArticle ? SharingHiddenReason::of($record) : null;
                $client = static::sharingClientName($record);

                return $reason === null
                    ? trans()->string('knowledge.sharing.share_description', ['client' => $client])
                    : trans()->string('knowledge.sharing.share_description_hidden', ['client' => $client, 'reason' => $reason->label()]);
            })
            ->modalSubmitActionLabel(__('knowledge.sharing.share_submit'))
            ->successNotificationTitle(__('knowledge.sharing.shared'))
            ->visible(static fn (Model $record): bool => $record instanceof KnowledgeArticle
                && static::canAccess()
                && ! $record->client_visible
                && ShareArticle::canBeShared($record))
            ->action(static function (Model $record, Action $action): void {
                assert($record instanceof KnowledgeArticle);

                try {
                    app(ShareArticle::class)->handle(static::actor(), $record);
                } catch (SharingNotAllowed|ModelNotFoundException) {
                    // The article stopped qualifying between the render and the confirmation: nothing was written.
                    Notification::make()
                        ->danger()
                        ->title(trans()->string('knowledge.sharing.share_failed_title'))
                        ->body(trans()->string('knowledge.sharing.share_failed_body'))
                        ->send();

                    $action->cancel();

                    return;
                }

                $action->success();
            });
    }

    /**
     * The stop-sharing action of the view header (SHARE-01, D-01): a confirmation, then the locked-row write that
     * switches the flag off. It is offered for a live shared article only. Stopping is reversible, so the dialog is
     * neutral and the action is not styled as destructive. A notification names neither the title nor the client.
     */
    public static function stopSharingAction(): Action
    {
        return Action::make('stopSharing')
            ->label(__('knowledge.sharing.stop_action'))
            ->icon(Heroicon::OutlinedEyeSlash)
            ->color('gray')
            ->requiresConfirmation()
            ->modalWidth(Width::Large)
            ->modalIcon(Heroicon::OutlinedEyeSlash)
            ->modalHeading(__('knowledge.sharing.stop_heading'))
            ->modalDescription(static fn (Model $record): string => trans()->string('knowledge.sharing.stop_description', [
                'client' => static::sharingClientName($record),
            ]))
            ->modalSubmitActionLabel(__('knowledge.sharing.stop_submit'))
            ->successNotificationTitle(__('knowledge.sharing.stopped'))
            ->visible(static fn (Model $record): bool => $record instanceof KnowledgeArticle
                && static::canAccess()
                && $record->client_visible
                && ! $record->trashed())
            ->action(static function (Model $record, Action $action): void {
                assert($record instanceof KnowledgeArticle);

                try {
                    app(StopSharingArticle::class)->handle(static::actor(), $record);
                } catch (ModelNotFoundException) {
                    // The article was archived meanwhile: nothing was written.
                    Notification::make()
                        ->warning()
                        ->title(trans()->string('knowledge.notifications.archived_meanwhile_title'))
                        ->send();

                    $action->cancel();

                    return;
                }

                $action->success();
            });
    }

    /**
     * The AI export action of every knowledge view screen (AI-02, D-16, D-17 as amended 2026-12-03, D-18, review WR-04).
     * It has two modes, decided by ArticleMarkdownExport::isSensitiveContent() on every request.
     *
     * Content that is not sensitive opens the preview at once: a modal with a read-only preview of the canonical export
     * and a Kopírovat footer action next to Zavřít that copies exactly that text through the shared clipboard script
     * (CopyToClipboardAction). Sensitive content (a sensitive article or incident, or a sub-page of a sensitive
     * incident) first opens a warning that sensitive content is being copied into an AI tool. The warning composes
     * nothing, so no export text is in the page, the action data or the component state. Only the confirm button runs
     * the action, which composes the text through the opt-in of the exporter, hands it to the locked page property and
     * replaces itself with {@see copyMarkdownForAiConfirmedAction()}. The text never travels in action arguments, which
     * a client can forge.
     *
     * Nothing is written, no file is made and no route exists. The action is visible for the Admin on every article, an
     * archived one included. `/livewire/update` is public, so the fill and the confirm step check the access again and
     * abort 404 for every non-Admin (D-18 as owner-resolved). Content that became sensitive after the page rendered is
     * refused by the exporter: the Admin gets a notification and the modal never opens.
     */
    public static function copyMarkdownForAiAction(): Action
    {
        return Action::make('copyMarkdownForAi')
            ->label(__('knowledge.export.action'))
            ->icon(Heroicon::OutlinedClipboardDocument)
            ->color('gray')
            ->modalHeading(static fn (Model $record): string => trans()->string(self::needsSensitiveWarning($record)
                ? 'knowledge.export.sensitive_heading'
                : 'knowledge.export.heading'))
            ->modalDescription(static fn (Model $record): string => trans()->string(self::needsSensitiveWarning($record)
                ? 'knowledge.export.sensitive_warning'
                : 'knowledge.export.description'))
            ->modalIcon(static fn (Model $record): ?Heroicon => self::needsSensitiveWarning($record)
                ? Heroicon::OutlinedExclamationTriangle
                : null)
            ->modalIconColor(static fn (Model $record): ?string => self::needsSensitiveWarning($record) ? 'danger' : null)
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitAction(static fn (Action $action, Model $record): Action|false => self::needsSensitiveWarning($record)
                ? $action->color('danger')
                : false)
            ->modalSubmitActionLabel(__('knowledge.export.sensitive_confirm'))
            ->extraModalFooterActions(static fn (Model $record): array => self::needsSensitiveWarning($record)
                ? []
                : [self::copyMarkdownForAiClipboardAction()])
            ->modalCancelActionLabel(static fn (Model $record): string => trans()->string(self::needsSensitiveWarning($record)
                ? 'knowledge.export.sensitive_cancel'
                : 'knowledge.export.close'))
            ->visible(static fn (Model $record): bool => $record instanceof KnowledgeArticle && static::canAccess())
            ->fillForm(static function (Model $record): array {
                abort_unless(static::canAccess(), 404);

                // The warning composes nothing: the text exists only after the confirm click.
                if (self::needsSensitiveWarning($record)) {
                    return [];
                }

                try {
                    $markdown = app(ArticleMarkdownExport::class)->handle(static::actor(), (string) $record->getKey());
                } catch (SensitiveArticleNotExportable) {
                    // The content became sensitive after the page rendered: nothing is exported and the modal stays closed.
                    Notification::make()
                        ->danger()
                        ->title(trans()->string('knowledge.export.refused_title'))
                        ->body(trans()->string('knowledge.export.refused_body'))
                        ->send();

                    throw new Halt;
                }

                return ['markdown' => $markdown];
            })
            ->schema(static fn (Model $record): array => self::needsSensitiveWarning($record)
                ? []
                : [self::copyMarkdownForAiPreview()])
            // Runs on the confirm click of the warning only; the preview mode has no submit action.
            ->action(static function (Model $record, $livewire): void {
                abort_unless(static::canAccess(), 404);
                abort_unless($livewire instanceof ViewKnowledgeArticle, 404);

                $markdown = app(ArticleMarkdownExport::class)->handleAfterSensitiveWarning(static::actor(), (string) $record->getKey());

                $livewire->sensitiveExportMarkdown = $markdown;
                $livewire->replaceMountedAction('copyMarkdownForAiConfirmed');
            });
    }

    /**
     * The preview of sensitive content after the Admin confirmed the warning (D-16, D-17 as amended 2026-12-03, D-18,
     * review WR-04). It looks like the preview of other content and has no submit action. It never calls the exporter:
     * it shows only the text the confirm step left in the locked page property, and consumes it once. A forged mount, a
     * mount from the URL query or a replay finds the property empty and opens nothing. The view screen resolves it
     * through its page method; it is not a header action.
     */
    public static function copyMarkdownForAiConfirmedAction(): Action
    {
        return Action::make('copyMarkdownForAiConfirmed')
            ->modalHeading(__('knowledge.export.heading'))
            ->modalDescription(__('knowledge.export.sensitive_preview_description'))
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitAction(false)
            ->extraModalFooterActions([self::copyMarkdownForAiClipboardAction()])
            ->modalCancelActionLabel(__('knowledge.export.close'))
            ->visible(static fn (): bool => static::canAccess())
            ->fillForm(static function ($livewire): array {
                abort_unless(static::canAccess(), 404);
                abort_unless($livewire instanceof ViewKnowledgeArticle, 404);

                $markdown = $livewire->sensitiveExportMarkdown;
                $livewire->sensitiveExportMarkdown = null;

                if (! is_string($markdown) || $markdown === '') {
                    throw new Halt;
                }

                return ['markdown' => $markdown];
            })
            ->schema([self::copyMarkdownForAiPreview()]);
    }

    /**
     * Whether the AI copy action of the record asks for the confirmation of the warning first.
     */
    private static function needsSensitiveWarning(Model $record): bool
    {
        return $record instanceof KnowledgeArticle && app(ArticleMarkdownExport::class)->isSensitiveContent($record);
    }

    /**
     * The read-only preview of the export text, one definition for both previews.
     */
    private static function copyMarkdownForAiPreview(): Textarea
    {
        return Textarea::make('markdown')
            ->label(__('knowledge.export.label'))
            ->readOnly()
            ->dehydrated(false)
            ->rows(16)
            ->extraInputAttributes([
                'style' => CopyToClipboardAction::MONOSPACE,
                'x-on:focus' => '$el.select()',
                'x-on:click' => '$el.select()',
                ...CopyToClipboardAction::sourceAttributes(),
            ]);
    }

    /**
     * The Kopírovat footer action of both previews.
     */
    private static function copyMarkdownForAiClipboardAction(): Action
    {
        return CopyToClipboardAction::make('copyMarkdownForAiToClipboard', __('knowledge.export.copy'), __('knowledge.export.copied'));
    }

    /**
     * The name of the client an article is linked to, as the dialogs of the share switch name it. An archived client
     * keeps its name; an article without a client has none.
     */
    protected static function sharingClientName(Model $record): string
    {
        if (! $record instanceof KnowledgeArticle || $record->client_id === null) {
            return '';
        }

        $name = Client::query()->withTrashed()->whereKey($record->client_id)->value('name');

        return is_string($name) ? $name : '';
    }

    /**
     * The archive action of a row and of the view header (KB-07, D-13): a confirmation first, then the one write path
     * of the archive. The step is reversible, so the confirmation is neutral and not a danger prompt. The caller
     * adds `iconButton()` for a row; the header shows the label.
     */
    public static function archiveAction(): Action
    {
        return Action::make('archive')
            ->label(__('knowledge.actions.archive'))
            ->tooltip(__('knowledge.actions.archive'))
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading(__('knowledge.actions.archive_heading'))
            // A shared article tells the Admin that the client stops seeing it (D-05).
            ->modalDescription(static fn (Model $record): string => $record instanceof KnowledgeArticle && $record->client_visible
                ? trans()->string('knowledge.sharing.archive_description')
                : trans()->string('knowledge.actions.archive_description'))
            ->modalSubmitActionLabel(__('knowledge.actions.archive'))
            ->modalIcon(Heroicon::OutlinedArchiveBox)
            ->successNotificationTitle(__('knowledge.notifications.archived'))
            ->visible(static fn (Model $record): bool => $record instanceof KnowledgeArticle && ! $record->trashed())
            ->action(static function (Model $record, Action $action): void {
                assert($record instanceof KnowledgeArticle);

                app(ArchiveArticle::class)->handle(static::actor(), $record);

                $action->success();
            });
    }

    /**
     * The restore action of a row and of the view header (KB-07, D-13): no confirmation, because nothing is lost, except
     * for an article that is still shared: its flag stays, so the client sees it again at once, and the dialog says so
     * (D-05), or says why the client still will not see it (SharingHiddenReason). The heading and the description are
     * null for an unshared article, so no dialog opens for it. It is offered for an archived article only. The caller
     * adds `iconButton()` for a row; the header shows the label.
     */
    public static function restoreAction(): Action
    {
        return Action::make('restore')
            ->label(__('knowledge.actions.restore'))
            ->tooltip(__('knowledge.actions.restore'))
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->requiresConfirmation(static fn (Model $record): bool => $record instanceof KnowledgeArticle && $record->client_visible)
            ->modalHeading(static fn (Model $record): ?string => $record instanceof KnowledgeArticle && $record->client_visible
                ? trans()->string('knowledge.sharing.restore_heading')
                : null)
            ->modalDescription(static function (Model $record): ?string {
                if (! $record instanceof KnowledgeArticle || ! $record->client_visible) {
                    return null;
                }

                $reason = SharingHiddenReason::of($record);

                return $reason === null
                    ? trans()->string('knowledge.sharing.restore_description')
                    : trans()->string('knowledge.sharing.restore_description_hidden', ['reason' => $reason->label()]);
            })
            ->modalSubmitActionLabel(__('knowledge.actions.restore'))
            ->modalIcon(Heroicon::OutlinedArrowUturnLeft)
            ->successNotificationTitle(__('knowledge.notifications.restored'))
            ->visible(static fn (Model $record): bool => $record instanceof KnowledgeArticle && $record->trashed())
            ->action(static function (Model $record, Action $action): void {
                assert($record instanceof KnowledgeArticle);

                try {
                    app(RestoreArticle::class)->handle(static::actor(), $record);
                } catch (RetrospectiveAlreadyLive $live) {
                    // A project has one live retrospective (D-15): nothing was restored, and the Admin is shown the live
                    // one instead of an error page.
                    Notification::make()
                        ->danger()
                        ->persistent()
                        ->title(trans()->string('knowledge.retrospectives.notifications.restore_refused_title'))
                        ->body(trans()->string('knowledge.retrospectives.notifications.restore_refused_body'))
                        ->actions([
                            Action::make('open_live')
                                ->label(trans()->string('knowledge.retrospectives.actions.open_live'))
                                ->url(RetrospectiveResource::getUrl('view', ['record' => $live->liveRetrospectiveId]))
                                ->button(),
                        ])
                        ->send();

                    $action->halt();

                    return;
                }

                $action->success();
            });
    }

    /**
     * The signed-in user behind a screen action; the Action authorises again inside itself.
     */
    protected static function actor(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new InvalidArgumentException('The knowledge screens need a signed-in user.');
        }

        return $user;
    }
}
