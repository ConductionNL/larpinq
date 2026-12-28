<?php

/**
 * UniqueHoldersCheck command for Larpinq
 *
 * `occ larpinq:unique-holders:check` lists every unique item and unique
 * condition that more than one character holds today, with the holders, and
 * exits non-zero while a conflict exists. The pre-write veto only fires when a
 * write adds a holder, so data from before it stays until a game master
 * cleans it up; this is how they find it.
 *
 * @category  Command
 * @package   OCA\Larpinq\Command
 * @author    Ruben Linde <ruben@larpingapp.com>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://larpingapp.com
 *
 * @spec openspec/specs/rpg-system/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Larpinq\Command;

use OCA\Larpinq\Kernel\Contracts\UniqueHolderConflictFinderInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists the unique items and conditions held by more than one character.
 *
 * @category Command
 * @package  OCA\Larpinq\Command
 * @author   Ruben Linde <ruben@larpingapp.com>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec openspec/specs/rpg-system/spec.md
 */
class UniqueHoldersCheck extends Command {

	/**
	 * Constructor.
	 *
	 * @param UniqueHolderConflictFinderInterface $finder The conflict finder.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		private readonly UniqueHolderConflictFinderInterface $finder,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command name and help.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rpg-system/spec.md
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'larpinq:unique-holders:check')
			->setDescription('List unique items and conditions that more than one character holds');
	}//end configure()

	/**
	 * List the conflicts; exit 1 while one exists.
	 *
	 * @param InputInterface $input The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int 0 when no conflict exists, 1 otherwise.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $input is mandated by
	 * Symfony's Command::execute() signature; this command takes no options.
	 *
	 * @spec openspec/specs/rpg-system/spec.md
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$conflicts = $this->finder->findConflicts();
		if ($conflicts === []) {
			$output->writeln('No unique item or condition has more than one holder.');
			return 0;
		}

		foreach ($conflicts as $conflict) {
			$output->writeln(self::conflictLine(conflict: $conflict));
		}

		$output->writeln(sprintf('%d conflict(s). Remove all but one holder from each.', count($conflicts)));

		return 1;
	}//end execute()

	/**
	 * One line of the report: the item or condition and who holds it.
	 *
	 * @param array{kind:string,id:string,name:string,holders:array<int,string>} $conflict The conflict.
	 *
	 * @return string The line.
	 */
	private static function conflictLine(array $conflict): string {
		return sprintf(
			'%s "%s" (%s) is held by: %s',
			$conflict['kind'],
			$conflict['name'],
			$conflict['id'],
			implode(', ', $conflict['holders'])
		);
	}//end conflictLine()
}//end class
