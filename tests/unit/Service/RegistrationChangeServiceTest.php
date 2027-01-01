<?php

/**
 * Larpinq Registration Change Service Test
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

require_once __DIR__ . '/../Support/PaymentWorld.php';

use DateTimeImmutable;
use OCA\Larpinq\Event\RegistrationCreditRequested;
use OCA\Larpinq\Event\RegistrationRefundRequested;
use OCA\Larpinq\Service\RegistrationChangeRefusedException;
use OCA\Larpinq\Tests\Unit\Support\PaymentWorld;
use OCA\Shillinq\Event\PaymentCreditRequestedEvent;
use OCA\Shillinq\Event\PaymentRefundRequestedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Cancelling one registration, also one of a group booking, and the money of a
 * paid cancellation (REQ-RCT-001, REQ-RCT-002, REQ-RCT-003), with the real
 * registration and payment listeners in the write path.
 */
#[CoversClass(\OCA\Larpinq\Service\RegistrationChangeService::class)]
class RegistrationChangeServiceTest extends TestCase {

	private const ANNA_REG = 'e0000000-0000-4000-8000-000000000001';

	private const PIETER_REG = 'e0000000-0000-4000-8000-000000000004';

	private const JORIS_REG = 'e0000000-0000-4000-8000-000000000005';

	private const JORIS = 'c0000000-0000-4000-8000-000000000005';

	/** @var PaymentWorld The world. */
	private PaymentWorld $world;

	/**
	 * Build the doubles and the subject every test starts from.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->world = new PaymentWorld(test: $this);
		$this->world->store->objects['event'][PaymentWorld::EVENT]['capacity'] = 2;
		$this->world->store->objects['event'][PaymentWorld::EVENT]['cancellationPolicy'] = [
			'cancelBy' => '2026-11-25T00:00:00+00:00',
			'paidCancellation' => 'player-chooses',
		];
		$this->world->store->seed('player', ['id' => self::JORIS, 'name' => 'Joris', 'userUid' => 'joris']);
		$this->world->now = new DateTimeImmutable('2026-11-10T10:00:00+00:00');
	}//end setUp()

	/**
	 * Scenario "Anna cancels in time": her registration is cancelled and the
	 * first waitlisted registration gets the place.
	 *
	 * @spec openspec/specs/event-registration/spec.md#scenario-anna-cancels-in-time
	 * @spec openspec/specs/event-registration/spec.md#scenario-a-place-frees-up
	 *
	 * @return void
	 */
	public function testAnnaCancelsInTimeAndTheWaitingListMovesUp(): void {
		$this->world->seedRegistration(id: self::ANNA_REG, player: PaymentWorld::ANNA, status: 'accepted', more: ['paymentState' => 'open']);
		$this->world->seedRegistration(id: 'e0000000-0000-4000-8000-000000000003', player: PaymentWorld::SANNE, status: 'accepted');
		$this->world->seedRegistration(id: self::PIETER_REG, player: PaymentWorld::PIETER, status: 'waitlisted');
		$this->world->signedIn = 'anna';

		$this->world->changes()->cancel(registrationId: self::ANNA_REG, actingUid: 'anna');

		$anna = $this->world->registration(id: self::ANNA_REG);
		$this->assertSame(expected: 'cancelled', actual: $anna['status']);
		$this->assertSame(expected: 'player', actual: $anna['cancelReason']);
		$this->assertSame(expected: 'anna', actual: $anna['cancelledBy']);
		$this->assertArrayNotHasKey(key: 'settlement', array: $anna, message: 'an unpaid registration has no money to give back');
		$this->assertSame(expected: 'accepted', actual: $this->world->registration(id: self::PIETER_REG)['status']);
		$this->assertSame(expected: [], actual: $this->world->dispatched);
	}//end testAnnaCancelsInTimeAndTheWaitingListMovesUp()

