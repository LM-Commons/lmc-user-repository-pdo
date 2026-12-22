<?php

declare(strict_types=1);

namespace Lmc\User\Repository\Pdo\Exception;

use Psr\Container\ContainerExceptionInterface;
use RuntimeException;

final class ServiceNotCreatedException extends RuntimeException implements ContainerExceptionInterface
{
}
