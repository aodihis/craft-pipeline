<?php

declare(strict_types=1);

namespace Aodihis\MagoRules\Linter\Rules;

use Aodihis\MagoRules\Internal\Syntax;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\TriviaKind;

use function implode;

/**
 * Limits docblock descriptions. Class, interface, trait and enum docblocks use the type limit.
 */
final class MaxDocblockWordsRule implements Rule
{
    public function __construct(
        private readonly int $max = 50,
        private readonly int $maxType = 15,
    ) {}

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            code: 'aodihis/max-docblock-words',
            name: 'Max docblock words',
            description: 'Limit the length of a docblock description so that it stays concise.',
            defaultLevel: Level::Error,
            defaultEnabled: true,
            targets: [NodeKind::Program],
        );
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $sorted = Syntax::sortedTrivia($file);
        $typeDocblocks = [];

        foreach ([NodeKind::from('Class'), NodeKind::Interface, NodeKind::Trait, NodeKind::Enum] as $kind) {
            foreach ($file->getNodes($kind) as $node) {
                $docblock = Syntax::docblockBefore($file, $sorted, $node->span->start);

                if ($docblock !== null) {
                    $typeDocblocks[$docblock->span->start] = true;
                }
            }
        }

        foreach ($sorted as $trivia) {
            if ($trivia->kind !== TriviaKind::DocBlockComment) {
                continue;
            }

            $text = $file->getText($trivia->span);
            $count = Syntax::countWords(implode(' ', Syntax::docblockDescription($text)));
            $limit = isset($typeDocblocks[$trivia->span->start]) ? $this->maxType : $this->max;

            if ($count > $limit) {
                $context->report(Issue::new(
                    "This docblock description has {$count} words; the limit is {$limit}.",
                    $trivia->span,
                )->withHelp('Keep the invariants and drop implementation details, history and scenarios.'));
            }
        }
    }
}
