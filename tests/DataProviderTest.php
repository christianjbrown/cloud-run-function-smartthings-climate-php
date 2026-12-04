<?php

declare(strict_types=1);

namespace ChristianBrown\SmartThingsClimate\Tests;

use ChristianBrown\Database\Entity\SmartThingsSensorInterface;
use ChristianBrown\Database\SmartThingsSensorListerInterface;
use ChristianBrown\SmartThingsClimate\DataProvider;
use ChristianBrown\SmartThingsClimate\DeviceReadingInterface;
use ChristianBrown\SmartThingsClimate\OutputTransformerInterface;
use ChristianBrown\SmartThingsClimate\SensorReadingBuilderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

#[CoversClass(DataProvider::class)]
final class DataProviderTest extends TestCase
{
    /**
     * @throws Exception
     */
    public function testNoSensorsGivesAnEmptyList(): void
    {
        $lister = self::createStub(SmartThingsSensorListerInterface::class);
        $lister->method('listAll')->willReturn([]);

        $outputTransformer = self::createMock(OutputTransformerInterface::class);
        $outputTransformer->expects(self::once())
            ->method('transform')
            ->with([])
            ->willReturn(['test-actual-output']);

        $dataProvider = new DataProvider($lister, self::createStub(SensorReadingBuilderInterface::class), $outputTransformer);

        self::assertSame(['test-actual-output'], $dataProvider->getData(self::createStub(ServerRequestInterface::class)));
    }

    /**
     * @throws Exception
     */
    public function testSensorsWithoutAReadingAreLeftOut(): void
    {
        $noReadingSensor = self::createStub(SmartThingsSensorInterface::class);
        $readingSensor = self::createStub(SmartThingsSensorInterface::class);
        $reading = self::createStub(DeviceReadingInterface::class);

        $lister = self::createMock(SmartThingsSensorListerInterface::class);
        $lister->expects(self::once())
            ->method('listAll')
            ->willReturn([$noReadingSensor, $readingSensor]);

        $builder = self::createStub(SensorReadingBuilderInterface::class);
        $builder->method('build')
            ->willReturnMap([[$noReadingSensor, null], [$readingSensor, $reading]]);

        $outputTransformer = self::createMock(OutputTransformerInterface::class);
        $outputTransformer->expects(self::once())
            ->method('transform')
            ->with([$reading])
            ->willReturn(['test-actual-output']);

        $dataProvider = new DataProvider($lister, $builder, $outputTransformer);

        self::assertSame(['test-actual-output'], $dataProvider->getData(self::createStub(ServerRequestInterface::class)));
    }
}
