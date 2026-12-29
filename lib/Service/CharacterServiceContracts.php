<?php

/**
 * Kernel contracts that the characters component implements
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * @spec exclude Structural contract wiring, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Larpinq\Service;

use OCA\Larpinq\Kernel\Contracts\CharacterStatSheetInterface;
use OCA\Larpinq\Kernel\Contracts\CustomFieldGuardInterface;
use OCA\Larpinq\Kernel\Contracts\SkillRequirementServiceInterface;
use OCA\Larpinq\Kernel\Contracts\UniqueHolderConflictFinderInterface;

/**
 * The Kernel contracts implemented by the characters (stat sheets, custom fields, skill requirements, unique holders) component.
 *
 * The component owns this list, so the app's central wiring only knows the
 * component, not each of its services. ServiceContractRegistrar binds them.
 *
 * @category Service
 * @package  OCA\Larpinq\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec exclude Structural contract wiring, no functional requirement.
 */
final class CharacterServiceContracts {

	/**
	 * Kernel contract => the Service class that implements it.
	 *
	 * @var array<class-string, class-string>
	 */
	public const ALIASES = [
		CharacterStatSheetInterface::class => CharacterStatSheet::class,
		CustomFieldGuardInterface::class => CustomFieldGuard::class,
		SkillRequirementServiceInterface::class => SkillRequirementService::class,
		UniqueHolderConflictFinderInterface::class => UniqueHolderConflictFinder::class,
	];

	/**
	 * The component's classes with `#[McpTool]` methods, for the MCP listing.
	 *
	 * @var list<class-string>
	 */
	public const MCP_TOOLS = [CharacterService::class];
}//end class
