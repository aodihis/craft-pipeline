<?php

declare(strict_types=1);

namespace Aodihis\MagoRules\Internal;

use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use Mago\Sdk\Syntax\Trivia;
use Mago\Sdk\Syntax\TriviaKind;

use function count;
use function in_array;
use function ltrim;
use function preg_match;
use function preg_split;
use function str_contains;
use function strtolower;
use function substr;
use function trim;
use function usort;

/**
 * Syntax helpers shared by the rules.
 *
 * @internal
 */
final class Syntax
{
    private const WRAPPERS = [
        NodeKind::Statement,
        NodeKind::Expression,
        NodeKind::Parenthesized,
        NodeKind::Call,
        NodeKind::Property,
        NodeKind::ClassLikeMember,
        NodeKind::ArrayElement,
        NodeKind::Argument,
        NodeKind::PositionalArgument,
    ];

    private function __construct() {}

    /**
     * Mago wraps most nodes in single-child `Statement`, `Expression` and similar nodes; this returns
     * the node that carries meaning.
     */
    public static function unwrap(SourceFile $file, Node $node): Node
    {
        while (in_array($node->kind, self::WRAPPERS, true)) {
            $children = $file->getChildren($node);

            if (count($children) !== 1) {
                break;
            }

            $node = $children[0];
        }

        return $node;
    }

    public static function functionName(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        return strtolower(ltrim($text, '\\'));
    }

    /**
     * @return list<string>
     */
    public static function modifiers(SourceFile $file, Node $node): array
    {
        $modifiers = [];

        foreach ($file->getChildren($node) as $child) {
            if ($child->kind === NodeKind::Modifier) {
                $modifiers[] = strtolower($file->getText($child));
            }
        }

        return $modifiers;
    }

    public static function hasBlankLine(string $text): bool
    {
        return preg_match('/\n[ \t]*\r?\n/', $text) === 1;
    }

    public static function isMultiline(SourceFile $file, Node $node): bool
    {
        return str_contains($file->getText($node), "\n");
    }

    public static function between(SourceFile $file, int $start, int $end): string
    {
        return $end > $start ? substr($file->contents, $start, $end - $start) : '';
    }

    /**
     * @return list<Trivia>
     */
    public static function sortedTrivia(SourceFile $file): array
    {
        $trivia = $file->getTrivia();

        usort($trivia, static fn(Trivia $a, Trivia $b): int => $a->span->start <=> $b->span->start);

        return $trivia;
    }

    /**
     * The comment that ends right before `$offset` with only whitespace in between.
     *
     * @param list<Trivia> $sorted
     */
    public static function commentBefore(SourceFile $file, array $sorted, int $offset): ?Trivia
    {
        $low = 0;
        $high = count($sorted) - 1;
        $found = null;

        while ($low <= $high) {
            $middle = ($low + $high) >> 1;

            if ($sorted[$middle]->span->end <= $offset) {
                $found = $sorted[$middle];
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        if ($found === null || trim(self::between($file, $found->span->end, $offset)) !== '') {
            return null;
        }

        return $found;
    }

    /**
     * @param list<Trivia> $sorted
     */
    public static function docblockBefore(SourceFile $file, array $sorted, int $offset): ?Trivia
    {
        $comment = self::commentBefore($file, $sorted, $offset);

        return $comment?->kind === TriviaKind::DocBlockComment ? $comment : null;
    }

    /**
     * The prose lines of a docblock: everything before the first block tag such as `@param`.
     *
     * @return list<string>
     */
    public static function docblockDescription(string $docblock): array
    {
        $body = substr($docblock, 3, -2);
        $lines = [];

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            $text = trim((string) preg_replace('/^\s*\*?/', '', $line));

            if (str_starts_with($text, '@')) {
                break;
            }

            $lines[] = $text;
        }

        return $lines;
    }

    public static function countWords(string $text): int
    {
        $count = 0;

        foreach (preg_split('/\s+/', $text) ?: [] as $word) {
            if (preg_match('/[\p{L}\p{N}]/u', $word) === 1) {
                $count++;
            }
        }

        return $count;
    }
}
