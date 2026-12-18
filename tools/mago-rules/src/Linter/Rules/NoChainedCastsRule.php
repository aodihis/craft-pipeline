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

use function preg_match;

/**
 * Reports `(int) (string) $value` and longer cast chains once, at the outermost cast.
 */
final class NoChainedCastsRule implements Rule
{
    private const CAST = '/^\(\s*(int|integer|bool|boolean|float|double|real|string|binary|array|object|unset|void)\s*\)$/i';

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            code: 'aodihis/no-chained-casts',
            name: 'No chained casts',
            description: 'Disallow chained type casts, including parenthesized chains.',
            defaultLevel: Level::Error,
            defaultEnabled: true,
            targets: [NodeKind::UnaryPrefix],
        );
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $node = $context->node;

        if (!self::isCast($file, $node)) {
            return;
        }

        $children = $file->getChildren($node);
        $operand = isset($children[1]) ? Syntax::unwrap($file, $children[1]) : null;

        if ($operand === null || !self::isCast($file, $operand) || !self::isOutermost($file, $node)) {
            return;
        }

        $context->report(Issue::new('This cast chain discards type evidence.', $node->span)->withHelp(
            'Keep the original precise type, or parse untrusted input at its boundary before converting it.',
        ));
    }

    private static function isCast(SourceFile $file, Node $node): bool
    {
        if ($node->kind !== NodeKind::UnaryPrefix) {
            return false;
        }

        $operator = $file->getChildren($node)[0] ?? null;

        return (
            $operator !== null
            && $operator->kind === NodeKind::UnaryPrefixOperator
            && preg_match(self::CAST, $file->getText($operator)) === 1
        );
    }

    private static function isOutermost(SourceFile $file, Node $node): bool
    {
        $parent = $file->getParent($node);

        while (
            $parent !== null
            && ($parent->kind === NodeKind::Expression || $parent->kind === NodeKind::Parenthesized)
        ) {
            $parent = $file->getParent($parent);
        }

        return $parent === null || !self::isCast($file, $parent);
    }
}
