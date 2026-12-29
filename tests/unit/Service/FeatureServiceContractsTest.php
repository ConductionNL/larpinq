<?php

/**
 * Tests for the per-component Kernel contract lists
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Kernel\Contracts\CharacterConnectionGuardInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationServiceInterface;
use OCA\Larpinq\Service\CastingServiceContracts;
use OCA\Larpinq\Service\CharacterConnectionGuard;
use OCA\Larpinq\Service\CharacterService;
use OCA\Larpinq\Service\CharacterServiceContracts;
use OCA\Larpinq\Service\EventRosterService;
use OCA\Larpinq\Service\EventServiceContracts;
use OCA\Larpinq\Service\FeedbackAnswers;
use OCA\Larpinq\Service\FormsFeedbackAnswers;
use OCA\Larpinq\Service\RegistrationService;
use OCA\Larpinq\Service\RegistrationServiceContracts;
use OCA\Larpinq\Service\WorldServiceContracts;
use OCA\Larpinq\Service\XpServiceContracts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every component lists only contracts its own services implement, and no
 * contract is claimed by two components.
 */
#[CoversClass(CastingServiceContracts::class)]
#[CoversClass(CharacterServiceContracts::class)]
#[CoversClass(EventServiceContracts::class)]
#[CoversClass(RegistrationServiceContracts::class)]
#[CoversClass(WorldServiceContracts::class)]
#[CoversClass(XpServiceContracts::class)]
final class FeatureServiceContractsTest extends TestCase {

	/**
	 * The component lists with the number of contracts each one binds.
	 *
	 * @return array<string, array{array<class-string, class-string>, int}>
	 */
	public static function componentLists(): array {
		return [
			'casting' => [CastingServiceContracts::ALIASES, 1],
			'characters' => [CharacterServiceContracts::ALIASES, 4],
			'events' => [EventServiceContracts::ALIASES, 5],
			'registration' => [RegistrationServiceContracts::ALIASES, 12],
			'worlds' => [WorldServiceContracts::ALIASES, 3],
			'xp' => [XpServiceContracts::ALIASES, 1],
		];
	}//end componentLists()

	/**
	 * Each entry binds a Kernel contract to a Service class that implements it.
	 *
	 * @param array<class-string, class-string> $aliases  The component's list
	 * @param int                               $expected How many contracts it binds
	 *
	 * @return void
	 */
	#[DataProvider('componentLists')]
	public function testEachEntryBindsAContractToItsImplementation(array $aliases, int $expected): void {
		$this->assertCount($expected, $aliases);
		foreach ($aliases as $interface => $implementation) {
			$this->assertStringStartsWith('OCA\\Larpinq\\Kernel\\Contracts\\', $interface);
			$this->assertStringStartsWith('OCA\\Larpinq\\Service\\', $implementation);
			$this->assertTrue(
				(new ReflectionClass($implementation))->implementsInterface($interface),
				$implementation.' implements '.$interface
			);
		}
	}//end testEachEntryBindsAContractToItsImplementation()

	/**
	 * No contract appears in two component lists, and each sits with its component.
	 *
	 * @return void
	 */
	public function testNoContractIsClaimedTwice(): void {
		$seen = [];
		foreach (self::componentLists() as [$aliases]) {
			foreach (array_keys($aliases) as $interface) {
				$this->assertArrayNotHasKey($interface, $seen, $interface.' is listed twice');
				$seen[$interface] = true;
			}
		}

		$this->assertCount(26, $seen);
		$this->assertSame(CharacterConnectionGuard::class, CastingServiceContracts::ALIASES[CharacterConnectionGuardInterface::class]);
		$this->assertSame(RegistrationService::class, RegistrationServiceContracts::ALIASES[RegistrationServiceInterface::class]);
	}//end testNoContractIsClaimedTwice()

	/**
	 * The components that offer MCP tools list exactly their own tool classes.
	 *
	 * @return void
	 */
	public function testComponentsListTheirMcpToolClasses(): void {
		$this->assertSame(expected: [EventRosterService::class], actual: EventServiceContracts::MCP_TOOLS);
		$this->assertSame(expected: [CharacterService::class], actual: CharacterServiceContracts::MCP_TOOLS);
	}//end testComponentsListTheirMcpToolClasses()

	/**
	 * The Events component binds its own feedback-answers interface to the Forms reader.
	 *
	 * @return void
	 */
	public function testEventsBindsItsOwnFeedbackAnswers(): void {
		$this->assertSame(expected: [FeedbackAnswers::class => FormsFeedbackAnswers::class], actual: EventServiceContracts::OWN_ALIASES);
		$this->assertTrue((new ReflectionClass(FormsFeedbackAnswers::class))->implementsInterface(FeedbackAnswers::class));
	}//end testEventsBindsItsOwnFeedbackAnswers()
}//end class
