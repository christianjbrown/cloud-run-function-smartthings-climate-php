<?php

declare(strict_types=1);

namespace ChristianBrown\SmartThingsClimate;

use ChristianBrown\Database\Entity\SmartThingsSensorInterface;
use ChristianBrown\Database\SmartThingsSensorListerInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_filter;
use function array_map;
use function array_values;

final class DataProvider implements DataProviderInterface
{
    private OutputTransformerInterface $outputTransformer;
    private SmartThingsSensorListerInterface $sensorLister;
    private SensorReadingBuilderInterface $sensorReadingBuilder;

    public function __construct(SmartThingsSensorListerInterface $sensorLister, SensorReadingBuilderInterface $sensorReadingBuilder, OutputTransformerInterface $outputTransformer)
    {
        $this->sensorLister = $sensorLister;
        $this->sensorReadingBuilder = $sensorReadingBuilder;
        $this->outputTransformer = $outputTransformer;
    }

    /**
     * @return mixed[]
     */
    public function getData(ServerRequestInterface $request): array
    {
        $readings = array_values(array_filter(array_map(
            fn (SmartThingsSensorInterface $sensor): ?DeviceReadingInterface => $this->sensorReadingBuilder->build($sensor),
            $this->sensorLister->listAll()
        )));

        return $this->outputTransformer->transform($readings);
    }
}
