/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Workflow: the stat engine as a game master reads it in the browser.
 *
 * Abilities, effects, skills, items, conditions, events and XP awards are
 * written through OpenRegister (the same store the app reads); every
 * assertion is on screen: the character's Stats tab (final value, base, and
 * the modifiers in the order the engine applied them) and the relation
 * widgets on the skill, item and effect pages.
 *
 * @spec openspec/specs/rpg-system/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { openSidebarTab, scrollToWidget } from '../_nav.ts'
import {
	BASE,
	cleanupLedger,
	createObject,
	deleteObject,
	FixtureLedger,
	fixtureName,
	getObject,
	newApi,
	resolveSchemaIds,
	updateObject,
} from './fixtures.ts'

let api: APIRequestContext
const ledger = new FixtureLedger()
const ids: Record<string, string> = {}
const names = {
	hp: fixtureName('HP'),
	strength: fixtureName('Strength'),
	constitution: fixtureName('Constitution'),
	mana: fixtureName('Mana'),
	xp: fixtureName('XP'),
	arcane: fixtureName('Arcane Power'),
	attack: fixtureName('Attack'),
	vitality: fixtureName('Vitality Boost'),
	poison: fixtureName('Poison'),
	hardy: fixtureName('Hardy'),
	manaUp: fixtureName('Mana +5'),
	xpCost: fixtureName('XP Cost -10'),
	strPlus3: fixtureName('Strength +3'),
	strPlus5: fixtureName('Strength +5'),
	basic: fixtureName('Basic Swordplay'),
	advanced: fixtureName('Advanced Swordplay'),
	healing: fixtureName('Basic Healing'),
	warrior: fixtureName('Warrior'),
	barbarian: fixtureName('Barbarian'),
	gauntlets: fixtureName('Gauntlets of Power'),
	vecna: fixtureName('Hand of Vecna'),
	sword: fixtureName('Generic Magic Sword'),
	vampiric: fixtureName('Vampiric Demeanor'),
	blessed: fixtureName('Blessed'),
	cursed: fixtureName('Cursed'),
	poisoned: fixtureName('Poisoned'),
	cleric: fixtureName('Cleric'),
	paladin: fixtureName('Paladin'),
	fighter: fixtureName('Fighter'),
	ranger: fixtureName('Ranger'),
	blank: fixtureName('Blank Slate'),
}

/**
 * Create one object and keep it for cleanup.
 *
 * @param {string} type The larpinq type.
 * @param {object} body The fields.
 * @return {Promise<string>} The uuid.
 */
async function make(type: string, body: Record<string, unknown>): Promise<string> {
	return ledger.track(type, await createObject(api, type, body))
}

/**
 * An effect on the given abilities.
 *
 * @param {string} name The effect's name.
 * @param {number} modifier The magnitude.
 * @param {string} modification 'positive' or 'negative'.
 * @param {string[]} abilities The abilities it targets.
 * @return {Promise<string>} The uuid.
 */
async function effect(
	name: string,
	modifier: number,
	modification: 'positive' | 'negative',
	abilities: string[],
): Promise<string> {
	return make('effect', {
		name,
		modifier,
		modification,
		cumulative: 'cumulative',
		abilities,
	})
}

/**
 * Open a character's Stats tab.
 *
 * @param {Page} page The page.
 * @param {string} id The character.
 * @return {Promise<Locator>} The stat sheet.
 */
async function openStats(page: Page, id: string): Promise<Locator> {
	await page.goto(`${BASE}/characters/${id}`)
	await openSidebarTab(page, 'Stats')
	const sheet = page.getByTestId('character-stat-sheet')
	await expect(sheet.locator('.character-stat-sheet__list')).toBeVisible({
		timeout: 30_000,
	})
	return sheet
}

/**
 * One ability's row on an open stat sheet.
 *
 * @param {Locator} sheet The stat sheet.
 * @param {string} ability The ability's uuid.
 * @return {Locator} The row.
 */
function row(sheet: Locator, ability: string): Locator {
	return sheet.getByTestId(`character-stat-${ability}`)
}

/**
 * The final value and base an ability row shows.
 *
 * @param {Locator} sheet The stat sheet.
 * @param {string} ability The ability's uuid.
 * @param {number} base The expected base.
 * @param {number} final The expected final value.
 * @return {Promise<void>}
 */
