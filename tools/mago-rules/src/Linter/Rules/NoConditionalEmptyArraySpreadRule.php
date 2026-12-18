<?php

declare(strict_types=1);

namespace Aodihis\MagoRules\Linter\Rules;

use Aodihis\MagoRules\Internal\Syntax;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

use function array_slice;
use function count;

/**
 * Reports `[...($cond ? ['key' => $value] : [])]`. The short form `...($a ?: [])` defaults a value
 * and stays allowed.
 */
final class NoConditionalEmptyArraySpreadRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            code: 'aodihis/no-conditional-empty-array-spread',
            name: 'No conditional empty array spread',
            description: 'Disallow array spreads that conditionally spread an empty array to omit keys.',
            defaultLevel: Level::Error,
            defaultEnabled: true,
            targets: [NodeKind::VariadicArrayElement],
        );
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $value = $context->getChildren()[0] ?? null;
        $conditional = $value === null ? null : Syntax::unwrap($file, $value);

        if ($conditional === null || $conditional->kind !== NodeKind::Conditional) {
            return;
        }

        $parts = $file->getChildren($conditional);

        if (count($parts) !== 3) {
            return;
        }

        foreach (array_slice($parts, 1) as $branch) {
            if (self::isEmptyArray($file, Syntax::unwrap($file, $branch))) {
                $context->report(Issue::new(
                    'This conditional spread hides key omission behind an empty array.',
                    $context->node->span,
                )->withHelp('Build the array in separate statements and add the key only when present.'));

                return;
            }
        }
    }

    private static function isEmptyArray(SourceFile $file, Node $node): bool
    {
        return (
            ($node->kind === NodeKind::Array || $node->kind === NodeKind::LegacyArray)
            && $file->getChildren($node) === []
        );
    }
}
