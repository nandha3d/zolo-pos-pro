<?php

namespace App\Infrastructure\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as MonologLogger;

final class ConfigureRedactedLogging
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();
        if ($monolog instanceof MonologLogger) {
            $monolog->pushProcessor(new RedactSensitiveDataProcessor);
        }
    }
}