async function expectStat(
	sheet: Locator,
	ability: string,
	base: number,
	final: number,
): Promise<void> {
	const line = row(sheet, ability)
	await expect(line.locator('.character-stat-sheet__final')).toHaveText(
		String(final),
	)
	await expect(line.locator('.character-stat-sheet__row')).toContainText(
		`Base ${base}`,
	)
}

/**
 * Expand an ability row and read its modifiers, in the order shown.
 *
 * @param {Locator} sheet The stat sheet.
 * @param {string} ability The ability's uuid.
 * @return {Promise<string[]>} One text per modifier.
 */
async function modifiersOf(sheet: Locator, ability: string): Promise<string[]> {
	const line = row(sheet, ability)
	await line.locator('.character-stat-sheet__row').click()
	const items = line.locator('.character-stat-sheet__modifiers > li')
	await expect(items.first()).toBeVisible()
	return (await items.allInnerTexts()).map((text) =>
		text.replace(/\s+/g, ' ').trim(),
	)
}

test.beforeAll(async () => {
	test.setTimeout(240_000)
	api = await newApi()
	await resolveSchemaIds(api)

	ids.hp = await make('ability', { name: names.hp, base: 20 })
	ids.strength = await make('ability', { name: names.strength, base: 10 })
	ids.constitution = await make('ability', { name: names.constitution, base: 10 })
	ids.mana = await make('ability', { name: names.mana, base: 0 })
	ids.xp = await make('ability', { name: names.xp, base: 100 })
	ids.arcane = await make('ability', { name: names.arcane, base: 0 })
	ids.attack = await make('ability', { name: names.attack, base: 1 })

	ids.vitality = await effect(names.vitality, 5, 'positive', [ids.hp])
	ids.poison = await effect(names.poison, 3, 'negative', [ids.hp])
	ids.hardy = await effect(names.hardy, 2, 'positive', [
		ids.strength,
		ids.constitution,
	])
	ids.manaUp = await effect(names.manaUp, 5, 'positive', [ids.mana])
	ids.xpCost = await effect(names.xpCost, 10, 'negative', [ids.xp])
	ids.strPlus3 = await effect(names.strPlus3, 3, 'positive', [ids.strength])
	ids.strPlus5 = await effect(names.strPlus5, 5, 'positive', [ids.strength])
	ids.arcanePlus10 = await effect(
		fixtureName('Arcane Power +10'),
		10,
		'positive',
		[ids.arcane],
	)
	ids.attackPlus1 = await effect(fixtureName('Attack +1'), 1, 'positive', [
		ids.attack,
	])
	ids.hpMinus2 = await effect(fixtureName('-2 HP (Curse)'), 2, 'negative', [
		ids.hp,
	])
	ids.hpPlus3 = await effect(fixtureName('+3 HP'), 3, 'positive', [ids.hp])
	ids.hpMinus5 = await effect(fixtureName('-5 HP'), 5, 'negative', [ids.hp])
	ids.hpPlus1 = await effect(fixtureName('+1 HP'), 1, 'positive', [ids.hp])

	// Skills.
	ids.vitalitySkill = await make('skill', {
		name: fixtureName('Vitality'),
		effects: [ids.vitality],
	})
	ids.poisonSkill = await make('skill', {
		name: fixtureName('Poison touch'),
		effects: [ids.poison],
	})
	ids.hardySkill = await make('skill', {
		name: fixtureName('Hardy stock'),
		effects: [ids.hardy],
	})
	ids.healing = await make('skill', {
		name: names.healing,
		effects: [ids.manaUp, ids.xpCost],
	})
	ids.basic = await make('skill', { name: names.basic })
	ids.advanced = await make('skill', {
		name: names.advanced,
		requiredSkills: [ids.basic],
		requiredScore: 5,
	})
	ids.warrior = await make('skill', {
		name: names.warrior,
		effects: [ids.strPlus3],
	})
	ids.barbarian = await make('skill', {
		name: names.barbarian,
		effects: [ids.strPlus3],
	})

	// Items, conditions and an event.
	ids.gauntlets = await make('item', {
		name: names.gauntlets,
		effects: [ids.strPlus5],
	})
	ids.vecna = await make('item', {
		name: names.vecna,
		unique: true,
		effects: [ids.arcanePlus10],
	})
	ids.sword = await make('item', {
		name: names.sword,
		unique: false,
		effects: [ids.attackPlus1],
	})
	ids.vampiric = await make('condition', {
		name: names.vampiric,
		effects: [ids.hpMinus2],
	})
	ids.blessed = await make('condition', {
		name: names.blessed,
		effects: [ids.hpPlus3],
	})
	ids.cursed = await make('condition', {
		name: names.cursed,
		effects: [ids.hpMinus2],
	})
	ids.poisoned = await make('condition', {
		name: names.poisoned,
		effects: [ids.hpMinus5],
	})
	ids.amulet = await make('item', {
		name: fixtureName('Amulet of health'),
		effects: [ids.hpPlus3],
	})
	ids.festival = await make('event', {
		name: fixtureName('Midsummer festival'),
		effects: [ids.hpPlus1],
	})

	// Characters.
	ids.blank = await make('character', { name: names.blank })
	ids.vital = await make('character', {
		name: fixtureName('Vital'),
		skills: [ids.vitalitySkill],
	})
	ids.poisonedChar = await make('character', {
		name: fixtureName('Victim'),
		skills: [ids.poisonSkill],
	})
	ids.hardyChar = await make('character', {
		name: fixtureName('Hardy one'),
		skills: [ids.hardySkill],
	})
	ids.cleric = await make('character', {
		name: names.cleric,
		skills: [ids.healing],
	})
	ids.paladin = await make('character', {
		name: names.paladin,
		skills: [ids.healing],
	})
	ids.fighter = await make('character', {
		name: names.fighter,
		skills: [ids.warrior],
		items: [ids.gauntlets, ids.sword],
	})
	ids.ranger = await make('character', { name: names.ranger, items: [ids.sword] })
	ids.holder = await make('character', {
		name: fixtureName('Vecna bearer'),
		items: [ids.vecna],
	})
	ids.vampire = await make('character', {
		name: fixtureName('Vampire'),
		conditions: [ids.vampiric],
	})
	ids.stacked = await make('character', {
		name: fixtureName('Blessed and cursed'),
		conditions: [ids.blessed, ids.cursed],
	})
	ids.warriorChar = await make('character', {
		name: fixtureName('Poisoned warrior'),
		conditions: [ids.poisoned],
	})
	ids.allTypes = await make('character', {
		name: fixtureName('All sources'),
		skills: [ids.vitalitySkill],
		items: [ids.amulet],
		conditions: [ids.cursed],
		events: [ids.festival],
	})
})

