<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo\Entity;

use Lmc\User\Repository\Pdo\Entity\User;
use Lmc\User\Repository\Pdo\Entity\UserFactoryFactory;
use Lmc\User\Repository\Pdo\Options\Options;
use Lmc\User\Repository\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Webmozart\Assert\InvalidArgumentException;

#[CoversClass(UserFactoryFactory::class)]
#[UsesClass(Options::class)]
#[UsesClass(User::class)]
final class UserFactoryFactoryTest extends TestCase
{
    public function testCreatesEmptyUserWithoutArguments(): void
    {
        self::assertEquals(new User(), $this->createUser());
    }

    public function testCreatesNewUserOnEachCall(): void
    {
        $factory = $this->createFactory(new Options());

        self::assertNotSame($factory(), $factory());
    }

    public function testCreatesConfiguredUserEntityClass(): void
    {
        $customUser = new class extends User {
        };
        $factory    = $this->createFactory(new Options(['user_entity_class' => $customUser::class]));

        $user = $factory(1, ['admin'], ['username' => 'jdoe']);

        self::assertInstanceOf($customUser::class, $user);
        self::assertSame(1, $user->getId());
        self::assertSame(['admin'], $user->getRoles());
        self::assertSame('jdoe', $user->getUsername());
    }

    #[DataProvider('identityProvider')]
    public function testSetsIdentity(int|string $identity): void
    {
        self::assertSame($identity, $this->createUser($identity)->getId());
    }

    /**
     * @return iterable<string, array{int|string}>
     */
    public static function identityProvider(): iterable
    {
        yield 'integer' => [42];
        yield 'zero' => [0];
        yield 'string' => ['a1b2-c3d4'];
    }

    public function testSetsRoles(): void
    {
        self::assertSame(['admin', 'editor'], $this->createUser(1, ['admin', 'editor'])->getRoles());
    }

    public function testHydratesDetails(): void
    {
        $user = $this->createUser(1, ['admin'], [
            'username'     => 'jdoe',
            'email'        => 'jdoe@example.com',
            'display_name' => 'J. Doe',
            'password'     => 'secret',
            'state'        => UserInterface::STATE_ACTIVE,
            'unknown'      => 'ignored',
        ]);

        self::assertSame(1, $user->getId());
        self::assertSame(['admin'], $user->getRoles());
        self::assertSame('jdoe', $user->getUsername());
        self::assertSame('jdoe@example.com', $user->getEmail());
        self::assertSame('J. Doe', $user->getDisplayName());
        self::assertSame('secret', $user->getPassword());
        self::assertSame(UserInterface::STATE_ACTIVE, $user->getState());
    }

    public function testUserCanBeRecreatedFromItsOwnDetails(): void
    {
        $user = $this->createUser(1, ['admin'], [
            'username'     => 'jdoe',
            'email'        => 'jdoe@example.com',
            'display_name' => 'J. Doe',
            'state'        => UserInterface::STATE_ACTIVE,
        ]);

        self::assertEquals($user, $this->createUser(1, ['admin'], $user->getDetails()));
    }

    public function testDetailsTakePrecedenceOverIdentityAndRoles(): void
    {
        $user = $this->createUser(1, ['guest'], ['id' => 2, 'roles' => ['admin']]);

        self::assertSame(2, $user->getId());
        self::assertSame(['admin'], $user->getRoles());
    }

    public function testRejectsNonStringRoles(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createUser(1, ['admin', 42]);
    }

    public function testRejectsDetailsWithoutStringKeys(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createUser(1, [], ['jdoe']);
    }

    private function createFactory(Options $options): callable
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnMap([[Options::class, $options]]);

        return (new UserFactoryFactory())($container);
    }

    private function createUser(int|string|null $identity = null, array $roles = [], array $details = []): UserInterface
    {
        $factory = $this->createFactory(new Options());
        $user    = $factory($identity, $roles, $details);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
