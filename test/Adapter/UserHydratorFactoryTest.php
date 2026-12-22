<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo\Adapter;

use Laminas\Hydrator\ClassMethodsHydrator;
use Lmc\User\Repository\Pdo\Adapter\UserHydrator;
use Lmc\User\Repository\Pdo\Adapter\UserHydratorFactory;
use Lmc\User\Repository\Pdo\Entity\User;
use Lmc\User\Repository\Pdo\Exception\ServiceNotCreatedException;
use Lmc\User\Repository\Pdo\Options\Options;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use stdClass;

#[CoversClass(UserHydratorFactory::class)]
#[UsesClass(Options::class)]
#[UsesClass(User::class)]
#[UsesClass(UserHydrator::class)]
final class UserHydratorFactoryTest extends TestCase
{
    public function testHydratorMapsConfiguredIdColumn(): void
    {
        $hydrator = $this->createHydrator(new ClassMethodsHydrator());

        $user = $hydrator->hydrate(['member_id' => 42], new User());
        $data = $hydrator->extract($user);

        self::assertSame(42, $user->getId());
        self::assertSame(42, $data['member_id'] ?? null);
        self::assertArrayNotHasKey('id', $data);
    }

    public function testRejectsInvalidBaseHydrator(): void
    {
        $this->expectException(ServiceNotCreatedException::class);

        $this->createHydrator(new stdClass());
    }

    private function createHydrator(object $baseHydrator): UserHydrator
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnMap([
            ['lmcuser_base_hydrator', $baseHydrator],
            [Options::class, new Options(['id_field_name' => 'member_id'])],
        ]);

        return (new UserHydratorFactory())($container);
    }
}