test.afterAll(async () => {
	await cleanupLedger(api, ledger)
	await api.dispose()
})

test.describe('rpg-system stat engine on the character page', () => {
	// @e2e rpg-system::create-an-ability-and-verify-stat-initialization
	// @e2e rpg-system::character-with-no-associations
	test('a character with nothing assigned shows every base value and no modifiers', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.blank)

		await expectStat(sheet, ids.strength, 10, 10)
		await expectStat(sheet, ids.mana, 0, 0)
		await expectStat(sheet, ids.hp, 20, 20)
		for (const ability of [ids.strength, ids.mana]) {
			await expect(row(sheet, ability)).toContainText('No modifiers')
			await expect(
				row(sheet, ability).locator('.character-stat-sheet__row'),
			).toBeDisabled()
		}
	})

	// @e2e rpg-system::positive-effect-application
	test('a positive effect raises HP from 20 to 25 and names its source', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.vital)

		await expectStat(sheet, ids.hp, 20, 25)
		expect(await modifiersOf(sheet, ids.hp)).toEqual([
			`+5 from ${fixtureName('Vitality')} (skill)`,
		])
	})

	// @e2e rpg-system::negative-effect-application
	test('a negative effect lowers HP from 20 to 17, marked as negative', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.poisonedChar)

		await expectStat(sheet, ids.hp, 20, 17)
		expect(await modifiersOf(sheet, ids.hp)).toEqual([
			`-3 from ${fixtureName('Poison touch')} (skill)`,
		])
		await expect(
			row(sheet, ids.hp).locator('.character-stat-sheet__change--negative'),
		).toHaveText('-3')
	})

	// @e2e rpg-system::effect-targeting-multiple-abilities
	test('one effect on two abilities raises both, each with its own entry', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.hardyChar)

		await expectStat(sheet, ids.strength, 10, 12)
		await expectStat(sheet, ids.constitution, 10, 12)
		expect(await modifiersOf(sheet, ids.strength)).toHaveLength(1)
		expect(await modifiersOf(sheet, ids.constitution)).toHaveLength(1)
	})

	// @e2e rpg-system::create-a-skill-with-effects
	test('a skill with two effects applies both on the character', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.cleric)

		await expectStat(sheet, ids.mana, 0, 5)
		await expectStat(sheet, ids.xp, 100, 90)
	})

	// @e2e rpg-system::item-effects-stacking-with-skill-effects
	test('skill and item effects stack to 18, the skill first', async ({ page }) => {
		const sheet = await openStats(page, ids.fighter)

		await expectStat(sheet, ids.strength, 10, 18)
		expect(await modifiersOf(sheet, ids.strength)).toEqual([
			`+3 from ${names.warrior} (skill)`,
			`+5 from ${names.gauntlets} (item)`,
		])
	})

	// @e2e rpg-system::create-a-unique-magical-item
	test('a unique item raises its holder by 10 and reads as unique', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.holder)
		await expectStat(sheet, ids.arcane, 0, 10)
		expect(await modifiersOf(sheet, ids.arcane)).toEqual([
			`+10 from ${names.vecna} (item)`,
		])

		await page.goto(`${BASE}/items/${ids.vecna}`)
		const holders = await scrollToWidget(page, 'Held by')
		await expect(holders).toContainText(fixtureName('Vecna bearer'))
	})

	// @e2e rpg-system::non-unique-item-held-by-multiple-characters
	test('a shared item gives both holders +1 Attack', async ({ page }) => {
		for (const id of [ids.fighter, ids.ranger]) {
			const sheet = await openStats(page, id)
			await expectStat(sheet, ids.attack, 1, 2)
		}
		await page.goto(`${BASE}/items/${ids.sword}`)
		const holders = await scrollToWidget(page, 'Held by')
		await expect(holders).toContainText(names.fighter)
		await expect(holders).toContainText(names.ranger)
	})

	// @e2e rpg-system::condition-with-negative-effects
	test('a condition takes 2 HP off', async ({ page }) => {
		const sheet = await openStats(page, ids.vampire)

		await expectStat(sheet, ids.hp, 20, 18)
		expect(await modifiersOf(sheet, ids.hp)).toEqual([
			`-2 from ${names.vampiric} (condition)`,
		])
	})

	// @e2e rpg-system::multiple-conditions-stacking
	test('two conditions stack: base + 3 - 2', async ({ page }) => {
		const sheet = await openStats(page, ids.stacked)

		await expectStat(sheet, ids.hp, 20, 21)
		expect(await modifiersOf(sheet, ids.hp)).toEqual([
			`+3 from ${names.blessed} (condition)`,
			`-2 from ${names.cursed} (condition)`,
		])
	})

	// @e2e rpg-system::condition-removal-restores-stats
	test('removing a condition restores HP', async ({ page }) => {
		let sheet = await openStats(page, ids.warriorChar)
		await expectStat(sheet, ids.hp, 20, 15)

		const current = await getObject(api, 'character', ids.warriorChar)
		await updateObject(api, 'character', ids.warriorChar, {
			...stripMeta(current),
			conditions: [],
		})

		sheet = await openStats(page, ids.warriorChar)
		await expectStat(sheet, ids.hp, 20, 20)
		await expect(row(sheet, ids.hp)).toContainText('No modifiers')
	})

	// @e2e rpg-system::full-stat-calculation-with-all-entity-types
	test('skill, item, condition and event apply in that order: HP 27', async ({
		page,
	}) => {
		const sheet = await openStats(page, ids.allTypes)

		await expectStat(sheet, ids.hp, 20, 27)
		expect(await modifiersOf(sheet, ids.hp)).toEqual([
			`+5 from ${fixtureName('Vitality')} (skill)`,
			`+3 from ${fixtureName('Amulet of health')} (item)`,
			`-2 from ${names.cursed} (condition)`,
			`+1 from ${fixtureName('Midsummer festival')} (event)`,
		])
	})

	// @e2e rpg-system::update-ability-base-value-propagates-to-characters
	test('a new base value reaches the character on the next read', async ({
		page,
	}) => {
		const starting = await make('ability', {
			name: fixtureName('Starting XP'),
			base: 0,
		})
		let sheet = await openStats(page, ids.blank)
		await expectStat(sheet, starting, 0, 0)

		const current = await getObject(api, 'ability', starting)
		await updateObject(api, 'ability', starting, {
			...stripMeta(current),
			base: 100,
		})

		sheet = await openStats(page, ids.blank)
		await expectStat(sheet, starting, 100, 100)
	})

	// Checks that the sheet keeps working; the zero-value entry for the
	// orphaned ability is asserted in the unit tests the scenario's
	// exclusion names, so the scenario is not cited here.
	test('deleting an ability an effect targets leaves the sheet working', async ({
		page,
	}) => {
		const old = await make('ability', { name: fixtureName('Old Stat'), base: 4 })
		const touch = await effect(fixtureName('Old touch'), 1, 'positive', [old])
		const learned = await make('skill', {
			name: fixtureName('Old lore'),
			effects: [touch],
		})
		const veteran = await make('character', {
			name: fixtureName('Veteran'),
			skills: [learned],
		})
		let sheet = await openStats(page, veteran)
		await expectStat(sheet, old, 4, 5)

		expect(await deleteObject(api, 'ability', old)).toBe(true)

		sheet = await openStats(page, veteran)
		await expect(sheet.getByRole('alert')).toHaveCount(0)
		await expect(
			row(sheet, old).locator('.character-stat-sheet__row'),
		).not.toContainText('Base 4')
		await expectStat(sheet, ids.strength, 10, 10)
	})

	// @e2e rpg-system::character-with-missing-entity-reference
	test('a deleted skill on a character is skipped, the other still applies', async ({
		page,
	}) => {
		const gone = await make('skill', {
			name: fixtureName('Forgotten art'),
			effects: [ids.strPlus5],
		})
		const scholar = await make('character', {
			name: fixtureName('Scholar'),
			skills: [ids.vitalitySkill, gone],
		})
		expect(await deleteObject(api, 'skill', gone)).toBe(true)

		const sheet = await openStats(page, scholar)
		await expect(sheet.getByRole('alert')).toHaveCount(0)
		await expectStat(sheet, ids.hp, 20, 25)
		await expectStat(sheet, ids.strength, 10, 10)
	})
})

