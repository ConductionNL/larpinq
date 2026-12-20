<?php

/**
 * Casting: the best overall proposal, and the confirmation that writes it.
 *
 * The proposal reads the characters open for casting on an event and the
 * rankings of its accepted registrations, and writes nothing. Confirming
 * writes each pair through OpenRegister's normal object writes as the game
 * master: the character gets the player as owner and leaves casting, and the
 * registration gets the character.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
 * @spec openspec/specs/event-casting/spec.md#requirement-game-masters-confirm-the-casting-req-ecc-003
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use InvalidArgumentException;
use OCA\Larpinq\Support\ReadsRowText;
use Psr\Log\LoggerInterface;

/**
 * Proposes and confirms the casting of an event.
 *
 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
 */
class CastingService {
	use ReadsRowText;

	/**
	 * The most rows read per object type: one more than the solver takes, so an
	 * event over the limit is refused instead of silently cut short.
	 */
	private const READ_LIMIT = (CastingSolver::MAX_SIZE * CastingSolver::MAX_RANK + 1);

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $fetcher Reads and writes OpenRegister objects.
	 * @param CastingSolver         $solver  The assignment solver.
	 * @param LoggerInterface       $logger  Logger.
	 *
	 * @spec exclude pure framework plumbing: constructor dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
		private readonly CastingSolver $solver,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Propose the casting of an event. Writes nothing.
	 *
	 * @param string $eventId The event.
	 *
	 * @return array{
	 *     pairs: list<array{registration: string, character: string, characterName: string, rank: int}>,
	 *     unmatched: list<string>,
	 *     characters: list<array{id: string, name: string, ranked: array<int, int>}>
	 * } The pairs, the registrations left without a ranked character, and per open character how often it was ranked at each rank.
	 *
	 * @throws CastingRefusedException When the event has more than 500 players or characters in casting.
	 *
	 * @spec openspec/specs/event-casting/spec.md#requirement-larpinq-proposes-the-best-overall-casting-req-ecc-002
	 */
	public function propose(string $eventId): array {
		$characters    = $this->openCharacters(eventId: $eventId);
		$registrations = $this->acceptedRegistrations(eventId: $eventId);
		$ranks         = $this->ranks(eventId: $eventId, registrations: $registrations, characters: $characters);

		// Only players who ranked an open character take part, earliest sign-up first.
		$players = array_values(array_filter(array_keys($registrations), static fn (string $id): bool => isset($ranks[$id]) === true));

		$result = $this->solve(players: $players, characters: array_keys($characters), ranks: $ranks);

		return [
			'pairs' => $this->withNames(pairs: $result['pairs'], characters: $characters),
			'unmatched' => $result['unmatched'],
			'characters' => $this->rankCounts(characters: $characters, ranks: $ranks),
		];
	}//end propose()

	/**
	 * The best overall casting, turning an oversized event into a refusal.
	 *
	 * @param array<int, string> $players The registrations that ranked an open character.
	 * @param array<int, string> $characters The open characters.
	 * @param array<string, array<string, int>> $ranks The ranks per registration.
	 *
	 * @return array{pairs: list<array{registration: string, character: string, rank: int}>, unmatched: list<string>} The solver result.
	 *
	 * @throws CastingRefusedException When the event is too large to solve.
	 */
	private function solve(array $players, array $characters, array $ranks): array {
		try {
			return $this->solver->solve(players: $players, characters: $characters, ranks: $ranks);
		} catch (InvalidArgumentException $e) {
			throw new CastingRefusedException($e->getMessage(), 0, $e);
		}
	}//end solve()

	/**
	 * Each pair with the name of its character.
	 *
	 * @param list<array{registration: string, character: string, rank: int}> $pairs The pairs.
	 * @param array<string, array<string, mixed>> $characters The open characters by id.
	 *
	 * @return list<array<string, mixed>> The pairs with `characterName`.
	 */
	private function withNames(array $pairs, array $characters): array {
		$named = [];
		foreach ($pairs as $pair) {
			$pair['characterName'] = (string)($characters[$pair['character']]['name'] ?? '');
			$named[] = $pair;
		}

		return $named;
	}//end withNames()

