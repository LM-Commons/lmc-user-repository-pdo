<?php

declare(strict_types=1);

namespace Lmc\User\Repository\Pdo\Adapter;

use Laminas\Hydrator\HydratorInterface;
use Lmc\User\Repository\Pdo\Exception\ServiceNotCreatedException;
use Lmc\User\Repository\Pdo\Options\Options;
use Lmc\User\Repository\UserInterface;
use PDO as BasePDO;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;

use function gettype;
use function is_array;
use function is_object;
use function is_string;
use function sprintf;

final class PdoFactory
{
    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function __invoke(ContainerInterface $container): Pdo
    {
        /** @var Options $options */
        $options = $container->get(Options::class);

        $pdoOptions    = $options->getPdo();
        $dsn           = $pdoOptions['dsn'] ?? null;
        $driverOptions = $pdoOptions['options'] ?? null;

        if (
            ! is_string($dsn)
            || isset($pdoOptions['username']) && ! is_string($pdoOptions['username'])
            || isset($pdoOptions['password']) && ! is_string($pdoOptions['password'])
            || null !== $driverOptions && ! is_array($driverOptions)
        ) {
            throw new ServiceNotCreatedException('Invalid Pdo configuration');
        }

        $hydrator = $container->get('lmcuser_user_hydrator');
        if (! $hydrator instanceof HydratorInterface) {
            throw new ServiceNotCreatedException(
                sprintf(
                    "'lmcuser_user_hydrator' does not resolve to a valid hydrator; received '%s'",
                    is_object($hydrator) ? $hydrator::class : gettype($hydrator)
                )
            );
        }

        $basePdo = new BasePDO(
            $dsn,
            $pdoOptions['username'] ?? null,
            $pdoOptions['password'] ?? null,
            $driverOptions,
        );

        /** @var callable(): UserInterface $userFactory */
        $userFactory = $container->get(UserInterface::class);
        $entity      = $userFactory();

        return new Pdo(
            $basePdo,
            $hydrator,
            $entity,
            $options->getPasswordCost(),
            $options->getTableName(),
            $options->getIdFieldName(),
        );
    }
}
