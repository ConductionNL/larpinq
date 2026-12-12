<?php

/**
 * Who reads and writes the eight rule schemas once game masters manage the
 * register (DECISIONS rows 25 and 27, data-portability REQ-AIE-002).
 *
 * In OpenRegister a schema with an EMPTY authorization block takes the
 * REGISTER's block as its baseline (PermissionHandler::resolveAuthorizationRaw),
 * and a non-empty block refuses every action it does not list. So a register
 * block holding only `manage` would refuse read and write on every rule-less
 * schema to everyone but administrators. The eight schemas therefore declare
 * their own rules first: read for every signed-in user, create, update and
 * delete for game masters.
 *
 * The verdicts come from OpenRegister's REAL evaluator, loaded from an
 * OpenRegister checkout: `OPENREGISTER_LIB`, or the `openregister` app beside
 * this one (the Nextcloud apps directory, as in the PHPUnit CI job). Without
 * one the verdict tests are skipped and say so; the declaration tests always
 * run.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Settings
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Settings;

require_once __DIR__ . '/../Support/RealPermissionHandler.php';
require_once __DIR__ . '/../Support/RegisterAnswers.php';

use Composer\Autoload\ClassLoader;
use OCA\Larpinq\AppInfo\Application;
use OCA\Larpinq\Service\ConfigFileLoaderService;
use OCA\Larpinq\Tests\Unit\Support\RealPermissionHandler;
use OCA\Larpinq\Tests\Unit\Support\RegisterAnswers;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;

/**
 * The rule schemas keep their readers and gain writers, and game masters import.
 *
 * Each test runs in its own process: an earlier test in the suite may already
 * have loaded the test-only `Db\Schema` stub, and the evaluator needs the real one.
 */
#[RunTestsInSeparateProcesses]
class RuleSchemaAuthorizationTest extends TestCase {

	/**
	 * The eight schemas that had no rules of their own, by register key.
	 *
	 * @var list<string>
	 */
	private const RULE_SCHEMAS = ['player', 'ability', 'skill', 'item', 'condition', 'effect', 'event', 'setting'];

	/**
	 * The schemas a rules marshal writes.
	 *
	 * @var list<string>
	 */
	private const RULES_MARSHAL_SCHEMAS = ['ability', 'skill', 'item', 'condition', 'effect'];

	/**
	 * The block each of the eight declares.
	 *
	 * @var array<string, list<string>>
	 */
	private const RULE_BLOCK = [
		'read' => ['authenticated'],
		'create' => [Application::GM_GROUP],
		'update' => [Application::GM_GROUP],
		'delete' => [Application::GM_GROUP],
	];

	/**
	 * The two record schemas read by game masters and the record's owner only.
	 *
	 * @var list<string>
	 */
	private const RECORD_SCHEMAS = ['xpAward', 'attendance'];

	/**
	 * The player and the game master, by their Nextcloud groups.
	 *
	 * @var array<string, list<string>>
	 */
	private const USERS = [
		'player' => ['larpers'],
		'game master' => [Application::GM_GROUP, 'larpers'],
	];

	/**
	 * The register as OpenRegister imports it: monolith plus every fragment.
	 *
	 * @return array<string, mixed> The merged register.
	 */
	private function mergedRegister(): array {
		$appPath = dirname(__DIR__, 3);
		$monolith = json_decode((string)file_get_contents($appPath . '/lib/Settings/larpinq_register.json'), true);
		$this->assertIsArray(actual: $monolith);

		$reflection = new ReflectionClass(ConfigFileLoaderService::class);
		$loader = $reflection->newInstanceWithoutConstructor();
		$merge = $reflection->getMethod('mergeRegisterFragments');
		$merge->setAccessible(true);

		// @var array<string, mixed> $merged
		$merged = $merge->invoke($loader, $monolith, $appPath);
		return $merged;
	}//end mergedRegister()

	/**
	 * Put OpenRegister's classes on the path, or skip the test.
	 *
	 * The prefix is PREPENDED, so the real OpenRegister wins over every stub
	 * under tests/stubs that is not loaded yet: the evaluator needs the real
	 * `Db\Schema`, and the test-only Schema stub lacks its authorization block.
	 *
	 * @return void
	 */
	private function requireOpenRegister(): void {
		$candidates = [(string)getenv('OPENREGISTER_LIB'), dirname(__DIR__, 4) . '/openregister/lib'];
		foreach ($candidates as $lib) {
			if ($lib !== '' && is_file($lib . '/Service/Object/PermissionHandler.php') === true) {
				foreach (ClassLoader::getRegisteredLoaders() as $loader) {
					$loader->addPsr4('OCA\\OpenRegister\\', rtrim($lib, '/') . '/', true);
				}

				return;
			}
		}

		$this->markTestSkipped(message: 'OpenRegister is not on the path; set OPENREGISTER_LIB to its lib/ to run the real evaluator.');
	}//end requireOpenRegister()

