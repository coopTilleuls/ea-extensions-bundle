<?php

declare(strict_types=1);

namespace CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Unit;

use CoopTilleuls\Bundle\EAExtensionsBundle\EAExtensionsBundle;
use CoopTilleuls\Bundle\EAExtensionsBundle\Notifications\EasyAdmin\NotificationCrudController;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\Entity\FixtureNotificationRecipient;
use CoopTilleuls\Bundle\EAExtensionsBundle\Tests\Fixtures\FixtureNotificationCrudController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;

final class EAExtensionsBundleTest extends TestCase
{
    public function testBundleCanBeInstantiated(): void
    {
        $this->assertInstanceOf(EAExtensionsBundle::class, new EAExtensionsBundle());
    }

    public function testDefaultPageSizeIsAmongTheDefaultAvailablePageSizes(): void
    {
        $this->processPaginationConfig(['enabled' => true]);

        $this->addToAssertionCount(1);
    }

    public function testMismatchedDefaultPageSizeIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('The "pagination.default_page_size" value must be one of the "pagination.available_page_sizes" values.');

        $this->processPaginationConfig([
            'enabled' => true,
            'default_page_size' => 30,
            'available_page_sizes' => [10, 25, 50, 100],
        ]);
    }

    public function testNonPositiveAutocompletePageSizeIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processPaginationConfig([
            'enabled' => true,
            'autocomplete_page_size' => 0,
        ]);
    }

    public function testNonPositiveEmbeddedPageSizeIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processPaginationConfig([
            'enabled' => true,
            'embedded_page_size' => 0,
        ]);
    }

    public function testMenuOverridesIsDisabledByDefault(): void
    {
        self::assertFalse($this->processDefaultConfig()['menu_overrides']['enabled']);
    }

    public function testCustomizableColumnsIsDisabledByDefaultWithTheDefaultStorage(): void
    {
        $config = $this->processDefaultConfig()['customizable_columns'];

        self::assertFalse($config['enabled']);
        self::assertNull($config['storage_service_id']);
    }

    public function testCrudExportIsDisabledByDefault(): void
    {
        // storage_service_id has no bundle-owned default, so this feature must stay opt-in,
        // or a bare `composer require` fails to boot.
        self::assertFalse($this->processDefaultConfig()['crud_export']['enabled']);
    }

    public function testNotificationsAreDisabledByDefaultWithMercureDisabled(): void
    {
        $config = $this->processNotificationsConfig([]);

        self::assertFalse($config['enabled']);
        self::assertFalse($config['mercure']['enabled']);
    }

    public function testIndexOnlySearchIsDisabledByDefault(): void
    {
        self::assertFalse($this->processDefaultConfig()['index_only_search']['enabled']);
    }

    public function testTabNavigationIsDisabledByDefault(): void
    {
        self::assertFalse($this->processDefaultConfig()['tab_navigation']['enabled']);
    }

    public function testBackToTopIsDisabledByDefaultWithA300pxThreshold(): void
    {
        $config = $this->processDefaultConfig()['back_to_top'];

        self::assertFalse($config['enabled']);
        self::assertSame(300, $config['threshold']);
    }

    public function testDashboardSearchIsDisabledByDefault(): void
    {
        $config = $this->processDefaultConfig()['dashboard_search'];

        self::assertFalse($config['enabled']);
        self::assertSame([], $config['dashboards']);
    }

    public function testNegativeBackToTopThresholdIsRejected(): void
    {
        $bundle = new EAExtensionsBundle();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);

        $configuration = $extension->getConfiguration([], new ContainerBuilder());
        self::assertNotNull($configuration);

        $this->expectException(InvalidConfigurationException::class);

        new Processor()->processConfiguration($configuration, [
            ['back_to_top' => ['enabled' => true, 'threshold' => -1]],
        ]);
    }

    public function testMercureCanBeExplicitlyEnabled(): void
    {
        $config = $this->processNotificationsConfig(['mercure' => ['enabled' => true]]);

        self::assertTrue($config['mercure']['enabled']);
    }

    public function testNotificationsCrudControllerDefaultsToTheBundlesOwn(): void
    {
        self::assertSame(NotificationCrudController::class, $this->processNotificationsConfig([])['crud_controller']);
    }

    public function testNotificationsCrudControllerIgnoresALeadingBackslash(): void
    {
        $config = $this->processNotificationsConfig(['crud_controller' => '\\'.FixtureNotificationCrudController::class]);

        self::assertSame(FixtureNotificationCrudController::class, $config['crud_controller']);
    }

    public function testNotificationTypesHaveNoLabelAndDatesNoTimezoneByDefault(): void
    {
        $config = $this->processNotificationsConfig([]);

        self::assertSame([], $config['types']);
        self::assertNull($config['timezone']);
    }

    public function testAnInvalidNotificationsTimezoneIsRejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processNotificationsConfig(['timezone' => 'Europe/Nowhere']);
    }

    public function testNotificationsCrudControllerMustBeAnEasyAdminCrudController(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->processNotificationsConfig(['crud_controller' => FixtureNotificationRecipient::class]);
    }

    /**
     * @return array<string, mixed>
     */
    private function processDefaultConfig(): array
    {
        $bundle = new EAExtensionsBundle();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);

        $container = new ContainerBuilder();
        $configuration = $extension->getConfiguration([], $container);
        self::assertNotNull($configuration);

        return new Processor()->processConfiguration($configuration, [[]]);
    }

    /**
     * @param array<string, mixed> $paginationConfig
     */
    private function processPaginationConfig(array $paginationConfig): void
    {
        $bundle = new EAExtensionsBundle();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);

        $container = new ContainerBuilder();
        $configuration = $extension->getConfiguration([], $container);
        self::assertNotNull($configuration);

        new Processor()->processConfiguration($configuration, [
            ['pagination' => $paginationConfig],
        ]);
    }

    /**
     * @param array<string, mixed> $notificationsConfig
     *
     * @return array<string, mixed>
     */
    private function processNotificationsConfig(array $notificationsConfig): array
    {
        $bundle = new EAExtensionsBundle();
        $extension = $bundle->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);

        $container = new ContainerBuilder();
        $configuration = $extension->getConfiguration([], $container);
        self::assertNotNull($configuration);

        $processed = new Processor()->processConfiguration($configuration, [
            ['notifications' => $notificationsConfig],
        ]);

        return $processed['notifications'];
    }
}
