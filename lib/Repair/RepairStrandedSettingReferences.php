<?php

/**
 * RepairStrandedSettingReferences repair step for Larpinq
 *
 * Empties the `setting` of every row whose world no longer exists, so the row
 * counts as shared under every lens again (setting-management, "Stranded
 * setting reference does not break the entity"). Nothing is deleted.
 *
 * @category  Repair
 * @package   OCA\Larpinq\Repair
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

namespace OCA\Larpinq\Repair;

use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Idempotent: a row whose world exists, or that has no world, is left alone.
 * Never throws: when the worlds cannot be read nothing is changed, and a row
 * that cannot be saved is logged while the step goes on.
 *
 * @spec openspec/specs/setting-management/spec.md
 */
class RepairStrandedSettingReferences extends RegisterBackfillStep implements IRepairStep {

	/**
	 * The ids of the worlds that exist, read once per run.
	 *
	 * @var array<string, true>
	 */
	private array $worlds = [];

	/**
	 * Rows read per page.
	 *
	 * @var int
	 */
	private const PAGE = 200;

	/**
	 * The object types that carry a `setting` reference.
	 *
	 * @var list<string>
	 */
	private const SCOPED_TYPES = ['character', 'ability', 'skill', 'item', 'condition', 'effect', 'event'];

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/setting-management/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Make Larpinq rows that point at a deleted world shared again';
	}//end getName()

	/**
	 * Run the repair.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/setting-management/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$worlds = $this->existingWorlds(output: $output);
		if ($worlds === null) {
			return;
		}

		$this->worlds = $worlds;
		$repaired     = 0;
		foreach (self::SCOPED_TYPES as $type) {
			$repaired += $this->repairType(objectType: $type, output: $output);
		}

		$output->info($repaired . ' rows pointed at a deleted world and are now shared.');
		$this->logger->info('Larpinq: {count} stranded setting references repaired', ['count' => $repaired]);
	}//end run()

	/**
	 * The ids of the worlds that exist, or null (with a warning) when they
	 * cannot be read, so nothing is repaired on a partial picture.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return array<string, true>|null
	 */
	private function existingWorlds(IOutput $output): ?array {
		try {
			$worlds = [];
			foreach ($this->allRows(objectType: 'setting') as $world) {
				$worlds[(string)($world['id'] ?? '')] = true;
			}
		} catch (Throwable $e) {
			$output->warning('Could not read the worlds, so no reference was repaired: ' . $e->getMessage());
			return null;
		}

		return $worlds;
	}//end existingWorlds()

	/**
	 * Empty the stranded `setting` of one object type.
	 *
	 * @param string  $objectType The object type.
	 * @param IOutput $output     The output.
	 *
	 * @return int The rows repaired.
	 */
	private function repairType(string $objectType, IOutput $output): int {
		try {
			$rows = $this->allRows(objectType: $objectType);
		} catch (Throwable $e) {
			$output->warning('Could not read the ' . $objectType . ' rows: ' . $e->getMessage());
			return 0;
		}

		$done = 0;
		foreach ($rows as $row) {
			$done += $this->repairRow(objectType: $objectType, row: $row);
		}

		return $done;
	}//end repairType()

	/**
	 * Empty one row's `setting` when it names a world that no longer exists.
	 *
	 * @param string               $objectType The object type.
	 * @param array<string, mixed> $row        The row.
	 *
	 * @return int 1 when the row was repaired, else 0.
	 */
	private function repairRow(string $objectType, array $row): int {
		$uuid = $this->strandedUuid(row: $row);
		if ($uuid === null) {
			return 0;
		}

		unset($row['@self']);
		$row['setting'] = '';

		return $this->saveRow(objectType: $objectType, row: $row);
	}//end repairRow()

	/**
	 * Save a repaired row under its own id; a failure is logged, not thrown.
	 *
	 * @param string               $objectType The object type.
	 * @param array<string, mixed> $row        The repaired row.
	 *
	 * @return int 1 when saved, else 0.
	 */
	private function saveRow(string $objectType, array $row): int {
		$uuid = (string)($row['id'] ?? '');
		try {
			$this->objectFetcher->saveObject(objectType: $objectType, data: $row, uuid: $uuid);
			return 1;
		} catch (Throwable $e) {
			$this->logger->warning(
				'Larpinq: could not repair the setting of {type} {id}',
				['type' => $objectType, 'id' => $uuid, 'exception' => $e->getMessage()]
			);
			return 0;
		}
	}//end saveRow()

	/**
	 * The row's uuid when its `setting` names a world that no longer exists,
	 * else null.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string|null
	 */
	private function strandedUuid(array $row): ?string {
		$world = (string)($row['setting'] ?? '');
		$uuid  = (string)($row['id'] ?? '');
		if ($world === '' || $uuid === '' || isset($this->worlds[$world]) === true) {
			return null;
		}

		return $uuid;
	}//end strandedUuid()

	/**
	 * Every stored row of an object type, read in full before any write so the
	 * writes cannot shift the pages.
	 *
	 * @param string $objectType The object type.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function allRows(string $objectType): array {
		$all = [];
		$offset = 0;
		do {
			$page = $this->objectFetcher->getObjects(objectType: $objectType, limit: self::PAGE, offset: $offset);
			array_push($all, ...$page);
			$offset += self::PAGE;
			$full = count($page) === self::PAGE;
		} while ($full === true);

		return $all;
	}//end allRows()
}//end class
