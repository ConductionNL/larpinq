<?php

/**
 * Payment follow-up: a registration is marked paid, reminded once or expired from Shillinq's own request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Larpinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Larpinq\Service\PaymentFollowUp;
use OCA\Larpinq\Service\PaymentLeaf;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\RegistrationInvoice;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * What the follow-up writes to a registration, given Shillinq's request.
 *
 * @covers \OCA\Larpinq\Service\PaymentFollowUp
 */
class PaymentFollowUpTest extends TestCase {

	/**
	 * The mocked fetcher.
	 *
	 * @var MockObject&RegisterObjectFetcher
	 */
	private MockObject $fetcher;

	/**
	 * The mocked payment leaf.
	 *
	 * @var MockObject&PaymentLeaf
	 */
	private MockObject $leaf;

	/**
	 * The mocked logger.
	 *
	 * @var MockObject&LoggerInterface
	 */
	private MockObject $logger;

	/**
	 * The follow-up over mocks.
	 *
	 * @return PaymentFollowUp
	 */
	private function followUp(): PaymentFollowUp {
		$this->fetcher = $this->createMock(RegisterObjectFetcher::class);
		$this->leaf = $this->createMock(PaymentLeaf::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$invoice = $this->createMock(RegistrationInvoice::class);
		$invoice->method('fields')->willReturn([]);

		return new PaymentFollowUp(
			fetcher: $this->fetcher,
			leaf: $this->leaf,
			logger: $this->logger,
			invoice: $invoice
		);
	}//end followUp()

	/**
	 * Expect one save with exactly these fields on this registration.
	 *
	 * @param string               $uuid   The registration id.
	 * @param array<string,mixed> $fields The fields.
	 *
	 * @return void
	 */
	private function expectSave(string $uuid, array $fields): void {
		$this->fetcher->expects($this->once())->method('saveObjectWithAppAuthority')
			->with('registration', $fields, $uuid);
	}//end expectSave()

	/**
	 * A request that is captured marks its registration paid and keeps the payment link.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 *
	 * @return void
	 */
	public function testACapturedRequestMarksTheRegistrationPaid(): void {
		$followUp = $this->followUp();
		$this->fetcher->method('getObjectsWithAppAuthority')
			->willReturn([['id' => 'reg-1', 'paymentState' => 'open', 'paymentRequestId' => 'req-1']]);
		$this->expectSave('reg-1', ['paymentState' => 'paid', 'paymentLink' => 'https://pay.example/1']);

		$followUp->requestChanged(['id' => 'req-1', 'state' => 'captured', 'paymentLink' => 'https://pay.example/1']);
	}//end testACapturedRequestMarksTheRegistrationPaid()

	/**
	 * A request settled by a bank statement records the bank transfer as the method.
	 *
	 * @spec openspec/specs/event-registration/spec.md#scenario-a-bank-transfer-is-matched
	 *
	 * @return void
	 */
	public function testABankTransferIsRecordedAsThePaymentMethod(): void {
		$followUp = $this->followUp();
		$this->fetcher->method('getObjectsWithAppAuthority')
			->willReturn([['id' => 'reg-1', 'paymentState' => 'open', 'paymentLink' => 'kept']]);
		$this->expectSave('reg-1', ['paymentState' => 'paid', 'paymentMethod' => 'bank-transfer']);

		$followUp->requestChanged(['id' => 'req-1', 'state' => 'captured_unapplied', 'settledVia' => 'bank-transfer', 'paymentLink' => 'ignored']);
	}//end testABankTransferIsRecordedAsThePaymentMethod()

	/**
	 * A registration that is already paid, or a request that says nothing new, is not written.
	 *
	 * @return void
	 */
	public function testNothingIsWrittenWithoutNews(): void {
		$followUp = $this->followUp();
		$this->fetcher->method('getObjectsWithAppAuthority')
			->willReturn([['id' => 'reg-1', 'paymentState' => 'paid']]);
		$this->fetcher->expects($this->never())->method('saveObjectWithAppAuthority');

		$followUp->requestChanged(['id' => 'req-1', 'state' => 'captured']);
		$followUp->requestChanged(['id' => 'req-1', 'state' => 'pending']);
		$followUp->requestChanged(['state' => 'captured']);
	}//end testNothingIsWrittenWithoutNews()

	/**
	 * A refunded or credited request puts the settlement on its registration, once.
	 *
	 * @return void
	 */
	public function testARefundIsStampedOnTheRegistrationOnce(): void {
		$followUp = $this->followUp();
		$this->fetcher->method('getObjectsWithAppAuthority')
			->willReturn([['id' => 'reg-1', 'settlement' => 'credited'], ['id' => 'reg-2', 'settlement' => 'refunded']]);
		$this->expectSave('reg-1', ['settlement' => 'refunded']);

		$followUp->requestChanged(['id' => 'req-1', 'state' => 'refunded']);
	}//end testARefundIsStampedOnTheRegistrationOnce()

	/**
	 * A settlement the registration already carries is not written again.
	 *
	 * @return void
	 */
	public function testAnAlreadyStampedSettlementIsNotWrittenAgain(): void {
		$followUp = $this->followUp();
		$this->fetcher->method('getObjectsWithAppAuthority')
			->willReturn([['id' => 'reg-1', 'settlement' => 'refunded']]);
		$this->fetcher->expects($this->never())->method('saveObjectWithAppAuthority');

		$followUp->requestChanged(['id' => 'req-1', 'state' => 'refunded']);
	}//end testAnAlreadyStampedSettlementIsNotWrittenAgain()

	/**
	 * The daily pass: a paid request marks paid, a past-grace unpaid one expires and cancels, a due one is reminded once.
	 *
	 * @return void
	 */
	public function testTheDailyPassPaysExpiresRemindsAndSkips(): void {
		$followUp = $this->followUp();
		$now = new DateTimeImmutable('2026-12-10T12:00:00+00:00');
		$this->fetcher->method('getObjectsWithAppAuthority')->willReturn(
			[
				['id' => 'paid', 'paymentRequestId' => 'r-paid', 'payBy' => '2026-12-20T00:00:00+00:00'],
				['id' => 'late', 'paymentRequestId' => 'r-late', 'payBy' => '2026-12-08T00:00:00+00:00'],
				['id' => 'soon', 'paymentRequestId' => 'r-soon', 'payBy' => '2026-12-12T00:00:00+00:00'],
				['id' => 'told', 'paymentRequestId' => 'r-told', 'payBy' => '2026-12-12T00:00:00+00:00', 'paymentReminderAt' => '2026-12-09T00:00:00+00:00'],
				['id' => 'far', 'paymentRequestId' => 'r-far', 'payBy' => '2027-01-30T00:00:00+00:00'],
				['id' => 'nodate', 'paymentRequestId' => 'r-nodate'],
			]
		);
		$this->leaf->method('requests')->willReturnCallback(
			static fn (string $id): array => [['id' => 'r-' . $id, 'state' => match ($id) {
				'paid' => 'captured',
				default => 'pending',
			}]]
		);
		$saved = [];
		$this->fetcher->method('saveObjectWithAppAuthority')->willReturnCallback(
			function (string $type, array $data, ?string $uuid) use (&$saved): array {
				$saved[$uuid] = $data;
				return [];
			}
		);

		$counts = $followUp->daily($now);

		$this->assertSame(['paid' => 1, 'reminded' => 1, 'expired' => 1, 'none' => 3], $counts);
		$this->assertSame(['paymentState' => 'paid'], $saved['paid']);
		$this->assertSame(['status' => 'cancelled', 'cancelReason' => 'unpaid', 'paymentState' => 'expired'], $saved['late']);
		$this->assertSame(['paymentReminderAt' => $now->format(DATE_ATOM)], $saved['soon']);
		$this->assertSame(['paid', 'late', 'soon'], array_keys($saved));
	}//end testTheDailyPassPaysExpiresRemindsAndSkips()

	/**
	 * A registration whose follow-up throws is logged and does not stop the others.
	 *
	 * @return void
	 */
	public function testAFailingRegistrationIsLoggedAndTheRestGoOn(): void {
		$followUp = $this->followUp();
		$this->fetcher->method('getObjectsWithAppAuthority')->willReturn(
			[
				['id' => 'bad', 'paymentRequestId' => 'r-bad'],
				['id' => 'ok', 'paymentRequestId' => 'r-ok', 'payBy' => '2027-06-01T00:00:00+00:00'],
			]
		);
		$this->leaf->method('requests')->willReturnCallback(
			static fn (string $id): array => match ($id) {
				'bad' => throw new \RuntimeException('shillinq down'),
				default => [],
			}
		);
		$this->logger->expects($this->once())->method('error');

		$counts = $followUp->daily(new DateTimeImmutable('2026-12-10T12:00:00+00:00'));

		$this->assertSame(['paid' => 0, 'reminded' => 0, 'expired' => 0, 'none' => 1], $counts);
	}//end testAFailingRegistrationIsLoggedAndTheRestGoOn()
}//end class
