<?php

/**
 * Unit tests for DocuDeskPdfRenderer.
 *
 * @category Test
 * @package  OCA\Larpinq\Tests\Unit\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Tests\Unit\Service;

use Exception;
use OCA\Larpinq\Service\DocuDeskPdfRenderer;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the shared DocuDesk PDF rendering helper.
 *
 * This helper is the single rendering path for both the character-sheet export
 * and the event run-sheet export, so a regression here breaks two user-facing
 * downloads at once.
 */
class DocuDeskPdfRendererTest extends TestCase {

	/** @var IAppManager&MockObject The app manager. */
	private IAppManager&MockObject $appManager;
	/** @var ContainerInterface&MockObject The container. */
	private ContainerInterface&MockObject $container;
	/** @var LoggerInterface&MockObject The logger. */
	private LoggerInterface&MockObject $logger;
	/** @var DocuDeskPdfRenderer The renderer. */
	private DocuDeskPdfRenderer $renderer;

	/**
	 * Build the doubles and the subject every test starts from.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appManager = $this->createMock(originalClassName: IAppManager::class);
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->renderer = new DocuDeskPdfRenderer(
			appManager: $this->appManager,
			container: $this->container,
			logger: $this->logger,
		);
	}

	/**
	 * The document app resolves under either of its names.
	 *
	 * Pinned to 'docudesk' alone, this assertion passed while the production
	 * lookup answered false on every instance running the renamed app — both
	 * PDF exports returned 424 and no test noticed. Both names are exercised.
	 *
	 * @param string $installedId The id this instance answers to.
	 *
	 * @return void
	 *
	 * @dataProvider documentAppIdProvider
	 */
	public function testIsDocuDeskAvailableResolvesEitherAppId(string $installedId): void {
		$this->appManager->method('isInstalled')
			->willReturnCallback(static fn (string $id): bool => $id === $installedId);
		$this->appManager->expects(self::once())
			->method('isEnabledForUser')
			->with($installedId)
			->willReturn(true);

		self::assertTrue(condition: $this->renderer->isDocuDeskAvailable());
	}

	/**
	 * Every id the document app has registered under.
	 *
	 * @return array<string, array{0:string}>
	 */
	public static function documentAppIdProvider(): array {
		return [
			'current name' => ['filinq'],
			'retired name' => ['docudesk'],
		];
	}

	/**
	 * Is docu desk available false when app disabled.
	 *
	 * @return void
	 */
	public function testIsDocuDeskAvailableFalseWhenAppDisabled(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(false);

		self::assertFalse(condition: $this->renderer->isDocuDeskAvailable());
	}

	/**
	 * @return array<string,array{0:string,1:string|null}>
	 */
	public static function templateIdProvider(): array {
		return [
			'lower-case uuid passes through' => ['3f2504e0-4f89-11d3-9a0c-0305e82c3301', '3f2504e0-4f89-11d3-9a0c-0305e82c3301'],
			'upper-case uuid is lower-cased' => ['3F2504E0-4F89-11D3-9A0C-0305E82C3301', '3f2504e0-4f89-11d3-9a0c-0305e82c3301'],
			'path traversal rejected' => ['../../etc/passwd', null],
			'empty rejected' => ['', null],
			'not a uuid rejected' => ['tpl-1', null],
			'uuid with suffix rejected' => ['3f2504e0-4f89-11d3-9a0c-0305e82c3301/../x', null],
			'non-hex characters rejected' => ['zzzzzzzz-4f89-11d3-9a0c-0305e82c3301', null],
		];
	}

	/**
	 * A template id is normalised to a UUID, or refused.
	 *
	 * @param string $input The template id as requested.
	 * @param ?string $expected The normalised id, or null when it is refused.
	 *
	 * @dataProvider templateIdProvider
	 *
	 * @return void
	 */
	public function testNormaliseTemplateId(string $input, ?string $expected): void {
		self::assertSame(expected: $expected, actual: $this->renderer->normaliseTemplateId($input));
	}

	/**
	 * Get template returns template data.
	 *
	 * @return void
	 */
	public function testGetTemplateReturnsTemplateData(): void {
		$templateData = ['content' => '<p>hi</p>', 'format' => 'A4', 'orientation' => 'P'];

		$templateService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['getTemplate'])
			->getMock();
		$templateService->expects(self::once())
			->method('getTemplate')
			->with('3f2504e0-4f89-11d3-9a0c-0305e82c3301')
			->willReturn($templateData);

		$this->container->method('get')->willReturn($templateService);

