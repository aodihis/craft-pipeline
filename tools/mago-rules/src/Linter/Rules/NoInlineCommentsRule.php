<?php

declare(strict_types=1);

namespace Aodihis\MagoRules\Linter\Rules;

use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\TriviaKind;

use function preg_match;
use function preg_replace;

/**
 * Reports `//`, `#` and `/* *\/` comments. Docblocks and tool directives stay allowed.
 */
final class NoInlineCommentsRule implements Rule
{
    private const DIRECTIVE = '/^\s*(@?mago-|@?phpcs[:\s]|@?phpstan-|@?psalm-|@codeCoverageIgnore|@codingStandardsIgnore|@noinspection|@var\s|#?(end)?region\b)/i';

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            code: 'aodihis/no-inline-comments',
            name: 'No inline comments',
            description: 'Disallow explanatory comments on individual lines; describe functions, classes and files with docblocks instead.',
            defaultLevel: Level::Error,
            defaultEnabled: true,
            targets: [NodeKind::Program],
        );
    }

    public function lint(LintContext $context): void
    {
        foreach ($context->file->getTrivia() as $trivia) {
            if ($trivia->kind === TriviaKind::DocBlockComment) {
                continue;
            }

            $body = (string) preg_replace('~^(//|#|/\*)~', '', $context->file->getText($trivia->span));

            if (preg_match(self::DIRECTIVE, $body) === 1) {
                continue;
            }

            $context->report(Issue::new('Avoid comments that explain individual lines.', $trivia->span)->withHelp(
                'Make the code self-explanatory, or describe the function, class or file with a docblock.',
            ));
        }
    }
}
