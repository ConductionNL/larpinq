/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Buying an item for a character with in-game money (REQ-RPG-001): the
 * character's purse, the items of its world that carry a price, and the
 * purchase itself. The server adds the item and takes the money in one write
 * and refuses a purchase the character cannot pay, so this module only reads
 * what the dialog shows and passes the server's answer on.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */

import { generateUrl } from '@nextcloud/router'
import { fetchCharacterWithWorldList, objectId } from './characterObjects.js'
import { jsonHeaders } from './requestHeaders.js'
import { bodyOf } from './responseBody.js'

/** The coins, largest first, as the character and the item price store them. */
export const COINS = ['gold', 'silver', 'copper']

/**
 * A coin amount: a whole number of zero or more, anything else zero.
 *
 * @param {unknown} value The stored amount.
 * @return {number} The amount.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
function amount(value) {
	const number = Number(value)
	return Number.isInteger(number) && number > 0 ? number : 0
}

/**
 * An item's price as the three coins, or null when it has none.
 *
 * The server sells only items whose price is an object with whole, non-negative
 * coins that add up to more than nothing; an item without that is not for sale.
 *
 * @param {object} item The item.
 * @return {{gold: number, silver: number, copper: number}|null} The price.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
export function priceOf(item) {
	const raw = item?.price
	if (!isPlainObject(raw)) {
		return null
	}
	const coins = COINS.map((coin) => raw[coin] ?? 0)
	if (!coins.every(isWholeCoin)) {
		return null
	}
	return coins.some((value) => value > 0)
		? Object.fromEntries(COINS.map((coin, i) => [coin, coins[i]]))
		: null
}

/**
 * Whether a value is a plain object (not null, not a list).
 *
 * @param {unknown} value The value.
 * @return {boolean} True for an object that is not a list.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
function isPlainObject(value) {
	return Boolean(value) && typeof value === 'object' && !Array.isArray(value)
}

/**
 * Whether a coin value is a whole, non-negative number.
 *
 * @param {unknown} value The value.
 * @return {boolean} True for a whole number of zero or more.
 */
function isWholeCoin(value) {
	return Number.isInteger(value) && value >= 0
}

/**
 * The money a character holds.
 *
 * @param {object} character The character.
 * @return {{gold: number, silver: number, copper: number}} The purse.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
export function purseOf(character) {
	return Object.fromEntries(COINS.map((coin) => [coin, amount(character?.[coin])]))
}

/**
 * Whether a purse pays a price. Each coin is paid in its own kind, as the
 * server pays it: silver does not stand in for missing gold.
 *
 * @param {{gold: number, silver: number, copper: number}} purse The money held.
 * @param {{gold: number, silver: number, copper: number}|null} price The price.
 * @return {boolean} True when every coin of the price is held.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
export function canPay(purse, price) {
	return (
		price !== null && COINS.every((coin) => (purse?.[coin] ?? 0) >= price[coin])
	)
}

/**
 * The ids of the items a character carries.
 *
 * @param {object} character The character.
 * @return {Set<string>} The ids.
 */
function carried(character) {
	const items = Array.isArray(character?.items) ? character.items : []
	return new Set(
		items.map((entry) =>
			String(entry && typeof entry === 'object' ? entry.id : entry),
		),
	)
}

/**
 * The character and the items it can be offered: those of its world with a
 * price, that it does not carry yet, cheapest first by gold, silver, copper.
 *
 * @param {string} characterId The character.
 * @return {Promise<{character: object, items: Array<{id: string, name: string, price: object}>}|null>} Null when the character cannot be read.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
export async function fetchPurchaseOptions(characterId) {
	const read = await fetchCharacterWithWorldList(characterId, 'larping_item')
	if (read === null) {
		return null
	}
	const { character, results } = read
	const held = carried(character)
	const items = results
		.map(offerOf)
		.filter(
			(item) => item.id !== '' && item.price !== null && !held.has(item.id),
		)
		.sort(cheapestFirst)
	return { character, items }
}

/**
 * An item as the purchase list offers it.
 *
 * @param {object} item The item object.
 * @return {{id: string, name: string, price: object|null}} The offer.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
function offerOf(item) {
	return {
		id: objectId(item),
		name: String(item?.name ?? ''),
		price: priceOf(item),
	}
}

/**
 * Cheapest first by gold, silver, copper; then by name.
 *
 * @param {{name: string, price: object}} a One offer.
 * @param {{name: string, price: object}} b Another.
 * @return {number} The sort order.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
function cheapestFirst(a, b) {
	const byPrice = COINS.reduce(
		(order, coin) => order || a.price[coin] - b.price[coin],
		0,
	)
	return byPrice || a.name.localeCompare(b.name)
}

/**
 * Buy an item for a character.
 *
 * @param {string} characterId The character.
 * @param {string} itemId The item.
 * @return {Promise<{ok: boolean, status: number, message: string, character: object|null}>} The outcome; `message` is the server's refusal, in English.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
export async function buyItem(characterId, itemId) {
	const response = await postPurchase(characterId, itemId)
	const body = await bodyOf(response)
	const { ok, status } = response
	if (ok) {
		return { ok, status, message: '', character: body }
	}
	const message = String(body.error ?? body.message ?? '')
	return { ok, status, message, character: null }
}

/**
 * POST a purchase of one item for a character.
 *
 * @param {string} characterId The character.
 * @param {string} itemId The item.
 * @return {Promise<Response>} The raw response.
 *
 * @spec openspec/specs/rpg-system/spec.md#requirement-characters-buy-items-with-in-game-money-req-rpg-001
 */
function postPurchase(characterId, itemId) {
	const id = encodeURIComponent(characterId)
	return fetch(generateUrl(`/apps/larpinq/api/characters/${id}/purchases`), {
		method: 'POST',
		headers: jsonHeaders(),
		body: JSON.stringify({ itemId }),
	})
}
