<?php

/**
 * The object listeners of the registration component
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://larpingapp.com
 *
 * @spec exclude Structural listener wiring, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Larpinq\Listener;

/**
 * The object listeners of the registration component: deep links, sign-up form bindings, registrations and their payments.
 *
 * The component owns this list, so the app's central wiring only knows the
 * component, not each of its listeners. ObjectListenerRegistrar registers the
 * pairs in this order, each only when its event class exists.
 *
 * @category Listener
 * @package  OCA\Larpinq\Listener
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://larpingapp.com
 *
 * @spec exclude Structural listener wiring, no functional requirement.
 */
final class RegistrationListeners {

	/**
	 * (event class, listener class) pairs, in registration order.
	 *
	 * @var list<array{0: string, 1: class-string}>
	 */
	public const LISTENERS = [
		[ObjectEvents::DEEP_LINK_REGISTRATION, DeepLinkRegistrationListener::class],
		[ObjectEvents::CREATING, SignupFormBindingListener::class],
		[ObjectEvents::UPDATING, SignupFormBindingListener::class],
		[ObjectEvents::CREATING, RegistrationListener::class],
		[ObjectEvents::UPDATING, RegistrationListener::class],
		[ObjectEvents::CREATED, RegistrationListener::class],
		[ObjectEvents::UPDATED, RegistrationListener::class],
		// After the registration listener, so a registration's payment is asked for
		// once its place is settled (registration-payments-through-shillinq).
		[ObjectEvents::CREATED, PaymentRequestListener::class],
		[ObjectEvents::UPDATED, PaymentRequestListener::class],
	];
}//end class
