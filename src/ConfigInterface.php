<?php

declare(strict_types=1);

namespace ChristianBrown\SmartThingsClimate;

use ChristianBrown\CloudRunFunction\FunctionConfigInterface;

interface ConfigInterface
{
    public function getDatabaseDsn(): string;

    public function getFunctionConfig(): FunctionConfigInterface;
}
