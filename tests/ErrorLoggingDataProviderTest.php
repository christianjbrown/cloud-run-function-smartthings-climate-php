<?php

declare(strict_types=1);

namespace ChristianBrown\SmartThingsClimate\Tests;

use ChristianBrown\SmartThingsClimate\DataProviderInterface;
use ChristianBrown\SmartThingsClimate\ErrorLoggingDataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

use function file_get_contents;
use function ini_set;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

#[CoversClass(ErrorLoggingDataProvider::class)]
final class ErrorLoggingDataProviderTest extends TestCase
{
    private string $errorLog = '';
    private string $previousErrorLog = '';

    protected function setUp(): void
    {
        $this->errorLog = (string) tempnam(sys_get_temp_dir(), 'error-logging-data-provider-test');
        $this->previousErrorLog = (string) ini_set('error_log', $this->errorLog);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousErrorLog);
        unlink($this->errorLog);
    }

    public function testLogsAndRethrowsAnUnexpectedFailure(): void
    {
        $failure = new RuntimeException('Connection refused');

        self::assertSame($failure, $this->failWith($failure));
        self::assertStringContainsString('Connection refused', (string) file_get_contents($this->errorLog));
    }

    public function testPassesTheDataThrough(): void
    {
        $request = self::createStub(ServerRequestInterface::class);
        $inner = self::createMock(DataProviderInterface::class);
        $inner->expects(self::once())->method('getData')->with($request)->willReturn(['readings' => 1]);

        self::assertSame(['readings' => 1], (new ErrorLoggingDataProvider($inner))->getData($request));
    }

    private function failWith(Throwable $failure): Throwable
    {
        $inner = self::createStub(DataProviderInterface::class);
        $inner->method('getData')->willThrowException($failure);

        try {
            (new ErrorLoggingDataProvider($inner))->getData(self::createStub(ServerRequestInterface::class));
        } catch (Throwable $caught) {
            return $caught;
        }

        self::fail('Nothing was thrown');
    }
}
