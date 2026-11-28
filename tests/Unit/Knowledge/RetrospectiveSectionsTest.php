<?php

declare(strict_types=1);

use App\Domain\Knowledge\Exceptions\InvalidRetrospectiveSection;
use App\Domain\Knowledge\Support\MarkdownNormaliser;
use App\Domain\Knowledge\Support\RetrospectiveSections;

/*
 * RetrospectiveSections turns the four editor fields of a retrospective into one Markdown body with fixed level-2
 * headings and back (D-17, RETRO-02). It is a pure class, so the unit tests run without the application. Every text is
 * fictional; fixtures with trailing spaces or odd line endings are double-quoted strings with escapes.
 */

/**
 * Four fictional section texts that hold a list, a table, a closed fenced code block and a level-3 heading.
 *
 * @return array<string, string>
 */
function retrospectiveSectionsTexts(): array
{
    return [
        'description' => "Short summary of the work.\n\n- first output\n- second output",
        'went_well' => "### Delivery\n\n| Item | Result |\n| --- | --- |\n| Build | Done |\n\nThe release went out on time.",
        'learned' => "Run the check early.\n\n```php\n\$total = 1;\n```\n\nThen look at the result.",
        'do_better' => "1. Write the plan down.\n2. Review it with the client.",
    ];
}

/**
 * The refusal a call raises, or null when it composes.
 *
 * @param  array<string, string>  $sections
 */
function retrospectiveSectionsRefusal(array $sections): ?InvalidRetrospectiveSection
{
    try {
        RetrospectiveSections::compose($sections);
    } catch (InvalidRetrospectiveSection $refusal) {
        return $refusal;
    }

    return null;
}

it('composes four empty texts into the four headings only', function (): void {
    expect(RetrospectiveSections::compose([]))
        ->toBe("## Popis a výstup\n\n## Co se povedlo\n\n## Co jsme se naučili\n\n## Co udělat lépe");
});

it('writes the headings in key order with a blank line before each text and between the sections', function (): void {
    $body = RetrospectiveSections::compose([
        'do_better' => 'Fourth.',
        'description' => 'First.',
        'learned' => 'Third.',
        'went_well' => 'Second.',
    ]);

    expect($body)->toBe(
        "## Popis a výstup\n\nFirst.\n\n## Co se povedlo\n\nSecond.\n\n## Co jsme se naučili\n\nThird.\n\n## Co udělat lépe\n\nFourth.",
    );
});

it('drops trailing blank lines and trailing spaces of every text and writes LF endings', function (): void {
    $body = RetrospectiveSections::compose([
        'description' => "First line.  \r\nSecond line.   \r\n\r\n\r\n",
        'went_well' => "\n\n  Indented start.  \t\n",
    ]);

    expect($body)->toBe(
        "## Popis a výstup\n\nFirst line.  \nSecond line.\n\n## Co se povedlo\n\n  Indented start.\n\n## Co jsme se naučili\n\n## Co udělat lépe",
    );
});

it('parses a composed body back into the same four texts', function (): void {
    $texts = retrospectiveSectionsTexts();

    expect(RetrospectiveSections::parse(RetrospectiveSections::compose($texts)))->toBe($texts);
});

it('returns the texts without trailing blank lines and trailing spaces after a round trip', function (): void {
    $parsed = RetrospectiveSections::parse(RetrospectiveSections::compose([
        'description' => "Alpha.  \n\n\n",
        'went_well' => "Beta.\t\n",
        'learned' => '',
        'do_better' => "Delta.\n \n",
    ]));

    expect($parsed)->toBe(['description' => 'Alpha.', 'went_well' => 'Beta.', 'learned' => '', 'do_better' => 'Delta.']);
});

it('parses the normalised composed body into the same texts', function (): void {
    $body = RetrospectiveSections::compose(retrospectiveSectionsTexts());

    expect(RetrospectiveSections::parse((new MarkdownNormaliser)->normalise($body)))
        ->toBe(RetrospectiveSections::parse($body))
        ->and((new MarkdownNormaliser)->normalise($body))->toBe($body);
});

