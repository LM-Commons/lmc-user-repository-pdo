<?php

declare(strict_types=1);

namespace LmcTest\User\Repository\Pdo;

use Laminas\Hydrator\ClassMethodsHydrator;
use Lmc\User\Repository\AdapterInterface;
use Lmc\User\Repository\Pdo\Adapter\BaseUserHydratorFactory;
use Lmc\User\Repository\Pdo\Adapter\Pdo;
use Lmc\User\Repository\Pdo\Adapter\PdoFactory;
use Lmc\User\Repository\Pdo\Adapter\UserHydrator;
use Lmc\User\Repository\Pdo\Adapter\UserHydratorFactory;
use Lmc\User\Repository\Pdo\ConfigProvider;
use Lmc\User\Repository\Pdo\Entity\UserFactoryFactory;
use Lmc\User\Repository\Pdo\Options\Options;
use Lmc\User\Repository\Pdo\Options\OptionsFactory;
use Lmc\User\Repository\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesNamespace;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(ConfigProvider::class)]
#[UsesNamespace('Lmc\User\Repository\Pdo')]
final class ConfigProviderTest extends TestCase
{
    public function testProvidesExpectedConfiguration(): void
    {
        self::assertEquals(
            [
                'dependencies' => [
                    'aliases'   => [
                        'lmcuser_user_hydrator' => UserHydrator::class,
                        'lmcuser_base_hydrator' => 'lmcuser_default_hydrator',
                    ],
                    'factories' => [
                        'lmcuser_default_hydrator' => BaseUserHydratorFactory::class,
                        AdapterInterface::class    => PdoFactory::class,
                        Options::class             => OptionsFactory::class,
                        UserHydrator::class        => UserHydratorFactory::class,
                        UserInterface::class       => UserFactoryFactory::class,
                    ],
                ],
            ],
            (new ConfigProvider())()
        );
    }

    /**
     * @param class-string $expectedType
     */
    #[DataProvider('serviceProvider')]
    public function testServiceResolvesToExpectedType(string $service, string $expectedType): void
    {
        self::assertInstanceOf($expectedType, $this->createContainer()->get($service));
    }

    /**
     * @return iterable<string, array{string, class-string}>
     */
    public static function serviceProvider(): iterable
    {
        yield 'options' => [Options::class, Options::class];
        yield 'default hydrator' => ['lmcuser_default_hydrator', ClassMethodsHydrator::class];
        yield 'base hydrator alias' => ['lmcuser_base_hydrator', ClassMethodsHydrator::class];
        yield 'user hydrator' => [UserHydrator::class, UserHydrator::class];
        yield 'user hydrator alias' => ['lmcuser_user_hydrator', UserHydrator::class];
    }

    public function testUserServiceResolvesToUserFactory(): void
    {
        $factory = $this->createContainer()->get(UserInterface::class);

        self::assertIsCallable($factory);
        self::assertInstanceOf(UserInterface::class, $factory());
    }

    #[RequiresPhpExtension('pdo_sqlite')]
    public function testAdapterServiceResolvesToPdoAdapter(): void
    {
        self::assertInstanceOf(Pdo::class, $this->createContainer()->get(AdapterInterface::class));
    }

    /**
     * Minimal container that resolves services using only the provided configuration
     */
    private function createContainer(): ContainerInterface
    {
        /** @var array{aliases: array<string, string>, factories: array<string, class-string>} $dependencies */
        $dependencies = (new ConfigProvider())()['dependencies'];
        $config       = ['lmc_user' => ['pdo' => ['dsn' => 'sqlite::memory:']]];

        $container = $this->createStub(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            static function (string $id) use ($container, $dependencies, $config): mixed {
                if ('config' === $id) {
                    return $config;
                }

                while (isset($dependencies['aliases'][$id])) {
                    $id = $dependencies['aliases'][$id];
                }

                self::assertArrayHasKey($id, $dependencies['factories'], "No factory registered for '$id'");

                /**
                 * @var callable(ContainerInterface): mixed $factory
                 * @psalm-suppress MixedMethodCall
                 */
                $factory = new $dependencies['factories'][$id]();
                return $factory($container);
            }
        );

        return $container;
    }
}
