<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentResource\Pages;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Resources\IncidentResource;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentActionsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentCausesRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentFollowUpsRelationManager;
use App\Filament\Resources\IncidentResource\RelationManagers\IncidentTimelineRelationManager;
use App\Filament\Resources\KnowledgeArticleResource\Pages\ViewKnowledgeArticle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Livewire\Attributes\On;

/**
 * The hub of one incident, the post-mortem screen (INC-02; D-06): the metadata block on top, then one section for each
 * of the causes, the timeline, the actions taken and the follow-ups, each embedding its own table component with an
 * inline add, edit and delete, then the Markdown description, and below it the history and the images as tabs. The
 * sections are never tabs. The edit, archive and restore buttons and the Partner refusal are those of the reused article
 * page; the heading leads with the number.
 */
final class ViewIncident extends ViewKnowledgeArticle
{
    protected static string $resource = IncidentResource::class;

    /**
     * The post-mortem sections in the order of the hub: the key of the heading in `knowledge.incidents.sections.*` and
     * the manager embedded in it.
     *
     * @var array<string, class-string<RelationManager>>
     */
    private const array SECTIONS = [
        'causes' => IncidentCausesRelationManager::class,
        'timeline' => IncidentTimelineRelationManager::class,
        'actions' => IncidentActionsRelationManager::class,
        'follow_ups' => IncidentFollowUpsRelationManager::class,
    ];

    public function getTitle(): string
    {
        $record = $this->getRecord();
        assert($record instanceof KnowledgeArticle);

        return $record->incidentReference().' · '.$record->title;
    }

    /**
     * The layout of the hub (R-21-11-4, D-06): metadata, the four sections, the description, then the tabs of the
     * remaining relation managers.
     */
    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        $sections = [];

        foreach (self::SECTIONS as $key => $manager) {
            $sections[] = $this->sectionComponent($key, $manager);
        }

        return $schema
            ->record($this->getRecord())
            ->components([
                ...IncidentResource::metadataComponents(),
                ...$sections,
                ...IncidentResource::descriptionComponents(),
                $this->getRelationManagersContentComponent(),
            ]);
    }

    /**
     * Only the history and the images are tabs: the section managers are embedded in the hub itself, so they must not
     * render a second time below it.
     *
     * @return array<int|string, mixed>
     */
    #[Unexposed]
    public function getRelationManagers(): array
    {
        return array_filter(
            parent::getRelationManagers(),
            static fn (mixed $manager): bool => ! in_array($manager, self::SECTIONS, true),
        );
    }

    /**
     * A section manager marked the incident sensitive by an acknowledged finding: the metadata block shows it.
     */
    #[On('incident-hub-changed')]
    public function refreshIncident(): void
    {
        $this->getRecord()->refresh();
    }

    /**
     * One section of the hub holding its manager as its own Livewire component, built as the vendor tab builder builds
     * the component of a relation manager tab.
     *
     * @param  class-string<RelationManager>  $manager
     */
    private function sectionComponent(string $key, string $manager): Section
    {
        return Section::make(__('knowledge.incidents.sections.'.$key))
            ->columnSpanFull()
            ->schema(fn (): array => [
                Livewire::make($manager, [...$this->getRelationManagerLivewireData(), ...$manager::getDefaultProperties()])
                    ->key($manager),
            ]);
    }
}
