<?php

/**
 * CharacterStatsPresenter for Larpinq
 *
 * Turns the stat engine's per-ability audit into the stat sheet: each ability
 * with its base, its final value and the ordered modifiers that moved it, each
 * named by the skill, item, condition, event or XP award behind it. XP earned,
 * spent and left come from the same audit, so they cannot disagree with the
 * budget check.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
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

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\RegisterObjectFetcherInterface;
use OCA\Larpinq\Support\ReadsRowText;

/**
 * Presents computed character stats with their sources.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/character-management/spec.md
 */
class CharacterStatsPresenter {
	use ReadsRowText;

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcherInterface|null $objectFetcher Reads the abilities' worlds; without it the sheet keeps every ability.
	 */
	public function __construct(
		private readonly ?RegisterObjectFetcherInterface $objectFetcher = null,
	) {
	}//end __construct()

	/**
	 * The scores that belong on the character's sheet (REQ-CSP-007): an ability of its own world,
	 * a shared one, or one a modifier changed. A character without a world keeps every ability.
	 *
	 * @param array<array-key, mixed> $stats The engine's stats map, abilityId => score.
	 * @param string                  $world The character's world, or '' for none.
	 *
	 * @return array<array-key, mixed> The stats map without the untouched abilities of other worlds.
	 *
	 * @spec openspec/specs/character-management/spec.md#requirement-the-stats-tab-lists-the-abilities-of-the-characters-world-req-csp-007
	 */
	public function onSheet(array $stats, string $world): array {
		if ($world === '' || $this->objectFetcher === null) {
			return $stats;
		}

		$worlds = $this->abilityWorlds(fetcher: $this->objectFetcher);

		return array_filter(
			$stats,
			static fn (mixed $score, int|string $abilityId): bool => self::keeps(
				score: $score,
				inWorld: in_array($worlds[(string)$abilityId] ?? '', ['', $world], true)
			),
			ARRAY_FILTER_USE_BOTH
		);
	}//end onSheet()

	/**
	 * Whether one score stays on the sheet: an ability of the character's world (or shared), or one a modifier changed.
	 *
	 * @param mixed $score   The ability's computed score.
	 * @param bool  $inWorld Whether the ability is shared, unknown or of the character's world.
	 *
	 * @return bool True when the ability belongs on the sheet.
	 */
	private static function keeps(mixed $score, bool $inWorld): bool {
		if ($inWorld === true) {
			return true;
		}

		return is_array($score) === true && empty($score['audit']) === false;
	}//end keeps()

	/**
	 * The world of every ability.
	 *
	 * @param RegisterObjectFetcherInterface $fetcher Reads the abilities.
	 *
	 * @return array<string, string> Ability id => world id; an empty world means shared by every world.
	 */
	private function abilityWorlds(RegisterObjectFetcherInterface $fetcher): array {
		$worlds = [];
		foreach ($fetcher->getObjects(objectType: 'ability') as $ability) {
			if (is_array($ability) === true && isset($ability['id']) === true) {
				$worlds[(string)$ability['id']] = (string)($ability['setting'] ?? '');
			}
		}

		return $worlds;
	}//end abilityWorlds()

	/**
	 * The stat sheet for one computed character.
	 *
	 * @param array<string, array<string, mixed>> $stats The engine's `stats` map (abilityId => name, base, value, audit).
	 * @param string|null $xpAbilityId The XP ability, from SkillRequirementService::resolveXpAbility() so the
	 *                                 sheet and the budget check read the same ability.
	 *
	 * @return array{abilities: array<int, array<string, mixed>>, xp: array{ability: string, earned: int, spent: int, left: int}|null} The sheet.
	 *
	 * @spec openspec/specs/character-management/spec.md
	 */
	public function present(array $stats, ?string $xpAbilityId): array {
		$abilities = [];
		foreach ($stats as $abilityId => $score) {
			$abilities[] = $this->abilityLine(abilityId: (string)$abilityId, score: $score);
		}

		return [
			'abilities' => $abilities,
			'xp' => $this->xpLine(abilities: $abilities, xpAbilityId: $xpAbilityId),
		];
	}//end present()

