<?php

/**
 * Tests that computed XP follows an edited or deleted award.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/larpinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CharacterService;
use OCA\Larpinq\Service\EffectApplier;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The stored awards are the only source of a character's XP, so editing or deleting one changes the next calculation.
 *
 * @covers \OCA\Larpinq\Service\CharacterService
 * @uses   \OCA\Larpinq\Service\EffectApplier
 * @uses   \OCA\Larpinq\Service\EffectRun
 */
class XpAwardEditRecalculationTest extends TestCase {

	/**
	 * The XP the service computes for a character holding these awards.
	 *
	 * @param array<int, array<string, mixed>> $awards The stored awards.
	 * @param string                           $id     The character id.
	 *
	 * @return array<string, mixed> The XP stat.
	 */
	private function xp(array $awards, string $id): array {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $type): array => match ($type) {
				'ability' => [['id' => 'x1', 'name' => 'XP', 'base' => 0]],
				'xpAward' => $awards,
				default => [],
			}
		);

		$service = new CharacterService(
			objectFetcher: $fetcher,
			logger: new NullLogger(),
			effectApplier: new EffectApplier()
		);

		return $service->calculateCharacter(character: ['id' => $id])['stats']['x1'];
	}//end xp()

	/**
	 * Editing the amount of an award changes XP without adding an entry.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-correcting-a-mistaken-award
	 *
	 * @return void
	 */
	public function testACorrectedAwardReplacesTheMistakenAmount(): void {
		$before = $this->xp(awards: [['id' => 'w1', 'character' => 'merlin', 'event' => 'ev1', 'amount' => 3, 'reason' => 'Attended']], id: 'merlin');
		$after  = $this->xp(awards: [['id' => 'w1', 'character' => 'merlin', 'event' => 'ev1', 'amount' => 1, 'reason' => 'Day guest']], id: 'merlin');

		$this->assertSame(expected: 3, actual: $before['value']);
		$this->assertSame(expected: 1, actual: $after['value']);
		$this->assertCount(expectedCount: 1, haystack: $after['audit']);
		$this->assertSame(expected: 'Day guest', actual: $after['audit'][0]['award']['reason']);
	}//end testACorrectedAwardReplacesTheMistakenAmount()

	/**
	 * A deleted award no longer counts; the other awards of the character stay.
	 *
	 * @spec openspec/specs/event-xp-awards/spec.md#scenario-deleting-an-award-lowers-xp
	 *
	 * @return void
	 */
	public function testADeletedAwardNoLongerCounts(): void {
		$both = [
			['id' => 'w1', 'character' => 'morgana', 'amount' => 2, 'reason' => 'Plot'],
			['id' => 'w2', 'character' => 'morgana', 'amount' => 4, 'reason' => 'Finale'],
		];

		$this->assertSame(expected: 6, actual: $this->xp(awards: $both, id: 'morgana')['value']);

		$left = $this->xp(awards: [$both[1]], id: 'morgana');
		$this->assertSame(expected: 4, actual: $left['value']);
		$this->assertCount(expectedCount: 1, haystack: $left['audit']);

		$none = $this->xp(awards: [], id: 'morgana');
		$this->assertSame(expected: 0, actual: $none['value']);
		$this->assertSame(expected: [], actual: $none['audit']);
	}//end testADeletedAwardNoLongerCounts()
}//end class
