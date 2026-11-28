<?php

declare(strict_types=1);

/*
 * The article screens stay reusable (R-21-02-2, R-21-02-3, R-21-02-6): the view, edit, versions, version and compare
 * pages and the version actions concern are the machinery of every knowledge resource (incident, incident page,
 * retrospective), so none of them may name KnowledgeArticleResource in code outside the `$resource` declaration, none
 * may be final, and the versions page must not hard-code the route names of its sibling pages. The scans work on PHP
 * tokens, like tests/Arch/KnowledgeSeamTest.php, so a comment or a string never counts. Each rule has a self-check on
 * an inline fixture that must be reported, so no rule passes vacuously, and the scan of the real files must find what it
 * guards where it lives.
 */

/**
 * The reusable pages and the concern their version screens share, by path relative to the repository root.
 */
const KNOWLEDGE_PAGE_REUSE_PAGES = [
    'app/Filament/Resources/KnowledgeArticleResource/Pages/ViewKnowledgeArticle.php',
    'app/Filament/Resources/KnowledgeArticleResource/Pages/EditKnowledgeArticle.php',
    'app/Filament/Resources/KnowledgeArticleResource/Pages/ListArticleVersions.php',
    'app/Filament/Resources/KnowledgeArticleResource/Pages/ViewArticleVersion.php',
    'app/Filament/Resources/KnowledgeArticleResource/Pages/CompareArticleVersions.php',
];

/**
 * The version actions concern, scanned for the hard-coded resource only (it is a trait, so it has no class modifier).
 */
const KNOWLEDGE_PAGE_REUSE_CONCERN = 'app/Filament/Resources/KnowledgeArticleResource/Concerns/ManagesVersionActions.php';

/**
 * The page that lists the versions: the only one that resolves the route names of two sibling pages.
 */
const KNOWLEDGE_PAGE_REUSE_VERSIONS_PAGE = 'app/Filament/Resources/KnowledgeArticleResource/Pages/ListArticleVersions.php';

/**
 * The source of one file by path relative to the repository root.
 */
function knowledgePageReuseSource(string $relative): string
{
    $source = file_get_contents(base_path($relative));

    expect($source)->toBeString()->not->toBe('', $relative.' is missing or empty');

    return (string) $source;
}

/**
 * The code tokens of a PHP source: whitespace and comments dropped, strings kept whole as one token.
 *
 * @return list<array{text: string, line: int}>
 */
function knowledgePageReuseTokens(string $source): array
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
 * The last segment of a possibly qualified name: `\App\Filament\Resources\KnowledgeArticleResource` is
 * `KnowledgeArticleResource`.
 */
function knowledgePageReuseLastSegment(string $name): string
{
    $position = strrpos($name, '\\');

    return $position === false ? $name : substr($name, $position + 1);
}

/**
 * The lines that declare the `$resource` property of a page.
 *
 * @return list<int>
 */
function knowledgePageReuseDeclarationLines(string $source): array
{
    $lines = [];

    foreach (knowledgePageReuseTokens($source) as $token) {
        if ($token['text'] === '$resource') {
            $lines[] = $token['line'];
        }
    }

    return $lines;
}

/**
 * The places of a PHP source that call something on KnowledgeArticleResource (`KnowledgeArticleResource::`), apart from
 * the lines of the `$resource` declaration, which is where a page names its own resource.
 *
 * @return list<string> one `KnowledgeArticleResource:: (line N)` entry per place
 */
function knowledgePageReuseHardCodedResource(string $source): array
{
    $tokens = knowledgePageReuseTokens($source);
    $declared = knowledgePageReuseDeclarationLines($source);
    $found = [];

    foreach ($tokens as $i => $token) {
        if (knowledgePageReuseLastSegment($token['text']) !== 'KnowledgeArticleResource' || ($tokens[$i + 1]['text'] ?? '') !== '::') {
            continue;
        }

        if (in_array($token['line'], $declared, true)) {
            continue;
        }

        $found[] = 'KnowledgeArticleResource:: (line '.$token['line'].')';
    }

    return $found;
}

/**
 * The classes of a PHP source that carry the `final` modifier (also as `final readonly class`).
 *
 * @return list<string> one `final class (line N)` entry per class
 */
function knowledgePageReuseFinalClasses(string $source): array
{
    $tokens = knowledgePageReuseTokens($source);
    $found = [];

    foreach ($tokens as $i => $token) {
        if (strtolower($token['text']) !== 'final') {
            continue;
        }

        $next = strtolower($tokens[$i + 1]['text'] ?? '');
        $afterNext = strtolower($tokens[$i + 2]['text'] ?? '');

        if ($next === 'class' || ($next === 'readonly' && $afterNext === 'class')) {
            $found[] = 'final class (line '.$token['line'].')';
        }
    }

    return $found;
}