	/**
	 * One ability of the stat sheet: its name, base and final value, and the modifiers between them.
	 *
	 * @param string               $abilityId The ability.
	 * @param array<string, mixed> $score     Its computed score, with `name`, `base`, `value` and `audit`.
	 *
	 * @return array{id: string, name: string, base: int, final: int, modifiers: list<array<string, mixed>>}
	 */
	private function abilityLine(string $abilityId, array $score): array {
		return [
			'id' => $abilityId,
			'name' => (string)($score['name'] ?? ''),
			'base' => (int)($score['base'] ?? 0),
			'final' => (int)($score['value'] ?? 0),
			'modifiers' => $this->modifiers(audit: (array)($score['audit'] ?? [])),
		];
	}//end abilityLine()

	/**
	 * The audit entries of one ability as modifiers with their source.
	 *
	 * @param array<int, mixed> $audit The engine's audit entries.
	 *
	 * @return array<int, array<string, mixed>> The modifiers, in the order applied.
	 */
	private function modifiers(array $audit): array {
		$modifiers = [];
		foreach ($audit as $entry) {
			if (is_array($entry) === false) {
				continue;
			}

			$old = (int)($entry['old'] ?? 0);
			$new = (int)($entry['new'] ?? 0);
			$modifiers[] = array_merge($this->sourceOf(entry: $entry), ['change' => ($new - $old), 'old' => $old, 'new' => $new]);
		}

		return $modifiers;
	}//end modifiers()

	/**
	 * Who carried one audit entry.
	 *
	 * @param array<string, mixed> $entry An audit entry.
	 *
	 * @return array{source: string, sourceId: string, sourceName: string, effectName: string} The source.
	 */
	private function sourceOf(array $entry): array {
		if (($entry['type'] ?? '') === 'xpAward') {
			return self::awardSource(award: (array)($entry['award'] ?? []));
		}

		return $this->textsOf(row: $entry, keys: ['source', 'sourceId', 'sourceName', 'effectName']);
	}//end sourceOf()

	/**
	 * The source of an XP award entry: the award and its reason.
	 *
	 * @param array<string, mixed> $award The award.
	 *
	 * @return array{source: string, sourceId: string, sourceName: string, effectName: string} The source fields.
	 */
	private static function awardSource(array $award): array {
		return [
			'source' => 'xpAward',
			'sourceId' => (string)($award['id'] ?? ''),
			'sourceName' => (string)($award['reason'] ?? ''),
			'effectName' => '',
		];
	}//end awardSource()

	/**
	 * XP earned, spent and left, or null when no XP ability exists.
	 *
	 * Earned is the base plus every increase, spent every decrease, left the
	 * final value: the number the budget check compares with zero.
	 *
	 * @param array<int, array<string, mixed>> $abilities The presented abilities.
	 * @param string|null $xpAbilityId The XP ability id.
	 *
	 * @return array{ability: string, earned: int, spent: int, left: int}|null The XP line.
	 */
	private function xpLine(array $abilities, ?string $xpAbilityId): ?array {
		$ability = [];
		if ($xpAbilityId !== null) {
			$ability = self::abilityWithId(abilities: $abilities, id: $xpAbilityId);
		}

		if ($ability === []) {
			return null;
		}

		[$earned, $spent] = $this->earnedAndSpent(ability: $ability);
		return ['ability' => $xpAbilityId, 'earned' => $earned, 'spent' => $spent, 'left' => (int)$ability['final']];
	}//end xpLine()

	/**
	 * The presented ability with this id, or the empty array.
	 *
	 * @param array<int, array<string, mixed>> $abilities The presented abilities.
	 * @param string                           $id        The ability id.
	 *
	 * @return array<string, mixed> The ability.
	 */
	private static function abilityWithId(array $abilities, string $id): array {
		foreach ($abilities as $ability) {
			if ($ability['id'] === $id) {
				return $ability;
			}
		}

		return [];
	}//end abilityWithId()

	/**
	 * The XP earned (base plus gains) and spent (losses) of the XP ability.
	 *
	 * @param array<string, mixed> $ability The presented XP ability.
	 *
	 * @return array{0: int, 1: int} Earned and spent.
	 */
	private function earnedAndSpent(array $ability): array {
		$earned = (int)$ability['base'];
		$spent = 0;
		foreach ($ability['modifiers'] as $modifier) {
			$change = (int)$modifier['change'];
			if ($change > 0) {
				$earned += $change;
				continue;
			}

			$spent -= $change;
		}

		return [$earned, $spent];

	}//end earnedAndSpent()
}//end class
