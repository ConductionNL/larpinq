<?php

/**
 * Kernel contracts that the registration component implements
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

use OCA\Larpinq\Kernel\Contracts\ParticipantContactInterface;
use OCA\Larpinq\Kernel\Contracts\PaymentFollowUpInterface;
use OCA\Larpinq\Kernel\Contracts\PaymentLeafInterface;
use OCA\Larpinq\Kernel\Contracts\PurchaseServiceInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationChangeServiceInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationPaymentServiceInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationServiceInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationSettlementInterface;
use OCA\Larpinq\Kernel\Contracts\RegistrationWriteCheckInterface;
use OCA\Larpinq\Kernel\Contracts\SignupFormBindingInterface;
use OCA\Larpinq\Kernel\Contracts\TicketChoiceServiceInterface;
use OCA\Larpinq\Kernel\Contracts\TransferOffersInterface;

/**
 * The Kernel contracts implemented by the registration (registrations, payments, tickets, purchases, transfers) component.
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
final class RegistrationServiceContracts {

	/**
	 * Kernel contract => the Service class that implements it.
	 *
	 * @var array<class-string, class-string>
	 */
	public const ALIASES = [
		ParticipantContactInterface::class => ParticipantContact::class,
		PaymentFollowUpInterface::class => PaymentFollowUp::class,
		PaymentLeafInterface::class => PaymentLeaf::class,
		PurchaseServiceInterface::class => PurchaseService::class,
		RegistrationChangeServiceInterface::class => RegistrationChangeService::class,
		RegistrationPaymentServiceInterface::class => RegistrationPaymentService::class,
		RegistrationServiceInterface::class => RegistrationService::class,
		RegistrationSettlementInterface::class => RegistrationSettlement::class,
		RegistrationWriteCheckInterface::class => RegistrationWriteCheck::class,
		SignupFormBindingInterface::class => SignupFormBinding::class,
		TicketChoiceServiceInterface::class => TicketChoiceService::class,
		TransferOffersInterface::class => TransferOffers::class,
	];
}//end class
