<?php

/**
 * BackfillCharacterStatus repair step for Larpinq
 *
 * Gives every stored character without a status the status `active`
 * (characters-status-and-bulk-edit). The event participant picker filters on
 * `status = active`, and a character stored before the status existed has
 * none, so without this step every existing character would drop out of the
 * picker.
 *
 * @category  Repair
 * @package   OCA\Larpinq\Repair
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/character-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Repair;

use OCA\Larpinq\Service\CharacterStatusGuard;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Sets `status: active` on characters that have no status. Idempotent: a
 * character with any status is left alone. Never throws: a character that
 * cannot be saved is logged and the step goes on.
 *
 * @spec openspec/specs/character-management/spec.md
 */
class BackfillCharacterStatus extends RegisterBackfillStep implements IRepairStep {

	/**
	 * Characters read per page.
	 *
	 * @var int
	 */
	private const PAGE = 200;

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/character-management/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Give Larpinq characters without a status the status active';
	}//end getName()

	/**
	 * Run the backfill.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/character-management/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$missing = $this->charactersWithoutStatus();
		} catch (Throwable $e) {
			$output->warning('Could not read the characters, so none got a status: ' . $e->getMessage());
			return;
		}

		$done = 0;
		foreach ($missing as $character) {
			if ($this->giveStatus(character: $character) === true) {
				$done++;
			}
		}

		$output->info($done . ' of ' . count($missing) . ' characters without a status are now active.');
	}//end run()

	/**
	 * Save one character with the default status.
	 *
	 * @param array<string, mixed> $character The stored character.
	 *
	 * @return bool True when the save succeeded.
	 */
	private function giveStatus(array $character): bool {
		$uuid = (string)($character['id'] ?? '');
		unset($character['@self']);
		$character['status'] = CharacterStatusGuard::DEFAULT_STATUS;
		try {
			$this->objectFetcher->saveObject(objectType: 'character', data: $character, uuid: $uuid);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning('Larpinq: could not give character {id} a status', ['id' => $uuid, 'exception' => $e->getMessage()]);
			return false;
		}
	}//end giveStatus()

	/**
	 * Every stored character that has no status. Read in full before any
	 * write, so the writes cannot shift the pages.
	 *
	 * @return array<int, array<string, mixed>> The characters.
	 */
	private function charactersWithoutStatus(): array {
		$missing = [];
		$offset = 0;
		do {
			$page = $this->objectFetcher->getObjects(objectType: 'character', limit: self::PAGE, offset: $offset);
			foreach ($page as $character) {
				if (self::lacksStatus(character: $character) === true) {
					$missing[] = $character;
				}
			}

			$offset += self::PAGE;
			$full = count($page) === self::PAGE;
		} while ($full === true);

		return $missing;
	}//end charactersWithoutStatus()

	/**
	 * Whether a stored character has an id but no status.
	 *
	 * @param array<string, mixed> $character The character.
	 *
	 * @return bool True when its status must be backfilled.
	 */
	private static function lacksStatus(array $character): bool {
		return (string)($character['status'] ?? '') === '' && (string)($character['id'] ?? '') !== '';
	}//end lacksStatus()
}//end class
