<?php

declare(strict_types=1);

use App\Mcp\Servers\KokpitServer;
use App\Mcp\Support\KokpitTool;

/*
 * The structure of the MCP layer (Phase 24, D-05, D-10, D-13, D-15, D-30, PD-24-1): the MCP code is a thin adapter over
 * the domain Actions of the panel, never a second way around them. The rules, each checked on the tokens of the PHP
 * sources under app/Mcp, so a comment or a string never counts:
 *
 * - every tool is a final class that extends KokpitTool and is listed in exactly one of the six ability registries, and
 *   every registry is listed in KokpitServer::REGISTRIES (the registry walk replaces the route group per ability);
 * - no file writes a model column itself, runs a raw table or statement call on the DB facade, removes a scope or reads
 *   archived rows, renders Markdown, or sets an acknowledge argument to true;
 * - every save of an article and every add or update of an incident row passes the acknowledge argument as false, so no
 *   secret finding is ever confirmed over MCP (D-15);
 * - the database column of the share flag appears nowhere, so no tool can read or change what a client sees (D-10);
 * - the one task comment call is internal and not an escalation, as literals (D-30);
 * - the server offers tools only, no resource and no prompt class (D-05).
 *
 * Each rule has a planted violation on a string that its scanner must report, and the scan of the real tree must find the
 * code it guards, so no rule passes vacuously. Helpers carry the prefix `mcpSeam`, because Pest loads every test file
 * into one namespace.
 */

/**
 * Every PHP file under app/Mcp, by path relative to the repository root, with its source.
 *
 * @return array<string, string>
 */
function mcpSeamFiles(): array
{
    /** @var array<string, string>|null $files */
    static $files = null;

    if ($files !== null) {
        return $files;
    }

    $files = [];
    $base = str_replace(DIRECTORY_SEPARATOR, '/', base_path()).'/';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Mcp'), FilesystemIterator::SKIP_DOTS)) as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }

        $relative = str_replace($base, '', str_replace(DIRECTORY_SEPARATOR, '/', $file->getPathname()));
        $files[$relative] = (string) file_get_contents($file->getPathname());
    }

    ksort($files);

    return $files;
}

/**
 * The code tokens of a PHP source: whitespace and comments dropped, strings kept whole as one token.
 *
 * @return list<array{text: string, line: int}>
 */
function mcpSeamTokens(string $source): array
{
    $tokens = [];

    foreach (token_get_all($source) as $token) {
        if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $tokens[] = is_array($token)
            ? ['text' => $token[1], 'line' => $token[2]]
            : ['text' => $token, 'line' => $tokens === [] ? 1 : $tokens[array_key_last($tokens)]['line']];
    }

    return $tokens;
}

/**
 * The last segment of a possibly qualified name: `\League\CommonMark\MarkdownConverter` is `MarkdownConverter`.
 */
function mcpSeamLastSegment(string $name): string
{
    $position = strrpos($name, '\\');

    return $position === false ? $name : substr($name, $position + 1);
}

/**
 * The writes of a model row in a PHP source: a `forceFill(`, `save(`, `delete(`, `forceDelete(`, `restore(`, `insert(`,
 * `insertOrIgnore(`, `upsert(` or `truncate(` call after `->`, `?->` or `::`. A domain Action is called instead; the
 * MCP layer writes no column itself (D-10).
 *
 * @return list<string> one `what (line N)` entry per write
 */
function mcpSeamModelWrites(string $source): array
{
    $methods = ['forcefill', 'save', 'delete', 'forcedelete', 'restore', 'insert', 'insertorignore', 'upsert', 'truncate'];
    $tokens = mcpSeamTokens($source);
    $found = [];

    foreach ($tokens as $i => $token) {
        if (! in_array($token['text'], ['->', '?->', '::'], true)) {
            continue;
        }

        $name = $tokens[$i + 1]['text'] ?? '';

        if (in_array(strtolower($name), $methods, true) && ($tokens[$i + 2]['text'] ?? '') === '(') {
            $found[] = $name.'( (line '.$tokens[$i + 1]['line'].')';
        }
    }

    return $found;
}

