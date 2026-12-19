<?php

/**
 * The outcomes of a character sheet download: not found, render failure, filename.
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
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests what an admin gets back from the character sheet download.
 *
 * @covers \OCA\Larpinq\Controller\CharactersController
 */
class CharacterPdfOutcomesTest extends TestCase {

	private const TEMPLATE = '00000000-0000-4000-8000-00000000000a';

	private const CHARACTER_ID = '11111111-2222-4333-8444-555555555555';

	/** @var array<string,mixed>|null The character the fetch answers; null throws. */
	private ?array $character = ['id' => self::CHARACTER_ID, 'name' => 'Merlin', 'slNotesPrivate' => 'Plots'];

	/** @var array<string,mixed>|null The template DocuDesk answers; null means unknown. */
	private ?array $template = ['id' => self::TEMPLATE, 'name' => 'Sheet', 'format' => 'A5', 'orientation' => 'landscape'];

	/** @var string|null The renderer output; null means rendering failed. */
	private ?string $pdf = '%PDF-1.7';

	/** @var list<array{templateData: array, context: array}> What the renderer received. */
	private array $renders = [];

	/**
	 * Download as an administrator.
	 *
	 * @return DataDownloadResponse|JSONResponse
	 */
	private function download(): DataDownloadResponse|JSONResponse {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);

		$fetcher = $this->createMock(originalClassName: RegisterObjectFetcher::class);
		$fetcher->method('getObject')->willReturnCallback(function (): array {
			return $this->character ?? throw new DoesNotExistException(msg: 'missing');
		});

		$renderer = $this->createMock(originalClassName: DocuDeskPdfRenderer::class);
		$renderer->method('normaliseTemplateId')->willReturnArgument(0);
		$renderer->method('isDocuDeskAvailable')->willReturn(true);
		$renderer->method('getTemplate')->willReturnCallback(fn (): ?array => $this->template);
		$renderer->method('render')->willReturnCallback(function (array $templateData, array $context): ?string {
			$this->renders[] = ['templateData' => $templateData, 'context' => $context];

			return $this->pdf;
		});

		$controller = new CharactersController(
			appName: 'larpinq',
			request: $this->createMock(originalClassName: IRequest::class),
			objectFetcher: $fetcher,
			pdfRenderer: $renderer,
			callerAccess: new CallerAccess(userSession: $session, groupManager: $groups),
			requirementService: $this->createMock(originalClassName: SkillRequirementService::class),
		);

