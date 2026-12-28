<?php

/**
 * Re-points this app's OpenRegister SCHEMAS at the new application id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SIBLING OF MigrateRegisterSlug, AND NEITHER COVERS THE OTHER. OpenRegister
 * resolves the two halves of a configuration by DIFFERENT keys:
 *
 *   - a REGISTER by slug alone      -> RegisterMapper::find(slug)
 *   - a SCHEMA by the PAIR          -> SchemaMapper::findByApplicationAndSlug(slug, application)
 *
 * `SettingsLoadService` passes `appId: Application::APP_ID`, which is now
 * `larpinq`. Every schema this app already owns still carries
 * `application = 'larpingapp'`, so the pair matches nothing — and
 * ImportHandler's not-found branch is not an error path, it is the "create a
 * new one" path. The next import therefore builds a SECOND, EMPTY set of
 * schemas under the new application id while every stored object stays bound
 * to the old ones. Nothing errors. The app renders empty collections.
 *
 * Measured on a live install before this step existed: 2 schemas still under
 * `larpingapp`. The gap is fleet-wide, not specific to one app — 231 under
 * `docudesk`, 200 under `openconnector`, 180 under `procest`, 98 under
 * `decidesk`, 21 under `softwarecatalog`, 17 under `openbuild`, 2 each under
 * `planix` and `hrmq`.
 *
 * IT REFUSES RATHER THAN MERGES. Where a schema slug ALREADY has a twin under
 * the new application id, the fork has happened: re-pointing would leave two
 * rows sharing (application, slug), and findByApplicationAndSlug() caps at one
 * row — so one of them silently wins every lookup and the other's objects
 * become unreachable. Choosing between them is a decision about data, not a
 * migration, so this step logs and leaves both alone.
 *
 * FOR THIS APP THAT IS THE WHOLE SET. Both `larpingapp` slugs already have a
 * twin under `larpinq` — the fork has already happened here — so on that
 * install this step refuses both and moves neither. That is the designed
 * behaviour, not a failure: it leaves a log line naming each slug a human has
 * to merge, instead of silently making half the data unreachable. On an
 * install where the fork has not happened the same code moves the rows.
 *
 * IT NEVER DELETES A SCHEMA, and it never throws — it runs under `<install>`,
 * where an escaping exception aborts the install and the app never enables.
 *
 * @category  Repair
 * @package   OCA\Larpinq\Repair
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Larpinq\Repair;

use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Moves this app's schema rows onto the new application id.
 *
 * @spec exclude No canonical spec covers the `larpingapp` -> `larpinq` schema
 *  application-id migration. Pointing this at an existing spec would report
 *  conformance to a requirement that says nothing about it.
 */
class MigrateSchemaApplicationId implements IRepairStep {

	/**
	 * The application id these schemas were written under.
	 *
	 * @var string
	 */
	public const OLD_APP_ID = 'larpingapp';

	/**
	 * The application id the import now looks them up by.
	 *
	 * @var string
	 */
	public const NEW_APP_ID = 'larpinq';

	/**
	 * The summary line: moved, the new application id, refused.
	 *
	 * @var string
	 */
	private const SUMMARY = 'MigrateSchemaApplicationId: %d schema(s) moved to %s, %d refused as duplicates.';

	/**
	 * The warning for a slug that already exists under the new application id.
	 *
	 * @var string
	 */
	private const DUPLICATE_REFUSED = 'MigrateSchemaApplicationId: schema slug already exists under the new application id; '
		. 'refusing to create a duplicate (application, slug) pair. Merge them by hand.';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec exclude No canonical spec covers the `larpingapp` -> `larpinq` schema
	 *  application-id migration. Pointing this at an existing spec would report
	 *  conformance to a requirement that says nothing about it.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Step name shown by `occ maintenance:repair`.
	 *
	 * @return string
	 *
	 * @spec exclude No canonical spec covers the `larpingapp` -> `larpinq` schema
	 *  application-id migration. Pointing this at an existing spec would report
	 *  conformance to a requirement that says nothing about it.
	 */
	#[\Override]
	public function getName(): string {
		return 'Move Larpinq schemas onto the larpinq application id';
	}//end getName()

