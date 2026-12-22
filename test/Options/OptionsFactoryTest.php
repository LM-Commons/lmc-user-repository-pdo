<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo\Options;

use Lmc\User\Repository\Pdo\Exception\ServiceNotCreatedException;
use Lmc\User\Repository\Pdo\Options\Options;
use Lmc\User\Repository\Pdo\Options\OptionsFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(OptionsFactory::class)]
#[UsesClass(Options::class)]
final class OptionsFactoryTest extends TestCase
{
    public function testCreatesOptionsFromLmcUserConfiguration(): void
    {
        $options = $this->createOptions([
            'table_name' => 'ignored',
            'lmc_user'   => [
                'table_name'    => 'members',
                'password_cost' => 10,
                'pdo'           => ['dsn' => 'sqlite::memory:'],
            ],
        ]);

        self::assertSame('members', $options->getTableName());
        self::assertSame(10, $options->getPasswordCost());
        self::assertSame(['dsn' => 'sqlite::memory:'], $options->getPdo());
    }

    public function testEmptyLmcUserConfigurationYieldsDefaults(): void
    {
        self::assertEquals(new Options(), $this->createOptions(['lmc_user' => []]));
    }

    #[DataProvider('invalidConfigurationProvider')]
    public function testThrowsWhenLmcUserConfigurationIsMissingOrInvalid(array $config): void
    {
        $this->expectException(ServiceNotCreatedException::class);
        $this->expectExceptionMessage("Cannot find a configuration for 'lmc_user'");

        $this->createOptions($config);
    }

    /**
     * @return iterable<string, array{array}>
     */
    public static function invalidConfigurationProvider(): iterable
    {
        yield 'empty configuration' => [[]];
        yield 'missing key' => [['other' => []]];
        yield 'null' => [['lmc_user' => null]];
        yield 'not an array' => [['lmc_user' => 'invalid']];
    }

    private function createOptions(array $config): Options
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->once())->method('get')->with('config')->willReturn($config);

        return (new OptionsFactory())($container);
    }
}
