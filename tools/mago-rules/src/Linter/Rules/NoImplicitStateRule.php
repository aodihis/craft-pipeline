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

use function in_array;

/**
 * Reports `global` statements, function `static` variables and static properties.
 */
final class NoImplicitStateRule implements Rule
{
    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            code: 'aodihis/no-implicit-state',
            name: 'No implicit state',
            description: 'Disallow global variables, static variables and static properties that hold implicit state.',
            defaultLevel: Level::Error,
            defaultEnabled: true,
            targets: [NodeKind::Global, NodeKind::Static, NodeKind::PlainProperty],
        );
    }

    public function lint(LintContext $context): void
    {
        $node = $context->node;

        $kind = match ($node->kind) {
            NodeKind::Global => '`global` variable',
            NodeKind::Static => '`static` variable',
            default => in_array('static', Syntax::modifiers($context->file, $node), true) ? 'static property' : null,
        };

        if ($kind === null) {
            return;
        }

        $context->report(Issue::new("This {$kind} is implicit shared state.", $node->span)->withHelp(
            'Hold the state in an explicit object or parameter and pass it to the code that needs it.',
        ));
    }
}
