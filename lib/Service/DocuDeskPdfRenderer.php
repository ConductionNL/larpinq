<?php

/**
 * DocuDeskPdfRenderer for Larpinq
 *
 * Shared helper around DocuDesk's optional PdfService/TemplateService. Both the
 * character-sheet export (CharactersController::downloadPdf) and the event
 * run-sheet export (EventsController::downloadRunsheet) render PDFs through the
 * exact same pipeline: dependency check, UUID validation, template lookup,
 * render, with graceful 424 degradation when DocuDesk is absent.
 *
 * @category  Service
 * @package   OCA\Larpinq\Service
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/pdf-export/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\DocuDeskPdfRendererInterface;
use OCA\Larpinq\Support\FleetAppId;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Renders a PDF through DocuDesk for a given template and data context.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @psalm-suppress UndefinedClass, UndefinedDocblockClass DocuDesk is optional.
 *
 * @spec openspec/specs/pdf-export/spec.md
 */
class DocuDeskPdfRenderer implements DocuDeskPdfRendererInterface {

	/**
	 * The document-app namespace larpinq's templates live under. Frozen on the
	 * old app id: it is a literal already written into stored templates.
	 */
	public const TEMPLATE_NAMESPACE = 'larpingapp';

	/**
	 * The category of character-sheet templates; uncategorised templates count as these.
	 */
	public const CATEGORY_CHARACTER_SHEET = 'charactersheet';

	/**
	 * The category of event run-sheet templates.
	 */
	public const CATEGORY_RUN_SHEET = 'runsheet';

	/**
	 * Constructor for DocuDeskPdfRenderer.
	 *
	 * @param IAppManager $appManager The app manager (DocuDesk presence check).
	 * @param ContainerInterface $container The DI container (cross-app resolution).
	 * @param LoggerInterface $logger The logger.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the DocuDesk app is installed and enabled for the current user.
	 *
	 * @return bool True when DocuDesk is available.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	#[\Override]
	public function isDocuDeskAvailable(): bool {
		// Resolved across every id filinq has registered under. Probing
		// 'docudesk' alone answered false on every instance running the renamed
		// app, and the controllers read that false as "not installed" and
		// returned 424 — so both PDF exports stopped working without an error.
		return FleetAppId::isEnabledForUser($this->appManager, 'filinq');
	}//end isDocuDeskAvailable()

	/**
	 * Validate that a template id is a UUID (prevents path traversal/injection).
	 *
	 * @param string $template The candidate template id.
	 *
	 * @return string|null The lower-cased UUID, or null when not a UUID.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	#[\Override]
	public function normaliseTemplateId(string $template): ?string {
		$templateLower = strtolower($template);
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $templateLower) !== 1) {
			return null;
		}

		return $templateLower;
	}//end normaliseTemplateId()

	/**
	 * Fetch a template definition from DocuDesk's TemplateService.
	 *
	 * @param string $templateId The UUID-validated template id.
	 *
	 * @return array<string,mixed>|null The template data, or null when not found.
	 *
	 * @psalm-suppress MixedMethodCall    DocuDesk is an optional cross-app dependency.
	 * @psalm-suppress MixedReturnStatement DocuDesk is an optional cross-app dependency.
	 * @psalm-suppress MixedInferredReturnType DocuDesk is an optional cross-app dependency.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	#[\Override]
	public function getTemplate(string $templateId): ?array {
		try {
			// @var object $templateService
			$templateService = FleetAppId::getService($this->container, 'filinq', 'Service\TemplateService');
			if ($templateService === null) {
				return null;
			}

			// @var array<string,mixed> $templateData
			$templateData = $templateService->getTemplate($templateId);
			return $templateData;
		} catch (\Exception $exception) {
			return null;
		}
	}//end getTemplate()

	/**
	 * The character-sheet templates, as id and name, for the download dialog.
	 *
	 * Asked server-side so the frontend never names the document app's id,
	 * which moved from docudesk to filinq. Templates live under the frozen
	 * namespace `larpingapp` (pdf-export spec).
	 *
	 * @param string $category `charactersheet` (default; also uncategorised legacy templates) or `runsheet`.
	 *
	 * @return array<int,array{id:string,name:string}> The templates; [] when none can be read.
	 *
	 * @psalm-suppress MixedMethodCall DocuDesk is an optional cross-app dependency.
	 * @psalm-suppress MixedAssignment DocuDesk is an optional cross-app dependency.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	#[\Override]
	public function listTemplates(string $category = self::CATEGORY_CHARACTER_SHEET): array {
		$templates = [];
		foreach ($this->templateRows() as $row) {
			if ($this->inCategory(row: $row, category: $category) === false) {
				continue;
			}

			$template = $this->templateSummary(row: $row);
			if ($template !== null) {
				$templates[] = $template;
			}
		}

		return $templates;
	}//end listTemplates()

	/**
	 * The template rows the document app returns for the namespace.
	 *
	 * @return array<mixed> The rows; [] when the app is absent, fails or answers something else.
	 *
	 * @psalm-suppress MixedMethodCall DocuDesk is an optional cross-app dependency.
	 * @psalm-suppress MixedAssignment DocuDesk is an optional cross-app dependency.
	 */
	private function templateRows(): array {
		try {
			$templateService = FleetAppId::getService($this->container, 'filinq', 'Service\TemplateService');
			if ($templateService === null) {
				return [];
			}

			$rows = $templateService->getTemplatesByNamespace(self::TEMPLATE_NAMESPACE);
		} catch (\Exception $exception) {
			return [];
		}

		if (is_array($rows) === true) {
			return $rows;
		}

		return [];
	}//end templateRows()