	/**
	 * Scenario "Too late to cancel yourself": refused, with the organisers named.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-registration/spec.md#scenario-too-late-to-cancel-yourself
	 */
	public function testTooLateToCancelYourself(): void {
		$this->world->seedRegistration(id: self::ANNA_REG, player: PaymentWorld::ANNA, status: 'accepted');
		$this->world->now = new DateTimeImmutable('2026-11-28T10:00:00+00:00');

		try {
			$this->world->changes()->cancel(registrationId: self::ANNA_REG, actingUid: 'anna');
			$this->fail(message: 'a cancellation after the cancel-by date must be refused');
		} catch (RegistrationChangeRefusedException $e) {
			$this->assertSame(expected: 409, actual: $e->getStatus());
			$this->assertStringContainsString(needle: 'contact the organisers', haystack: $e->getMessage());
		}

		$this->assertSame(expected: 'accepted', actual: $this->world->registration(id: self::ANNA_REG)['status']);
	}//end testTooLateToCancelYourself()

	/**
	 * A game master can cancel at any time; the reason says the organisers did.
	 *
	 * @return void
	 */
	public function testAGameMasterCancelsAfterTheDate(): void {
		$this->world->seedRegistration(id: self::ANNA_REG, player: PaymentWorld::ANNA, status: 'accepted');
		$this->world->now = new DateTimeImmutable('2026-11-28T10:00:00+00:00');

		$this->world->changes()->cancel(registrationId: self::ANNA_REG, actingUid: 'gm');

		$anna = $this->world->registration(id: self::ANNA_REG);
		$this->assertSame(expected: 'cancelled', actual: $anna['status']);
		$this->assertSame(expected: 'organiser', actual: $anna['cancelReason']);
	}//end testAGameMasterCancelsAfterTheDate()

	/**
	 * Another player cannot cancel Anna's registration, nor cancel one twice.
	 *
	 * @return void
	 */
	public function testOnlyTheParticipantTheBookerOrAGameMasterCancels(): void {
		$this->world->seedRegistration(id: self::ANNA_REG, player: PaymentWorld::ANNA, status: 'accepted');

		try {
			$this->world->changes()->cancel(registrationId: self::ANNA_REG, actingUid: 'sanne');
			$this->fail(message: 'another player must not cancel');
		} catch (RegistrationChangeRefusedException $e) {
			$this->assertSame(expected: 403, actual: $e->getStatus());
		}

		$this->world->changes()->cancel(registrationId: self::ANNA_REG, actingUid: 'anna');
		try {
			$this->world->changes()->cancel(registrationId: self::ANNA_REG, actingUid: 'anna');
			$this->fail(message: 'a cancelled registration cannot be cancelled again');
		} catch (RegistrationChangeRefusedException $e) {
			$this->assertSame(expected: 409, actual: $e->getStatus());
		}
	}//end testOnlyTheParticipantTheBookerOrAGameMasterCancels()

	/**
	 * Scenario "Mila drops out": Joris books Mila into his booking, then cancels
	 * her registration; his own stays accepted.
	 *
	 * @spec openspec/specs/event-registration/spec.md#scenario-mila-drops-out
	 *
	 * @return void
	 */
	public function testMilaDropsOutOfJorisBooking(): void {
		$this->world->seedRegistration(id: self::JORIS_REG, player: self::JORIS, status: 'accepted', more: ['submitterUid' => 'joris']);
		$this->world->signedIn = 'joris';

		$mila = $this->world->changes()->addParticipant(registrationId: self::JORIS_REG, actingUid: 'joris', participant: ['name' => 'Mila']);

		$joris = $this->world->registration(id: self::JORIS_REG);
		$this->assertNotSame(expected: '', actual: (string)($joris['bookingGroup'] ?? ''), message: 'the booker gets a booking group');
		$this->assertSame(expected: $joris['bookingGroup'], actual: $mila['bookingGroup']);
		$this->assertSame(expected: 'joris', actual: $mila['bookedByUid']);
		$this->assertSame(expected: PaymentWorld::EVENT, actual: $mila['event']);
		$this->assertSame(expected: 'accepted', actual: $mila['status'], message: 'a participant is decided like any other sign-up');
		$this->assertSame(expected: 'Mila', actual: $this->world->store->objects['player'][$mila['player']]['name']);

		$this->world->changes()->cancel(registrationId: (string)$mila['id'], actingUid: 'joris');

		$this->assertSame(expected: 'cancelled', actual: $this->world->registration(id: (string)$mila['id'])['status']);
		$this->assertSame(expected: 'accepted', actual: $this->world->registration(id: self::JORIS_REG)['status']);
	}//end testMilaDropsOutOfJorisBooking()

