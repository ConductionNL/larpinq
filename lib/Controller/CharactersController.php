<?php

/**
 * Characters controller for Larpinq
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Controller
 * @package   OCA\Larpinq\Controller
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2024 Ruben Linde
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-80
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-81
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-82
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-83
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-84
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-85
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-86
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-87
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-88
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-89
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-90
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-91
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-92
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-93
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-94
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-95
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-96
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-97
 */

declare(strict_types=1);

namespace OCA\Larpinq\Controller;

use OCA\Larpinq\Kernel\Contracts\DocuDeskPdfRendererInterface;
use OCA\Larpinq\Kernel\Contracts\RegisterObjectFetcherInterface;
use OCA\Larpinq\Kernel\Contracts\SkillRequirementServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for handling characters related operations
 *
 * @psalm-suppress UnusedClass Instantiated by Nextcloud routing (appinfo/routes.php).
 *
 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-80
 */
class CharactersController extends Controller {
	/**
	 * Constructor for the CharactersController
	 *
	 * CharacterService is intentionally not injected here. The service would
	 * call loadAllEntities() (6 full OR queries) on construction, but
	 * downloadPdf does not call calculateCharacter(). Removing the dep avoids
	 * those unnecessary queries on every PDF request. Closes #211.
	 *
	 * @param string $appName The name of the app
	 * @param IRequest $request The request object
	 * @param RegisterObjectFetcherInterface $objectFetcher The register object fetcher
	 * @param DocuDeskPdfRendererInterface $pdfRenderer The shared DocuDesk PDF rendering helper
	 * @param CallerAccess $callerAccess The signed-in caller and the admin check
	 * @param SkillRequirementServiceInterface $requirementService The skill-requirement validation service
	 */
	public function __construct(
		$appName,
		IRequest $request,
		private readonly RegisterObjectFetcherInterface $objectFetcher,
		private readonly DocuDeskPdfRendererInterface $pdfRenderer,
		private readonly CallerAccess $callerAccess,
		private readonly SkillRequirementServiceInterface $requirementService,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Downloads a character PDF using a specific template.
	 *
	 * Access is the admin / game-master / owner matrix: a Nextcloud admin, a
	 * member of the game-master group, or the player whose uid is the
	 * character's `ownerUid`. The character is fetched before that decision,
	 * and a caller who is none of the three gets 403 whether or not the id
	 * exists, so the id cannot be probed (the #205 contract). A sheet rendered
	 * for its owner leaves out the GM-private notes (`slNotesPrivate`).
	 *
	 * DocuDesk availability, template-id validation, template lookup and the
	 * render itself are all delegated to the shared DocuDeskPdfRenderer — the
	 * same helper the event run-sheet export uses. Returns 424 if DocuDesk
	 * is not installed.
	 *
	 * @param string $id The ID of the character to download as PDF
	 * @param string $template The ID of the template to use for PDF generation
	 *
	 * @return DataDownloadResponse|JSONResponse A response containing the PDF file for download or an error response
	 *
	 * `@NoAdminRequired` because a player may download their own sheet; the
	 * per-object guard is canAccessCharacter() in sheetFor(), after the fetch.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable)
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-80
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-81
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-82
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-83
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-84
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-85
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-86
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-87
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-88
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-89
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-90
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-91
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-92
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-93
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-94
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-95
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-96
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-larpingapp/tasks.md#task-97
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function downloadPdf(string $id, string $template): DataDownloadResponse|JSONResponse {
		$user = $this->callerAccess->user();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		return $this->sheetForCaller(request: ['id' => $id, 'template' => $template, 'uid' => $user->getUID()]);
	}//end downloadPdf()

	/**
	 * The sheet of a character for a signed-in caller: the template is checked first, then the caller's access.
	 *
	 * @param array{id: string, template: string, uid: string} $request The character id, the template id as requested and the signed-in user.
	 *
	 * @return DataDownloadResponse|JSONResponse The PDF, or the refusal.
	 */
	private function sheetForCaller(array $request): DataDownloadResponse|JSONResponse {
		// The template id and DocuDesk come first: they are properties of the
		// request and the instance, answered the same for every caller.
		$templateId = $this->usableTemplateId(template: $request['template']);
		if ($templateId instanceof JSONResponse) {
			return $templateId;
		}

		// Access is admin / game master / owner, decided once the character is
		// fetched (closes #205: never a 404 for a non-owner).
		$character = $this->authorisedCharacter(id: $request['id'], uid: $request['uid']);
		if ($character instanceof JSONResponse) {
			return $character;
		}

		return $this->sheetFor(character: $character, templateId: $templateId);
	}//end sheetForCaller()

	/**
	 * The normalised template id, once it is a UUID and DocuDesk is there; else the error.
	 *
	 * The template id is validated to a UUID before delegating to DocuDesk,
	 * preventing path-traversal or injection via a crafted template value.
	 *
	 * This runs BEFORE the DocuDesk availability probe on purpose. Input
	 * validation is a property of the REQUEST and must not depend on which
	 * optional apps happen to be installed: a malformed template id is a
	 * 400 whether or not DocuDesk is present. With the order reversed, an
	 * instance without DocuDesk answered 424 to every request, so a
	 * crafted template value was never rejected on its own merits and the
	 * endpoint's documented 400 contract was unreachable — which is
	 * precisely what the Newman assertion "invalid (non-UUID) template ->
	 * 400 not 500" caught on CI, where DocuDesk is not installed.
	 *
	 * @param string $template The template id as requested.
	 *
	 * @return string|JSONResponse The template UUID, or a 400 / 424 response.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	private function usableTemplateId(string $template): string|JSONResponse {
		// UUID first, then DocuDesk: see the docblock for why the order matters.
		$templateId = $this->pdfRenderer->normaliseTemplateId($template);
		if ($templateId === null) {
			return new JSONResponse(data: ['error' => 'Invalid template ID: expected a UUID'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if ($this->pdfRenderer->isDocuDeskAvailable() === false) {
			return new JSONResponse(data: ['error' => 'PDF generation requires the DocuDesk app to be installed and enabled'], statusCode: 424);
		}

		return $templateId;
	}//end usableTemplateId()

	/**
	 * The character the caller may download, without the GM-private notes for
	 * an owner who is not a game master; else the refusal.
	 *
	 * The character is fetched first and the caller authorised second. A caller
	 * who is not an admin or game master gets 403 for a missing character as
	 * for one they do not own, so the answer says nothing about which ids exist.
	 *
	 * @param string $id  The character UUID.
	 * @param string $uid The caller.
	 *
	 * @return array<string,mixed>|JSONResponse The character, or a 403 / 404 response.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	private function authorisedCharacter(string $id, string $uid): array|JSONResponse {
		$character = $this->readCharacter(id: $id);
		$isGameMaster = $this->callerAccess->isGameMasterOrAdmin(uid: $uid);
		if ($isGameMaster === true) {
			return $character ?? new JSONResponse(data: ['error' => 'Character not found'], statusCode: 404);
		}

		if ($character === null || self::isOwner(character: $character, uid: $uid) === false) {
			return new JSONResponse(data: ['error' => 'Access denied'], statusCode: Http::STATUS_FORBIDDEN);
		}

		// The owner's own sheet never carries the GM-private notes, whatever the template prints.
		return self::redactGmPrivateFields(character: $character);
	}//end authorisedCharacter()

	/**
	 * Render the sheet of a character the caller may download, with a validated template.
	 *
	 * @param array<string,mixed> $character  The character, already authorised and redacted.
	 * @param string              $templateId The normalised template UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse The PDF download or an error.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	private function sheetFor(array $character, string $templateId): DataDownloadResponse|JSONResponse {
		$templateData = $this->pdfRenderer->getTemplate($templateId);
		if ($templateData === null) {
			return new JSONResponse(data: ['error' => 'Template not found'], statusCode: 404);
		}

		// The renderer logs the full exception server-side and returns null; the
		// generic user-facing message avoids leaking DocuDesk internals — closes #218.
		$pdfString = $this->pdfRenderer->render(templateData: $templateData, context: ['character' => $character, 'template' => $templateData]);

		return $this->characterSheetFile(pdfString: $pdfString, character: $character);
	}//end sheetFor()

	/**
	 * Whether the caller is the player whose uid is the character's `ownerUid`.
	 * An empty owner matches nobody.
	 *
	 * @param array<string,mixed> $character The character.
	 * @param string              $uid       The caller.
	 *
	 * @return bool True when the caller owns the character.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	private static function isOwner(array $character, string $uid): bool {
		$owner = $character['ownerUid'] ?? '';

		return is_string($owner) === true && $owner !== '' && $owner === $uid;
	}//end isOwner()

	/**
	 * The character without the notes only game masters may read.
	 *
	 * `slNotesPublic` stays: it is the player-facing note by schema design.
	 *
	 * @param array<string,mixed> $character The character.
	 *
	 * @return array<string,mixed> The character without `slNotesPrivate`.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	private static function redactGmPrivateFields(array $character): array {
		unset($character['slNotesPrivate']);

		return $character;
	}//end redactGmPrivateFields()

	/**
	 * The character, or null when OpenRegister cannot give it.
	 *
	 * OpenRegister signals an absent or unreadable object with an exception
	 * (DoesNotExistException among them); either way it is a 404, never a 500.
	 *
	 * @param string $id The character UUID.
	 *
	 * @return array<string,mixed>|null The character.
	 */
	private function readCharacter(string $id): ?array {
		try {
			return $this->objectFetcher->getObject(objectType: 'character', id: $id);
		} catch (\Exception $exception) {
			return null;
		}
	}//end readCharacter()

	/**
	 * The sheet download, or the 500 when rendering failed.
	 *
	 * @param string|null         $pdfString The rendered PDF, or null.
	 * @param array<string,mixed> $character The character.
	 *
	 * @return DataDownloadResponse|JSONResponse The PDF download or the 500.
	 */
	private function characterSheetFile(?string $pdfString, array $character): DataDownloadResponse|JSONResponse {
		if ($pdfString === null) {
			return new JSONResponse(data: ['error' => 'PDF generation failed. Please contact your administrator.'], statusCode: 500);
		}

		$name = trim((string)($character['name'] ?? ''));
		if ($name === '') {
			$name = 'character';
		}

		$fileName = $name . '_character_sheet.pdf';

		return new DataDownloadResponse($pdfString, $fileName, 'application/pdf');
	}//end characterSheetFile()

	/**
	 * Whether the caller is a game master for the character page's game master
	 * actions: Override a requirement and Reject.
	 *
	 * The writes themselves are checked where they land: the requirement
	 * listener refuses an override from anyone but a game master, and the
	 * lifecycle's reject transition admits the game master group only. This
	 * answer only decides whether the page offers the actions.
	 *
	 * @return JSONResponse `{allowed: bool}`, or 401 when nobody is signed in.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-a-game-master-records-an-override-on-the-character-page-req-sre-001
	 * @spec openspec/specs/character-management/spec.md#requirement-a-game-master-rejects-a-submitted-character-with-a-reason-req-cta-001
	 */
	#[NoAdminRequired]
	public function gameMasterAccess(): JSONResponse {
		return $this->callerAccess->gameMasterAnswer();
	}//end gameMasterAccess()

	/**
	 * The character-sheet templates for the Download as PDF dialog.
	 *
	 * Administrator only. The header action reads this endpoint as its
	 * visibility predicate, so the action is shown to administrators only, and
	 * hidden when the document app is absent (`available: false`).
	 * downloadPdf() itself also serves game masters and a character's owner
	 * (player-character-sheet-access); showing them the action is a separate
	 * decision about this listing, not made here.
	 *
	 * Not `@NoAdminRequired`.
	 * `#[NoCSRFRequired]` because it is a read-only GET that the header
	 * action's visibility probe fetches, like downloadPdf's GET.
	 *
	 * @param string $category `charactersheet` (default) or `runsheet`; anything else lists character sheets.
	 *
	 * @return JSONResponse `{available: bool, templates: [{id, name}]}`.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	#[NoCSRFRequired]
	public function pdfTemplates(string $category = 'charactersheet'): JSONResponse {
		if ($this->pdfRenderer->isDocuDeskAvailable() === false) {
			return new JSONResponse(data: ['available' => false, 'templates' => []]);
		}

		$wanted = 'charactersheet';
		if ($category === 'runsheet') {
			$wanted = 'runsheet';
		}

		return new JSONResponse(data: ['available' => true, 'templates' => $this->pdfRenderer->listTemplates(category: $wanted)]);
	}//end pdfTemplates()

	/**
	 * Recompute the skill-requirement report for one character on demand.
	 *
	 * Returns the structured validation result (unmet prerequisites, overridden
	 * entries, dependent-now-unmet skills from past removals/global edits, the
	 * XP budget block). Read-only: it never writes. Authorization is delegated
	 * to OpenRegister via the fetch — a user who cannot read the character via
	 * the OR-backed fetch gets a 404, so this endpoint exposes nothing the
	 * caller could not already read through the OR objects API.
	 *
	 * @param string $id The character UUID.
	 *
	 * @return JSONResponse The requirement report, or an error response.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable)
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md
	 *
	 * @no-admin-idor-exempt OR-delegated read via
	 * RegisterObjectFetcher::getObject (ADR-022). The fetch enforces read
	 * access for the current user, and an id the caller may not read raises
	 * DoesNotExistException, which this method translates to 404 — so an
	 * out-of-scope id is indistinguishable from a missing one and nothing is
	 * exposed that the caller could not already read through the OR objects
	 * API.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function requirementReport(string $id): JSONResponse {
		$character = $this->callerCharacter(id: $id);
		if ($character instanceof JSONResponse) {
			return $character;
		}

		// Validate every assigned skill as if newly added (no old state): with the
		// stored character as its own old state nothing counts as added, so an
		// unmet prerequisite or a later-tightened skill was never reported.
		$report = $this->requirementService->validate(candidate: $character, oldCharacter: []);

		return new JSONResponse(data: $report);
	}//end requirementReport()

	/**
	 * Check a pending skill selection before it is saved (skill-requirement-enforcement).
	 *
	 * The candidate is the stored character with `skills` replaced by the
	 * posted list; the stored character is the old state, so only the skills
	 * the selection adds are checked for prerequisites, the same diff the
	 * write-time listener applies. Read-only: it never writes. Access is
	 * OR-delegated through the same fetch as requirementReport.
	 *
	 * @param string            $id     The character UUID.
	 * @param array<int, mixed> $skills The skill ids the character would hold.
	 *
	 * @return JSONResponse The validation result, or an error response.
	 *
	 * @NoAdminRequired
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable)
	 *
	 * @spec openspec/specs/skill-requirement-enforcement/spec.md#requirement-unmet-requirements-must-be-clearly-surfaced-in-the-ui
	 *
	 * @no-admin-idor-exempt OR-delegated read via
	 * RegisterObjectFetcher::getObject (ADR-022), as requirementReport: an id
	 * the caller may not read answers 404, and the result describes only that
	 * character and the skills the caller posted.
	 */
	#[NoAdminRequired]
	public function requirementCheck(string $id, array $skills = []): JSONResponse {
		$character = $this->callerCharacter(id: $id);
		if ($character instanceof JSONResponse) {
			return $character;
		}

		$candidate = ['skills' => array_values(array_filter(array_map('strval', $skills), static fn (string $skill): bool => $skill !== ''))] + $character;
		$result    = $this->requirementService->validate(candidate: $candidate, oldCharacter: $character);

		return new JSONResponse(data: $result);
	}//end requirementCheck()

	/**
	 * The character a signed-in caller may read, or the refusal to answer: 401
	 * without a caller, 404 when the character is absent or unreadable.
	 *
	 * @param string $id The character UUID.
	 *
	 * @return array<string, mixed>|JSONResponse The character, or the refusal.
	 */
	private function callerCharacter(string $id): array|JSONResponse {
		if ($this->callerAccess->user() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		return $this->readableCharacter(id: $id) ?? new JSONResponse(data: ['error' => 'Character not found'], statusCode: 404);
	}//end callerCharacter()

	/**
	 * The character when the caller may read it, else null (absent and unreadable look the same).
	 *
	 * Per-object access is OR-delegated: the fetch enforces read access for the
	 * current user. OpenRegister signals an absent or unreadable object with an
	 * exception, which is translated here rather than surfacing as a 500.
	 *
	 * @param string $id The character UUID.
	 *
	 * @return array<string, mixed>|null The character.
	 */
	private function readableCharacter(string $id): ?array {
		try {
			return $this->objectFetcher->getObject(objectType: 'character', id: $id);
		} catch (\Exception $exception) {
			return null;
		}
	}//end readableCharacter()
}//end class