	/**
	 * Whether a template row belongs to a category.
	 *
	 * A row without a category counts as a character sheet (legacy templates).
	 *
	 * @param mixed  $row      A template as the document app returns it.
	 * @param string $category The wanted category.
	 *
	 * @return bool True when the row is in the category.
	 */
	private function inCategory(mixed $row, string $category): bool {
		$own = '';
		if (is_array($row) === true) {
			$own = ($row['category'] ?? '');
		}

		if (is_string($own) === false || $own === '') {
			$own = self::CATEGORY_CHARACTER_SHEET;
		}

		return $own === $category;
	}//end inCategory()

	/**
	 * One template row reduced to id and name, or null without an id.
	 *
	 * @param mixed $row A template as the document app returns it.
	 *
	 * @return array{id:string,name:string}|null The summary.
	 */
	private function templateSummary(mixed $row): ?array {
		if (is_array($row) === false) {
			return null;
		}

		$id = $this->templateId(row: $row);
		if ($id === '') {
			return null;
		}

		return ['id' => $id, 'name' => $this->nameOrId(row: $row, id: $id)];
	}//end templateSummary()

	/**
	 * The id of a template row: its id, else its uuid, else the id in its @self block.
	 *
	 * @param array<string, mixed> $row The template row.
	 *
	 * @return string The id, '' when there is none or it is not a string.
	 */
	private function templateId(array $row): string {
		$self = $row['@self'] ?? [];
		foreach ([[$row, 'id'], [$row, 'uuid'], [$self, 'id']] as [$source, $key]) {
			if (is_array($source) === true && isset($source[$key]) === true) {
				return $this->stringOrEmpty(value: $source[$key]);
			}
		}

		return '';
	}//end templateId()

	/**
	 * A value when it is a string, '' otherwise.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The string.
	 */
	private function stringOrEmpty(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end stringOrEmpty()

	/**
	 * The display name of a template row, falling back to its id.
	 *
	 * @param array<mixed> $row The template row.
	 * @param string       $id  Its id.
	 *
	 * @return string The name.
	 */
	private function nameOrId(array $row, string $id): string {
		$name = $row['name'] ?? ($row['title'] ?? '');
		if (is_string($name) === false || $name === '') {
			return $id;
		}

		return $name;

	}//end nameOrId()

	/**
	 * Render a PDF for a template and data context via DocuDesk's PdfService.
	 *
	 * Returns the PDF bytes, or null on a render error (logged server-side; the
	 * caller maps null to a generic 500 to avoid leaking DocuDesk internals).
	 *
	 * @param array<string,mixed> $templateData The template definition.
	 * @param array<string,mixed> $context The render data context.
	 *
	 * @return string|null The rendered PDF bytes, or null on failure.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	#[\Override]
	public function render(array $templateData, array $context): ?string {
		try {
			return $this->renderWithDocuDesk(templateData: $templateData, context: $context);
		} catch (\Exception $exception) {
			// Log full exception server-side; the caller returns a generic
			// message to avoid leaking DocuDesk internals (paths/traces).
			$this->logger->error('PDF generation failed', ['exception' => $exception]);
			return null;
		}
	}//end render()

	/**
	 * Render through DocuDesk's PDF service; null when that service is not there.
	 *
	 * @param array<string, mixed> $templateData The template, with its `content` and page options.
	 * @param array<string, mixed> $context      The template context.
	 *
	 * @return string|null The PDF bytes, or null.
	 *
	 * @psalm-suppress MixedMethodCall DocuDesk is an optional cross-app dependency.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FleetAppId is a pure helper.
	 */
	private function renderWithDocuDesk(array $templateData, array $context): ?string {
		// @var object $pdfService
		$pdfService = FleetAppId::getService($this->container, 'filinq', 'Service\PdfService');
		if ($pdfService === null) {
			return null;
		}

		// @var string $pdfString
		$pdfString = $pdfService->renderPdf(
			(string)($templateData['content'] ?? ''),
			$context,
			self::pageOptions(templateData: $templateData)
		);
		return $pdfString;
	}//end renderWithDocuDesk()

	/**
	 * The page format and orientation of a template, A4 portrait when it names none.
	 *
	 * @param array<string, mixed> $templateData The template.
	 *
	 * @return array{format: string, orientation: string} The page options.
	 */
	private static function pageOptions(array $templateData): array {
		return [
			'format' => (string)($templateData['format'] ?? 'A4'),
			'orientation' => (string)($templateData['orientation'] ?? 'P'),
		];
	}//end pageOptions()
}//end class