test.describe('rpg-system relations on the rule pages', () => {
	// @e2e rpg-system::characters-using-a-skill
	test('the skill page lists the characters who learned it', async ({ page }) => {
		await page.goto(`${BASE}/skills/${ids.healing}`)
		const list = await scrollToWidget(page, 'Characters with this skill')
		await expect(list).toContainText(names.cleric)
		await expect(list).toContainText(names.paladin)
	})

	// @e2e rpg-system::skill-effects-visible-in-detail
	test('the skill page lists the effects it grants', async ({ page }) => {
		await page.goto(`${BASE}/skills/${ids.healing}`)
		const related = await scrollToWidget(page, 'Effects & prerequisites')
		await expect(related).toContainText(names.manaUp)
		await expect(related).toContainText(names.xpCost)
	})

	// @e2e rpg-system::skill-prerequisite-chain
	test('the skill page lists its required skill', async ({ page }) => {
		await page.goto(`${BASE}/skills/${ids.advanced}`)
		const related = await scrollToWidget(page, 'Effects & prerequisites')
		await expect(related).toContainText(names.basic)
		const data = await scrollToWidget(page, 'Skill')
		await expect(data).toContainText('5')
	})

	// @e2e rpg-system::view-effect-used-by-relations
	test('the effect page lists the skills that grant it', async ({ page }) => {
		await page.goto(`${BASE}/effects/${ids.strPlus3}`)
		const skills = await scrollToWidget(page, 'Skills granting this effect')
		await expect(skills).toContainText(names.warrior)
		await expect(skills).toContainText(names.barbarian)
	})
})

/**
 * An object as read back, without its metadata, ready for a full PUT.
 *
 * @param {object|null} object The object.
 * @return {object} Its own fields.
 */
function stripMeta(object: Record<string, unknown> | null): Record<string, unknown> {
	const own: Record<string, unknown> = {}
	for (const [key, value] of Object.entries(object ?? {})) {
		if (!key.startsWith('@') && key !== 'id') {
			own[key] = value
		}
	}
	return own
}
