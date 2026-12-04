<?php

namespace Tests\Unit;

use App\Logging\BufferedFileLogger;
use Monolog\Handler\BufferHandler;
use Tests\TestCase;

class BufferedFileLoggerTest extends TestCase
{
    public function test_buffered_file_logger_buffers_until_flush(): void
    {
        $logPath = storage_path('logs/test-buffered.log');
        @unlink($logPath);

        $logger = (new BufferedFileLogger())([
            'path' => $logPath,
            'level' => 'info',
            'buffer_limit' => 50,
            'name' => 'test-buffered',
        ]);

        $handlers = $logger->getHandlers();
        $this->assertCount(1, $handlers);
        $this->assertInstanceOf(BufferHandler::class, $handlers[0]);

        $logger->info('Buffered test entry', ['domain' => 'hierarchy']);
        $this->assertFileDoesNotExist($logPath);

        $handlers[0]->flush();

        $this->assertFileExists($logPath);
        $this->assertStringContainsString('Buffered test entry', file_get_contents($logPath));
        @unlink($logPath);
    }
}
