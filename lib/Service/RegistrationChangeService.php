<?php

/**
 * Larpinq Registration Change Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use DateTimeInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationChangeServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Cancelling one registration and adding participants to a booking
 * (registration-cancel-transfer-refund REQ-RCT-001, REQ-RCT-002), and what the
 * signed-in user may change on a registration.
 *
 * The status and the booking fields are written by larpinq and game masters
 * only, so the checks live here, behind larpinq's endpoints, and the writes go
 * with the app's authority through the registration listeners: the freed place
 * goes to the waiting list there, and a paid cancellation is settled there.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @spec openspec/specs/event-registration/spec.md
 */
class RegistrationChangeService implements RegistrationChangeServiceInterface {

	private const CANCELLABLE = ['pending', 'accepted', 'waitlisted'];

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectFetcher $fetcher Reads and writes the register.
	 * @param CancellationPolicy $policy Who may change what, and until when.
	 * @param ITimeFactory $time The clock.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly RegisterObjectFetcher $fetcher,
		private readonly CancellationPolicy $policy,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Cancel one registration. Its place goes to the waiting list, and a paid
	 * one is refunded or credited.
	 *
	 * @param string $registrationId The registration.
	 * @param string $actingUid Who cancels.
	 * @param string $choice `refund` or `credit` when the policy lets the player choose, else ''.
	 *
	 * @return array<string, mixed> The stored registration.
	 *
	 * @throws RegistrationChangeRefusedException When the caller may not cancel it now.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegistrationReads is a pure helper; the fetcher is passed in.
	 */
	#[\Override]
	public function cancel(string $registrationId, string $actingUid, string $choice = ''): array {
		$registration = RegistrationReads::registration(fetcher: $this->fetcher, registrationId: $registrationId);
		$event = RegistrationReads::event(fetcher: $this->fetcher, registration: $registration);
		$gameMaster = $this->policy->isGameMaster(uid: $actingUid);
		$booking = ['registration' => $registration, 'event' => $event, 'gameMaster' => $gameMaster];
		$this->assertMayCancel(booking: $booking, uid: $actingUid);
		$this->assertWindowOpen(booking: $booking);

		$fields = ['status' => 'cancelled', 'cancelReason' => 'organiser', 'cancelledBy' => $actingUid];
		if ($gameMaster === false) {
			$fields['cancelReason'] = 'player';
		}

		$fields += $this->settlementChoiceFields(event: $event, choice: $choice);

		$this->fetcher->saveObjectWithAppAuthority(objectType: 'registration', data: $fields, uuid: $registrationId);
		return RegistrationReads::registration(fetcher: $this->fetcher, registrationId: $registrationId);
	}//end cancel()

	/**
	 * Refuse a cancellation the caller may not make: not their registration,
	 * already past cancelling, or past the cancel-by date (game masters may always).
	 *
	 * @param array{registration: array<string, mixed>, event: array<string, mixed>, gameMaster: bool} $booking The registration, its event
	 *        and whether the caller is a game master.
	 * @param string $uid Who cancels.
	 *
	 * @return void
	 *
	 * @throws RegistrationChangeRefusedException When the caller may not cancel it now.
	 */
	private function assertMayCancel(array $booking, string $uid): void {
		$registration = $booking['registration'];
		if ($booking['gameMaster'] === false && $this->isOwn(registration: $registration, uid: $uid) === false) {
			throw new RegistrationChangeRefusedException('Only the player, the person who booked or a game master can cancel this registration.', 403);
		}

		if (in_array((string)($registration['status'] ?? ''), self::CANCELLABLE, true) === false) {
			throw new RegistrationChangeRefusedException('This registration cannot be cancelled any more.', 409);
		}

	}//end assertMayCancel()

	/**
	 * Refuse a cancellation after the cancel-by date (game masters may always cancel).
	 *
	 * @param array{event: array<string, mixed>, gameMaster: bool} $booking The event and whether the caller is a game master.
	 *
	 * @return void
	 *
	 * @throws RegistrationChangeRefusedException When the cancel-by date has passed.
	 */
	private function assertWindowOpen(array $booking): void {
		if ($booking['gameMaster'] === false && $this->policy->isOpen(event: $booking['event'], now: $this->time->now()) === false) {
			throw new RegistrationChangeRefusedException('The cancel-by date has passed. Please contact the organisers to cancel.', 409);
		}
	}//end assertWindowOpen()

	/**
	 * The settlement choice to store, when the policy lets the player choose and they did.
	 *
	 * @param array<string, mixed> $event The event.
	 * @param string $choice `refund` or `credit`, or ''.
	 *
	 * @return array<string, string> The field, or an empty array.
	 */
	private function settlementChoiceFields(array $event, string $choice): array {
		$moneyBack = in_array($choice, [CancellationPolicy::REFUND, CancellationPolicy::CREDIT], true);
		if ($this->policy->choosesMoneyBack(event: $event) === true && $moneyBack === true) {
			return ['settlementChoice' => $choice];
		}

		return [];
	}//end settlementChoiceFields()

