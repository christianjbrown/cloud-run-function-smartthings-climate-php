<?php

declare(strict_types=1);

namespace ChristianBrown\SmartThingsClimate;

use Psr\Http\Message\ServerRequestInterface;
use Throwable;

use function error_log;

/**
 * Logs what went wrong before letting it through. The framework answers an
 * unexpected failure with a generic error and keeps the cause to itself, so
 * without this a database outage would leave nothing in Cloud Logging.
 */
final class ErrorLoggingDataProvider implements DataProviderInterface
{
    private DataProviderInterface $dataProvider;

    public function __construct(DataProviderInterface $dataProvider)
    {
        $this->dataProvider = $dataProvider;
    }

    /**
     * @return mixed[]
     */
    public function getData(ServerRequestInterface $request): array
    {
        try {
            return $this->dataProvider->getData($request);
        } catch (Throwable $exception) {
            error_log((string) $exception);

            throw $exception;
        }
    }
}
