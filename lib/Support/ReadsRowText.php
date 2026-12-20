<?php

/**
 * ReadsRowText for Larpinq
 *
 * Reads one field of an OpenRegister row as a string, '' when it is absent.
 *
 * @category  Support
 * @package   OCA\Larpinq\Support
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/event-registration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Support;

/**
 * One field of a register row as a string.
 *
 * @category Support
 * @package  OCA\Larpinq\Support
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 */
trait ReadsRowText {
	/**
	 * A field of a register row as a string, '' when absent.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string               $key The field.
	 *
	 * @return string The value.
	 *
	 * @spec openspec/specs/event-registration/spec.md
	 */
	private function textOf(array $row, string $key): string {
		return (string)($row[$key] ?? '');
	}//end textOf()
}//end trait