	/**
	 * Add a participant to the booking of the caller's own registration: a new
	 * player with a name, or a player the caller booked before. The participant
	 * gets a registration of their own, decided like any other sign-up.
	 *
	 * @param string $registrationId The caller's own registration.
	 * @param string $actingUid Who books.
	 * @param array{name?: string, player?: string} $participant The new participant's name, or the id of a player the caller booked before.
	 *
	 * @return array<string, mixed> The participant's registration.
	 *
	 * @throws RegistrationChangeRefusedException When the caller may not add to this booking.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegistrationReads is a pure helper; the fetcher is passed in.
	 */
	#[\Override]
	public function addParticipant(string $registrationId, string $actingUid, array $participant): array {
		$registration = RegistrationReads::registration(fetcher: $this->fetcher, registrationId: $registrationId);
		$this->assertMayAddTo(registration: $registration, actingUid: $actingUid);

		$player = $this->participant(actingUid: $actingUid, participant: $participant);
		$group  = $this->bookingGroupOf(registration: ['id' => $registrationId] + $registration, actingUid: $actingUid);

		return $this->fetcher->saveObjectWithAppAuthority(
			objectType: 'registration',
			data: ['event' => (string)($registration['event'] ?? ''), 'player' => $player] + $this->bookingStamp(actingUid: $actingUid, group: $group)
		);
	}//end addParticipant()

	/**
	 * Who booked, in which group and when: the stamp every booked registration carries.
	 *
	 * @param string $actingUid Who books.
	 * @param string $group The booking group id.
	 *
	 * @return array<string, string> The stamp fields.
	 */
	private function bookingStamp(string $actingUid, string $group): array {
		return [
			'submitterUid' => $actingUid,
			'bookedByUid' => $actingUid,
			'bookingGroup' => $group,
			'submittedAt' => $this->time->now()->format(DateTimeInterface::ATOM),
		];
	}//end bookingStamp()

	/**
	 * Refuse an add to a booking the caller did not sign up for, or that is cancelled.
	 *
	 * @param array<string, mixed> $registration The caller's registration.
	 * @param string $actingUid Who books.
	 *
	 * @return void
	 *
	 * @throws RegistrationChangeRefusedException When the caller may not add to this booking.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	private function assertMayAddTo(array $registration, string $actingUid): void {
		$signedUp = $this->policy->isParticipant(registration: $registration, uid: $actingUid);
		if ($signedUp === false || (string)($registration['status'] ?? '') === 'cancelled') {
			throw new RegistrationChangeRefusedException('Only the person who signed up can add participants to this booking.', 403);
		}
	}//end assertMayAddTo()

	/**
	 * The booking group of the caller's registration, starting one on it when it has none yet.
	 *
	 * @param array<string, mixed> $registration The caller's registration, with its id.
	 * @param string $actingUid Who books.
	 *
	 * @return string The booking group.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	private function bookingGroupOf(array $registration, string $actingUid): string {
		$group = (string)($registration['bookingGroup'] ?? '');
		if ($group !== '') {
			return $group;
		}

		$group = $this->uuid();
		$this->fetcher->saveObjectWithAppAuthority(
			objectType: 'registration',
			data: ['bookingGroup' => $group, 'bookedByUid' => $actingUid],
			uuid: (string)$registration['id']
		);

		return $group;
	}//end bookingGroupOf()

	/**
	 * What the caller may change on a registration now, for the page.
	 *
	 * @param string $registrationId The registration.
	 * @param string $actingUid The caller.
	 *
	 * @return array<string, mixed> The answers.
	 *
	 * @throws RegistrationChangeRefusedException When the registration does not exist.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RegistrationReads is a pure helper; the fetcher is passed in.
	 */
	#[\Override]
	public function whatMayChange(string $registrationId, string $actingUid): array {
		$registration = RegistrationReads::registration(fetcher: $this->fetcher, registrationId: $registrationId);
		$event = RegistrationReads::event(fetcher: $this->fetcher, registration: $registration);
		$gameMaster = $this->policy->isGameMaster(uid: $actingUid);
		$open = $this->policy->isOpen(event: $event, now: $this->time->now());
		$live = in_array((string)($registration['status'] ?? ''), self::CANCELLABLE, true);
		$participant = $this->policy->isParticipant(registration: $registration, uid: $actingUid);

		return [
			'canCancel' => $live === true && $this->mayCancel(registration: $registration, uid: $actingUid, gameMaster: $gameMaster, open: $open),
			'canAddParticipant' => $live === true && $participant === true,
		] + $this->standing(registration: $registration, event: $event) + $this->transferAnswers(
			registration: $registration,
			roles: ['uid' => $actingUid, 'live' => $live, 'open' => $open, 'participant' => $participant, 'gameMaster' => $gameMaster]
		);
	}//end whatMayChange()

