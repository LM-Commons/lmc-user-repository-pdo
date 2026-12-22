<?php

declare(strict_types=1);

namespace Lmc\User\Repository\Pdo\Options;

use Lmc\User\Repository\Pdo\Exception\ServiceNotCreatedException;
use Psr\Container\ContainerInterface;

use function assert;
use function is_array;

final class OptionsFactory
{
    public function __invoke(ContainerInterface $container): Options
    {
        $config = $container->get('config');
        assert(is_array($config));

        if (isset($config['lmc_user']) && is_array($config['lmc_user'])) {
            /** @var array<string, mixed> $config */
            $config = $config['lmc_user'];
        } else {
            throw new ServiceNotCreatedException("Cannot find a configuration for 'lmc_user'");
        }

        return new Options($config);
    }
}
