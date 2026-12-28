<?php

/**
 * Events controller for Larpinq
 *
 * @category  Controller
 * @package   OCA\Larpinq\Controller
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/pdf-export/spec.md
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Controller;

use OCA\Larpinq\Support\AppIdentity;
use OCA\Larpinq\Kernel\Contracts\DocuDeskPdfRendererInterface;
use OCA\Larpinq\Kernel\Contracts\CheckinByCodeInterface;
use OCA\Larpinq\Service\EventRosterService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for event-level operations — the GM run-sheet / cast-list export
 * and the check-in roster.
 *
 * A thin HTTP boundary: authentication and the GM authorization decision live
 * here; every participation, attendance and render-context rule lives in
 * EventRosterService, and persistence is OR-delegated (ADR-022).
 *
 * @psalm-suppress UnusedClass Instantiated by Nextcloud routing (appinfo/routes.php).
 *
 * @spec openspec/specs/pdf-export/spec.md
 */
class EventsController extends Controller {

	/**
	 * The error when DocuDesk, which renders the PDF, is not installed.
	 *
	 * @var string
	 */
	private const DOCUDESK_MISSING = 'PDF generation requires the DocuDesk app to be installed and enabled';

	/**
	 * The valid attendance status values (mirrors the larping_attendance enum).
	 *
	 * @var string[]
	 */
	private const ATTENDANCE_STATUSES = [
		'registered',
		'checked-in',
		'no-show',
		'checked-out',
	];

