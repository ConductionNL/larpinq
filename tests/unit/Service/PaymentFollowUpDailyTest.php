<?php

/**
 * Unit test for the daily follow-up of open registration payments.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Larpinq\Service\PaymentFollowUp;
use OCA\Larpinq\Service\PaymentLeaf;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\RegistrationInvoice;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An open registration is marked paid once its request is captured, cancelled as
 * unpaid a day after its pay-by moment, and reminded once from three days before it.
 *
 * @spec openspec/specs/event-registration/spec.md
 */
#[CoversClass(PaymentFollowUp::class)]
final class PaymentFollowUpDailyTest extends TestCase {

	/**
	 * The fixed moment the follow-up runs at.
	 */
	private const NOW = '2026-12-10T12:00:00+00:00';

	/**
	 * The register reader and writer.
	 *
	 * @var MockObject&RegisterObjectFetcher
	 */
	private MockObject $fetcher;

	/**
	 * Shillinq's payment requests leaf.
	 *
	 * @var MockObject&PaymentLeaf
	 */
	private MockObject $leaf;

	/**
	 * The logger.
	 *
	 * @var MockObject&LoggerInterface
	 */
	private MockObject $logger;

	/**
	 * The follow-up under test.
	 *
	 * @var PaymentFollowUp
	 */
	private PaymentFollowUp $followUp;

	/**
	 * Build the follow-up on mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fetcher  = $this->createMock(RegisterObjectFetcher::class);
		$this->leaf     = $this->createMock(PaymentLeaf::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$urls           = $this->createMock(IURLGenerator::class);
		$this->followUp = new PaymentFollowUp(
			fetcher: $this->fetcher,
			leaf: $this->leaf,
			logger: $this->logger,
			invoice: new RegistrationInvoice(urls: $urls)
		);
	}//end setUp()

	/**
	 * Return the given open registrations from the register.
	 *
	 * @param array<int, array<string, mixed>> $open The open registrations.
	 *
	 * @return void
	 */
	private function openRegistrations(array $open): void {
		$this->fetcher->expects($this->once())
			->method('getObjectsWithAppAuthority')
			->with('registration', ['paymentState' => 'open'])
			->willReturn($open);
	}//end openRegistrations()

	/**
	 * Return the given requests for the registration.
	 *
	 * @param array<int, array<string, mixed>> $requests The requests.
	 *
	 * @return void
	 */
	private function requests(array $requests): void {
		$this->leaf->method('requests')->willReturn($requests);
	}//end requests()

	/**
	 * Run the daily follow-up.
	 *
	 * @return array<string, int> The counts.
	 */
	private function followUpToday(): array {
		return $this->followUp->daily(now: new DateTimeImmutable(self::NOW));
	}//end followUpToday()

	/**
	 * A captured request marks the registration paid and keeps its payment link.
	 *
	 * @return void
	 */
	public function testACapturedRequestMarksTheRegistrationPaid(): void {
		$this->openRegistrations([['id' => 'r1', 'paymentRequestId' => 'p1', 'payBy' => '2026-12-20T00:00:00+00:00']]);
		$this->requests([['id' => 'p1', 'state' => 'captured', 'paymentLink' => 'https://pay.example/p1', 'settledVia' => 'bank-transfer']]);
		$this->fetcher->expects($this->once())->method('saveObjectWithAppAuthority')->with(
			'registration',
			['paymentState' => 'paid', 'paymentLink' => 'https://pay.example/p1', 'paymentMethod' => 'bank-transfer'],
			'r1'
		);

		$this->assertSame(expected: ['paid' => 1, 'reminded' => 0, 'expired' => 0, 'none' => 0], actual: $this->followUpToday());
	}//end testACapturedRequestMarksTheRegistrationPaid()

	/**
	 * A request settled by the player's credit counts as paid.
	 *
	 * @return void
	 */
	public function testARequestCoveredByCreditMarksTheRegistrationPaid(): void {
		$this->openRegistrations([['id' => 'r1', 'paymentRequestId' => 'p1', 'paymentLink' => 'kept']]);
		$this->requests([['id' => 'p1', 'state' => 'open', 'settledVia' => 'credit', 'settledAt' => '2026-12-09T10:00:00+00:00', 'paymentLink' => 'ignored']]);
		$this->fetcher->expects($this->once())->method('saveObjectWithAppAuthority')->with('registration', ['paymentState' => 'paid'], 'r1');

		$this->assertSame(expected: 1, actual: $this->followUpToday()['paid']);
	}//end testARequestCoveredByCreditMarksTheRegistrationPaid()

