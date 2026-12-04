<?php

declare(strict_types=1);

namespace App\Mcp\Support;

use App\Domain\Knowledge\Exceptions\ArticleWriteFailed;
use App\Domain\Knowledge\Exceptions\IncidentEntryGuardRefused;
use App\Domain\Knowledge\Exceptions\InvalidRetrospectiveSection;
use App\Domain\Knowledge\Exceptions\SecretGuardRefused;
use App\Domain\Knowledge\Exceptions\SensitiveArticleNotExportable;
use App\Domain\Knowledge\Exceptions\StaleArticle;
use App\Domain\Knowledge\Guard\SecretFinding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Response;
use Throwable;

/**
 * The one mapper of an exception to the Czech error of an MCP tool (Phase 24, D-20, D-14, PD-24-6).
 *
 * The message of an exception never reaches the response: it may name a value, a table or a hidden record. A missing,
 * malformed, archived or otherwise hidden reference gets the one not-found text, so the answer is no oracle for what
 * exists. Sensitive content named by id gets the one fixed sensitive text, which tells the user how to bring it into the
 * conversation from the panel. It is the single deliberate exception to "no oracle", by owner decision of 2026-12-03,
 * and it names no field or value. A field error is the Czech text of the Action or of lang/cs/validation.php. Anything
 * else is reported to the log and answered with a general failure text.
 */
final class ToolErrors
{
    public static function from(Throwable $e): Response
    {
        // Before the not-found branch: the exporter's refusal is an AuthorizationException too.
        if ($e instanceof SensitiveArticleNotExportable || $e instanceof SensitiveContentRefused) {
            return self::sensitive();
        }

        if ($e instanceof ModelNotFoundException || $e instanceof AuthorizationException) {
            return self::notFound();
        }

        if ($e instanceof ValidationException) {
            return Response::error(__('mcp.errors.invalid_input', ['errors' => self::fieldErrors($e)]));
        }

        if ($e instanceof SecretGuardRefused) {
            return self::guardRefused($e->findings);
        }

        if ($e instanceof IncidentEntryGuardRefused) {
            return self::guardRefused(array_merge(...array_values($e->findings)));
        }

        if ($e instanceof StaleArticle) {
            return Response::error($e->redactionChanged
                ? __('mcp.errors.stale_redaction')
                : __('mcp.errors.stale', ['version' => $e->currentVersion]));
        }

        if ($e instanceof InvalidRetrospectiveSection) {
            return Response::error(__('mcp.errors.retrospective_section', [
                'section' => $e->section,
                'reason' => __('mcp.errors.retrospective_reasons.'.$e->reason),
            ]));
        }

        if ($e instanceof ArticleWriteFailed) {
            return Response::error(__('mcp.errors.write_failed'));
        }

        report($e);

        return Response::error(__('mcp.errors.failed'));
    }

    /**
     * The answer for a reference that is unknown, malformed, archived or otherwise hidden (one text for all of them).
     * Sensitive content named by id is answered by {@see self::sensitive()} instead.
     */
    public static function notFound(): Response
    {
        return Response::error(__('api.errors.not_found'));
    }

    /**
     * The one fixed answer for sensitive content named by id: this client has no access, and the Admin can paste it into
     * the conversation after the confirmed copy in the panel. It quotes the label of that panel action and no field.
     */
    public static function sensitive(): Response
    {
        return Response::error(__('mcp.errors.sensitive', ['action' => __('knowledge.export.action')]));
    }

    /**
     * The answer for an article or hub id that did not resolve: the sensitive text when it names live sensitive content,
     * not found otherwise.
     */
    public static function hiddenArticle(mixed $id): Response
    {
        return app(ArticleReader::class)->sensitive($id) ? self::sensitive() : self::notFound();
    }

    /**
     * The refusal of the secret guard (D-15, D-20): the rule label and the line of every finding, never the matched
     * value, and no way to confirm the finding over MCP.
     *
     * @param  list<SecretFinding>  $findings
     */
    private static function guardRefused(array $findings): Response
    {
        $lines = [];

        foreach ($findings as $finding) {
            $rule = __('knowledge.guard.rules.'.$finding->rule->value);

            $lines[] = $finding->line > 0
                ? __('knowledge.guard.finding', ['rule' => $rule, 'line' => $finding->line])
                : __('knowledge.guard.finding_without_line', ['rule' => $rule]);
        }

        return Response::error(__('mcp.errors.secret_guard', ['findings' => implode(', ', $lines)]));
    }

    /**
     * The field errors as "field: message" joined by "; ".
     */
    private static function fieldErrors(ValidationException $e): string
    {
        $lines = [];

        foreach ($e->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $lines[] = $field.': '.$message;
            }
        }

        return implode('; ', $lines);
    }
}