it('refuses a section with a line equal to a fixed heading and names that section', function (): void {
    foreach (['## Co se povedlo', "Before.\n## Popis a výstup  \nAfter.", "## Co udělat lépe\t"] as $line) {
        $refusal = retrospectiveSectionsRefusal(['learned' => $line]);

        expect($refusal)->toBeInstanceOf(InvalidRetrospectiveSection::class)
            ->and($refusal?->section)->toBe('learned')
            ->and($refusal?->reason)->toBe('heading');
    }
});

it('refuses another level-2 heading, which would add a fifth section', function (): void {
    $refusal = retrospectiveSectionsRefusal(['went_well' => "Intro.\n\n## Own heading\n\nText."]);

    expect($refusal?->section)->toBe('went_well')
        ->and($refusal?->reason)->toBe('heading');
});

it('refuses a section with an unclosed code fence and names that section', function (): void {
    $backticks = "Intro.\n\n```php\n\$open = true;";
    $tildes = "~~~\nstill open";

    foreach (['description' => $backticks, 'learned' => $tildes, 'do_better' => $backticks] as $key => $text) {
        $refusal = retrospectiveSectionsRefusal([$key => $text]);

        expect($refusal)->toBeInstanceOf(InvalidRetrospectiveSection::class)
            ->and($refusal?->section)->toBe($key)
            ->and($refusal?->reason)->toBe('fence');
    }
});

it('accepts closed fences, including a fence that is longer than the one it holds', function (): void {
    $closed = "````\n```\ninner\n```\n````";

    expect(retrospectiveSectionsRefusal(['learned' => $closed]))->toBeNull()
        ->and(RetrospectiveSections::parse(RetrospectiveSections::compose(['learned' => $closed]))['learned'])->toBe($closed);
});

it('refuses a section with a NUL byte and names that section', function (): void {
    $refusal = retrospectiveSectionsRefusal(['went_well' => "Text with a NUL \0 byte."]);

    expect($refusal?->section)->toBe('went_well')
        ->and($refusal?->reason)->toBe('nul');
});

it('names no text in the refusal message', function (): void {
    $refusal = retrospectiveSectionsRefusal(['learned' => "Secret-looking words.\n## Co se povedlo"]);

    expect($refusal)->not->toBeNull()
        ->and($refusal?->getMessage())->not->toContain('Secret')
        ->and($refusal?->getMessage())->not->toContain('Co se povedlo');
});

it('puts a body without any heading into the description', function (): void {
    expect(RetrospectiveSections::parse("Plain text.\n\nSecond paragraph.\n"))->toBe([
        'description' => "Plain text.\n\nSecond paragraph.",
        'went_well' => '',
        'learned' => '',
        'do_better' => '',
    ]);
});

it('keeps the text of a changed heading with the section before it', function (): void {
    $body = "## Popis a výstup\n\nOne.\n\n## Co se povedlo\n\nTwo.\n\n[REDIGOVÁNO]\n\nThree.\n\n## Co udělat lépe\n\nFour.";
    $parsed = RetrospectiveSections::parse($body);

    expect($parsed)->toBe([
        'description' => 'One.',
        'went_well' => "Two.\n\n[REDIGOVÁNO]\n\nThree.",
        'learned' => '',
        'do_better' => 'Four.',
    ]);
});

it('keeps text before the first heading in the description and loses no line', function (): void {
    $body = "Loose line.\n\n## Co se povedlo\n\nTwo.\n\n## Co jsme se naučili\n\nThree.";
    $parsed = RetrospectiveSections::parse($body);

    expect($parsed['description'])->toBe('Loose line.')
        ->and($parsed['went_well'])->toBe('Two.')
        ->and($parsed['learned'])->toBe('Three.');

    $withDescription = RetrospectiveSections::parse("Loose line.\n\n## Popis a výstup\n\nOne.");

    expect($withDescription['description'])->toBe("Loose line.\n\nOne.");
});

