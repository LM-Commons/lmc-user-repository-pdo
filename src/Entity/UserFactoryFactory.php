<?php

declare(strict_types=1);

namespace Lmc\User\Repository\Pdo\Entity;

use Laminas\Hydrator\ClassMethodsHydrator;
use Lmc\User\Repository\Pdo\Options\Options;
use Lmc\User\Repository\UserInterface;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\Assert;

use function count;

final class UserFactoryFactory
{
    public function __invoke(ContainerInterface $container): callable
    {
        /** @var Options $options */
        $options = $container->get(Options::class);
        /** @var class-string<UserInterface> $userEntityClass */
        $userEntityClass = $options->getUserEntityClass();

        return static function (
            string|int|null $identity = null,
            array $roles = [],
            array $details = []
        ) use ($userEntityClass): UserInterface {
            Assert::allString($roles);
            Assert::isMap($details);

            $user = new $userEntityClass();
            if (null !== $identity) {
                $user->setId($identity);
            }
            $user->setRoles($roles);
            if (count($details) > 0) {
                $hydrator = new ClassMethodsHydrator();
                $user     = $hydrator->hydrate($details, $user);
            }
            return $user;
        };
    }
}
