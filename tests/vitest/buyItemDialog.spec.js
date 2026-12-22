/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for src/dialogs/BuyItemDialog.vue: how a server refusal is worded
 * for the player.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */

import { describe, expect, it, vi } from 'vitest'
import BuyItemDialog from '../../src/dialogs/BuyItemDialog.vue'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, key, vars = {}) =>
		key.replace(/\{(\w+)\}/g, (match, name) => String(vars[name] ?? match)),
}))
vi.mock('@conduction/nextcloud-vue', () => ({ CnDialog: {} }))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcNoteCard', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcSelect', () => ({ default: {} }))

describe('BuyItemDialog refusalText', () => {
	it.each([
		[
			'The character cannot pay this item',
			'The character cannot pay this item.',
		],
		[
			'The character already carries this item',
			'The character already carries this item.',
		],
		[
			'This item belongs to another world',
			'This item belongs to another world.',
		],
		['This item has no price', 'This item is not for sale.'],
		[
			'Only the owner and game masters buy for this character',
			'Only the owner and game masters buy for this character.',
		],
	])('words the refusal "%s" in the dialog copy', (message, text) => {
		expect(BuyItemDialog.methods.refusalText(message)).toBe(text)
	})

	it('quotes an unknown refusal', () => {
		expect(BuyItemDialog.methods.refusalText('Server on fire')).toBe(
			'Nothing was bought: Server on fire',
		)
	})

	it('says unknown error when the refusal has no message', () => {
		expect(BuyItemDialog.methods.refusalText('')).toBe(
			'Nothing was bought: unknown error',
		)
	})
})