it('loses no line of a body whose headings were changed or removed', function (): void {
    expect(RetrospectiveSections::parse("Alpha\n## Other heading\nBeta\n## Co jsme se naučili\nGamma"))->toBe([
        'description' => "Alpha\n## Other heading\nBeta",
        'went_well' => '',
        'learned' => 'Gamma',
        'do_better' => '',
    ])
        ->and(RetrospectiveSections::parse("## Co udělat lépe\nOnly the last section.\nMore."))->toBe([
            'description' => '',
            'went_well' => '',
            'learned' => '',
            'do_better' => "Only the last section.\nMore.",
        ])
        ->and(RetrospectiveSections::parse("## Popis a výstup\n## Popis a výstup\nTwice.")['description'])
        ->toBe("## Popis a výstup\nTwice.");
});

it('maps every line of a composed body to its section and the line inside its text', function (): void {
    $texts = [
        'description' => "a1\na2",
        'went_well' => '',
        'learned' => 'c1',
        'do_better' => "d1\n\nd3",
    ];
    $body = RetrospectiveSections::compose($texts);

    // Body lines: 1 heading, 2 blank, 3 a1, 4 a2, 5 blank, 6 heading, 7 blank, 8 heading, 9 blank, 10 c1, 11 blank,
    // 12 heading, 13 blank, 14 d1, 15 blank, 16 d3.
    expect(explode("\n", $body))->toHaveCount(16)
        ->and(RetrospectiveSections::locate($body, 1))->toBe(['section' => 'description', 'line' => 0])
        ->and(RetrospectiveSections::locate($body, 3))->toBe(['section' => 'description', 'line' => 1])
        ->and(RetrospectiveSections::locate($body, 4))->toBe(['section' => 'description', 'line' => 2])
        ->and(RetrospectiveSections::locate($body, 6))->toBe(['section' => 'went_well', 'line' => 0])
        ->and(RetrospectiveSections::locate($body, 8))->toBe(['section' => 'learned', 'line' => 0])
        ->and(RetrospectiveSections::locate($body, 10))->toBe(['section' => 'learned', 'line' => 1])
        ->and(RetrospectiveSections::locate($body, 12))->toBe(['section' => 'do_better', 'line' => 0])
        ->and(RetrospectiveSections::locate($body, 14))->toBe(['section' => 'do_better', 'line' => 1])
        ->and(RetrospectiveSections::locate($body, 16))->toBe(['section' => 'do_better', 'line' => 3]);
});

it('locates the lines of the four fictional texts inside the field they were typed in', function (): void {
    $texts = retrospectiveSectionsTexts();
    $body = RetrospectiveSections::compose($texts);
    $lines = explode("\n", $body);

    foreach ($lines as $index => $line) {
        $located = RetrospectiveSections::locate($body, $index + 1);

        expect($located)->not->toBeNull();

        if ($line === '' || str_starts_with($line, '## ')) {
            continue;
        }

        $typed = explode("\n", $texts[$located['section']]);

        expect($typed[$located['line'] - 1])->toBe($line);
    }
});

it('gives null for line 0, a negative line and a line beyond the body', function (): void {
    $body = RetrospectiveSections::compose(['description' => 'One.']);
    $count = count(explode("\n", $body));

    expect(RetrospectiveSections::locate($body, 0))->toBeNull()
        ->and(RetrospectiveSections::locate($body, -3))->toBeNull()
        ->and(RetrospectiveSections::locate($body, $count))->not->toBeNull()
        ->and(RetrospectiveSections::locate($body, $count + 1))->toBeNull()
        ->and(RetrospectiveSections::locate($body."\n", $count + 1))->toBeNull()
        ->and(RetrospectiveSections::locate('', 1))->toBe(['section' => 'description', 'line' => 1]);
});

it('locates lines of a body without headings in the description', function (): void {
    expect(RetrospectiveSections::locate("Plain.\nText.", 2))->toBe(['section' => 'description', 'line' => 2]);
});

it('calls no translator and needs no application', function (): void {
    $source = file_get_contents(dirname(__DIR__, 3).'/app/Domain/Knowledge/Support/RetrospectiveSections.php');

    expect($source)->toBeString()
        ->and($source)->not->toContain('__(')
        ->and($source)->not->toContain('trans(')
        ->and(RetrospectiveSections::HEADINGS)->toHaveKeys(RetrospectiveSections::KEYS);
});
