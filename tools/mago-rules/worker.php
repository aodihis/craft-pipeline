<?php

declare(strict_types=1);

use Aodihis\MagoRules\MagoRules;
use Mago\Sdk\Worker;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

new Worker(MagoRules::create())->run();