	/**
	 * Confirm the casting the game master kept or changed.
	 *
	 * Each pair is checked against the event: the character must be open for
	 * casting on it, the registration must be accepted on it, and no character
	 * or registration may appear twice. A pair that fails is refused by name and
	 * the others are written.
	 *
	 * @param string                                                $eventId The event.
	 * @param list<array{registration?: mixed, character?: mixed}> $pairs   The pairs to write.
	 *
	 * @return array{
	 *     written: list<array{registration: string, character: string}>,
	 *     refused: list<array{registration: string, character: string, reason: string}>
	 * } The pairs written, and the pairs refused with the reason.
	 *
	 * @spec openspec/specs/event-casting/spec.md#requirement-game-masters-confirm-the-casting-req-ecc-003
	 */
	public function confirm(string $eventId, array $pairs): array {
		$round = ['characters' => $this->openCharacters(eventId: $eventId), 'registrations' => $this->acceptedRegistrations(eventId: $eventId)];
		$round['seen'] = ['registration' => [], 'character' => []];
		$result        = ['written' => [], 'refused' => []];
		foreach ($pairs as $pair) {
			$row    = ['registration' => (string)($pair['registration'] ?? ''), 'character' => (string)($pair['character'] ?? '')];
			$reason = $this->pairReason(row: $row, round: $round);
			$round['seen'] = self::marked(seen: $round['seen'], row: $row);
			$result        = self::recorded(result: $result, entry: $row + ['reason' => $reason]);
		}

		return $result;
	}//end confirm()

	/**
	 * Why one pair is refused, or null once its character is written: a side not
	 * in the casting, a registration or character already paired in this round,
	 * or a failed write.
	 *
	 * @param array{registration: string, character: string} $row   The pair.
	 * @param array<string, array<string, mixed>>               $round The open characters, the accepted registrations and the pairs seen so far.
	 *
	 * @return string|null The reason, or null.
	 */
	private function pairReason(array $row, array $round): ?string {
		$registration = ($round['registrations'][$row['registration']] ?? null);
		$seen         = $round['seen'];
		$twice        = (isset($seen['registration'][$row['registration']]) === true || isset($seen['character'][$row['character']]) === true);
		$reason       = ($this->refusal(registration: $registration, character: ($round['characters'][$row['character']] ?? null))
			?? $this->castable(registration: (array)$registration, twice: $twice));
		if ($reason !== null) {
			return $reason;
		}

		return $this->write(player: (string)$registration['player'], pair: $row);
	}//end pairReason()

	/**
	 * The pairs seen so far, with this one.
	 *
	 * @param array{registration: array<string, true>, character: array<string, true>} $seen The pairs seen so far.
	 * @param array{registration: string, character: string}                          $row  The pair.
	 *
	 * @return array{registration: array<string, true>, character: array<string, true>}
	 */
	private static function marked(array $seen, array $row): array {
		$seen['registration'][$row['registration']] = true;
		$seen['character'][$row['character']]       = true;
		return $seen;
	}//end marked()

	/**
	 * The confirm result with one more pair: written without a reason, refused with one.
	 *
	 * @param array{written: list<array<string, string>>, refused: list<array<string, string>>} $result The result so far.
	 * @param array{registration: string, character: string, reason: string|null}               $entry  The pair and why it was refused, if it was.
	 *
	 * @return array{written: list<array<string, string>>, refused: list<array<string, string>>}
	 */
	private static function recorded(array $result, array $entry): array {
		if ($entry['reason'] !== null) {
			$result['refused'][] = $entry;
			return $result;
		}

		unset($entry['reason']);
		$result['written'][] = $entry;
		return $result;
	}//end recorded()

