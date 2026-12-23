<?php

/**
 * The two early schema migrations are placeholders kept for the migration history: they change no schema.
 *
 * @category Test
 * @package  OCAarpinqtestsNITMIGRATION
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Migration;

use OCA\Larpinq\Migration\Version0Date20240826193657;
use OCA\Larpinq\Migration\Version0Date20241015141612;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Version0Date20240826193657::class)]
#[CoversClass(Version0Date20241015141612::class)]
class PlaceholderMigrationsTest extends TestCase {

	public function testNeitherMigrationChangesTheSchema(): void {
		$output = $this->createMock(IOutput::class);
		$schema = static fn (): mixed => self::fail('schema read');

		self::assertNull((new Version0Date20240826193657())->changeSchema($output, $schema, []));
		self::assertNull((new Version0Date20241015141612())->changeSchema($output, $schema, []));
	}
}
