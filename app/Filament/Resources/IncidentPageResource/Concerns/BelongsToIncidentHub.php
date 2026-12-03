<?php

declare(strict_types=1);

namespace App\Filament\Resources\IncidentPageResource\Concerns;

use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Filament\Resources\IncidentResource;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Model;

/**
 * The breadcrumb of every screen of an incident sub-page (D-11): back to the list of incidents, back to the hub of the
 * incident the page belongs to, then the page itself and the screen. The resource of the sub-pages has no list of its
 * own, so the stock breadcrumb (which starts with the resource index) cannot be used and is replaced as a whole.
 *
 * The hub is the parent of the page read with archived rows included: a page of an archived incident stays reachable
 * by its URL and still leads back to its hub.
 */
trait BelongsToIncidentHub
{
    abstract public function getRecord(): Model;

    abstract public function getBreadcrumb(): ?string;

    /**
     * @return array<int|string, string>
     */
    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        $page = $this->getRecord();
        assert($page instanceof KnowledgeArticle);

        $breadcrumbs = [
            IncidentResource::getUrl('index') => trans()->string('knowledge.incidents.navigation_label'),
        ];

        $hub = $page->parent()->withTrashed()->first();

        if ($hub instanceof KnowledgeArticle) {
            $breadcrumbs[IncidentResource::getUrl('view', ['record' => $hub])] = trans()->string('knowledge.incident_pages.breadcrumb_hub', [
                'number' => (string) $hub->incidentReference(),
                'title' => $hub->title,
            ]);
        }

        // The page itself links to its own view screen, as the stock record breadcrumb does.
        $breadcrumbs[static::getResource()::getUrl('view', ['record' => $page])] = $page->title;

        $own = $this->getBreadcrumb();

        if ($own !== null) {
            $breadcrumbs[] = $own;
        }

        return $breadcrumbs;
    }
}