	/**
	 * OpenRegister's verdict for a signed-in user on a schema of the larpinq register.
	 *
	 * @param array<string, mixed>      $schemaAuthorization   The schema's block.
	 * @param array<string, mixed>|null $registerAuthorization The register's block.
	 * @param list<string>              $groups                The user's groups.
	 * @param string                    $action                read, create, update or delete.
	 * @param string|null               $owner                 The record's owner, or null for a schema-level check.
	 *
	 * @return bool Whether OpenRegister lets the user through.
	 */
	private function verdict(array $schemaAuthorization, ?array $registerAuthorization, array $groups, string $action, ?string $owner=null): bool {
		$schema = new \OCA\OpenRegister\Db\Schema();
		$schema->setId(7);
		$schema->setAuthorization($schemaAuthorization);
		$register = new \OCA\OpenRegister\Db\Register();
		$register->setId(3);
		$register->setAuthorization($registerAuthorization);

		$registers = $this->createMock(originalClassName: \OCA\OpenRegister\Db\RegisterMapper::class);
		$registers->method('getFirstRegisterWithSchema')->willReturn(3);
		$registers->method('find')->willReturn($register);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => RegisterAnswers::onlyService(id: $id, bound: \OCA\OpenRegister\Db\RegisterMapper::class, service: $registers)
		);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturn($user);
		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$handler = RealPermissionHandler::build(
			deps: [
				'userSession' => $session,
				'userManager' => $users,
				'groupManager' => $groupManager,
				'schemaMapper' => $this->createMock(originalClassName: \OCA\OpenRegister\Db\SchemaMapper::class),
				'objectEntityMapper' => $this->createMock(originalClassName: \OCA\OpenRegister\Db\MagicMapper::class),
				'conditionMatcher' => $this->createMock(originalClassName: \OCA\OpenRegister\Service\ConditionMatcher::class),
				'appConfig' => $this->createMock(originalClassName: IAppConfig::class),
				'logger' => new NullLogger(),
				'container' => $container,
			]
		);