	/**
	 * Only the person who signed up adds participants, and only with a name or
	 * a player they booked before.
	 *
	 * @return void
	 */
	public function testOnlyTheBookerAddsParticipants(): void {
		$this->world->seedRegistration(id: self::JORIS_REG, player: self::JORIS, status: 'accepted', more: ['submitterUid' => 'joris']);

		foreach ([['anna', 'Mila', '', 403], ['joris', ' ', '', 422], ['joris', '', PaymentWorld::ANNA, 403]] as [$uid, $name, $player, $status]) {
			try {
				$this->world->changes()->addParticipant(registrationId: self::JORIS_REG, actingUid: $uid, participant: ['name' => $name, 'player' => $player]);
				$this->fail(message: "adding {$name}{$player} as {$uid} must be refused");
			} catch (RegistrationChangeRefusedException $e) {
				$this->assertSame(expected: $status, actual: $e->getStatus());
			}
		}
	}//end testOnlyTheBookerAddsParticipants()

	/**
	 * A cancelled booking takes no new participants, not even from its booker.
	 *
	 * @return void
	 */
	public function testACancelledBookingTakesNoNewParticipants(): void {
		$this->world->seedRegistration(id: self::JORIS_REG, player: self::JORIS, status: 'cancelled', more: ['submitterUid' => 'joris']);

		try {
			$this->world->changes()->addParticipant(registrationId: self::JORIS_REG, actingUid: 'joris', participant: ['name' => 'Mila']);
			$this->fail(message: 'a cancelled booking must refuse a new participant');
		} catch (RegistrationChangeRefusedException $e) {
			$this->assertSame(expected: 403, actual: $e->getStatus());
		}
	}//end testACancelledBookingTakesNoNewParticipants()

	/**
	 * A player the booker booked before is added again by id, without a new player.
	 *
	 * @return void
	 */
	public function testTheBookerAddsAPlayerTheyBookedBefore(): void {
		$this->world->seedRegistration(id: self::JORIS_REG, player: self::JORIS, status: 'accepted', more: ['submitterUid' => 'joris']);
		$this->world->signedIn = 'joris';
		$mila = $this->world->changes()->addParticipant(registrationId: self::JORIS_REG, actingUid: 'joris', participant: ['name' => 'Mila']);
		$players = count($this->world->store->objects['player']);

		$again = $this->world->changes()->addParticipant(registrationId: self::JORIS_REG, actingUid: 'joris', participant: ['name' => '', 'player' => (string)$mila['player']]);

		$this->assertSame(expected: $mila['player'], actual: $again['player']);
		$this->assertSame(expected: $mila['bookingGroup'], actual: $again['bookingGroup']);
		$this->assertCount(expectedCount: $players, haystack: $this->world->store->objects['player'], message: 'no new player is made');
	}//end testTheBookerAddsAPlayerTheyBookedBefore()

