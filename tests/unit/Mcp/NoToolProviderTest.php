<?php

/**
 * Larpinq ships no hand-written MCP tool provider.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Mcp
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/larpinq-mcp-adoption/spec.md#req-008--mcp-tools-are-derived-without-app-level-php
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Mcp;

use OCA\Larpinq\Mcp\LarpinqScannableServices;
use OCA\OpenRegister\Mcp\IMcpScannableServices;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * REQ-008 of larpinq-mcp-adoption: no IMcpToolProvider in lib/, and the only
 * IMcpScannableServices class is the hermiq-ai-tooling REQ-004 opt-in list.
 */
class NoToolProviderTest extends TestCase {

	/**
	 * Every PHP file under lib/, keyed by its path relative to the app root.
	 *
	 * @return array<string, string> Path => source.
	 */
	private function libSources(): array {
		$root  = dirname(__DIR__, 3);
		$files = [];
		$walk  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/lib'));
		foreach ($walk as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				$files[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
			}
		}

		return $files;
	}//end libSources()

	/**
	 * No class in lib/ names IMcpToolProvider.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/larpinq-mcp-adoption/spec.md#req-008--mcp-tools-are-derived-without-app-level-php
	 */
	public function testNoClassImplementsTheToolProvider(): void {
		$sources = $this->libSources();
		$this->assertNotEmpty($sources);
		foreach ($sources as $path => $source) {
			$this->assertStringNotContainsString('IMcpToolProvider', $source, $path.' names IMcpToolProvider');
		}
	}//end testNoClassImplementsTheToolProvider()

	/**
	 * The only scannable-services class is the curated opt-in list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/larpinq-mcp-adoption/spec.md#req-008--mcp-tools-are-derived-without-app-level-php
	 */
	public function testTheOnlyScannableServicesClassIsTheCuratedList(): void {
		$found = [];
		foreach ($this->libSources() as $path => $source) {
			if (preg_match('/\bimplements\b[^{]*\bIMcpScannableServices\b/', $source) === 1) {
				$found[] = $path;
			}
		}

		$this->assertSame(['lib/Mcp/LarpinqScannableServices.php'], $found);
		$this->assertInstanceOf(IMcpScannableServices::class, new LarpinqScannableServices());
	}//end testTheOnlyScannableServicesClassIsTheCuratedList()
}//end class
