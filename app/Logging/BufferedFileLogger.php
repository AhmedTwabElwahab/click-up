<?php

namespace App\Logging;

use Monolog\Formatter\LineFormatter;
use Monolog\Handler\BufferHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;

class BufferedFileLogger
{
    public function __invoke(array $config): Logger
    {
        $level = Logger::toMonologLevel($config['level'] ?? Level::Debug);
        $path = $config['path'] ?? storage_path('logs/laravel.log');
        $bufferLimit = (int) ($config['buffer_limit'] ?? 100);

        $streamHandler = new StreamHandler($path, $level, true, $config['permission'] ?? null, false);
        $streamHandler->setFormatter(new LineFormatter(null, null, true, true));

        $bufferHandler = new BufferHandler(
            handler: $streamHandler,
            bufferLimit: $bufferLimit,
            level: $level,
            bubble: true,
            flushOnOverflow: true,
        );

        $logger = new Logger($config['name'] ?? 'app');
        $logger->pushProcessor(new PsrLogMessageProcessor());
        $logger->pushHandler($bufferHandler);

        return $logger;
    }
}