	/**
	 * Scenario "Mila's fee becomes credit": larpinq asks shillinq for a credit of
	 * the paid amount for Mila's player and records the request.
	 *
	 * @spec openspec/specs/event-registration/spec.md#scenario-milas-fee-becomes-credit
	 *
	 * @return void
	 */
	public function testMilasPaidFeeBecomesCredit(): void {
		$this->world->seedRegistration(id: self::JORIS_REG, player: self::JORIS, status: 'accepted', more: ['submitterUid' => 'joris']);
		$mila = $this->world->changes()->addParticipant(registrationId: self::JORIS_REG, actingUid: 'joris', participant: ['name' => 'Mila']);
		$milaId = (string)$mila['id'];
		$this->world->store->objects['registration'][$milaId] = array_merge(
			$this->world->registration(id: $milaId),
			[
				'paymentState' => 'paid',
				'paymentRequestId' => 'f0000000-0000-4000-8000-000000000009',
				'lines' => [['kind' => 'ticket', 'amount' => 8500, 'currency' => 'EUR']],
			]
		);

		$this->world->changes()->cancel(registrationId: $milaId, actingUid: 'joris', choice: 'credit');

		// Larpinq's own command, then shillinq's credit command (larpinq#1163).
		$this->assertCount(expectedCount: 2, haystack: $this->world->dispatched);
		$command = $this->world->dispatched[1];
		$this->assertInstanceOf(expected: PaymentCreditRequestedEvent::class, actual: $command);
		$this->assertSame(expected: 'larpinq', actual: $command->getSourceApp());
		$this->assertSame(expected: 'f0000000-0000-4000-8000-000000000009', actual: $command->getPaymentRequestId());
		$this->assertSame(expected: $milaId, actual: $command->getCorrelationId());
		$event = $this->world->dispatched[0];
		$this->assertInstanceOf(expected: RegistrationCreditRequested::class, actual: $event);
		$this->assertSame(expected: $milaId, actual: $event->getRegistrationId());
		$this->assertSame(expected: 'f0000000-0000-4000-8000-000000000009', actual: $event->getPaymentRequestId());
		$this->assertSame(expected: $mila['player'], actual: $event->getPlayerId());
		$this->assertSame(expected: 85.0, actual: $event->getAmount());
		$this->assertSame(expected: 'EUR', actual: $event->getCurrency());
		$this->assertSame(expected: 'Mila', actual: $event->getDebtor()['name']);

		// No shillinq listener answered in this world, so the request stays as asked.
		$stored = $this->world->registration(id: $milaId);
		$this->assertSame(expected: 'credit-requested', actual: $stored['settlement']);
		$this->assertSame(expected: 'credit', actual: $stored['settlementChoice']);
		$this->assertSame(expected: '2026-11-10T10:00:00+00:00', actual: $stored['settlementRequestedAt']);
	}//end testMilasPaidFeeBecomesCredit()

	/**
	 * The policy decides when the player does not choose: refund, nothing back,
	 * and a game master's cancellation through the object page settles as well.
	 *
	 * @return void
	 */
	public function testThePolicyDecidesTheMoneyBack(): void {
		$paid = ['paymentState' => 'paid', 'paymentRequestId' => 'f0000000-0000-4000-8000-000000000001'];
		$this->world->store->objects['event'][PaymentWorld::EVENT]['cancellationPolicy']['paidCancellation'] = 'refund';
		$this->world->seedRegistration(id: self::ANNA_REG, player: PaymentWorld::ANNA, status: 'accepted', more: $paid);
		$this->world->changes()->cancel(registrationId: self::ANNA_REG, actingUid: 'anna', choice: 'credit');
		$this->assertInstanceOf(
			expected: RegistrationRefundRequested::class,
			actual: $this->world->dispatched[0],
			message: 'the policy refunds; a choice is only read when the player may choose'
		);
		$this->assertSame(expected: 120.0, actual: $this->world->dispatched[0]->getAmount());
		$this->assertSame(expected: 'refund-requested', actual: $this->world->registration(id: self::ANNA_REG)['settlement']);

		$this->world->store->objects['event'][PaymentWorld::EVENT]['cancellationPolicy']['paidCancellation'] = 'none';
		$this->world->seedRegistration(id: self::PIETER_REG, player: PaymentWorld::PIETER, status: 'accepted', more: $paid);
		$this->world->update(id: self::PIETER_REG, data: ['status' => 'cancelled']);
		$this->assertInstanceOf(expected: PaymentRefundRequestedEvent::class, actual: $this->world->dispatched[1]);
		$this->assertCount(expectedCount: 2, haystack: $this->world->dispatched, message: 'nothing back: no request to shillinq');
		$this->assertSame(expected: 'none', actual: $this->world->registration(id: self::PIETER_REG)['settlement']);

		$this->world->store->objects['event'][PaymentWorld::EVENT]['cancellationPolicy']['paidCancellation'] = 'player-chooses';
		$this->world->seedRegistration(id: self::JORIS_REG, player: self::JORIS, status: 'accepted', more: $paid);
		$this->world->update(id: self::JORIS_REG, data: ['status' => 'cancelled']);
		$this->assertInstanceOf(
			expected: RegistrationRefundRequested::class,
			actual: $this->world->dispatched[2],
			message: 'a game master cancelling on the object page without a choice: a refund'
		);
	}//end testThePolicyDecidesTheMoneyBack()

