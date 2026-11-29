<?php

declare(strict_types=1);

use App\Domain\Clients\Models\Client;
use App\Domain\Knowledge\Actions\ArticleInput;
use App\Domain\Knowledge\Actions\SaveArticle;
use App\Domain\Knowledge\Actions\SaveOutcome;
use App\Domain\Knowledge\Actions\SharingWithdrawal;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Domain\Shared\Auth\PartnerContext;
use App\Domain\Shared\Models\Activity;
use App\Filament\Resources\KnowledgeArticleResource\Pages\EditKnowledgeArticle;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\NotificationMailbox;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Canary;
use Tests\Support\KnowledgeFixtures;

/*
 * The automatic withdrawal of sharing (SHARE-01, SEC-04, D-04, D-06, PD-23-14): a shared article that becomes sensitive
 * or loses or changes its client stops being shared in the same write, whichever writer does it, the Admin is told once
 * and why, and every save that changes neither keeps the sharing. There is no kind cause (PD-23-1). Every name is
 * fictional. Helpers carry the prefix `sharingWithdrawal`, because Pest loads every test file into one namespace.
 */

/**
 * Runs the callback without the Partner scope, to read or change what the tests assert on.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function sharingWithdrawalSystem(Closure $callback): mixed
{
    return app(PartnerContext::class)->runAsSystem($callback);
}

/**
 * A client with a fictional name.
 */
function sharingWithdrawalClient(string $name = 'Example Client s.r.o.'): Client
{
    return sharingWithdrawalSystem(static fn (): Client => Client::factory()->create(['name' => $name]));
}

/**
 * The stored article row, archived ones included.
 */
function sharingWithdrawalRow(string $id): KnowledgeArticle
{
    return sharingWithdrawalSystem(static fn (): KnowledgeArticle => KnowledgeArticle::query()->withTrashed()->findOrFail($id));
}

/**
 * Every activity row of the article, oldest first.
 *
 * @return list<Activity>
 */
function sharingWithdrawalActivity(string $id): array
{
    return sharingWithdrawalSystem(static fn (): array => Activity::query()
        ->where('subject_id', $id)
        ->orderBy('created_at')
        ->orderBy('id')
        ->get()
        ->all());
}

/**
 * The edit screen of an article.
 */
function sharingWithdrawalPage(KnowledgeArticle $article): Testable
{
    return Livewire::test(EditKnowledgeArticle::class, ['record' => $article->getRouteKey()]);
}

/**
 * The notifications waiting for the browser, as title, body and status, read once (the mailbox is flushed).
 *
 * @return list<array{title: string, body: string, status: string, persistent: bool}>
 */
function sharingWithdrawalNotifications(): array
{
    app(NotificationMailbox::class)->flush();

    $component = new Notifications;
    $component->mount();
    $component->pullNotifications();

    return array_values(array_map(
        static fn ($notification): array => [
            'title' => (string) $notification->getTitle(),
            'body' => (string) $notification->getBody(),
            'status' => (string) $notification->getStatus(),
            'persistent' => $notification->getDuration() === 'persistent',
        ],
        $component->notifications->all(),
    ));
}

/**
 * The notifications that are withdrawal warnings.
 *
 * @param  list<array{title: string, body: string, status: string, persistent: bool}>  $all
 * @return list<array{title: string, body: string, status: string, persistent: bool}>
 */
function sharingWithdrawalWarnings(array $all): array
{
    return array_values(array_filter($all, static fn (array $row): bool => $row['title'] === 'Sdílení článku bylo ukončeno'));
}

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->admin = Canary::admin();
    $this->actingAs($this->admin);
    $this->save = app(SaveArticle::class);
    $this->client = sharingWithdrawalClient();
});

it('withdraws the sharing when a shared article is saved as sensitive, in the same write and without a database error', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example probe title zq7', 'body_md' => 'Example probe body zq7']);
    $known = count(sharingWithdrawalActivity($article->getKey()));

    $result = $this->save->update($this->admin, $article, ArticleInput::from('Example probe title zq7', 'Example probe body zq7', true), 1, (int) $article->redaction_no);

    $row = sharingWithdrawalRow($article->getKey());
    $rows = array_slice(sharingWithdrawalActivity($article->getKey()), $known);
    $json = (string) json_encode(array_map(static fn (Activity $activity): array => $activity->getAttributes(), $rows));

    expect($result->outcome)->toBe(SaveOutcome::SensitivityChanged)
        ->and($result->withdrawn)->toBe(SharingWithdrawal::Sensitive)
        ->and($row->sensitive)->toBeTrue()
        ->and($row->client_visible)->toBeFalse()
        ->and($row->client_id)->toBe($this->client->getKey())
        ->and($row->version_no)->toBe(1)
        ->and($rows)->toHaveCount(1)
        ->and($json)->toContain('client_visible')
        ->and($json)->toContain('sensitive')
        ->and($json)->not->toContain('Example probe title zq7')
        ->and($json)->not->toContain('Example probe body zq7');
});

it('warns once on the edit screen with the sensitive reason when a shared article is saved as sensitive', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example shared article', 'body_md' => 'Example shared body']);

    sharingWithdrawalPage($article)
        ->fillForm(['sensitive' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    $all = sharingWithdrawalNotifications();
    $warnings = sharingWithdrawalWarnings($all);
    $row = sharingWithdrawalRow($article->getKey());

    expect($row->sensitive)->toBeTrue()
        ->and($row->client_visible)->toBeFalse()
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0]['status'])->toBe('warning')
        ->and($warnings[0]['persistent'])->toBeTrue()
        ->and($warnings[0]['body'])->toBe('Článek je označený jako citlivý, citlivý článek nejde sdílet s klientem.')
        ->and($warnings[0]['body'])->not->toContain($this->client->name)
        ->and($warnings[0]['body'])->not->toContain('Example shared article')
        ->and($all)->toHaveCount(2)
        ->and(array_map(static fn (array $notice): string => $notice['title'], $all))->toContain('Sdílení článku bylo ukončeno');
});

it('sends no withdrawal warning for a save that keeps the article shared', function (): void {
    $article = KnowledgeFixtures::shared($this->client->getKey(), ['title' => 'Example shared article', 'body_md' => 'Example shared body']);

    sharingWithdrawalPage($article)
        ->fillForm(['body' => 'Example changed shared body'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(sharingWithdrawalWarnings(sharingWithdrawalNotifications()))->toBe([])
        ->and(sharingWithdrawalRow($article->getKey())->client_visible)->toBeTrue();
});
