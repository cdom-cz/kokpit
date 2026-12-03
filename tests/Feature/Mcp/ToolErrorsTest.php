<?php

declare(strict_types=1);

use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Exceptions\InvalidRetrospectiveSection;
use App\Domain\Knowledge\Exceptions\SecretGuardRefused;
use App\Domain\Knowledge\Exceptions\SensitiveArticleNotExportable;
use App\Domain\Knowledge\Exceptions\StaleArticle;
use App\Domain\Knowledge\Guard\SecretFinding;
use App\Domain\Knowledge\Guard\SecretRule;
use App\Domain\Knowledge\Models\KnowledgeArticle;
use App\Mcp\Support\SensitiveContentRefused;
use App\Mcp\Support\ToolErrors;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Validation\ValidationException;
use Tests\Support\Canary;

/*
 * Error hygiene of the MCP tools (Phase 24, D-14, D-15, D-20): every exception a tool can meet is mapped by the one
 * mapper to a Czech text built from lang/cs, and the message of the exception, which may name a value, a table or a hidden
 * record, never reaches the answer. A reference that is missing, malformed, archived or forbidden gets the one not-found
 * text, so the answer is no oracle for what exists. A refusal of sensitive content gets the one fixed sensitive text
 * (owner decision of 2026-12-03), which names no field. An exception nobody mapped is reported and answered with the
 * general failure text. Helpers carry the prefix `toolErrors`, because Pest loads every test file into one namespace. The
 * canaries are runtime strings and every value is fictional.
 */

/**
 * The text of the error answer of an exception, after checking that it is an error and that it holds neither the message
 * of the exception nor any of the given values.
 *
 * @param  list<string>  $values
 */
function toolErrorsText(Throwable $e, array $values = []): string
{
    $response = ToolErrors::from($e);
    $text = (string) $response->content();

    expect($response->isError())->toBeTrue()
        ->and($text)->not->toBe('');

    // An empty message is contained in every text, so only a message that exists can be looked for.
    if ($e->getMessage() !== '') {
        expect(str_contains($text, $e->getMessage()))->toBeFalse('the answer must not hold the message of the exception');
    }

    foreach ($values as $value) {
        expect(str_contains($text, $value))->toBeFalse("the answer must not hold [{$value}]");
    }

    return $text;
}

/**
 * The Czech text of one finding line, the way the mapper builds it from the guard translations.
 */
function toolErrorsFinding(SecretRule $rule, int $line): string
{
    $label = __('knowledge.guard.rules.'.$rule->value);

    return $line > 0
        ? __('knowledge.guard.finding', ['rule' => $label, 'line' => $line])
        : __('knowledge.guard.finding_without_line', ['rule' => $label]);
}

it('answers a missing model with the one not-found text and never names its id', function (): void {
    $canary = Canary::canary('model');
    $e = (new ModelNotFoundException)->setModel(KnowledgeArticle::class, [$canary]);

    expect($e->getMessage())->toContain($canary)
        ->and(toolErrorsText($e, [$canary, KnowledgeArticle::class]))->toBe(__('api.errors.not_found'));
});

it('answers a refused authorisation with the not-found text, so a hidden record cannot be told from a missing one', function (): void {
    $canary = Canary::canary('authorise');

    expect(toolErrorsText(new AuthorizationException($canary), [$canary]))->toBe(__('api.errors.not_found'))
        ->and(toolErrorsText(new AuthorizationException, []))->toBe(__('api.errors.not_found'));
});

it('answers a refusal of sensitive content with the one sensitive text and no exception message', function (): void {
    $sensitive = __('mcp.errors.sensitive', ['action' => __('knowledge.export.action')]);

    expect(toolErrorsText(new SensitiveArticleNotExportable))->toBe($sensitive)
        ->and(toolErrorsText(new SensitiveContentRefused))->toBe($sensitive)
        ->and((string) ToolErrors::sensitive()->content())->toBe($sensitive)
        ->and(ToolErrors::sensitive()->isError())->toBeTrue()
        ->and($sensitive)->toContain('Kopírovat jako Markdown pro AI')
        ->and($sensitive)->not->toContain(':action')
        ->and(ToolErrors::notFound()->isError())->toBeTrue()
        ->and((string) ToolErrors::notFound()->content())->toBe(__('api.errors.not_found'));
});

it('answers a validation error with the Czech text of every field and no exception message', function (): void {
    $e = ValidationException::withMessages([
        'title' => ['Vyplňte název.'],
        'tags' => ['Příliš mnoho štítků.', 'Štítek je příliš dlouhý.'],
    ]);

    expect(toolErrorsText($e))->toBe(__('mcp.errors.invalid_input', ['errors' => 'title: Vyplňte název.; tags: Příliš mnoho štítků.; tags: Štítek je příliš dlouhý.']));
});

it('answers a failed article write with the write failure text and never names the SQL state', function (): void {
    $e = new ArticleWriteFailed('23514');

    expect($e->getMessage())->toContain('23514')
        ->and(toolErrorsText($e, ['23514']))->toBe(__('mcp.errors.write_failed'));
});

