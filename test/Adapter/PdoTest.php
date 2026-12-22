<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo\Adapter;

use ArrayObject;
use Laminas\EventManager\EventInterface;
use Laminas\Hydrator\ClassMethodsHydrator;
use Laminas\Hydrator\Strategy\ExplodeStrategy;
use Lmc\User\Repository\Pdo\Adapter\Pdo;
use Lmc\User\Repository\Pdo\Adapter\UserHydrator;
use Lmc\User\Repository\Pdo\Entity\User;
use Lmc\User\Repository\UserInterface;
use Override;
use PDO as BasePDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

use function file_get_contents;
use function password_get_info;
use function password_hash;
use function password_verify;
use function str_replace;

use const PASSWORD_BCRYPT;

/**
 * Runs the adapter against an in-memory SQLite database created from the schema shipped with the package
 */
#[CoversClass(Pdo::class)]
#[UsesClass(User::class)]
#[UsesClass(UserHydrator::class)]
#[RequiresPhpExtension('pdo_sqlite')]
final class PdoTest extends TestCase
{
    /** Lowest cost supported by bcrypt, to keep the tests fast */
    private const int COST = 4;

    private BasePDO $connection;

    private Pdo $adapter;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = new BasePDO('sqlite::memory:');
        $this->connection->exec($this->getSchema());
        $this->adapter = $this->createAdapter();
    }

    public function testFindByIdReturnsHydratedUser(): void
    {
        $id = $this->insertUser('jdoe')->getId();
        self::assertNotNull($id);
        $this->insertUser('other');

        $user = $this->adapter->findById($id);

        self::assertInstanceOf(User::class, $user);
        self::assertSame($id, $user->getId());
        self::assertSame('jdoe', $user->getUsername());
        self::assertSame('jdoe@example.com', $user->getEmail());
        self::assertSame('Display jdoe', $user->getDisplayName());
        self::assertSame(UserInterface::STATE_ACTIVE, $user->getState());
        self::assertSame(['admin', 'editor'], $user->getRoles());
    }

    public function testFindByUsername(): void
    {
        $this->insertUser('other');
        $expected = $this->insertUser('jdoe');

        self::assertEquals($expected, $this->adapter->findByUsername('jdoe'));
    }

    public function testFindByEmail(): void
    {
        $this->insertUser('other');
        $expected = $this->insertUser('jdoe');

        self::assertEquals($expected, $this->adapter->findByEmail('jdoe@example.com'));
    }

    public function testFindReturnsNullWhenUserDoesNotExist(): void
    {
        $this->insertUser('jdoe');

        self::assertNull($this->adapter->findById(999));
        self::assertNull($this->adapter->findByUsername('unknown'));
        self::assertNull($this->adapter->findByEmail('unknown@example.com'));
    }

    public function testFindTreatsValueAsData(): void
    {
        $this->insertUser('jdoe');

        self::assertNull($this->adapter->findByUsername("' OR '1'='1"));
    }

    public function testFindReturnsDistinctInstances(): void
    {
        $this->insertUser('jdoe');

        self::assertNotSame($this->adapter->findByUsername('jdoe'), $this->adapter->findByUsername('jdoe'));
    }

    public function testFindTriggersEvent(): void
    {
        $id = $this->insertUser('jdoe')->getId();
        self::assertNotNull($id);
        $entities = $this->recordEvents('find');

        $found = [
            $this->adapter->findById($id),
            $this->adapter->findByUsername('jdoe'),
            $this->adapter->findByEmail('jdoe@example.com'),
            $this->adapter->findByUsername('unknown'),
        ];

        self::assertSame($found, $entities->getArrayCopy());
    }

    public function testInsertHashesPlainTextPassword(): void
    {
        $user = $this->insertUser('jdoe', 'secret');

        $hash = (string) $user->getPassword();
        self::assertTrue(password_verify('secret', $hash));
        self::assertSame(self::COST, password_get_info($hash)['options']['cost'] ?? null);
    }

    public function testInsertKeepsAlreadyHashedPassword(): void
    {
        $hash = $this->hash('secret', self::COST + 1);

        self::assertSame($hash, $this->insertUser('jdoe', $hash)->getPassword());
    }

    public function testInsertRejectsUserWithoutPassword(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot insert a user without a password');

        $this->adapter->insert(new User());
    }

    public function testInsertTriggersPreAndPostEvents(): void
    {
        $pre  = $this->recordEvents('insert.pre');
        $post = $this->recordEvents('insert.post');
        $user = $this->createUser('jdoe', $this->hash('secret'));

        $inserted = $this->adapter->insert($user);

        self::assertSame([$user], $pre->getArrayCopy());
        self::assertSame([$inserted], $post->getArrayCopy());
    }

    public function testInsertPreListenerCanModifyUser(): void
    {
        $this->adapter->getEventManager()->attach('insert.pre', static function (EventInterface $event): void {
            $user = $event->getParam('entity');
            self::assertInstanceOf(UserInterface::class, $user);
            $user->setDisplayName('Changed');
        });

        self::assertSame('Changed', $this->insertUser('jdoe')->getDisplayName());
    }

    public function testInsertDuplicateThrowsWhenPdoThrowsExceptions(): void
    {
        $this->insertUser('jdoe');

        $this->expectException(PDOException::class);
        $this->insertUser('jdoe');
    }

    public function testInsertReturnsNullOnFailureInSilentMode(): void
    {
        $this->insertUser('jdoe');
        $post = $this->recordEvents('insert.post');
        $this->connection->setAttribute(BasePDO::ATTR_ERRMODE, BasePDO::ERRMODE_SILENT);

        self::assertNull($this->adapter->insert($this->createUser('jdoe', $this->hash('secret'))));
        self::assertCount(0, $post);
    }

    public function testUpdatePersistsChangesToGivenUserOnly(): void
    {
        $other = $this->insertUser('other');
        $user  = $this->insertUser('jdoe');
        $hash  = $this->hash('changed');
        $user->setUsername('jsmith')
            ->setEmail('jsmith@example.com')
            ->setDisplayName('J. Smith')
            ->setPassword($hash)
            ->setState(UserInterface::STATE_INACTIVE)
            ->setRoles(['guest']);

        $updated = $this->adapter->update($user);

        self::assertEquals($user, $updated);
        self::assertEquals($user, $this->adapter->findByUsername('jsmith'));
        self::assertNull($this->adapter->findByUsername('jdoe'));
        self::assertEquals($other, $this->adapter->findByUsername('other'));
    }

    public function testUpdateReturnsNullWhenUserDoesNotExist(): void
    {
        $user = $this->createUser('jdoe', $this->hash('secret'))->setId(999);

        self::assertNull($this->adapter->update($user));
    }

    public function testUpdateRejectsUserWithoutId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot update a user without an id');

        $this->adapter->update($this->createUser('jdoe', $this->hash('secret')));
    }

    public function testUpdateTriggersPreAndPostEvents(): void
    {
        $user = $this->insertUser('jdoe');
        $pre  = $this->recordEvents('update.pre');
        $post = $this->recordEvents('update.post');

        $updated = $this->adapter->update($user);

        self::assertSame([$user], $pre->getArrayCopy());
        self::assertSame([$updated], $post->getArrayCopy());
    }

    public function testUpdateReturnsNullOnFailureInSilentMode(): void
    {
        $this->insertUser('other');
        $user = $this->insertUser('jdoe')->setUsername('other');
        $post = $this->recordEvents('update.post');
        $this->connection->setAttribute(BasePDO::ATTR_ERRMODE, BasePDO::ERRMODE_SILENT);

        self::assertNull($this->adapter->update($user));
        self::assertCount(0, $post);
    }

    public function testDeleteRemovesGivenUserOnly(): void
    {
        $this->insertUser('other');
        $user = $this->insertUser('jdoe');
        $pre  = $this->recordEvents('delete.pre');

        self::assertTrue($this->adapter->delete($user));
        self::assertNull($this->adapter->findByUsername('jdoe'));
        self::assertNotNull($this->adapter->findByUsername('other'));
        self::assertSame([$user], $pre->getArrayCopy());
    }

    public function testDeleteReturnsFalseOnFailureInSilentMode(): void
    {
        $user = $this->insertUser('jdoe');
        $this->connection->exec(
            "CREATE TRIGGER deny_delete BEFORE DELETE ON user BEGIN SELECT RAISE(ABORT, 'denied'); END"
        );
        $this->connection->setAttribute(BasePDO::ATTR_ERRMODE, BasePDO::ERRMODE_SILENT);

        self::assertFalse($this->adapter->delete($user));
        self::assertNotNull($this->adapter->findByUsername('jdoe'));
    }

    public function testCustomTableAndIdColumn(): void
    {
        $this->connection->exec(str_replace(
            ['CREATE TABLE user', 'id            INTEGER'],
            ['CREATE TABLE members', 'member_id INTEGER'],
            $this->getSchema()
        ));
        $adapter = $this->createAdapter(self::COST, 'members', 'member_id');

        $user = $adapter->insert($this->createUser('jdoe', $this->hash('secret')));

        self::assertNotNull($user);
        $id = $user->getId();
        self::assertNotNull($id);
        self::assertEquals($user, $adapter->findById($id));
        self::assertNull($this->adapter->findByUsername('jdoe'));

        $user->setDisplayName('Changed');
        self::assertEquals($user, $adapter->update($user));

        $adapter->updateCredential($user, 'changed');
        self::assertSame($user->getPassword(), $adapter->findById($id)?->getPassword());

        self::assertTrue($adapter->delete($user));
        self::assertNull($adapter->findById($id));
    }

    public function testValidateCredential(): void
    {
        $user = (new User())->setPassword($this->hash('secret'));

        self::assertTrue($this->adapter->validateCredential($user, 'secret'));
        self::assertFalse($this->adapter->validateCredential($user, 'wrong'));
        self::assertFalse($this->adapter->validateCredential($user, ''));
    }

    #[DataProvider('invalidCredentialProvider')]
    public function testValidateCredentialRejectsInvalidTypes(?string $password, mixed $credential): void
    {
        $user = (new User())->setPassword($password);

        $this->expectException(InvalidArgumentException::class);
        $this->adapter->validateCredential($user, $credential);
    }

    #[DataProvider('invalidCredentialProvider')]
    public function testUpdateCredentialRejectsInvalidTypes(?string $password, mixed $credential): void
    {
        $user = (new User())->setPassword($password);

        $this->expectException(InvalidArgumentException::class);
        $this->adapter->updateCredential($user, $credential);
    }

    /**
     * @return iterable<string, array{string|null, mixed}>
     */
    public static function invalidCredentialProvider(): iterable
    {
        yield 'credential is not a string' => ['hash', 1234];
        yield 'credential is null' => ['hash', null];
        yield 'user has no password' => [null, 'secret'];
    }

    public function testUpdateCredentialStoresNewPasswordForGivenUserOnly(): void
    {
        $other = $this->insertUser('other');
        $user  = $this->insertUser('jdoe', 'secret');

        $this->adapter->updateCredential($user, 'changed');

        self::assertTrue(password_verify('changed', (string) $user->getPassword()));
        self::assertSame($user->getPassword(), $this->adapter->findByUsername('jdoe')?->getPassword());
        self::assertSame($other->getPassword(), $this->adapter->findByUsername('other')?->getPassword());
    }

    #[DataProvider('costProvider')]
    public function testUpdateCredentialKeepsHashWhenPasswordAndCostAreUnchanged(int $cost): void
    {
        $hash = $this->hash('secret', $cost);
        $user = $this->insertUser('jdoe', $hash);

        $this->createAdapter($cost)->updateCredential($user, 'secret');

        self::assertSame($hash, $user->getPassword());
        self::assertSame($hash, $this->adapter->findByUsername('jdoe')?->getPassword());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function costProvider(): iterable
    {
        yield 'zero-padded in the hash' => [4];
        yield 'two digits' => [10];
    }

    public function testUpdateCredentialRehashesWhenCostHasChanged(): void
    {
        $user = $this->insertUser('jdoe', 'secret');

        $this->createAdapter(self::COST + 1)->updateCredential($user, 'secret');

        $stored = (string) $this->adapter->findByUsername('jdoe')?->getPassword();
        self::assertSame($stored, $user->getPassword());
        self::assertTrue(password_verify('secret', $stored));
        self::assertSame(self::COST + 1, password_get_info($stored)['options']['cost'] ?? null);
    }

    private function getSchema(): string
    {
        $schema = file_get_contents(__DIR__ . '/../../data/schema.sqlite.sql');
        self::assertIsString($schema);

        return $schema;
    }

    private function createAdapter(int $cost = self::COST, string $table = 'user', string $idColumn = 'id'): Pdo
    {
        $hydrator = new ClassMethodsHydrator();
        $hydrator->addStrategy('roles', new ExplodeStrategy(','));

        return new Pdo(
            $this->connection,
            new UserHydrator($hydrator, $idColumn),
            new User(),
            $cost,
            $table,
            $idColumn
        );
    }

    private function hash(string $password, int $cost = self::COST): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => $cost]);
    }

    private function createUser(string $username, string $password): UserInterface
    {
        return (new User())
            ->setUsername($username)
            ->setEmail($username . '@example.com')
            ->setDisplayName('Display ' . $username)
            ->setPassword($password)
            ->setState(UserInterface::STATE_ACTIVE)
            ->setRoles(['admin', 'editor']);
    }

    private function insertUser(string $username, string $password = 'secret'): UserInterface
    {
        $user = $this->adapter->insert($this->createUser($username, $password));
        self::assertNotNull($user);

        return $user;
    }

    /**
     * Collects the entity passed to each occurrence of the given event
     *
     * @return ArrayObject<int, UserInterface|null>
     */
    private function recordEvents(string $name): ArrayObject
    {
        /** @var ArrayObject<int, UserInterface|null> $entities */
        $entities = new ArrayObject();
        $this->adapter->getEventManager()->attach(
            $name,
            function (EventInterface $event) use ($entities): void {
                self::assertSame($this->adapter, $event->getTarget());
                /** @var UserInterface|null $entity */
                $entity = $event->getParam('entity');
                $entities->append($entity);
            }
        );

        return $entities;
    }
}