	/**
	 * Why a pair cannot be confirmed because one side is not part of the casting, or null when both are.
	 *
	 * @param array<string, mixed>|null $registration The accepted registration, or null when it is not one of this event.
	 * @param array<string, mixed>|null $character    The open character, or null when it is not open on this event.
	 *
	 * @return string|null The reason, or null.
	 */
	private function refusal(?array $registration, ?array $character): ?string {
		if ($registration === null) {
			return 'registration-not-accepted';
		}

		if ($character === null) {
			return 'character-not-open';
		}

		return null;
	}//end refusal()

	/**
	 * Why an accepted registration cannot take its character, or null when it can.
	 *
	 * @param array<string, mixed> $registration The accepted registration.
	 * @param bool                 $twice        Whether the registration or the character is already in an earlier pair.
	 *
	 * @return string|null The reason, or null.
	 */
	private function castable(array $registration, bool $twice): ?string {
		if ($twice === true) {
			return 'cast-twice';
		}

		if ((string)($registration['player'] ?? '') === '') {
			return 'registration-without-player';
		}

		return null;
	}//end castable()

	/**
	 * Write one pair: the character to its player, the registration to its character.
	 *
	 * @param string                                          $player The player the character goes to.
	 * @param array{registration: string, character: string} $pair   The registration id and the character id.
	 *
	 * @return string|null The reason the write was refused, or null when both were written.
	 *
	 * @spec openspec/specs/event-casting/spec.md
	 */
	private function write(string $player, array $pair): ?string {
		if ($this->castCharacter(player: $player, characterId: $pair['character']) === false) {
			return 'character-not-written';
		}

		try {
			$this->fetcher->updateObject(objectType: 'registration', data: ['character' => $pair['character']], uuid: $pair['registration']);
		} catch (\Throwable $e) {
			$this->logger->warning('[CastingService] The registration could not take the character: ' . $e->getMessage());
			return 'registration-not-written';
		}

		return null;
	}//end write()

	/**
	 * Give the character to the player and take it out of the casting.
	 *
	 * @param string $player      The player's user id.
	 * @param string $characterId The character.
	 *
	 * @return bool False when the character could not be written.
	 */
	private function castCharacter(string $player, string $characterId): bool {
		try {
			$this->fetcher->updateObject(
				objectType: 'character',
				data: ['ocName' => $player, 'castingEvent' => null],
				uuid: $characterId
			);
		} catch (\Throwable $e) {
			$this->logger->warning('[CastingService] The character could not be cast: ' . $e->getMessage());
			return false;
		}

		return true;
	}//end castCharacter()

	/**
	 * The characters open for casting on the event, keyed by id.
	 *
	 * @param string $eventId The event.
	 *
	 * @return array<string, array<string, mixed>> The characters.
	 *
	 * @throws CastingRefusedException When they cannot be read.
	 */
	private function openCharacters(string $eventId): array {
		return $this->keyed(rows: $this->read(objectType: 'character', filters: ['castingEvent' => $eventId]));
	}//end openCharacters()

	/**
	 * The accepted registrations of the event, keyed by id, earliest sign-up first.
	 *
	 * @param string $eventId The event.
	 *
	 * @return array<string, array<string, mixed>> The registrations.
	 *
	 * @throws CastingRefusedException When they cannot be read.
	 */
	private function acceptedRegistrations(string $eventId): array {
		$rows = $this->read(objectType: 'registration', filters: ['event' => $eventId, 'status' => 'accepted']);
		usort(
			$rows,
			static fn (array $a, array $b): int => [(string)($a['submittedAt'] ?? ''), (int)($a['submissionId'] ?? 0)]
				<=> [(string)($b['submittedAt'] ?? ''), (int)($b['submissionId'] ?? 0)]
		);

		return $this->keyed(rows: $rows);
	}//end acceptedRegistrations()

