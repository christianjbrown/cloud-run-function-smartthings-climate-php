<?php

declare(strict_types=1);

date_default_timezone_set('UTC');

use ChristianBrown\CloudRunFunction\AllowOriginResolver;
use ChristianBrown\CloudRunFunction\CacheHeaderBuilder;
use ChristianBrown\CloudRunFunction\CloudRunFunctionFactory;
use ChristianBrown\CloudRunFunction\CloudRunFunctionFactoryInterface as LibraryCloudRunFunctionFactoryInterface;
use ChristianBrown\CloudRunFunction\CloudRunFunctionInterface;
use ChristianBrown\CloudRunFunction\CorsHeaderBuilder;
use ChristianBrown\CloudRunFunction\JsonResponseFactory;
use ChristianBrown\CloudRunFunction\ResponseBodyBuilder;
use ChristianBrown\Database\EntityManagerFactory;
use ChristianBrown\Database\SmartThingsSensorReader;
use ChristianBrown\SmartThingsClimate\CloudRunFunctionFactoryInterface;
use ChristianBrown\SmartThingsClimate\ConfigInterface;
use ChristianBrown\SmartThingsClimate\ConfigTransformer;
use ChristianBrown\SmartThingsClimate\DataProvider;
use ChristianBrown\SmartThingsClimate\DeviceReadingOutputTransformer;
use ChristianBrown\SmartThingsClimate\ErrorLoggingDataProvider;
use ChristianBrown\SmartThingsClimate\OutputTransformer;
use ChristianBrown\SmartThingsClimate\RequestHandler;
use ChristianBrown\SmartThingsClimate\SensorReadingBuilder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Clock\NativeClock;

function run(ServerRequestInterface $request): ResponseInterface
{
    $env = getenv();
    $libraryFactory = new CloudRunFunctionFactory();
    $functionConfigTransformer = $libraryFactory->createConfigTransformer();
    $configTransformer = new ConfigTransformer($functionConfigTransformer);
    $config = $configTransformer->transform($env);

    // The object graph is built inside the factory (not here), so that
    // RequestHandler::handle() wraps it in the same try/catch as
    // CloudRunFunction::run() and a failure while building it returns the
    // framework's JSON error envelope rather than escaping as a bare 500.
    $cloudFunctionFactory = new class ($config, $libraryFactory) implements CloudRunFunctionFactoryInterface {
        private ConfigInterface $config;
        private LibraryCloudRunFunctionFactoryInterface $libraryFactory;

        public function __construct(ConfigInterface $config, LibraryCloudRunFunctionFactoryInterface $libraryFactory)
        {
            $this->config = $config;
            $this->libraryFactory = $libraryFactory;
        }

        public function create(): CloudRunFunctionInterface
        {
            // Each sensor's latest reading is written to the shared database by the
            // post-smartthings-readings function, fed from the hub through the Pi.
            // This function only reads it back.
            $entityManager = (new EntityManagerFactory($this->config->getDatabaseDsn()))->getEntityManager();
            $sensorReader = new SmartThingsSensorReader($entityManager);
            $sensorReadingBuilder = new SensorReadingBuilder(new NativeClock());
            $outputTransformer = new OutputTransformer(new DeviceReadingOutputTransformer());

            $dataProvider = new ErrorLoggingDataProvider(new DataProvider($sensorReader, $sensorReadingBuilder, $outputTransformer));

            return $this->libraryFactory->create($dataProvider, $this->config->getFunctionConfig());
        }
    };

    $requestHandler = new RequestHandler(
        $cloudFunctionFactory,
        $config->getFunctionConfig(),
        new JsonResponseFactory(new ResponseBodyBuilder(), new CorsHeaderBuilder(new AllowOriginResolver()), new CacheHeaderBuilder(), new NativeClock())
    );

    return $requestHandler->handle($request);
}