		self::assertSame(expected: $templateData, actual: $this->renderer->getTemplate('3f2504e0-4f89-11d3-9a0c-0305e82c3301'));
	}

	/**
	 * Get template returns null when lookup throws.
	 *
	 * @return void
	 */
	public function testGetTemplateReturnsNullWhenLookupThrows(): void {
		$templateService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['getTemplate'])
			->getMock();
		$templateService->method('getTemplate')
			->willThrowException(new Exception('Template not found'));

		$this->container->method('get')->willReturn($templateService);

		self::assertNull(actual: $this->renderer->getTemplate('3f2504e0-4f89-11d3-9a0c-0305e82c3301'));
	}

	/**
	 * Get template returns null when docu desk service is absent.
	 *
	 * @return void
	 */
	public function testGetTemplateReturnsNullWhenDocuDeskServiceIsAbsent(): void {
		$this->container->method('get')
			->willThrowException(new class('missing') extends Exception implements \Psr\Container\NotFoundExceptionInterface {
			});

		self::assertNull(actual: $this->renderer->getTemplate('3f2504e0-4f89-11d3-9a0c-0305e82c3301'));
	}

	/**
	 * Render passes content context and options through.
	 *
	 * @return void
	 */
	public function testRenderPassesContentContextAndOptionsThrough(): void {
		$templateData = [
			'content' => '<h1>{{ character.name }}</h1>',
			'format' => 'A3',
			'orientation' => 'L',
		];
		$context = ['character' => ['name' => 'Sir Lancelot']];

		$pdfService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['renderPdf'])
			->getMock();
		$pdfService->expects(self::once())
			->method('renderPdf')
			->with(
				'<h1>{{ character.name }}</h1>',
				$context,
				['format' => 'A3', 'orientation' => 'L'],
			)
			->willReturn('%PDF-1.4 bytes');

		$this->container->method('get')->willReturn($pdfService);

		self::assertSame(expected: '%PDF-1.4 bytes', actual: $this->renderer->render($templateData, $context));
	}

	/**
	 * A template that omits format/orientation must still render, on the A4/portrait
	 * defaults — the shape DocuDesk templates most commonly ship with.
	 *
	 * @return void
	 */
	public function testRenderAppliesA4PortraitDefaults(): void {
		$pdfService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['renderPdf'])
			->getMock();
		$pdfService->expects(self::once())
			->method('renderPdf')
			->with('', [], ['format' => 'A4', 'orientation' => 'P'])
			->willReturn('%PDF-1.4');

		$this->container->method('get')->willReturn($pdfService);

		self::assertSame(expected: '%PDF-1.4', actual: $this->renderer->render([], []));
	}

	/**
	 * Render returns null and logs when render throws.
	 *
	 * @return void
	 */
	public function testRenderReturnsNullAndLogsWhenRenderThrows(): void {
		$pdfService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['renderPdf'])
			->getMock();
		$pdfService->method('renderPdf')
			->willThrowException(new Exception('Render failed: /internal/path/file.php line 42'));

		$this->container->method('get')->willReturn($pdfService);

		// The full exception is logged server-side so operators can diagnose it,
		// while the caller only learns that rendering failed.
		$this->logger->expects(self::once())
			->method('error')
			->with('PDF generation failed', self::anything());

		self::assertNull(actual: $this->renderer->render(['content' => ''], []));
	}

	/**
	 * The templates are read from the frozen namespace; rows that are not a
	 * record or have no id are dropped, and a template without a name is
	 * named by its id.
	 *
	 * @covers \OCA\Larpinq\Service\DocuDeskPdfRenderer
	 * @uses   \OCA\Larpinq\Support\FleetAppId
	 *
	 * @return void
	 */
	public function testListTemplatesReducesRowsToIdAndName(): void {
		$templateService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['getTemplatesByNamespace'])
			->getMock();
		$templateService->expects(self::once())
			->method('getTemplatesByNamespace')
			->with(DocuDeskPdfRenderer::TEMPLATE_NAMESPACE)
			->willReturn([
				'not a record',
				['@self' => 'not a record', 'id' => 'a'],
				['uuid' => 'b', 'title' => 'Sheet B'],
				['@self' => ['id' => 'c'], 'name' => ''],
				['name' => 'No id'],
			]);

		$this->container->method('get')->willReturn($templateService);

		self::assertSame(
			expected: [['id' => 'a', 'name' => 'a'], ['id' => 'b', 'name' => 'Sheet B'], ['id' => 'c', 'name' => 'c']],
			actual: $this->renderer->listTemplates()
		);
	}

	/**
	 * The picker of one kind never offers the other kind (RUN-003); an
	 * uncategorised legacy template counts as a character sheet.
	 *
	 * @covers \OCA\Larpinq\Service\DocuDeskPdfRenderer
	 * @uses   \OCA\Larpinq\Support\FleetAppId
	 *
	 * @return void
	 */
	public function testListTemplatesSeparatesRunSheetsFromCharacterSheets(): void {
		$templateService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['getTemplatesByNamespace'])
			->getMock();
		$templateService->method('getTemplatesByNamespace')->willReturn([
			['id' => 'run', 'name' => 'Field Run-Sheet', 'category' => 'runsheet'],
			['id' => 'std', 'name' => 'Standard Character Sheet', 'category' => 'charactersheet'],
			['id' => 'old', 'name' => 'Legacy'],
		]);
		$this->container->method('get')->willReturn($templateService);

		self::assertSame(
			expected: [['id' => 'std', 'name' => 'Standard Character Sheet'], ['id' => 'old', 'name' => 'Legacy']],
			actual: $this->renderer->listTemplates()
		);
		self::assertSame(
			expected: [['id' => 'run', 'name' => 'Field Run-Sheet']],
			actual: $this->renderer->listTemplates(category: 'runsheet')
		);
	}

	/**
	 * With only character sheets there are no run-sheet templates.
	 *
	 * @covers \OCA\Larpinq\Service\DocuDeskPdfRenderer
	 * @uses   \OCA\Larpinq\Support\FleetAppId
	 *
	 * @return void
	 */
	public function testNoRunSheetTemplatesAvailableWithoutThatCategory(): void {
		$templateService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['getTemplatesByNamespace'])
			->getMock();
		$templateService->method('getTemplatesByNamespace')->willReturn([
			['id' => 'std', 'name' => 'Standard', 'category' => 'charactersheet'],
		]);
		$this->container->method('get')->willReturn($templateService);

		self::assertSame(expected: [], actual: $this->renderer->listTemplates(category: 'runsheet'));
	}

	/**
	 * Without the document app's template service there are no templates.
	 *
	 * @covers \OCA\Larpinq\Service\DocuDeskPdfRenderer
	 * @uses   \OCA\Larpinq\Support\FleetAppId
	 *
	 * @return void
	 */
	public function testListTemplatesIsEmptyWithoutTheDocumentApp(): void {
		$this->container->method('get')->willThrowException(new Exception('missing'));

		self::assertSame(expected: [], actual: $this->renderer->listTemplates());
	}

	/**
	 * An answer that is not a list of rows gives no templates.
	 *
	 * @covers \OCA\Larpinq\Service\DocuDeskPdfRenderer
	 * @uses   \OCA\Larpinq\Support\FleetAppId
	 *
	 * @return void
	 */
	public function testListTemplatesIsEmptyWhenTheAnswerIsNotAList(): void {
		$templateService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['getTemplatesByNamespace'])
			->getMock();
		$templateService->method('getTemplatesByNamespace')->willReturn('nothing');

		$this->container->method('get')->willReturn($templateService);

		self::assertSame(expected: [], actual: $this->renderer->listTemplates());
	}

	/**
	 * A failing template read gives no templates instead of an error.
	 *
	 * @covers \OCA\Larpinq\Service\DocuDeskPdfRenderer
	 * @uses   \OCA\Larpinq\Support\FleetAppId
	 *
	 * @return void
	 */
	public function testListTemplatesIsEmptyWhenTheReadThrows(): void {
		$templateService = $this->getMockBuilder(className: \stdClass::class)
			->addMethods(['getTemplatesByNamespace'])
			->getMock();
		$templateService->method('getTemplatesByNamespace')->willThrowException(new Exception('database gone'));

		$this->container->method('get')->willReturn($templateService);

		self::assertSame(expected: [], actual: $this->renderer->listTemplates());
	}

	/**
	 * Without the document app's PDF service nothing is rendered and nothing logged.
	 *
	 * @covers \OCA\Larpinq\Service\DocuDeskPdfRenderer
	 * @uses   \OCA\Larpinq\Support\FleetAppId
	 *
	 * @return void
	 */
	public function testRenderIsNullWithoutTheDocumentApp(): void {
		$this->container->method('get')->willThrowException(new Exception('missing'));
		$this->logger->expects(self::never())->method('error');

		self::assertNull(actual: $this->renderer->render(['content' => '<p>hi</p>'], []));
	}
}
