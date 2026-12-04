<?php

declare(strict_types=1);

namespace ChristianBrown\SmartThingsClimate;

use ChristianBrown\Database\Entity\SmartThingsSensorInterface;

interface SensorReadingBuilderInterface
{
    public const int STALE_THRESHOLD = 24 * 60 * 60;

    /**
     * The sensor's reading, or null when it has no measurement to report.
     */
    public function build(SmartThingsSensorInterface $sensor): ?DeviceReadingInterface;
}
