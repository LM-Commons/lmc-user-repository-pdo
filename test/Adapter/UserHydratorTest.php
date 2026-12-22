<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo\Adapter;

use Laminas\Hydrator\ClassMethodsHydrator;
use Laminas\Hydrator\HydratorInterface;
use Lmc\User\Repository\Pdo\Adapter\UserHydrator;
use Lmc\User\Repository\Pdo\Entity\User;
use Lmc\User\Repository\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserHydrator::class)]
#[UsesClass(User::class)]
final class UserHydratorTest extends TestCase
{
    #[DataProvider('idColumnProvider')]
    public function testExtractReturnsOnlyColumns(string $idColumn): void
    {
        $user = (new User())
            ->setId(42)
            ->setUsername('jdoe')
            ->setEmail('jdoe@example.com')
            ->setDisplayName('J. Doe')
            ->setPassword('hash')
            ->setState(UserInterface::STATE_ACTIVE)
            ->setRoles(['admin']);

        self::assertEquals(
            [
                $idColumn      => 42,
                'username'     => 'jdoe',
                'email'        => 'jdoe@example.com',
                'display_name' => 'J. Doe',
                'password'     => 'hash',
                'state'        => UserInterface::STATE_ACTIVE,
                'roles'        => ['admin'],
            ],
            (new UserHydrator(new ClassMethodsHydrator(), $idColumn))->extract($user)
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function idColumnProvider(): iterable
    {
        yield 'default id column' => ['id'];
        yield 'custom id column' => ['member_id'];
    }

    public function testIdColumnDefaultsToId(): void
    {
        $data = (new UserHydrator(new ClassMethodsHydrator()))->extract((new User())->setId(42));

        self::assertSame(42, $data['id'] ?? null);
    }

    public function testExtractRemovesNonColumnFieldsFromDecoratedHydrator(): void
    {
        $user      = new User();
        $decorated = $this->createMock(HydratorInterface::class);
        $decorated->expects($this->once())->method('extract')->with($user)->willReturn([
            'id'       => 1,
            'identity' => '1',
            'detail'   => 'detail',
            'details'  => ['id' => 1],
            'custom'   => 'kept',
        ]);

        self::assertSame(['id' => 1, 'custom' => 'kept'], (new UserHydrator($decorated))->extract($user));
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $expected
     */
    #[DataProvider('rowProvider')]
    public function testHydrateMapsIdColumnAndDelegates(string $idColumn, array $row, array $expected): void
    {
        $user      = new User();
        $hydrated  = new User();
        $decorated = $this->createMock(HydratorInterface::class);
        $decorated->expects($this->once())
            ->method('hydrate')
            ->with(self::equalTo($expected), self::identicalTo($user))
            ->willReturn($hydrated);

        self::assertSame($hydrated, (new UserHydrator($decorated, $idColumn))->hydrate($row, $user));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, array<string, mixed>}>
     */
    public static function rowProvider(): iterable
    {
        yield 'default id column' => [
            'id',
            ['id' => 42, 'username' => 'jdoe'],
            ['id' => 42, 'username' => 'jdoe'],
        ];
        yield 'custom id column' => [
            'member_id',
            ['member_id' => 42, 'username' => 'jdoe'],
            ['id' => 42, 'username' => 'jdoe'],
        ];
        yield 'row without id' => [
            'member_id',
            ['username' => 'jdoe'],
            ['username' => 'jdoe'],
        ];
    }
}
