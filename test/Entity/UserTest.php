<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo\Entity;

use Lmc\User\Repository\Pdo\Entity\User;
use Lmc\User\Repository\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(User::class)]
final class UserTest extends TestCase
{
    public function testNewUserHasEmptyDefaults(): void
    {
        $user = new User();

        self::assertNull($user->getId());
        self::assertNull($user->getUsername());
        self::assertNull($user->getEmail());
        self::assertNull($user->getDisplayName());
        self::assertNull($user->getPassword());
        self::assertNull($user->getState());
        self::assertSame([], $user->getRoles());
        self::assertSame('', $user->getIdentity());
    }

    #[DataProvider('idProvider')]
    public function testSetId(int|string $id, string $expectedIdentity): void
    {
        $user = new User();

        self::assertSame($user, $user->setId($id));
        self::assertSame($id, $user->getId());
        self::assertSame($expectedIdentity, $user->getIdentity());
    }

    /**
     * @return iterable<string, array{int|string, string}>
     */
    public static function idProvider(): iterable
    {
        yield 'integer' => [42, '42'];
        yield 'zero' => [0, '0'];
        yield 'string' => ['a1b2-c3d4', 'a1b2-c3d4'];
    }

    #[DataProvider('nullableStringProvider')]
    public function testSetUsername(?string $value): void
    {
        $user = (new User())->setUsername('initial');

        self::assertSame($user, $user->setUsername($value));
        self::assertSame($value, $user->getUsername());
    }

    #[DataProvider('nullableStringProvider')]
    public function testSetEmail(?string $value): void
    {
        $user = (new User())->setEmail('initial');

        self::assertSame($user, $user->setEmail($value));
        self::assertSame($value, $user->getEmail());
    }

    #[DataProvider('nullableStringProvider')]
    public function testSetDisplayName(?string $value): void
    {
        $user = (new User())->setDisplayName('initial');

        self::assertSame($user, $user->setDisplayName($value));
        self::assertSame($value, $user->getDisplayName());
    }

    #[DataProvider('nullableStringProvider')]
    public function testSetPassword(?string $value): void
    {
        $user = (new User())->setPassword('initial');

        self::assertSame($user, $user->setPassword($value));
        self::assertSame($value, $user->getPassword());
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function nullableStringProvider(): iterable
    {
        yield 'string' => ['value'];
        yield 'empty string' => [''];
        yield 'null' => [null];
    }

    #[DataProvider('stateProvider')]
    public function testSetState(int|string|null $state): void
    {
        $user = (new User())->setState(UserInterface::STATE_DELETED);

        self::assertSame($user, $user->setState($state));
        self::assertSame($state, $user->getState());
    }

    /**
     * @return iterable<string, array{int|string|null}>
     */
    public static function stateProvider(): iterable
    {
        yield 'integer' => [UserInterface::STATE_ACTIVE];
        yield 'zero' => [UserInterface::STATE_INVALID];
        yield 'string' => ['active'];
        yield 'null' => [null];
    }

    public function testSetRolesReplacesExistingRoles(): void
    {
        $user = new User();

        self::assertSame($user, $user->setRoles(['guest']));
        $user->setRoles(['admin', 'editor']);
        self::assertSame(['admin', 'editor'], $user->getRoles());
    }

    public function testGetDetailsReturnsAllFieldsExceptPassword(): void
    {
        self::assertSame(
            [
                'id'          => 1,
                'username'    => 'jdoe',
                'email'       => 'jdoe@example.com',
                'displayName' => 'J. Doe',
                'roles'       => ['admin'],
                'state'       => UserInterface::STATE_ACTIVE,
            ],
            $this->createUser()->getDetails()
        );
    }

    public function testGetDetailReturnsValueRatherThanDefault(): void
    {
        self::assertSame('jdoe', $this->createUser()->getDetail('username', 'default'));
    }

    public function testGetDetailKeepsFalsyValue(): void
    {
        $user = $this->createUser()->setState(UserInterface::STATE_INVALID);

        self::assertSame(UserInterface::STATE_INVALID, $user->getDetail('state', 'default'));
    }

    /**
     * 'password' must behave as an unknown detail so that the hash is never exposed
     */
    #[DataProvider('missingDetailProvider')]
    public function testGetDetailReturnsDefaultWhenDetailIsMissing(string $name): void
    {
        $user = $this->createUser()->setEmail(null);

        self::assertNull($user->getDetail($name));
        self::assertSame('default', $user->getDetail($name, 'default'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function missingDetailProvider(): iterable
    {
        yield 'unknown' => ['unknown'];
        yield 'password' => ['password'];
        yield 'null value' => ['email'];
    }

    private function createUser(): UserInterface
    {
        return (new User())
            ->setId(1)
            ->setUsername('jdoe')
            ->setEmail('jdoe@example.com')
            ->setDisplayName('J. Doe')
            ->setPassword('secret')
            ->setRoles(['admin'])
            ->setState(UserInterface::STATE_ACTIVE);
    }
}
