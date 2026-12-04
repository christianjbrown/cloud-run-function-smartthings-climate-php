<?php

declare(strict_types=1);

namespace ChristianBrown\SmartThingsClimate;

use ChristianBrown\Database\Entity\SmartThingsSensorInterface;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Turns a sensor's stored latest reading into a DeviceReading, flagging any
 * measurement older than STALE_THRESHOLD as stale against the injected clock.
 */
final class SensorReadingBuilder implements SensorReadingBuilderInterface
{
    private ClockInterface $clock;

    public function __construct(ClockInterface $clock)
    {
        $this->clock = $clock;
    }

    public function build(SmartThingsSensorInterface $sensor): ?DeviceReadingInterface
    {
        $now = $this->clock->now()->getTimestamp();
        $temperature = self::measurement($sensor->getTemperature(), $sensor->getTemperatureAt(), $now);
        $humidity = self::measurement($sensor->getHumidity(), $sensor->getHumidityAt(), $now);

        // Compared as a pair (rather than `null === … && null === …`) so both the
        // "has a reading" and "no reading" outcomes are reachable code paths.
        if ([null, null] === [$temperature, $humidity]) {
            return null;
        }

        return new DeviceReading($sensor->getLabel() ?? '', $sensor->getRoom(), $temperature, $humidity);
    }

    private static function measurement(?float $value, ?DateTimeImmutable $at, int $now): ?MeasurementInterface
    {
        if (null === $value) {
            return null;
        }

        if (null === $at) {
            return null;
        }

        $timestamp = $at->getTimestamp();

        return new Measurement($value, $timestamp, $timestamp < $now - self::STALE_THRESHOLD);
    }
}