	/**
	 * Where a registration stands, whoever asks: its cancel-by date, payment, refund choice, transfer and settlement.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param array<string, mixed> $event        Its event.
	 *
	 * @return array<string, mixed> The answers.
	 */
	private function standing(array $registration, array $event): array {
		return [
			'cancelBy' => $this->policy->cancelBy(event: $event)?->format(DateTimeInterface::ATOM),
			'paid' => (string)($registration['paymentState'] ?? '') === RegistrationPaymentService::PAID,
			'choosesMoneyBack' => $this->policy->choosesMoneyBack(event: $event),
			'transferStatus' => (string)($registration['transferStatus'] ?? ''),
			'settlement' => (string)($registration['settlement'] ?? ''),
		];
	}//end standing()

	/**
	 * What the caller may do with a transfer of this registration.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param array<string, mixed> $roles The caller (`uid`) and what holds for it: `live`, `open`, `participant`, `gameMaster`.
	 *
	 * @return array<string, bool> The `canOfferTransfer`, `canWithdrawTransfer` and `canAcceptTransfer` answers.
	 */
	private function transferAnswers(array $registration, array $roles): array {
		$offered = (string)($registration['transferStatus'] ?? '') === TransferOffers::OFFERED;

		$mayOffer = array_product([$roles['live'], $roles['open'], $roles['participant'], ($offered === false)]) === 1;

		return [
			'canOfferTransfer' => $mayOffer,
			'canWithdrawTransfer' => $offered === true && ($roles['participant'] === true || $roles['gameMaster'] === true),
			'canAcceptTransfer' => $offered === true && (string)($registration['transferToUid'] ?? '') === $roles['uid'],
		];
	}//end transferAnswers()

	/**
	 * Whether this caller may cancel a live registration now: a game master
	 * always, the participant or booker while the event is open.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param string $uid The caller.
	 * @param bool $gameMaster Whether the caller is a game master.
	 * @param bool $open Whether the cancel-by date has not passed.
	 *
	 * @return bool True when the caller may cancel.
	 */
	private function mayCancel(array $registration, string $uid, bool $gameMaster, bool $open): bool {
		if ($gameMaster === true) {
			return true;
		}

		return $open === true && $this->isOwn(registration: $registration, uid: $uid) === true;
	}//end mayCancel()

	/**
	 * The participant's player: a player the caller booked before, or a new one.
	 *
	 * @param string $actingUid Who books.
	 * @param array{name?: string, player?: string} $participant The new participant's name, or a player the caller booked before.
	 *
	 * @return string The player id.
	 *
	 * @throws RegistrationChangeRefusedException When neither is usable.
	 */
	private function participant(string $actingUid, array $participant): string {
		$playerId = (string)($participant['player'] ?? '');
		if ($playerId !== '') {
			return $this->bookedPlayer(actingUid: $actingUid, playerId: $playerId);
		}

		$name = trim((string)($participant['name'] ?? ''));
		if ($name === '') {
			throw new RegistrationChangeRefusedException('Give the participant a name.', 422);
		}

		$player = $this->fetcher->saveObjectWithAppAuthority(objectType: 'player', data: ['name' => mb_substr($name, 0, 255)]);
		return (string)($player['id'] ?? '');
	}//end participant()

	/**
	 * A player the caller booked before.
	 *
	 * @param string $actingUid Who books.
	 * @param string $playerId The player.
	 *
	 * @return string The player id.
	 *
	 * @throws RegistrationChangeRefusedException When the caller never booked this player.
	 */
	private function bookedPlayer(string $actingUid, string $playerId): string {
		$filters = ['bookedByUid' => $actingUid, 'player' => $playerId];
		$booked  = $this->fetcher->getObjectsWithAppAuthority(objectType: 'registration', filters: $filters, limit: 1);
		if ($booked === []) {
			throw new RegistrationChangeRefusedException('You can only add players you booked before.', 403);
		}

		return $playerId;
	}//end bookedPlayer()

	/**
	 * Whether the caller is the participant or the booker.
	 *
	 * @param array<string, mixed> $registration The registration.
	 * @param string $uid The caller.
	 *
	 * @return bool True for their own registration.
	 */
	private function isOwn(array $registration, string $uid): bool {
		return $this->policy->isParticipant(registration: $registration, uid: $uid) === true
			|| $this->policy->isBooker(registration: $registration, uid: $uid) === true;
	}//end isOwn()

	/**
	 * A new booking group id.
	 *
	 * @return string A version 4 uuid.
	 */
	private function uuid(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end uuid()
}//end class
