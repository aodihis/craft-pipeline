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

use function implode;
use function preg_match;

/**
 * Reports docblock prose on properties, constants and variables; tag-only docblocks stay allowed.
 */
final class NoVariableCommentsRule implements Rule
{
    private const BINDINGS = [
        NodeKind::ClassLikeConstant,
        NodeKind::Constant,
        NodeKind::Static,
        NodeKind::ExpressionStatement,
    ];

    private const PROPERTIES = [NodeKind::PlainProperty, NodeKind::HookedProperty];

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            code: 'aodihis/no-variable-comments',
            name: 'No variable comments',
            description: 'Disallow docblock descriptions on variables, constants and properties; document the function, class or type that uses them.',
            defaultLevel: Level::Error,
            defaultEnabled: true,
            targets: [NodeKind::Program],
        );
    }

    /**
     * Tags such as `@var list<int>` are kept because static analysis reads them; properties typed
     * `callable` or `Closure` may keep prose, like methods.
     */
    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $sorted = Syntax::sortedTrivia($file);

        foreach (self::BINDINGS as $kind) {
            foreach ($file->getNodes($kind) as $node) {
                if ($kind !== NodeKind::ExpressionStatement || self::isAssignment($file, $node)) {
                    $this->check($context, $sorted, $node, 'Do not document a variable or constant.');
                }
            }
        }

        foreach (self::PROPERTIES as $kind) {
            foreach ($file->getNodes($kind) as $node) {
                if (preg_match('/\b(callable|Closure)\b/i', self::typeText($file, $node)) !== 1) {
                    $this->check($context, $sorted, $node, 'Do not document a property.');
                }
            }
        }
    }

    /**
     * @param list<\Mago\Sdk\Syntax\Trivia> $sorted
     */
    private function check(LintContext $context, array $sorted, Node $node, string $message): void
    {
        $docblock = Syntax::docblockBefore($context->file, $sorted, $node->span->start);

        if ($docblock === null) {
            return;
        }

        $description = implode(' ', Syntax::docblockDescription($context->file->getText($docblock->span)));

        if (Syntax::countWords($description) === 0) {
            return;
        }

        $context->report(Issue::new($message, $docblock->span)->withHelp(
            'Give it a clear name, or state the invariant in the docblock of the function or class that uses it.',
        ));
    }

    private static function isAssignment(SourceFile $file, Node $statement): bool
    {
        $expression = $file->getChildren($statement)[0] ?? null;

        return $expression !== null && Syntax::unwrap($file, $expression)->kind === NodeKind::Assignment;
    }

    private static function typeText(SourceFile $file, Node $property): string
    {
        $parts = [];

        foreach ($file->getChildren($property) as $child) {
            if ($child->kind === NodeKind::Hint) {
                $parts[] = $file->getText($child);
            }
        }

        return implode(' ', $parts);
    }
}
