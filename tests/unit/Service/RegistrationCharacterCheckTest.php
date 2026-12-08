<?php

/**
 * Tests for RegistrationCharacterCheck: which character a registration may bring.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\RegistrationCharacterCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A registration may bring its player's own, active character of the event's world.
 *
 * @spec openspec/specs/event-registration/spec.md
 */
#[CoversClass(RegistrationCharacterCheck::class)]
class RegistrationCharacterCheckTest extends TestCase {

	/** @var array<string, array<string, array<string, mixed>>> Objects by type and id. */
	private array $objects = [];

	protected function setUp(): void {
		$this->objects = [
			'character' => [
				'mirela' => ['id' => 'mirela', 'ocName' => 'p-anna', 'status' => 'active', 'setting' => 'w-north'],
				'ghost' => ['id' => 'ghost', 'ocName' => 'p-anna', 'status' => 'dead', 'setting' => 'w-north'],
			],
			'event' => [
				'e-winter' => ['id' => 'e-winter', 'setting' => 'w-north'],
				'e-south' => ['id' => 'e-south', 'setting' => 'w-south'],
			],
		];
	}//end setUp()

	/**
	 * The check over the objects held; an unknown id throws as the register does.
	 *
	 * @return RegistrationCharacterCheck
	 */
	private function check(): RegistrationCharacterCheck {
		$fetcher = $this->createMock(RegisterObjectFetcher::class);
		$fetcher->method('getObject')->willReturnCallback(
			fn (string $objectType, string $id): array => $this->objects[$objectType][$id] ?? throw new RuntimeException('not found')
		);

		return new RegistrationCharacterCheck(fetcher: $fetcher);
	}//end check()

	public function testAnOwnActiveCharacterOfTheEventsWorldMayCome(): void {
		$this->assertNull($this->check()->refusal(registration: ['player' => 'p-anna', 'character' => 'mirela', 'event' => 'e-winter']));
	}//end testAnOwnActiveCharacterOfTheEventsWorldMayCome()

	public function testACharacterThatCannotBeReadIsRefused(): void {
		$this->assertSame(
			'This character does not exist or is not yours.',
			$this->check()->refusal(registration: ['player' => 'p-anna', 'character' => 'nobody', 'event' => 'e-winter'])
		);
	}//end testACharacterThatCannotBeReadIsRefused()

	public function testSomeoneElsesCharacterIsRefused(): void {
		$this->assertSame(
			'You can only bring one of your own characters.',
			$this->check()->refusal(registration: ['player' => 'p-bram', 'character' => 'mirela', 'event' => 'e-winter'])
		);
	}//end testSomeoneElsesCharacterIsRefused()

	public function testADeadCharacterIsRefused(): void {
		$this->assertSame(
			'A retired or dead character cannot be brought to an event.',
			$this->check()->refusal(registration: ['player' => 'p-anna', 'character' => 'ghost', 'event' => 'e-winter'])
		);
	}//end testADeadCharacterIsRefused()

	public function testACharacterOfAnotherWorldIsRefused(): void {
		$this->assertSame(
			'The character must belong to the world of the event.',
			$this->check()->refusal(registration: ['player' => 'p-anna', 'character' => 'mirela', 'event' => 'e-south'])
		);
	}//end testACharacterOfAnotherWorldIsRefused()

	public function testAnEventThatCannotBeReadSetsNoWorld(): void {
		$this->assertNull($this->check()->refusal(registration: ['player' => 'p-anna', 'character' => 'mirela', 'event' => 'e-gone']));
	}//end testAnEventThatCannotBeReadSetsNoWorld()
}//end class
