<?php

declare(strict_types=1);

namespace Aodihis\MagoRules;

use Aodihis\MagoRules\Linter\Rules\MaxDocblockWordsRule;
use Aodihis\MagoRules\Linter\Rules\NoArrayFilterMapRule;
use Aodihis\MagoRules\Linter\Rules\NoChainedCastsRule;
use Aodihis\MagoRules\Linter\Rules\NoConditionalEmptyArraySpreadRule;
use Aodihis\MagoRules\Linter\Rules\NoImplicitStateRule;
use Aodihis\MagoRules\Linter\Rules\NoInlineCommentsRule;
use Aodihis\MagoRules\Linter\Rules\NoVariableCommentsRule;
use Aodihis\MagoRules\Linter\Rules\RequireReadableSpacingRule;
use Mago\Sdk\Extension;

/**
 * Builds the extension. Set levels and paths per rule code in `mago.toml`.
 */
final class MagoRules
{
    public const VERSION = '0.1.0';

    private function __construct() {}

    public static function create(int $maxDocblockWords = 50, int $maxTypeDocblockWords = 15): Extension
    {
        return new Extension(
            identifier: 'aodihis/mago-rules',
            name: 'Aodihis lint rules',
            version: self::VERSION,
            linterRules: [
                new MaxDocblockWordsRule($maxDocblockWords, $maxTypeDocblockWords),
                new NoArrayFilterMapRule(),
                new NoChainedCastsRule(),
                new NoConditionalEmptyArraySpreadRule(),
                new NoImplicitStateRule(),
                new NoInlineCommentsRule(),
                new NoVariableCommentsRule(),
                new RequireReadableSpacingRule(),
            ],
        );
    }
}