it('answers a refusal of the secret guard with the rule and line of every finding and no value', function (): void {
    $canary = Canary::canary('secret');
    $e = new SecretGuardRefused(
        [new SecretFinding(SecretRule::PemPrivateKey, 3), new SecretFinding(SecretRule::ScanFailed, 0)],
        hash('sha256', $canary),
    );

    $expected = __('mcp.errors.secret_guard', [
        'findings' => toolErrorsFinding(SecretRule::PemPrivateKey, 3).', '.toolErrorsFinding(SecretRule::ScanFailed, 0),
    ]);

    $text = toolErrorsText($e, [$canary, hash('sha256', $canary)]);

    expect($text)->toBe($expected)
        ->and($text)->toContain(__('knowledge.guard.rules.pem_private_key'))
        ->and($text)->toContain('3');
});

it('answers a refusal of the secret guard in an incident row with every finding of every field and no value', function (): void {
    $canary = Canary::canary('row');
    $e = new IncidentEntryGuardRefused(
        [
            'text' => [new SecretFinding(SecretRule::AwsAccessKey, 1)],
            'details' => [new SecretFinding(SecretRule::PasswordAssignment, 4)],
        ],
        hash('sha256', $canary),
    );

    $expected = __('mcp.errors.secret_guard', [
        'findings' => toolErrorsFinding(SecretRule::AwsAccessKey, 1).', '.toolErrorsFinding(SecretRule::PasswordAssignment, 4),
    ]);

    expect(toolErrorsText($e, [$canary, hash('sha256', $canary)]))->toBe($expected);
});

it('offers no way to confirm a finding over MCP in either guard answer', function (): void {
    $finding = new SecretFinding(SecretRule::HighEntropyString, 2);

    $article = toolErrorsText(new SecretGuardRefused([$finding], hash('sha256', 'x')));
    $row = toolErrorsText(new IncidentEntryGuardRefused(['text' => [$finding]], hash('sha256', 'x')));

    foreach ([$article, $row] as $text) {
        expect($text)->toContain('nelze nález potvrdit')
            ->and($text)->not->toContain('acknowledge')
            ->and($text)->not->toContain('Uložit i tak');
    }
});

it('answers a stale article with its current version and a redacted one with the redaction text', function (): void {
    expect(toolErrorsText(new StaleArticle(7)))->toBe(__('mcp.errors.stale', ['version' => 7]))
        ->and(toolErrorsText(new StaleArticle(7, true)))->toBe(__('mcp.errors.stale_redaction'))
        ->and(toolErrorsText(new StaleArticle(7, true)))->not->toContain('7');
});

it('answers an invalid retrospective section with the section and the Czech reason of each cause', function (string $reason): void {
    $e = new InvalidRetrospectiveSection('learned', $reason);

    expect(toolErrorsText($e))->toBe(__('mcp.errors.retrospective_section', [
        'section' => 'learned',
        'reason' => __('mcp.errors.retrospective_reasons.'.$reason),
    ]));
})->with([
    InvalidRetrospectiveSection::REASON_HEADING,
    InvalidRetrospectiveSection::REASON_FENCE,
    InvalidRetrospectiveSection::REASON_NUL,
]);

it('reports an exception nobody mapped and answers the general failure text without its message', function (): void {
    Exceptions::fake();

    $canary = Canary::canary('boom');
    $e = new RuntimeException($canary);

    expect(toolErrorsText($e, [$canary]))->toBe(__('mcp.errors.failed'));

    Exceptions::assertReported(static fn (RuntimeException $reported): bool => $reported->getMessage() === $canary);
});

it('reports a database error whose message holds the SQL and its bound values and answers without any of them', function (): void {
    Exceptions::fake();

    $canary = Canary::canary('query');
    $e = new QueryException('pgsql', 'select * from knowledge_articles where title = ?', [$canary], new Exception('SQLSTATE[23505]: duplicate '.$canary));

    expect($e->getMessage())->toContain($canary)
        ->and(toolErrorsText($e, [$canary, 'knowledge_articles', 'SQLSTATE']))->toBe(__('mcp.errors.failed'));

    Exceptions::assertReported(QueryException::class);
});

it('answers an error of the type system or of the language the same general failure text', function (): void {
    Exceptions::fake();

    $canary = Canary::canary('type');

    foreach ([new TypeError($canary), new InvalidArgumentException($canary), new DomainException($canary), new LogicException($canary)] as $e) {
        expect(toolErrorsText($e, [$canary]))->toBe(__('mcp.errors.failed'));
    }

    Exceptions::assertReportedCount(4);
});

it('does not report an exception it maps, so a refused request leaves no log line', function (): void {
    Exceptions::fake();

    toolErrorsText(new ModelNotFoundException);
    toolErrorsText(new AuthorizationException);
    toolErrorsText(new StaleArticle(2));
    toolErrorsText(new SensitiveArticleNotExportable);
    toolErrorsText(new SensitiveContentRefused);
    toolErrorsText(new ArticleWriteFailed('40001'));
    toolErrorsText(new InvalidRetrospectiveSection('description', 'nul'));
    toolErrorsText(ValidationException::withMessages(['title' => ['Vyplňte název.'], 'body' => ['Vyplňte text.']]));

    Exceptions::assertNothingReported();
});

it('builds every text of the mapper from lang/cs and never from an English fallback', function (): void {
    foreach (['not_found' => 'api.errors.not_found', 'failed' => 'mcp.errors.failed', 'write_failed' => 'mcp.errors.write_failed', 'stale_redaction' => 'mcp.errors.stale_redaction', 'sensitive' => 'mcp.errors.sensitive'] as $label => $key) {
        $text = __($key);

        expect([$label => $text])->not->toBe([$label => $key])
            ->and([$label => preg_match('/[áčďéěíňóřšťúůýž]/iu', $text)])->toBe([$label => 1]);
    }
});