		$ask = (new \OCA\OpenRegister\Service\Object\PermissionAsk(schema: $schema, action: $action))
			->askedBy(userId: 'anna', objectOwner: $owner);
		return $handler->hasPermission(ask: $ask);
	}//end verdict()

	/**
	 * OpenRegister's register import check for a signed-in user.
	 *
	 * @param array<string, mixed>|null $registerAuthorization The register's block.
	 * @param list<string>              $groups                The user's groups.
	 *
	 * @return bool Whether RegistersController::import lets the user through.
	 */
	private function mayImport(?array $registerAuthorization, array $groups): bool {
		$register = new \OCA\OpenRegister\Db\Register();
		$register->setAuthorization($registerAuthorization);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($groupManager);

		$class = \OCA\OpenRegister\Controller\RegistersController::class;
		$controller = (new ReflectionClass($class))->newInstanceWithoutConstructor();
		\Closure::bind(
			function () use ($session, $groupManager, $container): void {
				$this->userSession = $session;
				$this->groupManager = $groupManager;
				$this->container = $container;
			},
			$controller,
			$class
		)();
		$check = new \ReflectionMethod($class, 'checkRegisterManagePermission');
		$check->setAccessible(true);

		return $check->invoke($controller, $register) === true;
	}//end mayImport()

	/**
	 * Each of the eight declares read for signed-in users and writes for game masters.
	 *
	 * @return void
	 */
	public function testEveryRuleSchemaDeclaresItsOwnRules(): void {
		$schemas = $this->mergedRegister()['components']['schemas'];
		foreach (self::RULE_SCHEMAS as $key) {
			$expected = self::RULE_BLOCK;
			if (in_array($key, self::RULES_MARSHAL_SCHEMAS, true) === true) {
				// Rules marshals write the five rule schemas (admin-staff-roles-and-invites D2).
				$expected['create'] = [Application::ROLE_RULES, Application::GM_GROUP];
				$expected['update'] = [Application::ROLE_RULES, Application::GM_GROUP];
			}

			$actual = $schemas[$key]['authorization'] ?? [];
			ksort($expected);
			ksort($actual);
			$this->assertSame(expected: $expected, actual: $actual, message: "{$key} must declare its own rules");
		}
	}//end testEveryRuleSchemaDeclaresItsOwnRules()

	/**
	 * No schema falls back to the register's block, which holds only manage.
	 *
	 * @return void
	 */
	public function testNoSchemaFallsBackToTheRegisterBlock(): void {
		foreach ($this->mergedRegister()['components']['schemas'] as $key => $schema) {
			$this->assertNotEmpty(
				actual: $schema['authorization'] ?? null,
				message: "{$key} has no rules, so the register's manage-only block would become its rules"
			);
		}
	}//end testNoSchemaFallsBackToTheRegisterBlock()

	/**
	 * A player reads all eight and writes none of them.
	 *
	 * @return void
	 */
	public function testAPlayerReadsButCannotWriteTheRuleSchemas(): void {
		$this->requireOpenRegister();
		$register = $this->mergedRegister()['components'];
		foreach (self::RULE_SCHEMAS as $key) {
			$block = ($register['schemas'][$key]['authorization'] ?? []);
			$registerBlock = ($register['registers']['larpinq']['authorization'] ?? null);
			$this->assertTrue(
				condition: $this->verdict(schemaAuthorization: $block, registerAuthorization: $registerBlock, groups: self::USERS['player'], action: 'read'),
				message: "a player reads {$key}"
			);
			foreach (['create', 'update', 'delete'] as $action) {
				$this->assertFalse(
					condition: $this->verdict(schemaAuthorization: $block, registerAuthorization: $registerBlock, groups: self::USERS['player'], action: $action),
					message: "a player cannot {$action} {$key}"
				);
			}
		}
	}//end testAPlayerReadsButCannotWriteTheRuleSchemas()

	/**
	 * A game master reads and writes all eight, and imports.
	 *
	 * @return void
	 */
	public function testAGameMasterWritesAndImports(): void {
		$this->requireOpenRegister();
		$register = $this->mergedRegister()['components'];
		$registerBlock = ($register['registers']['larpinq']['authorization'] ?? null);
		foreach (self::RULE_SCHEMAS as $key) {
			foreach (['read', 'create', 'update', 'delete'] as $action) {
				$this->assertTrue(
					condition: $this->verdict(
						schemaAuthorization: ($register['schemas'][$key]['authorization'] ?? []),
						registerAuthorization: $registerBlock,
						groups: self::USERS['game master'],
						action: $action
					),
					message: "a game master may {$action} {$key}"
				);
			}
		}

		$this->assertTrue(
			condition: $this->mayImport(registerAuthorization: $registerBlock, groups: self::USERS['game master']),
			message: 'a game master imports'
		);
		$this->assertFalse(
			condition: $this->mayImport(registerAuthorization: $registerBlock, groups: self::USERS['player']),
			message: 'a player does not import'
		);
	}//end testAGameMasterWritesAndImports()

	/**
	 * The register's rule changes no read verdict on any schema: whoever read a
	 * schema without it reads it with it.
	 *
	 * @return void
	 */
	public function testNobodyLosesRead(): void {
		$this->requireOpenRegister();
		$register = $this->mergedRegister()['components'];
		$registerBlock = ($register['registers']['larpinq']['authorization'] ?? null);
		foreach ($register['schemas'] as $key => $schema) {
			foreach (self::USERS as $who => $groups) {
				$without = $this->verdict(schemaAuthorization: ($schema['authorization'] ?? []), registerAuthorization: null, groups: $groups, action: 'read');
				$with = $this->verdict(
					schemaAuthorization: ($schema['authorization'] ?? []),
					registerAuthorization: $registerBlock,
					groups: $groups,
					action: 'read'
				);
				$this->assertSame(expected: $without, actual: $with, message: "the {$who} read verdict on {$key} must not change with the register's rule");
			}
		}
	}//end testNobodyLosesRead()

	/**
	 * XP awards and attendance are read by game masters only, never by every
	 * signed-in user and never without signing in (DECISIONS row 30).
	 *
	 * @return void
	 */
	public function testXpAwardsAndAttendanceDeclareGameMastersAsTheirReaders(): void {
		$schemas = $this->mergedRegister()['components']['schemas'];
		foreach (self::RECORD_SCHEMAS as $key) {
			// Attendance is also read and written by stewards at the gate
			// (admin-staff-roles-and-invites D3); XP awards stay game masters only.
			$expected = [Application::GM_GROUP];
			if ($key === 'attendance') {
				$expected[] = Application::ROLE_STEWARDS;
			}

			$this->assertSame(
				expected: $expected,
				actual: ($schemas[$key]['authorization']['read'] ?? null),
				message: "{$key} is read by game masters"
			);
			$this->assertSame(
				expected: $expected,
				actual: ($schemas[$key]['authorization']['create'] ?? null),
				message: "{$key} is written by game masters"
			);
		}
	}//end testXpAwardsAndAttendanceDeclareGameMastersAsTheirReaders()

	/**
	 * A game master reads every award and attendance record, the record's owner
	 * reads their own, and another player reads none.
	 *
	 * @return void
	 */
	public function testGameMastersAndTheOwnerReadXpAwardsAndAttendance(): void {
		$this->requireOpenRegister();
		$register = $this->mergedRegister()['components'];
		$registerBlock = ($register['registers']['larpinq']['authorization'] ?? null);
		foreach (self::RECORD_SCHEMAS as $key) {
			$block = ($register['schemas'][$key]['authorization'] ?? []);
			$this->assertTrue(
				condition: $this->verdict(
					schemaAuthorization: $block,
					registerAuthorization: $registerBlock,
					groups: self::USERS['game master'],
					action: 'read',
					owner: 'gerrit'
				),
				message: "a game master reads a {$key} record someone else owns"
			);
			$this->assertTrue(
				condition: $this->verdict(
					schemaAuthorization: $block,
					registerAuthorization: $registerBlock,
					groups: self::USERS['player'],
					action: 'read',
					owner: 'anna'
				),
				message: "the owner reads her own {$key} record"
			);
			$this->assertFalse(
				condition: $this->verdict(
					schemaAuthorization: $block,
					registerAuthorization: $registerBlock,
					groups: self::USERS['player'],
					action: 'read',
					owner: 'gerrit'
				),
				message: "a player does not read a {$key} record she does not own"
			);
			$this->assertFalse(
				condition: $this->verdict(schemaAuthorization: $block, registerAuthorization: $registerBlock, groups: self::USERS['player'], action: 'read'),
				message: "a player does not read {$key} records at schema level"
			);
			$this->assertFalse(
				condition: $this->verdict(schemaAuthorization: $block, registerAuthorization: $registerBlock, groups: self::USERS['player'], action: 'create'),
				message: "a player does not create {$key} records"
			);
		}
	}//end testGameMastersAndTheOwnerReadXpAwardsAndAttendance()

	/**
	 * Access codes are read by game masters only; options by players too
	 * (registration-ticket-types-and-options REQ-RTO-003).
	 *
	 * @return void
	 */
	public function testOnlyGameMastersReadAccessCodes(): void {
		$this->requireOpenRegister();
		$register = $this->mergedRegister()['components'];
		$registerBlock = ($register['registers']['larpinq']['authorization'] ?? null);
		$codes = ($register['schemas']['accessCode']['authorization'] ?? null);
		$this->assertNotNull(actual: $codes, message: 'the accessCode schema declares its rules');
		$this->assertTrue(
			condition: $this->verdict(schemaAuthorization: $codes, registerAuthorization: $registerBlock, groups: self::USERS['game master'], action: 'read'),
			message: 'a game master reads codes'
		);
		$this->assertFalse(
			condition: $this->verdict(schemaAuthorization: $codes, registerAuthorization: $registerBlock, groups: self::USERS['player'], action: 'read'),
			message: 'a player does not read codes'
		);
		$this->assertFalse(
			condition: $this->verdict(schemaAuthorization: $codes, registerAuthorization: $registerBlock, groups: self::USERS['player'], action: 'create'),
			message: 'a player does not make codes'
		);
		$options = ($register['schemas']['registrationOption']['authorization'] ?? []);
		$this->assertTrue(
			condition: $this->verdict(schemaAuthorization: $options, registerAuthorization: $registerBlock, groups: self::USERS['player'], action: 'read'),
			message: 'a player reads the options'
		);
		$this->assertFalse(
			condition: $this->verdict(schemaAuthorization: $options, registerAuthorization: $registerBlock, groups: self::USERS['player'], action: 'update'),
			message: 'a player does not change an option'
		);
	}//end testOnlyGameMastersReadAccessCodes()
}//end class
