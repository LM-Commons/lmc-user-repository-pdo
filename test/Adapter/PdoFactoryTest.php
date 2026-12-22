<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo\Adapter;

use Laminas\Hydrator\ClassMethodsHydrator;
use Laminas\Hydrator\HydratorInterface;
use Laminas\Hydrator\Strategy\ExplodeStrategy;
use Lmc\User\Repository\Pdo\Adapter\Pdo;
use Lmc\User\Repository\Pdo\Adapter\PdoFactory;
use Lmc\User\Repository\Pdo\Adapter\UserHydrator;
use Lmc\User\Repository\Pdo\Entity\User;
use Lmc\User\Repository\Pdo\Exception\ServiceNotCreatedException;
use Lmc\User\Repository\Pdo\Options\Options;
use Lmc\User\Repository\UserInterface;
use PDO as BasePDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use stdClass;

use function password_get_info;
use function restore_error_handler;
use function set_error_handler;

#[CoversClass(PdoFactory::class)]
#[UsesClass(Options::class)]
#[UsesClass(Pdo::class)]
#[UsesClass(User::class)]
#[UsesClass(UserHydrator::class)]
final class PdoFactoryTest extends TestCase
{
    /** In-memory database shared by all connections of the process while at least one of them is open */
    private const string SHARED_DSN = 'sqlite:file:lmc_pdo_factory_test?mode=memory&cache=shared';

    /** No PDO driver matches this DSN, so any attempt to connect throws a PDOException */
    private const string UNUSABLE_DSN = 'unknown-driver:';

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testCreatesAdapterFromOptions(): void
    {
        $connection = new BasePDO(self::SHARED_DSN);
        $connection->exec(
            'CREATE TABLE members (member_id INTEGER PRIMARY KEY, username TEXT UNIQUE, email TEXT,
                display_name TEXT, password TEXT, state INTEGER, roles TEXT)'
        );
        $customUser = new class extends User {
        };

        $adapter = $this->createAdapter(
            [
                'table_name'    => 'members',
                'id_field_name' => 'member_id',
                'password_cost' => 5,
                'pdo'           => [
                    'dsn'     => self::SHARED_DSN,
                    'options' => [BasePDO::ATTR_ERRMODE => BasePDO::ERRMODE_SILENT],
                ],
            ],
            $this->createHydrator('member_id'),
            $customUser
        );

        $user = $adapter->insert((new User())->setUsername('jdoe')->setPassword('secret'));

        self::assertInstanceOf($customUser::class, $user);
        self::assertSame(1, $user->getId());
        self::assertSame('jdoe', $user->getUsername());
        self::assertSame(5, password_get_info((string) $user->getPassword())['options']['cost'] ?? null);

        // The duplicate is reported as null instead of an exception only if the PDO options were applied
        self::assertNull($adapter->insert((new User())->setUsername('jdoe')->setPassword('secret')));
    }

    #[DataProvider('invalidPdoConfigurationProvider')]
    #[WithoutErrorHandler]
    public function testRejectsInvalidPdoConfigurationWithoutWarnings(array $pdo): void
    {
        $errors = [];
        set_error_handler(static function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;
            return true;
        });

        try {
            $this->createAdapter(['pdo' => $pdo], $this->createHydrator());
            self::fail('Expected an exception for an invalid PDO configuration');
        } catch (ServiceNotCreatedException $exception) {
            self::assertSame('Invalid Pdo configuration', $exception->getMessage());
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $errors);
    }

    /**
     * @return iterable<string, array{array}>
     */
    public static function invalidPdoConfigurationProvider(): iterable
    {
        yield 'missing dsn' => [[]];
        yield 'null dsn' => [['dsn' => null]];
        yield 'dsn is not a string' => [['dsn' => 42]];
        yield 'username is not a string' => [['dsn' => self::UNUSABLE_DSN, 'username' => 42]];
        yield 'password is not a string' => [['dsn' => self::UNUSABLE_DSN, 'password' => 42]];
        yield 'options is not an array' => [['dsn' => self::UNUSABLE_DSN, 'options' => 'invalid']];
    }

    /**
     * The DSN is unusable, so this also proves that the hydrator is checked before connecting
     */
    #[DataProvider('invalidHydratorProvider')]
    public function testRejectsInvalidHydratorBeforeConnecting(mixed $hydrator, string $receivedType): void
    {
        $this->expectException(ServiceNotCreatedException::class);
        $this->expectExceptionMessage("received '$receivedType'");

        $this->createAdapter(['pdo' => ['dsn' => self::UNUSABLE_DSN]], $hydrator);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidHydratorProvider(): iterable
    {
        yield 'object' => [new stdClass(), stdClass::class];
        yield 'string' => ['hydrator', 'string'];
        yield 'null' => [null, 'NULL'];
    }

    public function testConnectionFailureIsNotHidden(): void
    {
        $this->expectException(PDOException::class);

        $this->createAdapter(['pdo' => ['dsn' => self::UNUSABLE_DSN]], $this->createHydrator());
    }

    private function createHydrator(string $idColumn = 'id'): HydratorInterface
    {
        $hydrator = new ClassMethodsHydrator();
        $hydrator->addStrategy('roles', new ExplodeStrategy(','));

        return new UserHydrator($hydrator, $idColumn);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function createAdapter(array $options, mixed $hydrator, UserInterface $user = new User()): Pdo
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnMap([
            [Options::class, new Options($options)],
            ['lmcuser_user_hydrator', $hydrator],
            [UserInterface::class, static fn (): UserInterface => $user],
        ]);

        return (new PdoFactory())($container);
    }
}
