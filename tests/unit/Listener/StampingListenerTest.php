<?php

/**
 * The shared bases of the stamping listeners and the register backfill repair steps keep the collaborators they are built with.
 *
 * @category Test
 * @package  OCAarpinqtestsNITistener
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Listener;

use OCA\Larpinq\Kernel\Contracts\RegisterObjectFetcherInterface;
use OCA\Larpinq\Listener\StampingListener;
use OCA\Larpinq\Repair\RegisterBackfillStep;
use OCP\EventDispatcher\Event;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(StampingListener::class)]
#[CoversClass(RegisterBackfillStep::class)]
class StampingListenerTest extends TestCase {

	public function testAStampingListenerKeepsItsSessionAndConfig(): void {
		$session = $this->createMock(IUserSession::class);
		$config = $this->createMock(IAppConfig::class);
		$listener = new class($session, $config) extends StampingListener {
			public function handle(Event $event): void {
			}

			public function parts(): array {
				return [$this->userSession, $this->config];
			}
		};

		self::assertSame([$session, $config], $listener->parts());
	}

	public function testABackfillStepKeepsItsFetcherAndLogger(): void {
		$fetcher = $this->createMock(RegisterObjectFetcherInterface::class);
		$logger = $this->createMock(LoggerInterface::class);
		$step = new class($fetcher, $logger) extends RegisterBackfillStep {
			public function parts(): array {
				return [$this->objectFetcher, $this->logger];
			}
		};

		self::assertSame([$fetcher, $logger], $step->parts());
	}
}