/**
 * The places of a PHP source that read the route name of the compare or the version page straight from its class
 * (`CompareArticleVersions::getRouteName`, `ViewArticleVersion::getRouteName`), which would pin the route to the
 * general article resource.
 *
 * @return list<string> one `Name::getRouteName (line N)` entry per place
 */
function knowledgePageReuseSiblingRouteNames(string $source): array
{
    $tokens = knowledgePageReuseTokens($source);
    $found = [];

    foreach ($tokens as $i => $token) {
        $name = knowledgePageReuseLastSegment($token['text']);

        if (! in_array($name, ['CompareArticleVersions', 'ViewArticleVersion'], true)) {
            continue;
        }

        if (($tokens[$i + 1]['text'] ?? '') === '::' && strtolower($tokens[$i + 2]['text'] ?? '') === 'getroutename') {
            $found[] = $name.'::getRouteName (line '.$token['line'].')';
        }
    }

    return $found;
}

it('names KnowledgeArticleResource in no reusable page or version concern outside the resource declaration', function (): void {
    $found = [];

    foreach ([...KNOWLEDGE_PAGE_REUSE_PAGES, KNOWLEDGE_PAGE_REUSE_CONCERN] as $path) {
        $source = knowledgePageReuseSource($path);

        foreach (knowledgePageReuseHardCodedResource($source) as $place) {
            $found[] = $path.': '.$place;
        }
    }

    expect($found)->toBe([]);

    // The scan sees the declaration where it lives: each page names its own resource there, and only there.
    foreach (KNOWLEDGE_PAGE_REUSE_PAGES as $path) {
        expect(knowledgePageReuseDeclarationLines(knowledgePageReuseSource($path)))->not->toBe([], $path.' declares no $resource');
    }
});

it('reports a hard-coded resource call, and ignores the declaration, a comment and a string', function (): void {
    $violations = <<<'PHP'
        <?php

        class Page
        {
            protected static string $resource = KnowledgeArticleResource::class;

            public function mount(): void
            {
                abort_unless(KnowledgeArticleResource::canAccess(), 403);
                $url = \App\Filament\Resources\KnowledgeArticleResource::getUrl('view');
            }
        }
        PHP;
    $clean = <<<'PHP'
        <?php

        class Page
        {
            protected static string $resource = KnowledgeArticleResource::class;

            // KnowledgeArticleResource::canAccess() in a comment
            /** KnowledgeArticleResource::getUrl() in a docblock */
            public function mount(): void
            {
                abort_unless(static::getResource()::canAccess(), 403);
                $text = 'KnowledgeArticleResource::getUrl';
            }
        }
        PHP;

    expect(knowledgePageReuseHardCodedResource($violations))->toHaveCount(2)
        ->and(knowledgePageReuseHardCodedResource($clean))->toBe([])
        ->and(knowledgePageReuseDeclarationLines($clean))->toBe([5]);
});

it('keeps every reusable page open to a subclass: none is final', function (): void {
    $found = [];

    foreach (KNOWLEDGE_PAGE_REUSE_PAGES as $path) {
        foreach (knowledgePageReuseFinalClasses(knowledgePageReuseSource($path)) as $place) {
            $found[] = $path.': '.$place;
        }
    }

    expect($found)->toBe([]);
});

it('reports a final class, a final readonly class and ignores a final method, a comment and a string', function (): void {
    $violations = "<?php\n\nfinal class A {}\n\nfinal readonly class B {}\n";
    $clean = <<<'PHP'
        <?php

        // final class Commented {}
        class C
        {
            final public function stay(): string
            {
                return 'final class';
            }
        }
        abstract class D {}
        PHP;

    expect(knowledgePageReuseFinalClasses($violations))->toHaveCount(2)
        ->and(knowledgePageReuseFinalClasses($clean))->toBe([]);
});

it('resolves the sibling route names of the versions page through the resource, not from page classes', function (): void {
    $source = knowledgePageReuseSource(KNOWLEDGE_PAGE_REUSE_VERSIONS_PAGE);

    expect(knowledgePageReuseSiblingRouteNames($source))->toBe([])
        // The scan sees the page where it lives: it resolves the siblings through the registration of its resource.
        ->and($source)->toContain('function siblingPageRouteName')
        ->and($source)->toContain('getPages()');
});

it('reports a sibling route name read from a page class, and ignores a comment and a string', function (): void {
    $violations = <<<'PHP'
        <?php

        return [
            CompareArticleVersions::getRouteName(),
            \App\Filament\Resources\KnowledgeArticleResource\Pages\ViewArticleVersion::getRouteName(),
        ];
        PHP;
    $clean = <<<'PHP'
        <?php

        // CompareArticleVersions::getRouteName() in a comment
        $names = [static::siblingPageRouteName('compare'), 'ViewArticleVersion::getRouteName'];
        $own = self::getRouteName();
        PHP;

    expect(knowledgePageReuseSiblingRouteNames($violations))->toHaveCount(2)
        ->and(knowledgePageReuseSiblingRouteNames($clean))->toBe([]);
});
