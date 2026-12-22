<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo\Adapter;

use Laminas\Hydrator\HydratorInterface;
use Lmc\User\Repository\Pdo\Adapter\BaseUserHydratorFactory;
use Lmc\User\Repository\Pdo\Entity\User;
use Lmc\User\Repository\Pdo\Options\Options;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(BaseUserHydratorFactory::class)]
#[UsesClass(Options::class)]
#[UsesClass(User::class)]
final class BaseUserHydratorFactoryTest extends TestCase
{
    /**
     * @param list<string> $roles
     */
    #[DataProvider('rolesProvider')]
    public function testConvertsRolesUsingConfiguredDelimiter(string $delimiter, array $roles, ?string $stored): void
    {
        $hydrator = $this->createHydrator(new Options(['roles_delimiter' => $delimiter]));

        $data = $hydrator->extract((new User())->setRoles($roles));
        $user = $hydrator->hydrate(['roles' => $stored], new User());

        self::assertArrayHasKey('roles', $data);
        self::assertSame($stored, $data['roles']);
        self::assertInstanceOf(User::class, $user);
        self::assertSame($roles, $user->getRoles());
    }

    /**
     * @return iterable<string, array{string, list<string>, string|null}>
     */
    public static function rolesProvider(): iterable
    {
        yield 'default delimiter' => [',', ['admin', 'editor'], 'admin,editor'];
        yield 'custom delimiter' => ['|', ['admin', 'editor'], 'admin|editor'];
        yield 'other delimiters are kept' => ['|', ['admin,editor'], 'admin,editor'];
        yield 'single role' => [',', ['admin'], 'admin'];
        yield 'no roles' => [',', [], null];
    }

    public function testMapsUnderscoreSeparatedKeys(): void
    {
        $hydrator = $this->createHydrator(new Options());

        $user = $hydrator->hydrate(['display_name' => 'J. Doe'], new User());
        $data = $hydrator->extract($user);

        self::assertInstanceOf(User::class, $user);
        self::assertSame('J. Doe', $user->getDisplayName());
        self::assertSame('J. Doe', $data['display_name'] ?? null);
    }

    private function createHydrator(Options $options): HydratorInterface
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnMap([[Options::class, $options]]);

        return (new BaseUserHydratorFactory())($container);
    }
}
