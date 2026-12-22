<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo\Options;

use Lmc\User\Repository\Pdo\Entity\User;
use Lmc\User\Repository\Pdo\Options\Options;
use Lmc\User\Repository\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Webmozart\Assert\InvalidArgumentException;

#[CoversClass(Options::class)]
final class OptionsTest extends TestCase
{
    public function testDefaults(): void
    {
        $options = new Options();

        self::assertSame(User::class, $options->getUserEntityClass());
        self::assertSame('user', $options->getTableName());
        self::assertSame('id', $options->getIdFieldName());
        self::assertSame(',', $options->getRolesDelimiter());
        self::assertSame([], $options->getPdo());
        self::assertSame(14, $options->getPasswordCost());
    }

    public function testConstructorPopulatesOptionsFromConfigurationKeys(): void
    {
        $entityClass = $this->createStub(UserInterface::class)::class;
        $pdo         = ['dsn' => 'sqlite::memory:', 'username' => 'root'];

        $options = new Options([
            'user_entity_class' => $entityClass,
            'table_name'        => 'members',
            'id_field_name'     => 'member_id',
            'roles_delimiter'   => '|',
            'pdo'               => $pdo,
            'password_cost'     => 10,
        ]);

        self::assertSame($entityClass, $options->getUserEntityClass());
        self::assertSame('members', $options->getTableName());
        self::assertSame('member_id', $options->getIdFieldName());
        self::assertSame('|', $options->getRolesDelimiter());
        self::assertSame($pdo, $options->getPdo());
        self::assertSame(10, $options->getPasswordCost());
    }

    public function testUnknownOptionsAreIgnored(): void
    {
        $options = new Options(['unknown_option' => 'value', 'table_name' => 'members']);

        self::assertSame('members', $options->getTableName());
    }

    public function testSettersAreFluentAndUpdateValues(): void
    {
        $entityClass = $this->createStub(UserInterface::class)::class;
        $options     = new Options();

        self::assertSame($options, $options->setUserEntityClass($entityClass));
        self::assertSame($options, $options->setTableName('members'));
        self::assertSame($options, $options->setIdFieldName('member_id'));
        self::assertSame($options, $options->setRolesDelimiter('|'));
        self::assertSame($options, $options->setPdo(['dsn' => 'sqlite::memory:']));
        self::assertSame($options, $options->setPasswordCost(10));

        self::assertSame($entityClass, $options->getUserEntityClass());
        self::assertSame('members', $options->getTableName());
        self::assertSame('member_id', $options->getIdFieldName());
        self::assertSame('|', $options->getRolesDelimiter());
        self::assertSame(['dsn' => 'sqlite::memory:'], $options->getPdo());
        self::assertSame(10, $options->getPasswordCost());
    }

    #[DataProvider('invalidUserEntityClassProvider')]
    public function testInvalidUserEntityClassIsRejected(string $class): void
    {
        $options = new Options();

        try {
            $options->setUserEntityClass($class);
            self::fail('Expected an exception for an invalid user entity class');
        } catch (InvalidArgumentException) {
            self::assertSame(User::class, $options->getUserEntityClass());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidUserEntityClassProvider(): iterable
    {
        yield 'class does not exist' => ['Not\An\Existing\ClassName'];
        yield 'class does not implement UserInterface' => [stdClass::class];
        yield 'empty string' => [''];
    }

    public function testEmptyRolesDelimiterKeepsCurrentValue(): void
    {
        $options = new Options(['roles_delimiter' => '|']);

        /** @psalm-suppress InvalidArgument Deliberately violates the non-empty-string contract */
        self::assertSame($options, $options->setRolesDelimiter(''));
        self::assertSame('|', $options->getRolesDelimiter());
    }
}
