<?php

/**
 * The AppHost generic controllers Application::register() binds, and boot().
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\AppInfo;

use OCA\Larpinq\AppInfo\Application;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use RuntimeException;
use stdClass;

/**
 * /api/health and /api/metrics from Routes::standard() resolve to
 * OCA\Larpinq\Controller\HealthController and MetricsController, classes
 * larpinq does not ship. register() must bind both names to factories that
 * build OpenRegister's generic controllers with every dependency in place;
 * a factory that misses the metrics access guard answers 403 to everyone.
 */
#[CoversClass(Application::class)]
#[UsesClass(\OCA\Larpinq\AppInfo\OpenRegisterAutoloader::class)]
#[UsesClass(\OCA\Larpinq\AppInfo\ObjectListenerRegistrar::class)]
#[UsesClass(\OCA\Larpinq\Service\ServiceContractRegistrar::class)]
class ApplicationAppHostGenericsTest extends TestCase {

	/**
	 * Load the stand-ins for OpenRegister's AppHost classes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		require_once __DIR__ . '/fixtures/openregister-apphost-controllers.php';
		require_once __DIR__ . '/fixtures/openregister-apphost-bootstrap.php';
	}//end setUp()

	/**
	 * Run register() and return the service factories it bound, by name.
	 *
	 * @return array<string, callable> The factories.
	 */
	private function registeredFactories(): array {
		$factories = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')
			->willReturnCallback(
				static function (string $name, callable $factory) use (&$factories): void {
					$factories[$name] = $factory;
				}
			);

		$application = (new ReflectionClass(objectOrClass: Application::class))
			->newInstanceWithoutConstructor();
		$application->register($context);

		return $factories;
	}//end registeredFactories()

	/**
	 * A container that answers a distinct object per service id.
	 *
	 * @param array<string, object> $services The services, filled as they are asked for.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(array &$services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->willReturnCallback(
				static function (string $id) use (&$services): object {
					$services[$id] ??= new stdClass();
					return $services[$id];
				}
			);

		return $container;
	}//end container()

	/**
	 * The health route is bound to OpenRegister's generic health controller,
	 * built for larpinq with the request, manifest loader and executor.
	 *
	 * @return void
	 */
	public function testTheHealthControllerIsBuiltWithItsDependencies(): void {
		$factories = $this->registeredFactories();

		$this->assertArrayHasKey(key: 'OCA\Larpinq\Controller\HealthController', array: $factories);

		$services   = [];
		$controller = $factories['OCA\Larpinq\Controller\HealthController']($this->container(services: $services));

		$this->assertInstanceOf(expected: 'OCA\OpenRegister\AppHost\Controller\GenericHealthController', actual: $controller);
		$this->assertSame(
			expected: [
				'appName' => Application::APP_ID,
				'request' => $services['OCP\IRequest'],
				'manifestLoader' => $services['OCA\OpenRegister\AppHost\Observability\ManifestLoader'],
				'executor' => $services['OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor'],
			],
			actual: $controller->args
		);
	}//end testTheHealthControllerIsBuiltWithItsDependencies()

	/**
	 * The metrics route is bound to OpenRegister's generic metrics controller,
	 * built for larpinq with its engine and, above all, its access guard.
	 *
	 * @return void
	 */
	public function testTheMetricsControllerIsBuiltWithItsAccessGuard(): void {
		$factories = $this->registeredFactories();

		$this->assertArrayHasKey(key: 'OCA\Larpinq\Controller\MetricsController', array: $factories);

		$services   = [];
		$controller = $factories['OCA\Larpinq\Controller\MetricsController']($this->container(services: $services));

		$this->assertInstanceOf(expected: 'OCA\OpenRegister\AppHost\Controller\GenericMetricsController', actual: $controller);
		$this->assertSame(
			expected: [
				'appName' => Application::APP_ID,
				'request' => $services['OCP\IRequest'],
				'manifestLoader' => $services['OCA\OpenRegister\AppHost\Observability\ManifestLoader'],
				'engine' => $services['OCA\OpenRegister\AppHost\Observability\MetricsEngine'],
				'accessGuard' => $services['OCA\OpenRegister\AppHost\Observability\MetricsAccessGuard'],
			],
			actual: $controller->args
		);
	}//end testTheMetricsControllerIsBuiltWithItsAccessGuard()

	/**
	 * An OpenRegister whose store-controller helper fails leaves the store
	 * route unbound, but register() carries on with every other registration.
	 *
	 * @return void
	 */
	public function testAFailingStoreAliasDoesNotAbortRegistration(): void {
		$notifiers = 0;
		$factories = [];
		$context   = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')
			->willReturnCallback(
				static function (string $name, callable $factory) use (&$factories): void {
					if (str_ends_with($name, '\StoreController') === true) {
						throw new RuntimeException('helper too old');
					}

					$factories[$name] = $factory;
				}
			);
		$context->method('registerNotifierService')
			->willReturnCallback(
				static function () use (&$notifiers): void {
					$notifiers++;
				}
			);

		$application = (new ReflectionClass(objectOrClass: Application::class))
			->newInstanceWithoutConstructor();
		$application->register($context);

		$this->assertArrayNotHasKey(key: 'OCA\Larpinq\Controller\StoreController', array: $factories);
		$this->assertArrayHasKey(key: 'OCA\Larpinq\Controller\HealthController', array: $factories);
		$this->assertSame(expected: 1, actual: $notifiers, message: 'register() stopped at the failing store alias.');
	}//end testAFailingStoreAliasDoesNotAbortRegistration()

	/**
	 * boot() does no work: initialisation runs in the repair step, so a boot
	 * on every request must not touch the boot context.
	 *
	 * @spec openspec/specs/register-config-json/spec.md#scenario-import-runs-on-boot-when-openregister-is-present
	 *
	 * @return void
	 */
	public function testBootDoesNoWork(): void {
		$context = $this->createMock(IBootContext::class);
		$context->expects($this->never())->method($this->anything());

		$application = (new ReflectionClass(objectOrClass: Application::class))
			->newInstanceWithoutConstructor();
		$application->boot($context);
	}//end testBootDoesNoWork()
}//end class
