<?php

/**
 * What a character sheet render receives and how its download is named.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Larpinq\Tests\Unit\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/pdf-export/spec.md
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Controller;

use OCA\Larpinq\Controller\CallerAccess;
use OCA\Larpinq\Controller\CharactersController;
use OCA\Larpinq\Service\DocuDeskPdfRenderer;
use OCA\Larpinq\Service\RegisterObjectFetcher;
use OCA\Larpinq\Service\SkillRequirementService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The template sees the character as stored (stats, currency, approval), the
 * file is named after the character, and a render error is a 500.
 *
 * @covers \OCA\Larpinq\Controller\CharactersController
 */
class CharacterSheetContentTest extends TestCase {

	private const TEMPLATE = '00000000-0000-4000-8000-00000000000c';

	private const STRENGTH = '0b7c9a52-1d1e-4a8b-9a6f-2c4f1e7d3a01';

	/** @var list<array<string,mixed>> The contexts handed to the renderer. */
	private array $rendered = [];

	/** @var array<string,mixed> The template the document app answers. */
	private array $template = ['id' => self::TEMPLATE, 'name' => 'Standard Character Sheet', 'format' => 'A4', 'orientation' => 'P'];

	/**
	 * Download a character's sheet as an admin, with a renderer that records its context.
	 *
	 * @param array<string,mixed> $character The character the register answers.
	 * @param bool                $renders   Whether the render succeeds.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 */
	private function download(array $character, bool $renders = true): DataDownloadResponse|JSONResponse {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObject')->willReturn($character);

		$renderer = $this->createMock(originalClassName: DocuDeskPdfRenderer::class);
		$renderer->method('normaliseTemplateId')->willReturnArgument(0);
		$renderer->method('isDocuDeskAvailable')->willReturn(true);
		$renderer->method('getTemplate')->willReturn($this->template);
		$renderer->method('render')->willReturnCallback(function (array $templateData, array $context) use ($renders): ?string {
			$this->rendered[] = $context;

			if ($renders === false) {
				return null;
			}

			return '%PDF-1.7 sheet';
		});

		$controller = new CharactersController(
			appName: 'larpinq',
			request: $this->createMock(originalClassName: IRequest::class),
			objectFetcher: $fetcher,
			pdfRenderer: $renderer,
			callerAccess: new CallerAccess(userSession: $session, groupManager: $groups),
			requirementService: $this->createMock(originalClassName: SkillRequirementService::class),
		);

		return $controller->downloadPdf(id: 'char-1', template: self::TEMPLATE);
	}//end download()

	/**
	 * One header of a download, read without the server container.
	 *
	 * @param DataDownloadResponse $response The download.
	 * @param string               $name     The header name.
	 *
	 * @return string The header value, or ''.
	 */
	private static function header(DataDownloadResponse $response, string $name): string {
		$property = new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers');
		$headers = $property->getValue($response);

		if (is_array($headers) === false) {
			return '';
		}

		return (string)($headers[$name] ?? '');
	}//end header()

	/**
	 * The stored computed stats reach the template unchanged, keyed by ability.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#scenario-pdf-includes-computed-stats
	 * @spec openspec/specs/pdf-export/spec.md#scenario-template-accesses-character-stats
	 *
	 * @return void
	 */
	public function testTheComputedStatsReachTheTemplate(): void {
		$stats = [self::STRENGTH => ['name' => 'Strength', 'base' => 10, 'value' => 15, 'audit' => []]];
		$result = $this->download(character: ['id' => 'char-1', 'name' => 'Merlin', 'stats' => $stats]);

		self::assertInstanceOf(expected: DataDownloadResponse::class, actual: $result);
		self::assertSame(expected: 'Merlin', actual: $this->rendered[0]['character']['name']);
		self::assertSame(expected: $stats, actual: $this->rendered[0]['character']['stats']);
		self::assertSame(expected: 15, actual: $this->rendered[0]['character']['stats'][self::STRENGTH]['value']);
		self::assertSame(expected: $this->template, actual: $this->rendered[0]['template']);
	}

	/**
	 * Currency and approval status reach the template as stored.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#scenario-template-accesses-currency
	 * @spec openspec/specs/pdf-export/spec.md#scenario-template-accesses-approval-status
	 *
	 * @return void
	 */
	public function testCurrencyAndApprovalReachTheTemplate(): void {
		$this->download(character: ['id' => 'char-1', 'name' => 'Merlin', 'gold' => 5, 'silver' => 12, 'copper' => 0, 'approved' => 'approved']);

		$character = $this->rendered[0]['character'];
		self::assertSame(expected: 5, actual: $character['gold']);
		self::assertSame(expected: 12, actual: $character['silver']);
		self::assertSame(expected: 0, actual: $character['copper']);
		self::assertSame(expected: 'approved', actual: $character['approved']);
	}

	/**
	 * The file is named after the character, punctuation and all.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#scenario-pdf-filename-uses-character-name
	 * @spec openspec/specs/pdf-export/spec.md#scenario-download-a-character-pdf-successfully
	 *
	 * @return void
	 */
	public function testTheFileIsNamedAfterTheCharacter(): void {
		$result = $this->download(character: ['id' => 'char-1', 'name' => "Drizzt Do'Urden"]);

		self::assertInstanceOf(expected: DataDownloadResponse::class, actual: $result);
		self::assertSame(expected: '%PDF-1.7 sheet', actual: $result->render());
		$disposition = self::header(response: $result, name: 'Content-Disposition');
		self::assertStringContainsString(needle: "Drizzt Do'Urden_character_sheet.pdf", haystack: $disposition);
		self::assertSame(expected: 'application/pdf', actual: self::header(response: $result, name: 'Content-Type'));
	}

	/**
	 * A character with an empty or missing name gets the default file name.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#scenario-pdf-for-character-with-no-name
	 *
	 * @return void
	 */
	public function testACharacterWithoutANameGetsTheDefaultFileName(): void {
		foreach ([['id' => 'char-1', 'name' => ''], ['id' => 'char-1']] as $character) {
			$result = $this->download(character: $character);

			self::assertInstanceOf(expected: DataDownloadResponse::class, actual: $result);
			$disposition = self::header(response: $result, name: 'Content-Disposition');
			self::assertStringContainsString(needle: 'filename=character_character_sheet.pdf', haystack: $disposition);
		}
	}

	/**
	 * With the document app, the character and the template all present, a
	 * failing render is a 500: not the 424 of a missing app, nor a 404.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#scenario-multiple-error-layers
	 * @spec openspec/specs/pdf-export/spec.md#scenario-pdf-rendering-fails
	 *
	 * @return void
	 */
	public function testAFailingRenderIsAServerErrorWhenEverythingElseIsThere(): void {
		$result = $this->download(character: ['id' => 'char-1', 'name' => 'Merlin'], renders: false);

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: 500, actual: $result->getStatus());
		self::assertSame(expected: ['error' => 'PDF generation failed. Please contact your administrator.'], actual: $result->getData());
		self::assertCount(expectedCount: 1, haystack: $this->rendered, message: 'the render was attempted');
	}
}//end class
