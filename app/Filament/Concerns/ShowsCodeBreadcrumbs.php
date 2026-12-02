<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Model;

/**
 * The record crumb of a resource record page shows the record's code (the task reference, the project key) instead
 * of its title, with optional parent crumbs in front of it. The page headings are not touched, only the breadcrumbs.
 *
 * It mirrors the stock record breadcrumb of Filament: the list crumb of the resource, then the record crumb linked
 * to its view screen (or its edit screen, or unlinked, by what the viewer may open), then the label of the screen.
 */
trait ShowsCodeBreadcrumbs
{
    abstract public function getRecord(): Model;

    abstract public function getBreadcrumb(): ?string;

    /**
     * The code shown as the record crumb.
     */
    abstract protected function breadcrumbCode(): string;

    /**
     * The crumbs between the list crumb and the record crumb.
     *
     * @return array<int|string, string>
     */
    protected function breadcrumbParents(): array
    {
        return [];
    }

    /**
     * One crumb, linked when it has a URL.
     *
     * @return array<int|string, string>
     */
    protected static function crumb(string $label, ?string $url): array
    {
        return $url === null ? [$label] : [$url => $label];
    }

    /**
     * @return array<int|string, string>
     */
    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        $resource = static::getResource();
        $record = $this->getRecord();

        $own = [];

        if ($record->exists) {
            if ($resource::hasPage('view') && $resource::canView($record)) {
                $own = [$this->getResourceUrl('view') => $this->breadcrumbCode()];
            } elseif ($resource::hasPage('edit') && $resource::canEdit($record)) {
                $own = [$this->getResourceUrl('edit') => $this->breadcrumbCode()];
            } else {
                $own = [$this->breadcrumbCode()];
            }
        }

        $screen = $this->getBreadcrumb();

        // Array spread keeps the URL keys and renumbers the integer ones, so an unlinked crumb never
        // overwrites another entry (the `+` operator would).
        return [
            ...$this->getResourceBreadcrumbs(),
            ...$this->breadcrumbParents(),
            ...$own,
            ...($screen === null ? [] : [$screen]),
        ];
    }
}
