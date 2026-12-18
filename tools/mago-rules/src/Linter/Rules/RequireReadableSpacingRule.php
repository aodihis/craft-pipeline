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
use Mago\Sdk\Syntax\Trivia;

use function count;
use function in_array;

/**
 * Requires blank lines between top-level statements and around logical groups in blocks.
 */
final class RequireReadableSpacingRule implements Rule
{
    private const CONTROL_FLOW = [
        NodeKind::If,
        NodeKind::Switch,
        NodeKind::Try,
        NodeKind::For,
        NodeKind::Foreach,
        NodeKind::While,
        NodeKind::DoWhile,
        NodeKind::Return,
    ];

    private const BLOCK_LIKE = [
        NodeKind::If,
        NodeKind::Switch,
        NodeKind::Try,
        NodeKind::For,
        NodeKind::Foreach,
        NodeKind::While,
        NodeKind::DoWhile,
        NodeKind::Block,
    ];

    private const IGNORED = [NodeKind::OpeningTag, NodeKind::ClosingTag, NodeKind::Inline, NodeKind::EchoTag];

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            code: 'aodihis/require-readable-spacing',
            name: 'Require readable spacing',
            description: 'Require readable spacing between declarations and logical statement groups.',
            defaultLevel: Level::Error,
            defaultEnabled: true,
            targets: [NodeKind::Program],
        );
    }

    /**
     * Top level: runs of `use` and of undocumented single-line `const` may touch. Blocks: blank lines
     * around declarations and multi-line assignments, before control flow and after blocks.
     */
    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $sorted = Syntax::sortedTrivia($file);

        $this->checkList($context, $sorted, $file->getChildren($context->node), true);

        foreach ($file->getNodes(NodeKind::NamespaceImplicitBody) as $body) {
            $this->checkList($context, $sorted, $file->getChildren($body), true);
        }

        foreach ($file->getNodes(NodeKind::Block) as $block) {
            $parent = $file->getParent($block);
            $topLevel = $parent !== null && $parent->kind === NodeKind::NamespaceBody;

            $this->checkList($context, $sorted, $file->getChildren($block), $topLevel);
        }
    }

    /**
     * @param list<Trivia> $sorted
     * @param list<Node> $children
     */
    private function checkList(LintContext $context, array $sorted, array $children, bool $topLevel): void
    {
        $file = $context->file;
        $statements = [];

        foreach ($children as $child) {
            if ($child->kind === NodeKind::Statement) {
                $statements[] = $child;
            }
        }

        for ($index = 1, $total = count($statements); $index < $total; $index++) {
            $previous = $statements[$index - 1];
            $next = $statements[$index];
            $previousInner = Syntax::unwrap($file, $previous);
            $nextInner = Syntax::unwrap($file, $next);

            if (
                in_array($previousInner->kind, self::IGNORED, true) || in_array($nextInner->kind, self::IGNORED, true)
            ) {
                continue;
            }

            $required = $topLevel
                ? $this->topLevelNeedsBlank($file, $sorted, $previousInner, $nextInner, $next)
                : $this->blockNeedsBlank($file, $previousInner, $nextInner);

            if ($required && !Syntax::hasBlankLine(Syntax::between($file, $previous->span->end, $next->span->start))) {
                $context->report(Issue::new(
                    'Expected a blank line before this statement to separate logical groups.',
                    $next->span,
                ));
            }
        }
    }

    /**
     * @param list<Trivia> $sorted
     */
    private function topLevelNeedsBlank(
        SourceFile $file,
        array $sorted,
        Node $previous,
        Node $next,
        Node $nextStatement,
    ): bool {
        if ($previous->kind === NodeKind::Use && $next->kind === NodeKind::Use) {
            return false;
        }

        if (self::isSinglelineConstant($file, $previous) && self::isSinglelineConstant($file, $next)) {
            return Syntax::commentBefore($file, $sorted, $nextStatement->span->start) !== null;
        }

        return true;
    }

    private function blockNeedsBlank(SourceFile $file, Node $previous, Node $next): bool
    {
        return (
            in_array($next->kind, self::CONTROL_FLOW, true)
            || in_array($previous->kind, self::BLOCK_LIKE, true)
            || self::isDeclaration($previous)
            || self::isDeclaration($next)
            || self::isMultilineAssignment($file, $previous)
            || self::isMultilineAssignment($file, $next)
        );
    }

    /**
     * `NodeKind::Class` would read as the magic `::class` string, so the case is looked up by value.
     */
    private static function isDeclaration(Node $node): bool
    {
        return in_array(
            $node->kind,
            [NodeKind::Function, NodeKind::from('Class'), NodeKind::Interface, NodeKind::Trait, NodeKind::Enum],
            true,
        );
    }

    private static function isSinglelineConstant(SourceFile $file, Node $node): bool
    {
        return $node->kind === NodeKind::Constant && !Syntax::isMultiline($file, $node);
    }

    private static function isMultilineAssignment(SourceFile $file, Node $node): bool
    {
        if ($node->kind !== NodeKind::ExpressionStatement || !Syntax::isMultiline($file, $node)) {
            return false;
        }

        $expression = $file->getChildren($node)[0] ?? null;

        return $expression !== null && Syntax::unwrap($file, $expression)->kind === NodeKind::Assignment;
    }
}