	/**
	 * The ranks per registration and character, from the event's preferences.
	 *
	 * Only a preference of an accepted registration for an open character
	 * counts. When a player ranked a character twice, the better rank counts.
	 *
	 * @param string                               $eventId       The event.
	 * @param array<string, array<string, mixed>> $registrations The accepted registrations.
	 * @param array<string, array<string, mixed>> $characters    The open characters.
	 *
	 * @return array<string, array<string, int>> The ranks.
	 *
	 * @throws CastingRefusedException When the preferences cannot be read.
	 */
	private function ranks(string $eventId, array $registrations, array $characters): array {
		$ranks = [];
		foreach ($this->read(objectType: 'castingpreference', filters: ['event' => $eventId]) as $preference) {
			$entry = $this->rankOf(preference: $preference, known: [$registrations, $characters]);
			if ($entry === null) {
				continue;
			}

			[$registration, $character, $rank] = $entry;
			$ranks[$registration][$character] = min($rank, ($ranks[$registration][$character] ?? CastingSolver::MAX_RANK));
		}

		return $ranks;
	}//end ranks()

	/**
	 * One casting preference as registration, character and rank, null when it does not count.
	 *
	 * @param array<string, mixed>                       $preference The stored preference.
	 * @param array{0: array<string, mixed>, 1: array<string, mixed>} $known      The event's registrations and characters, by id.
	 *
	 * @return array{0: string, 1: string, 2: int}|null The entry, null for an unknown registration or character or a rank out of range.
	 */
	private function rankOf(array $preference, array $known): ?array {
		$registration = $this->textOf(row: $preference, key: 'registration');
		$character    = $this->textOf(row: $preference, key: 'character');
		$rank         = (int)($preference['rank'] ?? 0);
		if (isset($known[0][$registration], $known[1][$character]) === false || $rank < 1 || $rank > CastingSolver::MAX_RANK) {
			return null;
		}

		return [$registration, $character, $rank];
	}//end rankOf()

	/**
	 * Per open character, how many players ranked it at each rank.
	 *
	 * @param array<string, array<string, mixed>> $characters The open characters.
	 * @param array<string, array<string, int>>   $ranks      The ranks.
	 *
	 * @return list<array{id: string, name: string, ranked: array<int, int>}> The counts, rank 1 to 5.
	 */
	private function rankCounts(array $characters, array $ranks): array {
		$counts = [];
		foreach ($characters as $id => $character) {
			$ranked = array_fill(1, CastingSolver::MAX_RANK, 0);
			foreach ($ranks as $byCharacter) {
				if (isset($byCharacter[$id]) === true) {
					$ranked[$byCharacter[$id]]++;
				}
			}

			$counts[] = ['id' => (string)$id, 'name' => (string)($character['name'] ?? ''), 'ranked' => $ranked];
		}

		return $counts;
	}//end rankCounts()

	/**
	 * Read the rows of a type with the app's authority, scoped to the event.
	 *
	 * @param string                    $objectType The object type.
	 * @param array<string, string>     $filters    The scoping filters.
	 *
	 * @return list<array<string, mixed>> The rows.
	 *
	 * @throws CastingRefusedException When they cannot be read.
	 */
	private function read(string $objectType, array $filters): array {
		try {
			return array_values($this->fetcher->getObjectsWithAppAuthority(objectType: $objectType, filters: $filters, limit: self::READ_LIMIT));
		} catch (\Throwable $e) {
			$this->logger->warning('[CastingService] The ' . $objectType . ' rows could not be read: ' . $e->getMessage());
			throw new CastingRefusedException('The casting data could not be read.', 0, $e);
		}
	}//end read()

	/**
	 * Rows keyed by their id.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, array<string, mixed>> The rows by id.
	 */
	private function keyed(array $rows): array {
		$keyed = [];
		foreach ($rows as $row) {
			$id = (string)($row['id'] ?? ($row['@self']['id'] ?? ($row['uuid'] ?? '')));
			if ($id !== '') {
				$keyed[$id] = $row;
			}
		}

		return $keyed;
	}//end keyed()
}//end class
