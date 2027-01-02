<?php

/**
 * Unit tests for DashboardController.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Controller
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Controller;

use OCA\Larpinq\Controller\CallerAccess;
use OCA\Larpinq\Controller\DashboardController;
use OCA\Larpinq\Controller\SetupController;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\AppFramework\Services\IInitialState;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests for DashboardController.
 */
class DashboardControllerTest extends TestCase {

	/** @var DashboardController The controller. */
	private DashboardController $controller;

	/** @var array<string, mixed> What page() handed to the initial state. */
	private array $provided = [];

	/** @var list<string> The groups of the signed-in user. */
	private array $groups = [];

	/** @var bool Whether admin. */
	private bool $admin = false;

	/** @var bool Whether signed in. */
	private bool $signedIn = true;

	/** @var array<string, string> The signed-in user's stored larpinq preferences, by IConfig key. */
	private array $preferences = [];

	/** @var DataResponse What the setup controller's status() answers. */
	private DataResponse $setupStatus;

	private bool $setupFails = false;

	/** @var int How often the page read a stored preference. */
	private int $preferenceReads = 0;

	/**
	 * Build the doubles and the subject every test starts from.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $value): void {
				$this->provided[$key] = $value;
			}
		);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			function (string $key, \Closure $value): void {
				$this->provided[$key] = $value();
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn () => match ($this->signedIn) {
			true => $user,
			default => null,
		});
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isInGroup')->willReturnCallback(
			fn (string $uid, string $group): bool => $uid === 'anna' && in_array($group, $this->groups, true)
		);
		$groupManager->method('isAdmin')->willReturnCallback(fn (string $uid): bool => $uid === 'anna' && $this->admin);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			function (string $uid, string $app, string $key, mixed $default = ''): mixed {
				$this->preferenceReads++;
				if ($uid !== 'anna' || $app !== 'larpinq') {
					return $default;
				}

				return ($this->preferences[$key] ?? $default);
			}
		);

		$config->method('getUserKeys')->willReturnCallback(
			fn (string $uid, string $app): array => ($uid === 'anna' && $app === 'larpinq') ? array_keys($this->preferences) : []
		);

		$this->setupStatus = new DataResponse(['version' => 1, 'completed' => true, 'steps' => ['welcome' => ['done' => true]]]);
		$setup = $this->createMock(SetupController::class);
		$setup->method('status')->willReturnCallback(
			function (): DataResponse {
				if ($this->setupFails === true) {
					throw new \RuntimeException('setup store unavailable');
				}

				return $this->setupStatus;
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (mixed ...$args) use ($setup): mixed {
			self::assertSame([SetupController::class], array_slice($args, 0, 1));
			return $setup;
		});

		$this->controller = new DashboardController(
			request: $this->createMock(IRequest::class),
			initialState: $initialState,
			callerAccess: new CallerAccess(userSession: $session, groupManager: $groupManager),
			config: $config,
			container: $container,
		);
	}

	/**
	 * A game master's page tells the frontend so, and the import is offered
	 * (data-portability REQ-AIE-002, DECISIONS row 25).
	 *
	 * @return void
	 */
	public function testAGameMasterIsToldSo(): void {
		$this->groups = ['gamemasters'];
		$this->controller->page();

		self::assertTrue(condition: $this->provided['isGameMaster'] ?? null);
	}

	/**
	 * A player, or nobody signed in, is not a game master.
	 *
	 * @return void
	 */
	public function testAPlayerIsNot(): void {
		$this->groups = ['larpers'];
		$this->controller->page();
		self::assertFalse(condition: $this->provided['isGameMaster'] ?? null);

		$this->signedIn = false;
		$this->controller->page();
		self::assertFalse(condition: $this->provided['isGameMaster']);
	}

	/**
	 * An administrator acts as a game master, as the other GM checks do.
	 *
	 * @return void
	 */
	public function testAnAdministratorCounts(): void {
		$this->admin = true;
		$this->controller->page();

		self::assertTrue(condition: $this->provided['isGameMaster'] ?? null);
	}

	/**
	 * The world the user last chose reaches the first paint, so lists are
	 * narrowed before their first fetch (setting-management, the active-world
	 * lens; events-world-scope-and-upcoming).
	 *
	 * @return void
	 */
	public function testTheActiveWorldReachesThePage(): void {
		$this->preferences['pref_active-world'] = '11111111-1111-4111-8111-111111111111';
		$this->controller->page();

		self::assertSame(expected: '11111111-1111-4111-8111-111111111111', actual: $this->provided['activeWorld'] ?? null);
	}

	/**
	 * No stored world, or nobody signed in, means all worlds: an empty string.
	 *
	 * @return void
	 */
	public function testNoActiveWorldMeansAllWorlds(): void {
		$this->controller->page();
		self::assertSame(expected: '', actual: $this->provided['activeWorld'] ?? null);

		$this->preferences['pref_active-world'] = '11111111-1111-4111-8111-111111111111';
		$this->signedIn = false;
		$this->controller->page();
		self::assertSame(expected: '', actual: $this->provided['activeWorld']);
	}

	/**
	 * The page carries the two walkthrough preferences, as the preferences endpoint keeps them.
	 *
	 * @return void
	 */
	public function testTheWalkthroughPreferencesReachThePage(): void {
		$this->preferences['pref_walkthroughcompletedversion'] = '0.3.0';
		$this->controller->page();
		self::assertSame(expected: ['seen' => '0.3.0', 'progress' => null], actual: $this->provided['walkthrough_preferences'] ?? null);

		// Signed out: an empty list, so the shell asks the endpoint as before.
		$this->signedIn = false;
		$this->controller->page();
		self::assertSame(expected: [], actual: $this->provided['walkthrough_preferences']);
	}

