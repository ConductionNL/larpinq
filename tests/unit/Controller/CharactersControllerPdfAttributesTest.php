<?php

/**
 * The attributes of the character PDF download route.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Controller
 *
 * @spec openspec/specs/pdf-export/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Controller;

use OCA\Larpinq\Controller\CharactersController;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The download opens in a new tab without a CSRF token, and stays behind Nextcloud's own login.
 *
 * @covers \OCA\Larpinq\Controller\CharactersController
 */
class CharactersControllerPdfAttributesTest extends TestCase {

	/**
	 * Whether the download method carries an attribute.
	 *
	 * @param class-string $attribute The attribute class.
	 *
	 * @return bool
	 */
	private function carries(string $attribute): bool {
		return (new ReflectionMethod(CharactersController::class, 'downloadPdf'))->getAttributes($attribute) !== [];
	}//end carries()

	/**
	 * A link opened in a new tab carries no CSRF token, so the route does not ask for one.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#scenario-csrf-not-required-for-download
	 *
	 * @return void
	 */
	public function testTheDownloadDoesNotAskForACsrfToken(): void {
		self::assertTrue(condition: $this->carries(attribute: NoCSRFRequired::class));
	}//end testTheDownloadDoesNotAskForACsrfToken()

	/**
	 * The route is not public: Nextcloud sends a visitor who is not logged in to the login page. A player may call it, for their own sheet.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#scenario-unauthenticated-user-denied
	 *
	 * @return void
	 */
	public function testTheDownloadIsNotPublicSoAnAnonymousVisitorMeetsTheLogin(): void {
		self::assertFalse(condition: $this->carries(attribute: PublicPage::class));
		self::assertTrue(condition: $this->carries(attribute: NoAdminRequired::class));
	}//end testTheDownloadIsNotPublicSoAnAnonymousVisitorMeetsTheLogin()
}//end class