/**
 * The raw table or statement calls on the DB facade in a PHP source, qualified or not. `DB::transaction(` is no raw
 * query and is not reported.
 *
 * @return list<string> one `what (line N)` entry per call
 */
function mcpSeamRawDatabaseCalls(string $source): array
{
    $methods = ['table', 'raw', 'select', 'selectone', 'scalar', 'statement', 'unprepared', 'insert', 'update', 'delete', 'affectingstatement', 'cursor'];
    $tokens = mcpSeamTokens($source);
    $found = [];

    foreach ($tokens as $i => $token) {
        if (mcpSeamLastSegment($token['text']) !== 'DB' || ($tokens[$i + 1]['text'] ?? '') !== '::') {
            continue;
        }

        $name = $tokens[$i + 2]['text'] ?? '';

        if (in_array(strtolower($name), $methods, true) && ($tokens[$i + 3]['text'] ?? '') === '(') {
            $found[] = 'DB::'.$name.'( (line '.$token['line'].')';
        }
    }

    return $found;
}

/**
 * The reads around the scopes in a PHP source: a `withoutGlobalScope(`, `withoutGlobalScopes(`, `withTrashed(`,
 * `onlyTrashed(` or `runAsSystem(` call. The model's own scope hides a record of another owner and an archived one, and
 * the visibility base of the MCP reader hides a sensitive one; nothing under app/Mcp may lift either.
 *
 * @return list<string> one `what (line N)` entry per call
 */
function mcpSeamScopeEscapes(string $source): array
{
    $names = ['withoutglobalscope', 'withoutglobalscopes', 'withtrashed', 'onlytrashed', 'runassystem'];
    $tokens = mcpSeamTokens($source);
    $found = [];

    foreach ($tokens as $i => $token) {
        if (in_array(strtolower($token['text']), $names, true) && ($tokens[$i + 1]['text'] ?? '') === '(') {
            $found[] = $token['text'].'( (line '.$token['line'].')';
        }
    }

    return $found;
}

/**
 * The places of a PHP source that render Markdown: a `Str::markdown(` or `Str::inlineMarkdown(` call, a `->markdown(`
 * call, a CommonMark converter or the knowledge renderer named anywhere. The text of an article leaves the server as the
 * canonical Markdown export and never as HTML (D-07), and a plain text goes in through PlainTextToHtml.
 *
 * @return list<string> one `what (line N)` entry per place
 */
function mcpSeamMarkdownRenderers(string $source): array
{
    $tokens = mcpSeamTokens($source);
    $found = [];

    foreach ($tokens as $i => $token) {
        $text = $token['text'];
        $next = $tokens[$i + 1]['text'] ?? '';
        $afterNext = $tokens[$i + 2]['text'] ?? '';

        if (mcpSeamLastSegment($text) === 'Str' && $next === '::' && in_array(strtolower($afterNext), ['markdown', 'inlinemarkdown'], true) && ($tokens[$i + 3]['text'] ?? '') === '(') {
            $found[] = 'Str::'.$afterNext.'( (line '.$token['line'].')';
        }

        if (in_array($text, ['->', '?->'], true) && strtolower($next) === 'markdown' && $afterNext === '(') {
            $found[] = '->markdown( (line '.$token['line'].')';
        }

        if (in_array(mcpSeamLastSegment($text), ['CommonMarkConverter', 'GithubFlavoredMarkdownConverter', 'MarkdownConverter', 'KnowledgeMarkdown'], true)) {
            $found[] = mcpSeamLastSegment($text).' (line '.$token['line'].')';
        }
    }

    return $found;
}

/**
 * The acknowledge arguments set to true in a PHP source: a named argument `acknowledge: true` or an array entry
 * `'acknowledge' => true`.
 *
 * @return list<string> one `what (line N)` entry per place
 */