	/**
	 * What the signed-in user may do on a registration, for the page.
	 *
	 * @return void
	 */
	public function testWhatMayChangeFollowsTheCaller(): void {
		$this->world->seedRegistration(id: self::ANNA_REG, player: PaymentWorld::ANNA, status: 'accepted', more: ['paymentState' => 'paid']);

		$anna = $this->world->changes()->whatMayChange(registrationId: self::ANNA_REG, actingUid: 'anna');
		$this->assertTrue(condition: $anna['canCancel']);
		$this->assertTrue(condition: $anna['choosesMoneyBack']);
		$this->assertTrue(condition: $anna['canOfferTransfer']);
		$this->assertFalse(condition: $anna['canAcceptTransfer']);
		$this->assertTrue(condition: $anna['canAddParticipant']);
		$this->assertSame(expected: '2026-11-25T00:00:00+00:00', actual: $anna['cancelBy']);

		$sanne = $this->world->changes()->whatMayChange(registrationId: self::ANNA_REG, actingUid: 'sanne');
		$this->assertFalse(condition: $sanne['canCancel']);
		$this->assertFalse(condition: $sanne['canOfferTransfer']);
		$this->assertFalse(condition: $sanne['canAddParticipant']);

		$this->world->now = new DateTimeImmutable('2026-11-28T10:00:00+00:00');
		$late = $this->world->changes()->whatMayChange(registrationId: self::ANNA_REG, actingUid: 'anna');
		$this->assertFalse(condition: $late['canCancel']);
		$this->assertTrue(condition: $this->world->changes()->whatMayChange(registrationId: self::ANNA_REG, actingUid: 'gm')['canCancel']);
	}//end testWhatMayChangeFollowsTheCaller()
	/**
	 * An unknown registration is refused with 404 by every change and
	 * transfer entry point; an event that cannot be read counts as an event
	 * without a policy.
	 *
	 * @return void
	 */
	public function testAnUnknownRegistrationAndAnUnreadableEvent(): void {
		$missing = 'e0000000-0000-4000-8000-0000000000ff';
		$calls = [
			fn () => $this->world->changes()->cancel(registrationId: $missing, actingUid: 'anna'),
			fn () => $this->world->changes()->addParticipant(registrationId: $missing, actingUid: 'anna', participant: ['name' => 'Mila']),
			fn () => $this->world->changes()->whatMayChange(registrationId: $missing, actingUid: 'anna'),
			fn () => $this->world->transfers()->offer(offer: ['registrationId' => $missing, 'recipientUid' => 'pieter'], actingUid: 'anna'),
			fn () => $this->world->transfers()->accept(registrationId: $missing, actingUid: 'anna'),
			fn () => $this->world->transfers()->withdraw(registrationId: $missing, actingUid: 'anna'),
		];
		foreach ($calls as $index => $call) {
			try {
				$call();
				$this->fail(message: "step {$index} must be refused");
			} catch (RegistrationChangeRefusedException $e) {
				$this->assertSame(expected: ['Registration not found.', 404], actual: [$e->getMessage(), $e->getStatus()], message: "step {$index}");
			}
		}

		$this->world->seedRegistration(id: self::ANNA_REG, player: PaymentWorld::ANNA, status: 'accepted', more: ['paymentState' => 'paid']);
		unset($this->world->store->objects['event'][PaymentWorld::EVENT]);
		$anna = $this->world->changes()->whatMayChange(registrationId: self::ANNA_REG, actingUid: 'anna');
		$this->assertNull(actual: $anna['cancelBy']);
		$this->assertTrue(condition: $anna['canCancel']);
	}//end testAnUnknownRegistrationAndAnUnreadableEvent()
}//end class
