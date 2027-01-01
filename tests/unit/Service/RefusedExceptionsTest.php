<?php

/**
 * Unit tests for the refusal exceptions a caller catches by name.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\CastingRefusedException;
use OCA\Larpinq\Service\EventMessageRefusedException;
use OCA\Larpinq\Service\PaymentRequestRefusedException;
use OCA\Larpinq\Service\PurchaseRefusedException;
use OCA\Larpinq\Service\RegistrationChangeRefusedException;
use OCA\Larpinq\Service\ResubmissionRefusedException;
use OCA\Larpinq\Service\StatusRefusedException;
use OCA\Larpinq\Service\TicketChoiceRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins that each refusal keeps its message, and that the four that answer with an HTTP status keep it too.
 */
#[CoversClass(CastingRefusedException::class)]
#[CoversClass(EventMessageRefusedException::class)]
#[CoversClass(PaymentRequestRefusedException::class)]
#[CoversClass(PurchaseRefusedException::class)]
#[CoversClass(RegistrationChangeRefusedException::class)]
#[CoversClass(ResubmissionRefusedException::class)]
#[CoversClass(TicketChoiceRefusedException::class)]
final class RefusedExceptionsTest extends TestCase {

	/**
	 * The refusals that carry an HTTP status.
	 *
	 * @return array<string,array{0:class-string<StatusRefusedException>}> The classes.
	 */
	public static function statusRefusals(): array {
		return [
			'payment request' => [PaymentRequestRefusedException::class],
			'purchase' => [PurchaseRefusedException::class],
			'registration change' => [RegistrationChangeRefusedException::class],
			'resubmission' => [ResubmissionRefusedException::class],
		];
	}//end statusRefusals()

	/**
	 * A status refusal keeps its reason and the status the controller answers with.
	 *
	 * @param class-string<StatusRefusedException> $class The refusal class.
	 *
	 * @return void
	 */
	#[DataProvider('statusRefusals')]
	public function testStatusRefusalKeepsMessageAndStatus(string $class): void {
		$refusal = new $class('Not allowed now', 409);

		$this->assertSame(expected: 'Not allowed now', actual: $refusal->getMessage());
		$this->assertSame(expected: 409, actual: $refusal->getStatus());
		$this->assertInstanceOf(expected: StatusRefusedException::class, actual: $refusal);
	}//end testStatusRefusalKeepsMessageAndStatus()

	/**
	 * The refusals without a status are plain runtime exceptions that keep their reason.
	 *
	 * @return void
	 */
	public function testPlainRefusalsKeepTheirMessage(): void {
		foreach ([CastingRefusedException::class, EventMessageRefusedException::class, TicketChoiceRefusedException::class] as $class) {
			$refusal = new $class('Too large');

			$this->assertInstanceOf(expected: RuntimeException::class, actual: $refusal);
			$this->assertNotInstanceOf(expected: StatusRefusedException::class, actual: $refusal);
			$this->assertSame(expected: 'Too large', actual: $refusal->getMessage());
		}
	}//end testPlainRefusalsKeepTheirMessage()
}//end class
