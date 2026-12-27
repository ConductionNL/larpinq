<?php

/**
 * RegistrationWriteCheck: the character check, then the ticket choices, on one registration write.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use OCA\Larpinq\Service\RegistrationCharacterCheck;
use OCA\Larpinq\Service\RegistrationWriteCheck;
use OCA\Larpinq\Service\TicketChoiceService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(RegistrationWriteCheck::class)]
class RegistrationWriteCheckTest extends TestCase {

	private RegistrationCharacterCheck&MockObject $characterCheck;

	private TicketChoiceService&MockObject $ticketChoices;

	private RegistrationWriteCheck $check;

	protected function setUp(): void {
		$this->characterCheck = $this->createMock(RegistrationCharacterCheck::class);
		$this->ticketChoices = $this->createMock(TicketChoiceService::class);
		$this->check = new RegistrationWriteCheck(characterCheck: $this->characterCheck, ticketChoices: $this->ticketChoices);
	}

	public function testARefusedCharacterStopsTheCheckAndSkipsTheTicketChoices(): void {
		$new = ['character' => 'c-1'];
		$this->characterCheck->expects(self::once())->method('refusal')->with($new)->willReturn('Character is not yours.');
		$this->ticketChoices->expects(self::never())->method('check');

		self::assertSame(['refusal' => 'Character is not yours.', 'changes' => []], $this->check->check(new: $new, stored: null));
	}

	public function testAnAcceptedCharacterHandsOverToTheTicketChoices(): void {
		$new = ['character' => 'c-1'];
		$answer = ['refusal' => null, 'changes' => ['ticket' => 't-2']];
		$this->characterCheck->method('refusal')->willReturn(null);
		$this->ticketChoices->expects(self::once())->method('check')->with($new, null)->willReturn($answer);

		self::assertSame($answer, $this->check->check(new: $new, stored: null));
	}

	public function testAnUnchangedCharacterIsNotCheckedAgain(): void {
		$new = ['character' => 'c-1', 'ticket' => 't-2'];
		$stored = ['character' => 'c-1', 'ticket' => 't-1'];
		$answer = ['refusal' => null, 'changes' => []];
		$this->characterCheck->expects(self::never())->method('refusal');
		$this->ticketChoices->expects(self::once())->method('check')->with($new, $stored)->willReturn($answer);

		self::assertSame($answer, $this->check->check(new: $new, stored: $stored));
	}

	public function testARegistrationWithoutACharacterIsNotCheckedForOne(): void {
		$new = ['ticket' => 't-1'];
		$answer = ['refusal' => null, 'changes' => []];
		$this->characterCheck->expects(self::never())->method('refusal');
		$this->ticketChoices->method('check')->willReturn($answer);

		self::assertSame($answer, $this->check->check(new: $new, stored: ['character' => 'c-9']));
	}

	public function testAChangedCharacterIsChecked(): void {
		$new = ['character' => 'c-2'];
		$this->characterCheck->expects(self::once())->method('refusal')->with($new)->willReturn('Not allowed.');
		$this->ticketChoices->expects(self::never())->method('check');

		$answer = $this->check->check(new: $new, stored: ['character' => 'c-1']);

		self::assertSame('Not allowed.', $answer['refusal']);
	}
}