	/**
	 * Re-point every schema that has no twin under the new application id.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec exclude No canonical spec covers the `larpingapp` -> `larpinq` schema
	 *  application-id migration. Pointing this at an existing spec would report
	 *  conformance to a requirement that says nothing about it.
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$taken = $this->slugsUnderNewAppId();
		if ($taken === null) {
			$output->info('MigrateSchemaApplicationId: could not read schemas; nothing done.');
			return;
		}

		$candidates = $this->slugsUnderOldAppId();
		if ($candidates === []) {
			$output->info('MigrateSchemaApplicationId: no schemas on the old application id; nothing to do.');
			return;
		}

		[$moved, $refused] = $this->moveAll(candidates: $candidates, taken: $taken);
		$output->info(sprintf(self::SUMMARY, $moved, self::NEW_APP_ID, $refused));
	}//end run()

	/**
	 * Re-point every candidate that has no twin under the new id; refuse the others.
	 *
	 * @param array<int, string> $candidates Slugs on the old application id.
	 * @param array<int, string> $taken      Lower-cased slugs on the new application id.
	 *
	 * @return array{0: int, 1: int} The number moved and the number refused.
	 */
	private function moveAll(array $candidates, array $taken): array {
		$moved = 0;
		$refused = 0;
		foreach ($candidates as $slug) {
			if (in_array(strtolower($slug), $taken, true) === true) {
				$refused++;
				$this->logger->warning(self::DUPLICATE_REFUSED, ['slug' => $slug, 'old' => self::OLD_APP_ID, 'new' => self::NEW_APP_ID]);
			} else if ($this->repoint(slug: $slug) === true) {
				$moved++;
			}
		}

		return [$moved, $refused];
	}//end moveAll()

	/**
	 * Slugs already claimed under the NEW application id.
	 *
	 * Returns null on a read failure, which the caller treats as "do nothing".
	 * An empty list and a failed read must not look the same: an empty list
	 * says every move is safe, and a failed read says nothing at all.
	 *
	 * @return array<int, string>|null Lower-cased slugs, or null when unreadable.
	 */
	private function slugsUnderNewAppId(): ?array {
		$slugs = $this->slugsUnder(appId: self::NEW_APP_ID, which: 'new');
		if ($slugs === null) {
			return null;
		}

		return array_map(strtolower(...), $slugs);
	}//end slugsUnderNewAppId()

	/**
	 * Slugs still sitting under the OLD application id.
	 *
	 * @return array<int, string>
	 */
	private function slugsUnderOldAppId(): array {
		return array_values(array_filter($this->slugsUnder(appId: self::OLD_APP_ID, which: 'old') ?? []));
	}//end slugsUnderOldAppId()

	/**
	 * The slugs of the schemas under an application id, as stored.
	 *
	 * @param string $appId The old or the new application id.
	 * @param string $which 'old' or 'new', for the log.
	 *
	 * @return array<int, string>|null The slugs; null when they cannot be read.
	 */
	private function slugsUnder(string $appId, string $which): ?array {
		try {
			$rows = $this->db->executeQuery(
				'SELECT slug FROM `*PREFIX*openregister_schemas` WHERE application = ?',
				[$appId]
			)->fetchAll();
		} catch (Exception $e) {
			$this->logUnread(which: $which, exception: $e);
			return null;
		}

		return array_map(
			static fn (array $row): string => (string)($row['slug'] ?? ''),
			$rows
		);
	}//end slugsUnder()

	/**
	 * Log schemas that could not be read on one application id.
	 *
	 * @param string    $which     'old' or 'new'.
	 * @param Exception $exception Why they could not be read.
	 *
	 * @return void
	 */
	private function logUnread(string $which, Exception $exception): void {
		$this->logger->warning(
			'MigrateSchemaApplicationId: could not read schemas on the '.$which.' application id; skipping.',
			['exception' => $exception->getMessage()]
		);
	}//end logUnread()

	/**
	 * Move one schema onto the new application id.
	 *
	 * Scoped to the (old application, slug) pair so it can never touch a row
	 * belonging to another app that happens to share a slug.
	 *
	 * @param string $slug The schema slug to move.
	 *
	 * @return bool True when the row was updated.
	 */
	private function repoint(string $slug): bool {
		try {
			$this->db->executeStatement(
				'UPDATE `*PREFIX*openregister_schemas` SET application = ? WHERE application = ? AND slug = ?',
				[self::NEW_APP_ID, self::OLD_APP_ID, $slug]
			);
		} catch (Exception $e) {
			$this->logger->warning(
				'MigrateSchemaApplicationId: could not move schema.',
				['slug' => $slug, 'exception' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end repoint()
}//end class
