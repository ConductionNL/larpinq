<?php

/**
 * RepairStrandedSettingReferencesTest.
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Repair
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/setting-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Repair;

use OCA\Larpinq\Repair\RepairStrandedSettingReferences;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Rows that point at a deleted world become shared again, and nothing else changes.
 *
 * @covers \OCA\Larpinq\Repair\RepairStrandedSettingReferences
 *
 * @spec openspec/specs/setting-management/spec.md
 */
class RepairStrandedSettingReferencesTest extends TestCase {

	/**
	 * A fetcher serving fixed rows per object type and recording every save.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows  The rows by object type.
	 * @param array<int, array<string, mixed>>                $saved The saves, filled by reference.
	 *
	 * @return RegisterObjectFetcher&\PHPUnit\Framework\MockObject\MockObject The fetcher.
	 */
	private function fetcher(array $rows, array &$saved): RegisterObjectFetcher {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $objectType, ?int $limit = null, ?int $offset = null): array => array_slice($rows[$objectType] ?? [], (int)$offset, (int)$limit)
		);
		$fetcher->method('saveObject')->willReturnCallback(
			static function (string $objectType, array $data, ?string $uuid = null) use (&$saved): array {
				$saved[] = ['type' => $objectType, 'uuid' => $uuid, 'data' => $data];
				return $data;
			}
		);

		return $fetcher;
	}//end fetcher()

	/**
	 * Only a row whose world is gone is written, with an empty setting and its
	 * other fields unchanged; a live world, no world and other types are untouched.
	 *
	 * @return void
	 */
	public function testARowOfADeletedWorldBecomesShared(): void {
		$saved = [];
		$fetcher = $this->fetcher(
			rows: [
				'setting' => [['id' => 'w1']],
				'character' => [
					['id' => 'c1', 'name' => 'Live', 'setting' => 'w1'],
					['id' => 'c2', 'name' => 'Stranded', 'setting' => 'gone', '@self' => ['id' => 'c2']],
					['id' => 'c3', 'name' => 'Shared', 'setting' => ''],
					['id' => 'c4', 'name' => 'Unscoped'],
				],
				'skill' => [['id' => 's1', 'name' => 'Relic Lore', 'setting' => 'gone']],
			],
			saved: $saved
		);

		(new RepairStrandedSettingReferences(objectFetcher: $fetcher, logger: $this->createMock(originalClassName: LoggerInterface::class)))->run(
			$this->createMock(originalClassName: IOutput::class)
		);

		$this->assertSame(
			expected: [
				['type' => 'character', 'uuid' => 'c2', 'data' => ['id' => 'c2', 'name' => 'Stranded', 'setting' => '']],
				['type' => 'skill', 'uuid' => 's1', 'data' => ['id' => 's1', 'name' => 'Relic Lore', 'setting' => '']],
			],
			actual: $saved
		);
	}//end testARowOfADeletedWorldBecomesShared()

	/**
	 * Run again after a repair, nothing is written.
	 *
	 * @return void
	 */
	public function testItIsIdempotent(): void {
		$saved = [];
		$fetcher = $this->fetcher(rows: ['setting' => [], 'event' => [['id' => 'e1', 'setting' => '']]], saved: $saved);

		(new RepairStrandedSettingReferences(objectFetcher: $fetcher, logger: $this->createMock(originalClassName: LoggerInterface::class)))->run(
			$this->createMock(originalClassName: IOutput::class)
		);

		$this->assertSame(expected: [], actual: $saved);
	}//end testItIsIdempotent()

	/**
	 * Unreadable worlds change nothing; a failed save is logged and the step goes on.
	 *
	 * @return void
	 */
	public function testFailuresNeverStopTheUpgrade(): void {
		$broken = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$broken->method('getObjects')->willThrowException(new \RuntimeException('no register'));
		$broken->expects($this->never())->method('saveObject');
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning');
		(new RepairStrandedSettingReferences(objectFetcher: $broken, logger: $this->createMock(originalClassName: LoggerInterface::class)))->run($output);

		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$items = [['id' => 'i1', 'setting' => 'gone']];
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $objectType): array => match ($objectType) {
				'item' => $items,
				default => [],
			}
		);
		$fetcher->expects($this->once())->method('saveObject')->willThrowException(new \RuntimeException('locked'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		(new RepairStrandedSettingReferences(objectFetcher: $fetcher, logger: $logger))->run($this->createMock(originalClassName: IOutput::class));
	}//end testFailuresNeverStopTheUpgrade()

	/**
	 * A type whose rows cannot be read is skipped with a warning; the other
	 * types are still repaired.
	 *
	 * @return void
	 */
	public function testAnUnreadableTypeIsSkippedAndTheRestRepaired(): void {
		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObjects')->willReturnCallback(
			static fn (string $objectType): array => match ($objectType) {
				'setting' => [['id' => 'w1']],
				'character' => throw new \RuntimeException('no schema'),
				'item' => [['id' => 'i1', 'setting' => 'gone']],
				default => [],
			}
		);
		$fetcher->expects($this->once())->method('saveObject')
			->with('item', ['id' => 'i1', 'setting' => ''], 'i1')
			->willReturnArgument(1);
		$output = $this->createMock(originalClassName: IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('character'));
		(new RepairStrandedSettingReferences(objectFetcher: $fetcher, logger: $this->createMock(originalClassName: LoggerInterface::class)))->run($output);
	}//end testAnUnreadableTypeIsSkippedAndTheRestRepaired()

	/**
	 * The step names what it does.
	 *
	 * @return void
	 */
	public function testName(): void {
		$step = new RepairStrandedSettingReferences(
			objectFetcher: $this->createMock(originalClassName: RegisterObjectFetcher::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertSame(expected: 'Make Larpinq rows that point at a deleted world shared again', actual: $step->getName());
	}//end testName()
}//end class