		return $controller->downloadPdf(id: self::CHARACTER_ID, template: self::TEMPLATE);
	}//end download()

	/**
	 * A missing character answers 404 with the error body and renders nothing.
	 *
	 * @return void
	 */
	public function testAMissingCharacterAnswersNotFound(): void {
		$this->character = null;

		$result = $this->download();

		self::assertInstanceOf(expected: JSONResponse::class, actual: $result);
		self::assertSame(expected: 404, actual: $result->getStatus());
		self::assertSame(expected: ['error' => 'Character not found'], actual: $result->getData());
		self::assertSame(expected: [], actual: $this->renders);
	}

	/**
	 * An unknown template answers 404 with the error body and renders nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownTemplateAnswersNotFound(): void {
		$this->template = null;

		$result = $this->download();

		self::assertSame(expected: 404, actual: $result->getStatus());
		self::assertSame(expected: ['error' => 'Template not found'], actual: $result->getData());
		self::assertSame(expected: [], actual: $this->renders);
	}

	/**
	 * A failed render is a 500, not a 404 or 424.
	 *
	 * @return void
	 */
	public function testAFailedRenderAnswersAServerError(): void {
		$this->pdf = null;

		$result = $this->download();

		self::assertSame(expected: 500, actual: $result->getStatus());
		self::assertStringContainsString(needle: 'PDF generation failed', haystack: $result->getData()['error']);
	}

	/**
	 * The file is named after the character and the template data reaches the renderer.
	 *
	 * @return void
	 */
	public function testTheFileIsNamedAfterTheCharacterAndCarriesTheTemplate(): void {
		$result = $this->download();

		self::assertInstanceOf(expected: DataDownloadResponse::class, actual: $result);
		self::assertSame(expected: 'Merlin_character_sheet.pdf', actual: self::fileNameOf(header: self::headersOf(result: $result)['Content-Disposition']));
		self::assertSame(expected: 'application/pdf', actual: self::headersOf(result: $result)['Content-Type']);
		self::assertSame(expected: $this->template, actual: $this->renders[0]['templateData']);
		self::assertSame(expected: $this->template, actual: $this->renders[0]['context']['template']);
		self::assertSame(expected: 'Merlin', actual: $this->renders[0]['context']['character']['name']);
	}

	/**
	 * A character without a name still downloads, under the default file name.
	 *
	 * @return void
	 */
	public function testACharacterWithoutANameUsesTheDefaultFileName(): void {
		foreach ([['id' => self::CHARACTER_ID], ['id' => self::CHARACTER_ID, 'name' => ''], ['name' => '  ']] as $character) {
			$this->character = $character;

			$result = $this->download();

			self::assertInstanceOf(expected: DataDownloadResponse::class, actual: $result);
			$header = self::headersOf(result: $result)['Content-Disposition'];
			self::assertSame(expected: 'character_character_sheet.pdf', actual: self::fileNameOf(header: $header));
		}
	}

	/**
	 * A name with an apostrophe and a space survives into the file name.
	 *
	 * @return void
	 */
	public function testANameWithAnApostropheIsKeptInTheFileName(): void {
		$this->character = ['id' => self::CHARACTER_ID, 'name' => "Drizzt Do'Urden"];

		$result = $this->download();

		self::assertSame(
			expected: "Drizzt Do'Urden_character_sheet.pdf",
			actual: self::fileNameOf(header: self::headersOf(result: $result)['Content-Disposition'])
		);
	}

	/**
	 * A game master or admin keeps the GM-private notes in the render context.
	 *
	 * @return void
	 */
	public function testAnAdminRenderContextKeepsTheGmPrivateNotes(): void {
		$this->download();

		self::assertSame(expected: 'Plots', actual: $this->renders[0]['context']['character']['slNotesPrivate']);
	}

	/**
	 * The render context carries the stats the engine stored, unrecalculated, under character.stats.
	 *
	 * @spec openspec/specs/pdf-export/spec.md#requirement-pdf-generation-via-docudesk
	 *
	 * @return void
	 */
	public function testTheRenderContextCarriesTheStoredComputedStats(): void {
		$stats = [
			'a1' => ['name' => 'Arcane Mana', 'base' => 0, 'value' => 25, 'audit' => ['skill +25']],
			'a2' => ['name' => 'HP', 'base' => 20, 'value' => 18, 'audit' => ['condition -2']],
		];
		$this->character = ['id' => self::CHARACTER_ID, 'name' => 'Merlin', 'stats' => $stats];

		$this->download();

		self::assertSame(expected: $stats, actual: $this->renders[0]['context']['character']['stats']);
		self::assertSame(expected: 25, actual: $this->renders[0]['context']['character']['stats']['a1']['value']);
	}

	/**
	 * A Twig template rendered over the context shows the name, a stat, the
	 * currency and the approval status the spec's template examples use.
	 *
	 * @return void
	 */
	public function testATemplateReadsStatsCurrencyAndApprovalFromTheContext(): void {
		$this->character = [
			'id' => self::CHARACTER_ID,
			'name' => 'Merlin',
			'stats' => [['name' => 'Strength', 'value' => 15]],
			'gold' => 5,
			'silver' => 12,
			'approved' => 'approved',
		];

		$this->download();

		$sheet = '{{ character.name }}|{% for stat in character.stats %}{{ stat.name }}: {{ stat.value }}{% endfor %}'
			. '|Gold: {{ character.gold }}, Silver: {{ character.silver }}|Status: {{ character.approved }}';
		$twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['sheet' => $sheet]));
		self::assertSame(
			expected: 'Merlin|Strength: 15|Gold: 5, Silver: 12|Status: approved',
			actual: $twig->render('sheet', $this->renders[0]['context'])
		);
	}

	/**
	 * The raw headers of a response (getHeaders() needs a booted server).
	 *
	 * @param DataDownloadResponse $result The response.
	 *
	 * @return array<string,string> The headers.
	 */
	private static function headersOf(DataDownloadResponse $result): array {
		$property = new \ReflectionProperty(class: \OCP\AppFramework\Http\Response::class, property: 'headers');

		return $property->getValue($result);
	}

	/**
	 * The file name inside a Content-Disposition header.
	 *
	 * @param string $header The header value.
	 *
	 * @return string The file name.
	 */
	private static function fileNameOf(string $header): string {
		preg_match(pattern: '/filename="?([^";]+)"?/', subject: $header, matches: $matches);

		return $matches[1] ?? '';
	}
}