function mcpSeamAcknowledgeTrue(string $source): array
{
    $tokens = mcpSeamTokens($source);
    $found = [];

    foreach ($tokens as $i => $token) {
        $key = trim($token['text'], '\'"');
        $separator = $tokens[$i + 1]['text'] ?? '';
        $value = strtolower($tokens[$i + 2]['text'] ?? '');

        if ($key === 'acknowledge' && in_array($separator, [':', '=>'], true) && $value !== 'false') {
            $found[] = 'acknowledge set to '.$tokens[$i + 2]['text'].' (line '.$token['line'].')';
        }
    }

    return $found;
}

/**
 * The calls `app(Receiver::class)->method(...)` of a PHP source for the given receiver class names and methods, each
 * with the token texts of every argument (split at the commas of the top level, a trailing comma dropped).
 *
 * @param  list<string>  $receivers  class names, without a namespace
 * @param  list<string>  $methods  method names, lower case
 * @return list<array{receiver: string, method: string, line: int, args: list<list<string>>}>
 */
function mcpSeamCalls(string $source, array $receivers, array $methods): array
{
    $tokens = mcpSeamTokens($source);
    $calls = [];

    foreach ($tokens as $i => $token) {
        $receiver = mcpSeamLastSegment($token['text']);

        if (! in_array($receiver, $receivers, true)
            || ($tokens[$i + 1]['text'] ?? '') !== '::'
            || strtolower($tokens[$i + 2]['text'] ?? '') !== 'class'
            || ($tokens[$i + 3]['text'] ?? '') !== ')'
            || ($tokens[$i + 4]['text'] ?? '') !== '->'
            || ! in_array(strtolower($tokens[$i + 5]['text'] ?? ''), $methods, true)
            || ($tokens[$i + 6]['text'] ?? '') !== '(') {
            continue;
        }

        $args = [];
        $current = [];
        $depth = 1;

        for ($j = $i + 7, $count = count($tokens); $j < $count; $j++) {
            $text = $tokens[$j]['text'];

            if (in_array($text, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($text, [')', ']', '}'], true)) {
                $depth--;

                if ($depth === 0) {
                    break;
                }
            }

            if ($text === ',' && $depth === 1) {
                $args[] = $current;
                $current = [];

                continue;
            }

            $current[] = $text;
        }

        if ($current !== []) {
            $args[] = $current;
        }

        $calls[] = ['receiver' => $receiver, 'method' => strtolower($tokens[$i + 5]['text']), 'line' => $token['line'], 'args' => $args];
    }

    return $calls;
}

/**
 * Whether one argument is the named argument `name: value` with the literal value.
 *
 * @param  list<string>  $argument
 */
function mcpSeamIsNamed(array $argument, string $name, string $value): bool
{
    return count($argument) === 3
        && $argument[0] === $name
        && $argument[1] === ':'
        && strtolower($argument[2]) === $value;
}

/**
 * The saves of an article and the adds and updates of an incident row that do not pass the acknowledge argument as
 * false: a save passes `acknowledge: false` by name, a row Action passes it by name or as the last, literal `false`. A
 * use of such an Action in any other form than `app(Class::class)->method(` is reported too, because the scan cannot see
 * its arguments (the import line is no use).
 *
 * @return list<string>
 */
function mcpSeamAcknowledgeProblems(string $source): array
{
    $saves = ['SaveArticle'];
    $rows = ['ChangeIncidentCauses', 'ChangeIncidentTimeline', 'ChangeIncidentActions', 'ChangeIncidentFollowUps'];
    $problems = [];

    foreach (mcpSeamCalls($source, $saves, ['create', 'createofkind', 'update']) as $call) {
        $named = array_filter($call['args'], static fn (array $argument): bool => mcpSeamIsNamed($argument, 'acknowledge', 'false'));

        if ($named === []) {
            $problems[] = "{$call['receiver']}::{$call['method']} does not pass acknowledge: false (line {$call['line']})";
        }
    }

    foreach (mcpSeamCalls($source, $rows, ['add', 'update']) as $call) {
        $named = array_filter($call['args'], static fn (array $argument): bool => mcpSeamIsNamed($argument, 'acknowledge', 'false'));
        $last = $call['args'] === [] ? [] : $call['args'][array_key_last($call['args'])];

        if ($named === [] && ! (count($last) === 1 && strtolower($last[0]) === 'false')) {
            $problems[] = "{$call['receiver']}::{$call['method']} does not pass acknowledge as false (line {$call['line']})";
        }
    }

    $tokens = mcpSeamTokens($source);
    $known = array_map(
        static fn (array $call): int => $call['line'],
        [...mcpSeamCalls($source, [...$saves, ...$rows], ['create', 'createofkind', 'update', 'add', 'remove'])],
    );

    foreach ($tokens as $i => $token) {
        $name = mcpSeamLastSegment($token['text']);

        if (! in_array($name, [...$saves, ...$rows], true) || ($tokens[$i - 1]['text'] ?? '') === 'use') {
            continue;
        }

        if (! in_array($token['line'], $known, true)) {
            $problems[] = "{$name} is used other than as app({$name}::class)->method( (line {$token['line']})";
        }
    }

    return $problems;
}

/**
 * The places of a PHP source that name the database column of the share flag, in code, a string or a comment: what a
 * client sees is decided in the panel and by the domain, never by an MCP tool (D-10).
 *
 * @return list<int> the lines
 */
function mcpSeamShareFlagLines(string $source): array
{
    $lines = [];

    foreach (explode("\n", $source) as $index => $line) {
        if (str_contains($line, 'client_visible')) {
            $lines[] = $index + 1;
        }
    }

    return $lines;
}

/**
 * The task comment calls of a PHP source and what is wrong with each: a comment of the MCP server is internal and not an
 * escalation, passed as the literals `internal: true` and `escalation: false`, so it is never visible to a client and
 * never notifies one (D-30).
 *
 * @return array{calls: int, problems: list<string>}
 */
function mcpSeamCommentCalls(string $source): array
{
    $calls = mcpSeamCalls($source, ['AddTaskComment'], ['handle']);
    $problems = [];

    foreach ($calls as $call) {
        $internal = array_filter($call['args'], static fn (array $argument): bool => mcpSeamIsNamed($argument, 'internal', 'true'));
        $escalation = array_filter($call['args'], static fn (array $argument): bool => mcpSeamIsNamed($argument, 'escalation', 'false'));

        if ($internal === []) {
            $problems[] = "AddTaskComment::handle does not pass internal: true (line {$call['line']})";
        }

        if ($escalation === []) {
            $problems[] = "AddTaskComment::handle does not pass escalation: false (line {$call['line']})";
        }
    }

    return ['calls' => count($calls), 'problems' => $problems];
}

/**
 * The classes that extend the resource or the prompt base class of the MCP package: the server offers tools only.
 *
 * @return list<string> one `extends X (line N)` entry per class
 */
function mcpSeamNonToolPrimitives(string $source): array
{
    $tokens = mcpSeamTokens($source);
    $found = [];

    foreach ($tokens as $i => $token) {
        if (strtolower($token['text']) !== 'extends') {
            continue;
        }

        $parent = $tokens[$i + 1]['text'] ?? '';
        $known = $parent === 'Resource' || $parent === 'Prompt' || str_ends_with($parent, '\\Resource') || str_ends_with($parent, '\\Prompt');

        if ($known) {
            $found[] = 'extends '.$parent.' (line '.$token['line'].')';
        }
    }

    return $found;
}

/**
 * What is wrong with the tool classes: not final, not a subclass of KokpitTool, listed in no registry or in more than
 * one, or a class of a registry that is no tool class of the tree.
 *
 * @param  array<class-string, array{final: bool, tool: bool}>  $classes  the tool classes of the tree
 * @param  array<class-string, list<class-string>>  $registries  each registry with its CLASSES
 * @return list<string>
 */
function mcpSeamToolProblems(array $classes, array $registries): array
{
    $problems = [];
    $listed = [];

    foreach ($registries as $registry => $members) {
        foreach ($members as $member) {
            $listed[$member][] = $registry;
        }
    }

    foreach ($classes as $class => $facts) {
        if (! $facts['final']) {
            $problems[] = "{$class} is not final";
        }

        if (! $facts['tool']) {
            $problems[] = "{$class} does not extend KokpitTool";
        }

        $count = count($listed[$class] ?? []);

        if ($count !== 1) {
            $problems[] = "{$class} is listed in {$count} registries instead of one";
        }
    }

    foreach (array_keys($listed) as $member) {
        if (! array_key_exists($member, $classes)) {
            $problems[] = "{$member} is listed in a registry but is no tool class under app/Mcp/Tools";
        }
    }

    return $problems;
}

/**
 * The facts of every class file under app/Mcp/Tools that is not one of the registries, by class name.
 *
 * @return array<class-string, array{final: bool, tool: bool}>
 */
function mcpSeamToolClasses(): array
{
    $classes = [];

    foreach (array_keys(mcpSeamFiles()) as $path) {
        if (! str_starts_with($path, 'app/Mcp/Tools/')) {
            continue;
        }

        /** @var class-string $class */
        $class = 'App\\'.str_replace('/', '\\', substr($path, strlen('app/'), -strlen('.php')));

        if (in_array($class, KokpitServer::REGISTRIES, true)) {
            continue;
        }

        $reflection = new ReflectionClass($class);

        $classes[$class] = ['final' => $reflection->isFinal(), 'tool' => $reflection->isSubclassOf(KokpitTool::class)];
    }

    return $classes;
}

it('finds the MCP code, so no rule below passes on an empty tree', function (): void {
    $files = mcpSeamFiles();

    expect(count($files))->toBeGreaterThan(25)
        ->and($files)->toHaveKey('app/Mcp/Servers/KokpitServer.php')
        ->and($files)->toHaveKey('app/Mcp/Support/KokpitTool.php')
        ->and(count(array_filter(array_keys($files), static fn (string $path): bool => str_starts_with($path, 'app/Mcp/Tools/'))))->toBeGreaterThan(22);
});

it('makes every tool a final KokpitTool listed in exactly one registry, and every registry listed in the server', function (): void {
    $classes = mcpSeamToolClasses();
    $registries = [];

    foreach (KokpitServer::REGISTRIES as $registry) {
        $registries[$registry] = $registry::CLASSES;
    }

    expect($classes)->toHaveCount(22)
        ->and(KokpitServer::REGISTRIES)->toHaveCount(6)
        ->and(mcpSeamToolProblems($classes, $registries))->toBe([]);

    foreach (KokpitServer::REGISTRIES as $registry) {
        expect([$registry => (new ReflectionClass($registry))->isFinal()])->toBe([$registry => true]);
    }

    // A file that declares a registry constant is a registry, and so it must be listed in the server.
    foreach (mcpSeamFiles() as $path => $source) {
        if (! str_starts_with($path, 'app/Mcp/Tools/') || ! str_contains($source, 'const array CLASSES')) {
            continue;
        }

        $class = 'App\\'.str_replace('/', '\\', substr($path, strlen('app/'), -strlen('.php')));

        expect(in_array($class, KokpitServer::REGISTRIES, true))->toBeTrue("{$class} declares CLASSES but is not listed in KokpitServer::REGISTRIES");
    }
});

it('reports a tool that is not final, not a KokpitTool, unlisted, listed twice or a ghost of a registry', function (): void {
    $good = ['final' => true, 'tool' => true];

    expect(mcpSeamToolProblems(['A' => $good], ['R1' => ['A']]))->toBe([])
        ->and(mcpSeamToolProblems(['A' => ['final' => false, 'tool' => true]], ['R1' => ['A']]))->toBe(['A is not final'])
        ->and(mcpSeamToolProblems(['A' => ['final' => true, 'tool' => false]], ['R1' => ['A']]))->toBe(['A does not extend KokpitTool'])
        ->and(mcpSeamToolProblems(['A' => $good], ['R1' => []]))->toBe(['A is listed in 0 registries instead of one'])
        ->and(mcpSeamToolProblems(['A' => $good], ['R1' => ['A'], 'R2' => ['A']]))->toBe(['A is listed in 2 registries instead of one'])
        ->and(mcpSeamToolProblems(['A' => $good], ['R1' => ['A', 'Ghost']]))->toBe(['Ghost is listed in a registry but is no tool class under app/Mcp/Tools']);
});

it('writes no model column in the MCP code', function (): void {
    $found = [];

    foreach (mcpSeamFiles() as $path => $source) {
        foreach (mcpSeamModelWrites($source) as $place) {
            $found[] = $path.': '.$place;
        }
    }

    expect($found)->toBe([]);
});

it('reports a column write after an arrow or a double colon and ignores comments, strings and a read', function (): void {
    $violations = <<<'PHP'
        <?php

        $article->forceFill(['title' => $title]);
        $article->save();
        $row?->delete();
        Model::forceDelete($id);
        $query->insert([]);
        $query->upsert([], []);
        PHP;
    $clean = <<<'PHP'
        <?php

        // $article->save() and ->delete() in a comment
        $a = '->save(';
        $b = $article->saveQuietly;
        $c = $request->validate([]);
        $d = $query->where('id', 1)->first();
        PHP;

    expect(mcpSeamModelWrites($violations))->toHaveCount(6)
        ->and(mcpSeamModelWrites($clean))->toBe([]);
});

it('runs no raw table or statement call on the DB facade in the MCP code', function (): void {
    $found = [];
    $transactions = 0;

    foreach (mcpSeamFiles() as $path => $source) {
        foreach (mcpSeamRawDatabaseCalls($source) as $place) {
            $found[] = $path.': '.$place;
        }

        $transactions += substr_count($source, 'DB::transaction(');
    }

    // The scan lets a transaction through and sees it, so the allowance is not a blind spot.
    expect($found)->toBe([])
        ->and($transactions)->toBeGreaterThan(0);
});

it('reports a raw table or statement call, qualified or not, and lets a transaction and a comment through', function (): void {
    $violations = <<<'PHP'
        <?php

        $a = DB::table('clients')->get();
        $b = \Illuminate\Support\Facades\DB::select('select 1');
        $c = DB::statement('drop table x');
        $d = DB::unprepared('x');
        PHP;
    $clean = <<<'PHP'
        <?php

        // DB::table('x') in a comment
        $a = 'DB::select(';
        $b = DB::transaction(static fn () => 1);
        PHP;

    expect(mcpSeamRawDatabaseCalls($violations))->toHaveCount(4)
        ->and(mcpSeamRawDatabaseCalls($clean))->toBe([]);
});

it('removes no scope and reads no archived row in the MCP code', function (): void {
    $found = [];

    foreach (mcpSeamFiles() as $path => $source) {
        foreach (mcpSeamScopeEscapes($source) as $place) {
            $found[] = $path.': '.$place;
        }
    }

    expect($found)->toBe([]);
});

it('reports a scope removal, an archived-row read and a system run, and ignores comments and strings', function (): void {
    $violations = <<<'PHP'
        <?php

        $a = Project::query()->withoutGlobalScopes()->get();
        $b = Project::query()->withoutGlobalScope(PartnerScope::class)->get();
        $c = KnowledgeArticle::query()->withTrashed()->find($id);
        $d = KnowledgeArticle::query()->onlyTrashed()->get();
        $e = app(PartnerContext::class)->runAsSystem(static fn () => 1);
        PHP;
    $clean = <<<'PHP'
        <?php

        // ->withTrashed() in a comment
        $a = 'withoutGlobalScopes(';
        $b = $query->whereNull('deleted_at');
        PHP;

    expect(mcpSeamScopeEscapes($violations))->toHaveCount(5)
        ->and(mcpSeamScopeEscapes($clean))->toBe([]);
});

it('renders no Markdown in the MCP code', function (): void {
    $found = [];

    foreach (mcpSeamFiles() as $path => $source) {
        foreach (mcpSeamMarkdownRenderers($source) as $place) {
            $found[] = $path.': '.$place;
        }
    }

    expect($found)->toBe([]);
});

it('reports a Markdown call, a method call, a converter and the knowledge renderer, and ignores comments and strings', function (): void {
    $violations = <<<'PHP'
        <?php

        $a = Str::markdown($text);
        $b = \Illuminate\Support\Str::inlineMarkdown($text);
        $c = $string->markdown();
        $d = new CommonMarkConverter;
        $e = app(KnowledgeMarkdown::class)->html($text);
        PHP;
    $clean = <<<'PHP'
        <?php

        // Str::markdown($text) and new MarkdownConverter in a comment
        $a = 'Str::markdown(';
        $b = $text->markdown_view;
        PHP;

    expect(mcpSeamMarkdownRenderers($violations))->toHaveCount(5)
        ->and(mcpSeamMarkdownRenderers($clean))->toBe([]);
});

it('never sets an acknowledge argument to anything but false in the MCP code', function (): void {
    $found = [];

    foreach (mcpSeamFiles() as $path => $source) {
        foreach (mcpSeamAcknowledgeTrue($source) as $place) {
            $found[] = $path.': '.$place;
        }
    }

    expect($found)->toBe([]);
});

it('reports an acknowledge argument set to true, by name or as an array entry, and lets false and a comment through', function (): void {
    $violations = <<<'PHP'
        <?php

        $a = $save->update($actor, $article, $input, 1, 0, acknowledge: true);
        $b = $save->update($actor, $article, $input, 1, 0, acknowledge: $flag);
        $c = ['acknowledge' => true];
        PHP;
    $clean = <<<'PHP'
        <?php

        // acknowledge: true in a comment
        $a = $save->update($actor, $article, $input, 1, 0, acknowledge: false);
        $b = ['acknowledge' => false];
        $c = 'acknowledge: true';
        PHP;

    expect(mcpSeamAcknowledgeTrue($violations))->toHaveCount(3)
        ->and(mcpSeamAcknowledgeTrue($clean))->toBe([]);
});

it('passes acknowledge as false in every save of an article and every add or update of an incident row', function (): void {
    $found = [];
    $saves = 0;
    $rows = 0;

    foreach (mcpSeamFiles() as $path => $source) {
        foreach (mcpSeamAcknowledgeProblems($source) as $problem) {
            $found[] = $path.': '.$problem;
        }

        $saves += count(mcpSeamCalls($source, ['SaveArticle'], ['create', 'createofkind', 'update']));
        $rows += count(mcpSeamCalls($source, ['ChangeIncidentCauses', 'ChangeIncidentTimeline', 'ChangeIncidentActions', 'ChangeIncidentFollowUps'], ['add', 'update']));
    }

    // The scan sees the saves of create_article, create_incident, update_article and add_incident_page and the eight row
    // calls of the shared row helper, so the rule guards real code.
    expect($found)->toBe([])
        ->and($saves)->toBeGreaterThanOrEqual(4)
        ->and($rows)->toBeGreaterThanOrEqual(8);
});

it('reports a save or a row call without acknowledge false, with true, with a variable or built in another way', function (): void {
    $violations = <<<'PHP'
        <?php

        use App\Domain\Knowledge\Actions\SaveArticle;

        $a = app(SaveArticle::class)->create($actor, $input);
        $b = app(SaveArticle::class)->createOfKind($actor, $kind, $input, acknowledge: true);
        $c = app(SaveArticle::class)->update($actor, $article, $input, 1, 0, acknowledge: $flag);
        $d = app(ChangeIncidentCauses::class)->add($actor, $hub, 'hypothesis', 'x');
        $e = app(ChangeIncidentTimeline::class)->update($actor, $hub, $id, $at, 'x', true);
        $f = app(ChangeIncidentActions::class)->add($actor, $hub, 'x', null, $acknowledge);
        $g = new SaveArticle;
        PHP;
    $clean = <<<'PHP'
        <?php

        use App\Domain\Knowledge\Actions\SaveArticle;

        $a = app(SaveArticle::class)->create($actor, $input, acknowledge: false);
        $b = app(SaveArticle::class)->update(
            $actor,
            $article,
            $input,
            1,
            0,
            acknowledge: false,
        );
        $c = app(ChangeIncidentCauses::class)->add($actor, $hub, $row['state'] ?? null, $row['text'] ?? null, false);
        $d = app(ChangeIncidentFollowUps::class)->update($actor, $hub, $id, $title, null, $due, $status, false);
        $e = app(ChangeIncidentActions::class)->remove($actor, $hub, $id);
        PHP;

    expect(mcpSeamAcknowledgeProblems($violations))->toHaveCount(7)
        ->and(mcpSeamAcknowledgeProblems($clean))->toBe([]);
});

it('names the database column of the share flag nowhere in the MCP code', function (): void {
    $found = [];

    foreach (mcpSeamFiles() as $path => $source) {
        foreach (mcpSeamShareFlagLines($source) as $line) {
            $found[] = $path.':'.$line;
        }
    }

    expect($found)->toBe([]);
});

it('reports the share flag column in code, a string and a comment', function (): void {
    $violation = "<?php\n\n\$a = \$article->client_visible;\n\$b = ['client_visible' => true];\n// client_visible in a comment\n";
    $clean = "<?php\n\n\$a = \$article->title;\n";

    expect(mcpSeamShareFlagLines($violation))->toBe([3, 4, 5])
        ->and(mcpSeamShareFlagLines($clean))->toBe([]);
});

it('writes the one task comment internal and not an escalation, as literals', function (): void {
    $calls = 0;
    $found = [];

    foreach (mcpSeamFiles() as $path => $source) {
        $result = mcpSeamCommentCalls($source);
        $calls += $result['calls'];

        foreach ($result['problems'] as $problem) {
            $found[] = $path.': '.$problem;
        }
    }

    expect($calls)->toBe(1)
        ->and($found)->toBe([]);
});

it('reports a task comment call that is visible, an escalation or passes the flags in another form', function (): void {
    $violations = <<<'PHP'
        <?php

        $a = app(AddTaskComment::class)->handle($actor, $task, $body);
        $b = app(AddTaskComment::class)->handle($actor, $task, $body, internal: false, escalation: false);
        $c = app(AddTaskComment::class)->handle($actor, $task, $body, internal: true, escalation: true);
        $d = app(AddTaskComment::class)->handle($actor, $task, $body, true, false);
        $e = app(AddTaskComment::class)->handle($actor, $task, $body, internal: $internal, escalation: false);
        PHP;
    $clean = <<<'PHP'
        <?php

        $a = app(AddTaskComment::class)->handle($actor, $task, PlainTextToHtml::convert($body), internal: true, escalation: false);
        PHP;

    $bad = mcpSeamCommentCalls($violations);
    $good = mcpSeamCommentCalls($clean);

    expect($bad['calls'])->toBe(5)
        ->and($bad['problems'])->toHaveCount(7)
        ->and($good)->toBe(['calls' => 1, 'problems' => []]);
});

it('offers tools only, with no resource and no prompt class', function (): void {
    $found = [];

    foreach (mcpSeamFiles() as $path => $source) {
        foreach (mcpSeamNonToolPrimitives($source) as $place) {
            $found[] = $path.': '.$place;
        }
    }

    expect($found)->toBe([]);
});

it('reports a class that extends the resource or the prompt base class', function (): void {
    $violations = "<?php\n\nfinal class A extends Resource {}\nfinal class B extends \\Laravel\\Mcp\\Server\\Prompt {}\n";
    $clean = "<?php\n\nfinal class A extends Tool {}\nfinal class B extends KokpitTool {}\n";

    expect(mcpSeamNonToolPrimitives($violations))->toHaveCount(2)
        ->and(mcpSeamNonToolPrimitives($clean))->toBe([]);
});
