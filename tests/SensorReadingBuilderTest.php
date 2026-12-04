<?php

declare(strict_types=1);

namespace ChristianBrown\SmartThingsClimate\Tests;

use ChristianBrown\Database\Entity\SmartThingsSensorInterface;
use ChristianBrown\SmartThingsClimate\DeviceReading;
use ChristianBrown\SmartThingsClimate\Measurement;
use ChristianBrown\SmartThingsClimate\SensorReadingBuilder;
use ChristianBrown\SmartThingsClimate\SensorReadingBuilderInterface;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SensorReadingBuilder::class)]
#[CoversClass(DeviceReading::class)]
#[CoversClass(Measurement::class)]
final class SensorReadingBuilderTest extends TestCase
{
    private const string NOW = '2026-01-15T12:00:00+00:00';

    public function testAMissingMeasurementIsNull(): void
    {
        $at = new DateTimeImmutable(self::NOW);

        $temperatureOnly = $this->builder()->build($this->sensor('Test', null, 20.0, $at, null, null));
        $humidityOnly = $this->builder()->build($this->sensor('Test', null, null, null, 40.0, $at));

        self::assertNull($temperatureOnly?->getHumidity());
        self::assertSame(20.0, $temperatureOnly?->getTemperature()?->getValue());
        self::assertNull($humidityOnly?->getTemperature());
        self::assertSame(40.0, $humidityOnly?->getHumidity()?->getValue());
    }

    public function testAReadingOlderThanTheThresholdIsStale(): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $old = $now->setTimestamp($now->getTimestamp() - SensorReadingBuilderInterface::STALE_THRESHOLD - 1);
        $edge = $now->setTimestamp($now->getTimestamp() - SensorReadingBuilderInterface::STALE_THRESHOLD);

        $reading = $this->builder()->build($this->sensor(null, null, 19.0, $old, 50.0, $edge));

        self::assertNotNull($reading);
        self::assertSame('', $reading->getName());
        self::assertNull($reading->getRoomName());
        self::assertTrue($reading->getTemperature()?->isStale());
        self::assertFalse($reading->getHumidity()?->isStale());
    }

    public function testASensorWithNoMeasurementsHasNoReading(): void
    {
        self::assertNull($this->builder()->build($this->sensor('Test', null, null, null, null, null)));
    }

    public function testAValueWithoutATimeIsIgnored(): void
    {
        self::assertNull($this->builder()->build($this->sensor('Test', null, 20.0, null, null, null)));
    }

    public function testBuildsBothMeasurements(): void
    {
        $temperatureAt = new DateTimeImmutable('2026-01-15T11:55:00+00:00');
        $humidityAt = new DateTimeImmutable('2026-01-15T11:50:00+00:00');
        $sensor = $this->sensor('Test sensor', 'Test room', 21.5, $temperatureAt, 48.0, $humidityAt);

        $reading = $this->builder()->build($sensor);

        self::assertNotNull($reading);
        self::assertSame('Test sensor', $reading->getName());
        self::assertSame('Test room', $reading->getRoomName());
        self::assertSame(21.5, $reading->getTemperature()?->getValue());
        self::assertSame($temperatureAt->getTimestamp(), $reading->getTemperature()->getTimestamp());
        self::assertFalse($reading->getTemperature()->isStale());
        self::assertSame(48.0, $reading->getHumidity()?->getValue());
        self::assertSame($humidityAt->getTimestamp(), $reading->getHumidity()->getTimestamp());
    }

    private function builder(): SensorReadingBuilder
    {
        return new SensorReadingBuilder(new MockClock(self::NOW));
    }

    private function sensor(?string $label, ?string $room, ?float $temperature, ?DateTimeImmutable $temperatureAt, ?float $humidity, ?DateTimeImmutable $humidityAt): SmartThingsSensorInterface
    {
        $sensor = self::createStub(SmartThingsSensorInterface::class);
        $sensor->method('getLabel')->willReturn($label);
        $sensor->method('getRoom')->willReturn($room);
        $sensor->method('getTemperature')->willReturn($temperature);
        $sensor->method('getTemperatureAt')->willReturn($temperatureAt);
        $sensor->method('getHumidity')->willReturn($humidity);
        $sensor->method('getHumidityAt')->willReturn($humidityAt);

        return $sensor;
    }
}
