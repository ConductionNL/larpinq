<?php

/**
 * Unit tests for the settlement events and the world copy failure.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Event
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Event;

use OCA\Larpinq\Event\RegistrationCreditRequested;
use OCA\Larpinq\Event\RegistrationRefundRequested;
use OCA\Larpinq\Service\WorldCopyFailedException;
use PHPUnit\Framework\TestCase;

/**
 * A refund and a credit carry the same payload and differ only in their kind.
 *
 * @covers \OCA\Larpinq\Event\RegistrationRefundRequested
 * @covers \OCA\Larpinq\Event\RegistrationCreditRequested
 * @covers \OCA\Larpinq\Event\RegistrationSettlementRequested
 * @covers \OCA\Larpinq\Service\WorldCopyFailedException
 */
class RegistrationSettlementEventsTest extends TestCase {

	/**
	 * The arguments both events take.
	 *
	 * @return array<int,mixed> The constructor arguments.
	 */
	private function arguments(): array {
		return [
			'reg-1',
			'pay-1',
			'event-1',
			'player-1',
			['name' => 'A. Player', 'iban' => 'NL00TEST0000000000'],
			12.5,
			'EUR',
			['title' => 'Ticket'],
		];
	}//end arguments()

	/**
	 * The refund event reports the refund kind and its payload.
	 *
	 * @return void
	 */
	public function testRefundEventReportsKindAndPayload(): void {
		$event = new RegistrationRefundRequested(...$this->arguments());

		$this->assertSame('refund', $event->getKind());
		$this->assertSame('reg-1', $event->getRegistrationId());
		$this->assertSame('pay-1', $event->getPaymentRequestId());
		$this->assertSame('event-1', $event->getEventId());
		$this->assertSame('player-1', $event->getPlayerId());
		$this->assertSame('A. Player', $event->getDebtor()['name']);
		$this->assertSame(12.5, $event->getAmount());
		$this->assertSame('EUR', $event->getCurrency());
	}//end testRefundEventReportsKindAndPayload()

	/**
	 * The credit event differs from the refund event in its kind alone.
	 *
	 * @return void
	 */
	public function testCreditEventDiffersOnlyInKind(): void {
		$refund = (new RegistrationRefundRequested(...$this->arguments()))->toArray();
		$credit = (new RegistrationCreditRequested(...$this->arguments()))->toArray();

		$this->assertSame('credit', $credit['kind']);
		$this->assertSame('refund', $refund['kind']);
		unset($refund['kind'], $credit['kind']);
		$this->assertSame($refund, $credit);
		$this->assertSame(['title' => 'Ticket'], $credit['subject']);
	}//end testCreditEventDiffersOnlyInKind()

	/**
	 * A failed world copy keeps its message, its leftovers and its cause.
	 *
	 * @return void
	 */
	public function testWorldCopyFailureKeepsLeftoversAndCause(): void {
		$cause     = new \RuntimeException('disk full');
		$exception = new WorldCopyFailedException('copy failed', ['a', 'b'], $cause);

		$this->assertSame('copy failed', $exception->getMessage());
		$this->assertSame(['a', 'b'], $exception->getLeftovers());
		$this->assertSame($cause, $exception->getPrevious());
		$this->assertSame([], (new WorldCopyFailedException('x'))->getLeftovers());
	}//end testWorldCopyFailureKeepsLeftoversAndCause()
}//end class