	/**
	 * A registration a day past its pay-by moment with a request is cancelled as unpaid.
	 *
	 * @return void
	 */
	public function testAnUnpaidRegistrationAfterTheGraceIsCancelled(): void {
		$this->openRegistrations([['id' => 'r1', 'paymentRequestId' => 'p1', 'payBy' => '2026-12-09T12:00:00+00:00']]);
		$this->requests([['id' => 'p1', 'state' => 'open']]);
		$this->fetcher->expects($this->once())->method('saveObjectWithAppAuthority')->with(
			'registration',
			['status' => 'cancelled', 'cancelReason' => 'unpaid', 'paymentState' => 'expired'],
			'r1'
		);

		$this->assertSame(expected: 1, actual: $this->followUpToday()['expired']);
	}//end testAnUnpaidRegistrationAfterTheGraceIsCancelled()

	/**
	 * Within the grace day the registration is not cancelled but reminded.
	 *
	 * @return void
	 */
	public function testInsideTheGraceDayTheRegistrationIsRemindedNotCancelled(): void {
		$this->openRegistrations([['id' => 'r1', 'paymentRequestId' => 'p1', 'payBy' => '2026-12-09T13:00:00+00:00']]);
		$this->requests([['id' => 'p1', 'state' => 'open']]);
		$this->fetcher->expects($this->once())->method('saveObjectWithAppAuthority')->with(
			'registration',
			['paymentReminderAt' => '2026-12-10T12:00:00+00:00'],
			'r1'
		);

		$counts = $this->followUpToday();

		$this->assertSame(expected: 1, actual: $counts['reminded']);
		$this->assertSame(expected: 0, actual: $counts['expired']);
	}//end testInsideTheGraceDayTheRegistrationIsRemindedNotCancelled()

	/**
	 * A registration with no request is reminded, never cancelled, once its pay-by moment is near.
	 *
	 * @return void
	 */
	public function testARegistrationWithoutARequestIsOnlyReminded(): void {
		$this->openRegistrations([['id' => 'r1', 'payBy' => '2026-12-01T00:00:00+00:00']]);
		$this->fetcher->expects($this->once())->method('saveObjectWithAppAuthority')->with(
			'registration',
			['paymentReminderAt' => '2026-12-10T12:00:00+00:00'],
			'r1'
		);

		$this->assertSame(expected: 1, actual: $this->followUpToday()['reminded']);
	}//end testARegistrationWithoutARequestIsOnlyReminded()

	/**
	 * A reminder is sent once, a registration far from its pay-by moment waits, and none without one is skipped.
	 *
	 * @return void
	 */
	public function testNothingIsSavedWhenNoFollowUpIsDue(): void {
		$this->openRegistrations([
			['id' => 'already', 'payBy' => '2026-12-11T00:00:00+00:00', 'paymentReminderAt' => '2026-12-08T09:00:00+00:00'],
			['id' => 'early', 'paymentRequestId' => 'p2', 'payBy' => '2026-12-14T00:00:00+00:00'],
			['id' => 'nodate'],
		]);
		$this->requests([['id' => 'p2', 'state' => 'open']]);
		$this->fetcher->expects($this->never())->method('saveObjectWithAppAuthority');

		$this->assertSame(expected: ['paid' => 0, 'reminded' => 0, 'expired' => 0, 'none' => 3], actual: $this->followUpToday());
	}//end testNothingIsSavedWhenNoFollowUpIsDue()

	/**
	 * A registration that fails is logged and the others are still followed up.
	 *
	 * @return void
	 */
	public function testAFailingRegistrationIsLoggedAndTheNextOneContinues(): void {
		$this->openRegistrations([
			['id' => 'bad', 'payBy' => '2026-12-11T00:00:00+00:00'],
			['id' => 'good', 'payBy' => '2026-12-11T00:00:00+00:00'],
		]);
		$this->fetcher->method('saveObjectWithAppAuthority')->willReturnCallback(
			static function (string $type, array $data, ?string $uuid): array {
				if ($uuid === 'bad') {
					throw new RuntimeException('register down');
				}

				return [];
			}
		);
		$this->logger->expects($this->once())->method('error')->with(
			'Larpinq: the payment of registration {id} was not followed up.',
			$this->callback(static fn (array $context): bool => $context['id'] === 'bad' && $context['exception'] instanceof RuntimeException)
		);

		$this->assertSame(expected: ['paid' => 0, 'reminded' => 1, 'expired' => 0, 'none' => 0], actual: $this->followUpToday());
	}//end testAFailingRegistrationIsLoggedAndTheNextOneContinues()
}//end class