	/**
	 * Constructor for the EventsController.
	 *
	 * @param IRequest $request The request object.
	 * @param EventRosterService $rosterService The event participation domain service.
	 * @param DocuDeskPdfRendererInterface $pdfRenderer The shared DocuDesk PDF helper.
	 * @param CallerAccess $callerAccess The signed-in caller and the game master check.
	 * @param CheckinByCodeInterface|null $checkinByCode Check-in by a registration's code (events-qr-checkin).
	 */
	public function __construct(
		IRequest $request,
		private readonly EventRosterService $rosterService,
		private readonly DocuDeskPdfRendererInterface $pdfRenderer,
		private readonly CallerAccess $callerAccess,
		private readonly ?CheckinByCodeInterface $checkinByCode = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Whether the caller may download the event's run sheet, so the event page
	 * shows its Download run sheet action only to those the download serves.
	 *
	 * The same rule as downloadRunsheet(): game masters and administrators, and
	 * only while DocuDesk is enabled, so no one is offered a download that can
	 * only answer 424.
	 *
	 * @return JSONResponse `{allowed: bool}`, or 401 when nobody is signed in.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-24-capability-rows-missing-requirements/tasks.md#4-run-sheet-download
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	#[NoAdminRequired]
	public function runsheetAccess(): JSONResponse {
		$answer = $this->callerAccess->gameMasterAnswer();
		if ($answer->getStatus() === 200 && $this->pdfRenderer->isDocuDeskAvailable() === false) {
			return new JSONResponse(data: ['allowed' => false]);
		}

		return $answer;
	}//end runsheetAccess()

	/**
	 * Download a per-event GM run-sheet / cast list as a PDF.
	 *
	 * Aggregates GM-facing material (approval status, GM notes, whole-cast
	 * overview), so the endpoint is restricted server-side to the GM group.
	 * Renders via DocuDesk on the same pipeline as the character sheet; returns
	 * 424 when DocuDesk is absent.
	 *
	 * @param string $id The event UUID.
	 * @param string $template The run-sheet template UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse The PDF download or an error.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function downloadRunsheet(string $id, string $template): DataDownloadResponse|JSONResponse {
		// GM-only: the run-sheet exposes approval status and GM-private notes.
		[, $denied] = $this->callerAccess->resolveGameMaster();
		if ($denied !== null) {
			return $denied;
		}

		// Validate the template ID to a UUID before probing for DocuDesk, for
		// the same reason as CharactersController::downloadPdf(): input
		// validation is a property of the REQUEST and must not depend on which
		// optional apps are installed. A malformed template id is a 400
		// whether or not DocuDesk is present.
		$templateId = $this->pdfRenderer->normaliseTemplateId($template);
		if ($templateId === null) {
			return new JSONResponse(data: ['error' => 'Invalid template ID: expected a UUID'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if ($this->pdfRenderer->isDocuDeskAvailable() === false) {
			return new JSONResponse(data: ['error' => self::DOCUDESK_MISSING], statusCode: 424);
		}

		return $this->renderRunsheet(id: $id, templateId: $templateId);
	}//end downloadRunsheet()

	/**
	 * Render the run-sheet of an event with a validated template, once DocuDesk is known to be there.
	 *
	 * @param string $id         The event UUID.
	 * @param string $templateId The normalised template UUID.
	 *
	 * @return DataDownloadResponse|JSONResponse The PDF download or an error.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	private function renderRunsheet(string $id, string $templateId): DataDownloadResponse|JSONResponse {
		$event = $this->rosterService->getEvent(eventId: $id);
		if ($event === null) {
			return new JSONResponse(data: ['error' => 'Event not found'], statusCode: 404);
		}

		$templateData = $this->pdfRenderer->getTemplate($templateId);
		if ($templateData === null) {
			return new JSONResponse(data: ['error' => 'Template not found'], statusCode: 404);
		}

		$context = $this->rosterService->buildRunsheetContext(event: $event, eventId: $id);
		$pdfString = $this->pdfRenderer->render(templateData: $templateData, context: $context);

		return $this->runsheetFile(pdfString: $pdfString, event: $event);
	}//end renderRunsheet()

	/**
	 * The run-sheet download, or the 500 when rendering failed.
	 *
	 * @param string|null         $pdfString The rendered PDF, or null.
	 * @param array<string,mixed> $event     The event object.
	 *
	 * @return DataDownloadResponse|JSONResponse The PDF download or the 500.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	private function runsheetFile(?string $pdfString, array $event): DataDownloadResponse|JSONResponse {
		if ($pdfString === null) {
			return new JSONResponse(data: ['error' => 'PDF generation failed. Please contact your administrator.'], statusCode: 500);
		}

		return new DataDownloadResponse($pdfString, $this->runsheetFileName(event: $event), 'application/pdf');
	}//end runsheetFile()

	/**
	 * Read the check-in roster for an event.
	 *
	 * Read access is open to any authenticated app user — the roster is
	 * read-only for players; the `isGm` flag tells the client whether to render
	 * the check-in controls. Degrades gracefully: when the `larping_attendance`
	 * schema (or OpenRegister) is unavailable the participant list is still
	 * returned with `attendanceAvailable=false` and no per-row status, so the
	 * event page never breaks (DocuDesk / Forms-leaf degradation pattern).
	 *
	 * @param string $id The event UUID.
	 *
	 * @return JSONResponse The roster payload, or an error response.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function roster(string $id): JSONResponse {
		$user = $this->callerAccess->user();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		// Fetched to enforce existence + read access; a missing event 404s.
		if ($this->rosterService->getEvent(eventId: $id) === null) {
			return new JSONResponse(data: ['error' => 'Event not found'], statusCode: 404);
		}

		$roster = $this->rosterService->buildRoster(eventId: $id);
		$roster['isGm'] = $this->callerAccess->isGameMasterOrAdmin(uid: $user->getUID());
		$roster['canCheckIn'] = $this->callerAccess->mayCheckIn(uid: $user->getUID());

		return new JSONResponse(data: $roster);
	}//end roster()

	/**
	 * Record or update a participant's attendance for an event (GM-only).
	 *
	 * Server-authoritative: the acting user MUST be in the `gamemasters` group
	 * or a Nextcloud admin, the `(event, character)` pair MUST be a confirmed
	 * participant, and `checkedInAt` / `checkedInBy` are stamped from the server
	 * clock and session — never read from the request body (anti-forgery, the
	 * rule shared with `xpAward.awardedAt` / `awardedBy`). Persistence and the
	 * schema-level RBAC are OR-delegated (ADR-022); this controller adds no
	 * parallel attendance-write auth path. Degrades to a 424 when the
	 * `larping_attendance` schema is absent rather than throwing.
	 *
	 * @param string $id The event UUID.
	 *
	 * @return JSONResponse The persisted attendance record, or an error.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md
	 */
	#[NoAdminRequired]
	public function recordAttendance(string $id): JSONResponse {
		// Game masters, admins and stewards record attendance at the door
		// (admin-staff-roles-and-invites REQ-ASR-003); the run sheet stays game master only.
		[$actingUid, $denied] = $this->callerAccess->resolveCheckIn();
		if ($denied !== null) {
			return $denied;
		}

		// Only the character and status are read from the body; any client-supplied
		// checkedInAt/checkedInBy/checkedOutAt/checkedOutBy is discarded (never read).
		[$characterId, $status] = $this->attendanceRequest();
		$refused = $this->attendanceRefusal(id: $id, request: [$characterId, $status]);
		if ($refused !== null) {
			return $refused;
		}

		$saved = $this->rosterService->recordAttendance(eventId: $id, characterId: $characterId, status: $status, actingUid: $actingUid);

		return $this->attendanceResponse(saved: $saved);
	}//end recordAttendance()

	/**
	 * Check a participant in by the code of their registration.
	 *
	 * Game masters, admins and stewards may check people in (REQ-ASR-003), as
	 * on the attendance endpoint. That check runs first; then the code, and only the code, is
	 * read from the body. `200 {status: checked-in, name, character}` on a
	 * first use, `200 {status: already, at, by}` on a second, `409
	 * {status: not-accepted}` for a registration that is not accepted, and
	 * `404 {status: unknown}` for an unknown code or one of another event.
	 *
	 * @param string $id The event UUID.
	 *
	 * @return JSONResponse The result.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md#requirement-stewards-check-in-by-scanning-or-typing-a-code-req-eqc-003
	 * @spec openspec/specs/staff-roles/spec.md#requirement-stewards-check-people-in-req-asr-003
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 120, period: 60)]
	public function checkinByCode(string $id): JSONResponse {
		[$actingUid, $denied] = $this->callerAccess->resolveCheckIn();
		if ($denied !== null) {
			return $denied;
		}

		if ($this->checkinByCode === null) {
			return new JSONResponse(data: ['status' => 'unavailable'], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		}

		[$status, $answer] = $this->checkinByCode->checkIn(
			eventId: $id,
			code: (string)$this->request->getParam('code', ''),
			actingUid: $actingUid
		);

		return new JSONResponse(data: $answer, statusCode: $status);
	}//end checkinByCode()

	/**
	 * The character and status of an attendance request; nothing else is read from the body.
	 *
	 * @return array{0: string, 1: string} The [characterId, status] pair.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md
	 */
	private function attendanceRequest(): array {
		return [
			(string)($this->request->getParam('character', '')),
			(string)($this->request->getParam('status', 'checked-in')),
		];
	}//end attendanceRequest()

	/**
	 * The refusal of an attendance request, or null when it may be recorded.
	 *
	 * @param string                      $id      The event UUID.
	 * @param array{0: string, 1: string} $request The [characterId, status] pair.
	 *
	 * @return JSONResponse|null The 400, 404 or 422 response, or null.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md
	 */
	private function attendanceRefusal(string $id, array $request): ?JSONResponse {
		[$characterId, $status] = $request;
		$invalid = $this->validateAttendanceInput(characterId: $characterId, status: $status);
		if ($invalid !== null) {
			return $invalid;
		}

		return $this->rosterRefusal(id: $id, request: $request);
	}//end attendanceRefusal()

	/**
	 * Why the roster refuses an attendance change: no such event, not a
	 * confirmed participant, or a status the participant cannot move to.
	 *
	 * @param string                      $id      The event UUID.
	 * @param array{0: string, 1: string} $request The character and the status asked for.
	 *
	 * @return JSONResponse|null The refusal, or null when the roster allows it.
	 */
	private function rosterRefusal(string $id, array $request): ?JSONResponse {
		[$characterId, $status] = $request;
		$event = $this->rosterService->getEvent(eventId: $id);
		if ($event === null) {
			return new JSONResponse(data: ['error' => 'Event not found'], statusCode: 404);
		}

		if ($this->rosterService->isParticipant(eventId: $id, characterId: $characterId, event: $event) === false) {
			return new JSONResponse(data: ['error' => 'Character is not a confirmed participant of this event'], statusCode: 422);
		}

		if ($this->rosterService->allowsStatusChange(eventId: $id, characterId: $characterId, status: $status) === false) {
			return new JSONResponse(data: ['error' => 'Invalid status change: only a checked-in participant can be checked out'], statusCode: 422);
		}

		return null;
	}//end rosterRefusal()

	/**
	 * The response for a recorded attendance, or the 424 when attendance storage is missing.
	 *
	 * @param array<string,mixed>|null $saved The persisted record, or null.
	 *
	 * @return JSONResponse The record or the 424.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md
	 */
	private function attendanceResponse(?array $saved): JSONResponse {
		if ($saved === null) {
			return new JSONResponse(data: ['error' => 'Attendance storage is not available', 'attendanceAvailable' => false], statusCode: 424);
		}

		return new JSONResponse(data: $saved);
	}//end attendanceResponse()

	/**
	 * Validate the attendance request body, or null when it is acceptable.
	 *
	 * @param string $characterId The requested character UUID.
	 * @param string $status The requested attendance status.
	 *
	 * @return JSONResponse|null The 400 response, or null when valid.
	 *
	 * @spec openspec/specs/event-checkin-roster/spec.md
	 */
	private function validateAttendanceInput(string $characterId, string $status): ?JSONResponse {
		if ($characterId === '') {
			return new JSONResponse(data: ['error' => 'A character is required'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		if (in_array($status, self::ATTENDANCE_STATUSES, true) === false) {
			return new JSONResponse(data: ['error' => 'Invalid attendance status'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end validateAttendanceInput()

	/**
	 * Derive the run-sheet download filename from the event.
	 *
	 * @param array<string,mixed> $event The event object.
	 *
	 * @return string The download filename.
	 *
	 * @spec openspec/specs/pdf-export/spec.md
	 */
	private function runsheetFileName(array $event): string {
		$eventName = (string)($event['name'] ?? '');
		if ($eventName === '') {
			$eventName = 'event';
		}

		return $eventName . '_runsheet.pdf';
	}//end runsheetFileName()
}//end class
