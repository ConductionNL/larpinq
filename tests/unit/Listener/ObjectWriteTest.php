<?php

/**
 * Unit tests for ObjectWrite, the value object a write listener reads.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Listener
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/rpg-system/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Listener;

use OCA\Larpinq\Listener\ObjectWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A write carries its data, its previous state and, once saved, its id.
 */
#[CoversClass(ObjectWrite::class)]
class ObjectWriteTest extends TestCase {

	/**
	 * A write that has an id answers it.
	 *
	 * @return void
	 */
	public function testAnIdIsAnsweredAsItIs(): void {
		$write = new ObjectWrite(data: ['name' => 'Ana'], old: [], id: 'obj-1', isCreate: false);

		$this->assertSame(expected: 'obj-1', actual: $write->idOrNull());
	}//end testAnIdIsAnsweredAsItIs()

	/**
	 * A create that has no id yet answers null, not an empty string.
	 *
	 * @return void
	 */
	public function testAnEmptyIdIsNull(): void {
		$write = new ObjectWrite(data: ['name' => 'Ana'], old: [], id: '', isCreate: true);

		$this->assertNull(actual: $write->idOrNull());
		$this->assertTrue(condition: $write->isCreate);
	}//end testAnEmptyIdIsNull()

	/**
	 * The data and the previous state are kept as given.
	 *
	 * @return void
	 */
	public function testDataAndPreviousStateAreKept(): void {
		$write = new ObjectWrite(data: ['hp' => 5], old: ['hp' => 3], id: 'obj-2', isCreate: false);

		$this->assertSame(expected: ['hp' => 5], actual: $write->data);
		$this->assertSame(expected: ['hp' => 3], actual: $write->old);
	}//end testDataAndPreviousStateAreKept()
}//end class
