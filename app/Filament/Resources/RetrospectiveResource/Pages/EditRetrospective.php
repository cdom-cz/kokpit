<?php

declare(strict_types=1);

namespace App\Filament\Resources\RetrospectiveResource\Pages;

use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Exceptions\InvalidRetrospectiveSection;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Knowledge\Support\RetrospectiveSections;
use App\Filament\Resources\KnowledgeArticleResource\Pages\EditKnowledgeArticle;
use App\Filament\Resources\RetrospectiveResource;
use Illuminate\Validation\ValidationException;

/**
 * The edit screen of a retrospective: four editors, one per fixed section, over the one stored body (RETRO-02, D-17).
 *
 * The page is the general article edit page with two hooks changed. The form state holds the title, the sensitive toggle
 * and the four texts `section_<key>`; `articleFormData()` fills them from the stored body with
 * {@see RetrospectiveSections::parse()} and `articleInput()` composes them back into one body with
 * {@see RetrospectiveSections::compose()}. The save itself is the inherited one, so it goes through
 * {@see SaveArticle::update()} with the locked starting version: versions, diff, restore,
 * the stale check, the secret guard and the images work on the composed body exactly as on any article.
 *
 * A section the composition refuses (a heading line of the fixed set, an unclosed code fence, a NUL byte) is a field
 * error under that section's editor and nothing is saved. The classification is not part of the screen, so a save never
 * changes the client or the project of the retrospective.
 */
final class EditRetrospective extends EditKnowledgeArticle
{
    protected static string $resource = RetrospectiveResource::class;

    /**
     * The form state of the opened retrospective: the title, the toggle and the four section texts.
     *
     * @return array<string, mixed>
     */
    protected function articleFormData(KnowledgeArticle $article): array
    {
        $data = [
            'title' => $article->title,
            'sensitive' => $article->sensitive,
        ];

        foreach (RetrospectiveSections::parse((string) $article->body_md) as $key => $text) {
            $data['section_'.$key] = $text;
        }

        return $data;
    }

    /**
     * The input of the save: the four texts composed into one body, no classification (the stored one stays).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException a field error under the section that cannot be composed, or under the longest section
     *                             when the body is over the limit
     */
    protected function articleInput(array $data): ArticleInput
    {
        $texts = RetrospectiveResource::sectionTexts($data);
        $body = $this->composedBody($texts);
        $sensitive = (bool) ($data['sensitive'] ?? false);

        try {
            return ArticleInput::from(
                $data['title'] ?? null,
                $body,
                $sensitive,
                clearSensitive: $this->loadedSensitive && ! $sensitive,
            );
        } catch (ValidationException $exception) {
            // The only error of the body here is its length: a NUL byte was refused by the composition already.
            if (array_key_exists('body', $exception->errors())) {
                throw $this->tooLong($texts);
            }

            throw $exception;
        }
    }

    /**
     * The composed body of the four texts.
     *
     * @param  array<string, string>  $texts
     *
     * @throws ValidationException
     */
    private function composedBody(array $texts): string
    {
        // Counted on the raw texts before anything is parsed, so an oversized text never reaches the parser.
        if (RetrospectiveResource::sectionsTooLong($texts)) {
            throw $this->tooLong($texts);
        }

        try {
            return RetrospectiveSections::compose($texts);
        } catch (InvalidRetrospectiveSection $invalid) {
            throw ValidationException::withMessages([
                'section_'.$invalid->section => RetrospectiveResource::sectionRefusal($invalid),
            ]);
        }
    }

    /**
     * @param  array<string, string>  $texts
     */
    private function tooLong(array $texts): ValidationException
    {
        return ValidationException::withMessages([
            'section_'.RetrospectiveResource::longestSection($texts) => trans()->string('knowledge.retrospectives.errors.too_long'),
        ]);
    }
}
