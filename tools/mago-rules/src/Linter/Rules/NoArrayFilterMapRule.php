<?php

declare(strict_types=1);

namespace Aodihis\MagoRules\Linter\Rules;

use Aodihis\MagoRules\Internal\Syntax;
use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallArgument;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\NodeKind;

use function count;

/**
 * Reports `array_map(f, array_filter(...))` and `array_filter(array_map(f, ...))`.
 */
final class NoArrayFilterMapRule implements Rule
{
    private const COUNTERPART = ['array_map' => 'array_filter', 'array_filter' => 'array_map'];

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            code: 'aodihis/no-array-filter-map',
            name: 'No array filter/map',
            description: 'Disallow nested array_filter/array_map passes in favor of a single transformation.',
            defaultLevel: Level::Error,
            defaultEnabled: true,
            targets: [NodeKind::FunctionCall],
        );
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $outer = CallExpression::fromNode($file, $context->node);
        $outerName = Syntax::functionName($outer->getName($file));
        $expected = self::COUNTERPART[$outerName] ?? null;

        if ($expected === null) {
            return;
        }

        $argument = $this->arrayArgument($outerName, $outer->arguments);

        if ($argument === null || $argument->unpacked) {
            return;
        }

        $inner = CallExpression::fromExpression($file, Syntax::unwrap($file, $argument->value));

        if ($inner === null || Syntax::functionName($inner->getName($file)) !== $expected) {
            return;
        }

        $context->report(Issue::new(
            "Avoid consecutive `{$expected}` and `{$outerName}` passes over the same array.",
            $context->node->span,
        )->withHelp(
            'Use one `foreach` that filters and transforms, or a lazy generator. Preserve keys and filtering semantics.',
        ));
    }

    /**
     * @param list<CallArgument> $arguments
     */
    private function arrayArgument(string $function, array $arguments): ?CallArgument
    {
        foreach ($arguments as $argument) {
            if ($argument->name === 'array') {
                return $argument;
            }
        }

        if ($function === 'array_map') {
            return count($arguments) === 2 && $arguments[1]->name === null ? $arguments[1] : null;
        }

        return isset($arguments[0]) && $arguments[0]->name === null ? $arguments[0] : null;
    }
}