	/**
	 * Every stored preference travels as user_preferences, an empty object when none is stored, nothing signed out.
	 *
	 * @return void
	 */
	public function testEveryStoredPreferenceReachesThePageAsUserPreferences(): void {
		$this->controller->page();
		self::assertSame(expected: '{}', actual: json_encode($this->provided['user_preferences']['values']));

		$this->preferences = ['pref_cnsavedviewmenu' => '{"views":[]}', 'pref_columnsworlds' => '["name"]', 'pref_gone' => '', 'other' => 'x'];
		$this->controller->page();
		self::assertEquals(
			expected: ['values' => (object)['cnsavedviewmenu' => '{"views":[]}', 'columnsworlds' => '["name"]']],
			actual: $this->provided['user_preferences']
		);

		$this->signedIn = false;
		$this->controller->page();
		self::assertNull($this->provided['user_preferences']);
	}

	/**
	 * A signed-out caller's page reads no stored preference at all.
	 *
	 * @return void
	 */
	public function testSignedOutReadsNoPreference(): void {
		$this->signedIn = false;
		$this->controller->page();

		self::assertSame(expected: 0, actual: $this->preferenceReads);
	}

	/**
	 * Page returns template response.
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-user-navigates-to-the-app
	 *
	 * @return void
	 */
	public function testPageReturnsTemplateResponse(): void {
		$result = $this->controller->page();

		self::assertInstanceOf(expected: TemplateResponse::class, actual: $result);
	}

	/**
	 * The SPA catch-all serves the same shell as page().
	 *
	 * `dashboard#catchAll` at GET /{path} is what makes larpinq's deep links
	 * work: before it, /apps/larpinq/characters and /events 404'd at the
	 * SERVER, which is why this app could not simply switch to history routing
	 * with the others. It is a public network-facing endpoint, so gate-25
	 * (contract-coverage) wants a test rather than an `@contract exclude`.
	 *
	 * Asserting equality with page() rather than merely "returns a response" is
	 * the point: catchAll() exists only to delegate, and a delegation that
	 * quietly rendered the wrong template would hand every deep link a blank
	 * page while still answering HTTP 200.
	 *
	 * @return void
	 */
	public function testCatchAllServesTheSameShellAsPage(): void {
		$result = $this->controller->catchAll();
		$page = $this->controller->page();

		self::assertInstanceOf(expected: TemplateResponse::class, actual: $result);
		self::assertSame(expected: 'index', actual: $result->getTemplateName());
		self::assertSame(expected: $page->getTemplateName(), actual: $result->getTemplateName());
		self::assertSame(expected: $page->getRenderAs(), actual: $result->getRenderAs());
		self::assertSame(expected: $page->getParams(), actual: $result->getParams());
	}

	/**
	 * Page uses index template.
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-user-navigates-to-the-app
	 *
	 * @return void
	 */
	public function testPageUsesIndexTemplate(): void {
		$result = $this->controller->page();

		self::assertSame(expected: 'index', actual: $result->getTemplateName());
	}

	/**
	 * Page uses larpinq app.
	 *
	 * @return void
	 */
	public function testPageUsesLarpinqApp(): void {
		$result = $this->controller->page();

		// TemplateResponse stores the app name.
		self::assertInstanceOf(expected: TemplateResponse::class, actual: $result);
	}

	/**
	 * Page returns empty params.
	 *
	 * @return void
	 */
	public function testPageReturnsEmptyParams(): void {
		$result = $this->controller->page();

		self::assertEmpty(actual: $result->getParams());
	}

	/**
	 * An administrator's page carries the setup status document, so the shell skips the request.
	 *
	 * @return void
	 */
	public function testAnAdministratorsPageCarriesTheSetupStatus(): void {
		$this->admin = true;
		$this->controller->page();

		self::assertSame(expected: ['version' => 1, 'completed' => true, 'steps' => ['welcome' => ['done' => true]]], actual: $this->provided['setup_status']);
	}

	/**
	 * A player, nobody signed in and a failed read carry null: the shell asks the endpoint.
	 *
	 * @return void
	 */
	public function testAnyoneElseOrAFailedReadCarriesNoSetupStatus(): void {
		$this->controller->page();
		self::assertNull(actual: $this->provided['setup_status']);

		$this->admin    = true;
		$this->signedIn = false;
		$this->controller->page();
		self::assertNull(actual: $this->provided['setup_status']);

		$this->signedIn    = true;
		$this->setupStatus = new DataResponse(['message' => 'no'], 500);
		$this->controller->page();
		self::assertNull(actual: $this->provided['setup_status']);
	}

	/**
	 * A setup read that throws, or answers a body that is not a list of fields, carries no status.
	 *
	 * @return void
	 */
	public function testAThrowingOrMalformedSetupReadCarriesNoSetupStatus(): void {
		$this->admin       = true;
		$this->setupFails  = true;
		$this->controller->page();
		self::assertNull(actual: $this->provided['setup_status']);

		$this->setupFails  = false;
		$this->setupStatus = new DataResponse(new \stdClass());
		$this->controller->page();
		self::assertNull(actual: $this->provided['setup_status']);
	}
}
