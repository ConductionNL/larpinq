/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WorldSwitcher: the world picker in the page header. It lists "All worlds"
 * plus the worlds, checks a remembered world still exists on first mount,
 * and applies a choice to the app workspace and the page's own workspace.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

const world = vi.hoisted(() => ({
	activeWorld: { id: '', checked: false },
	appWorkspace: { name: 'app' },
	applyWorld: vi.fn(),
	listWorlds: vi.fn(),
	resolveWorld: vi.fn(),
	saveWorld: vi.fn(),
}))

vi.mock('../../src/services/activeWorld.js', () => world)
vi.mock('@conduction/nextcloud-vue', () => ({ CnPageHeader: {} }))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: {} }))
vi.mock('@nextcloud/vue/components/NcSelect', () => ({ default: {} }))

const { default: WorldSwitcher } =
	await import('../../src/components/WorldSwitcher.vue')

/**
 * A component instance stand-in: data, computed getters and bound methods.
 *
 * @param {object|null} workspace The injected page workspace.
 * @return {object} The instance.
 */
function instance(workspace = null) {
	const self = {
		workspace,
		...WorldSwitcher.data.call({}),
		t: (app, text, vars = {}) => text.replace(/\{(\w+)\}/g, (_, k) => vars[k]),
	}
	for (const [name, getter] of Object.entries(WorldSwitcher.computed)) {
		Object.defineProperty(self, name, { get: getter.bind(self) })
	}
	for (const [name, fn] of Object.entries(WorldSwitcher.methods)) {
		self[name] = fn.bind(self)
	}
	return self
}

const WORLDS = [
	{ id: 'w1', label: 'Aldoria' },
	{ id: 'w2', label: 'Brakmoor' },
]

beforeEach(() => {
	world.activeWorld.id = ''
	world.activeWorld.checked = false
	for (const fn of ['applyWorld', 'listWorlds', 'resolveWorld', 'saveWorld']) {
		world[fn].mockReset()
	}
	world.listWorlds.mockResolvedValue(WORLDS)
	world.saveWorld.mockResolvedValue(undefined)
})

describe('WorldSwitcher', () => {
	it('starts loading, shared with the active world', () => {
		const data = WorldSwitcher.data.call({})

		expect(data).toEqual({
			worlds: [],
			loading: true,
			shared: world.activeWorld,
		})
		expect(WorldSwitcher.props.placement.default).toBe('header')
	})

	it('offers All worlds first and shows no note when no world is chosen', async () => {
		const vm = instance()
		await WorldSwitcher.mounted.call(vm)

		expect(vm.options.map((o) => o.id)).toEqual(['', 'w1', 'w2'])
		expect(vm.selectedOption).toEqual({ id: '', label: 'All worlds' })
		expect(vm.activeLabel).toBe('')
		expect(vm.loading).toBe(false)
		expect(world.resolveWorld).not.toHaveBeenCalled()
		expect(world.applyWorld).toHaveBeenCalledWith(null, '')
	})

	it('names the chosen world', async () => {
		world.activeWorld.id = 'w2'
		world.activeWorld.checked = true
		const vm = instance()
		await WorldSwitcher.mounted.call(vm)

		expect(vm.selectedOption.id).toBe('w2')
		expect(vm.activeLabel).toBe('Brakmoor')
		expect(world.resolveWorld).not.toHaveBeenCalled()
	})

	it('falls back to All worlds for a world that is not listed', () => {
		world.activeWorld.id = 'gone'
		const vm = instance()

		expect(vm.selectedOption.id).toBe('')
	})

	it('checks a remembered world once and switches when it no longer exists', async () => {
		world.activeWorld.id = 'w9'
		world.resolveWorld.mockResolvedValue('')
		const page = { name: 'page' }
		const vm = instance(page)
		await WorldSwitcher.mounted.call(vm)

		expect(world.resolveWorld).toHaveBeenCalledWith('w9')
		expect(world.activeWorld.checked).toBe(true)
		expect(world.activeWorld.id).toBe('')
		expect(world.applyWorld).toHaveBeenCalledWith(world.appWorkspace, '')
		expect(world.applyWorld).toHaveBeenCalledWith(page, '')
		expect(world.saveWorld).not.toHaveBeenCalled()
	})

	it('keeps a remembered world that still exists', async () => {
		world.activeWorld.id = 'w1'
		world.resolveWorld.mockResolvedValue('w1')
		const vm = instance()
		await WorldSwitcher.mounted.call(vm)

		expect(world.activeWorld.id).toBe('w1')
		expect(world.applyWorld).toHaveBeenCalledTimes(1)
	})

	it('shows no worlds when they cannot be read', async () => {
		world.listWorlds.mockRejectedValue(new Error('down'))
		const vm = instance()
		await WorldSwitcher.mounted.call(vm)

		expect(vm.worlds).toEqual([])
		expect(vm.loading).toBe(false)
	})

	it('applies and saves a chosen world, once, to the app and the page workspace', () => {
		const page = { name: 'page' }
		const vm = instance(page)

		vm.onSelect({ id: 'w1' })
		expect(world.activeWorld.id).toBe('w1')
		expect(world.applyWorld).toHaveBeenCalledWith(world.appWorkspace, 'w1')
		expect(world.applyWorld).toHaveBeenCalledWith(page, 'w1')
		expect(world.saveWorld).toHaveBeenCalledWith('w1')

		vm.onSelect({ id: 'w1' })
		expect(world.saveWorld).toHaveBeenCalledTimes(1)
	})

	it('applies only once when the page uses the app workspace, and clears on null', () => {
		world.activeWorld.id = 'w1'
		const vm = instance(world.appWorkspace)

		vm.onSelect(null)
		expect(world.activeWorld.id).toBe('')
		expect(world.applyWorld).toHaveBeenCalledTimes(1)
		expect(world.saveWorld).toHaveBeenCalledWith('')
	})

	it('ignores a failed save', async () => {
		world.saveWorld.mockRejectedValue(new Error('offline'))
		const vm = instance()

		expect(() => vm.choose('w2')).not.toThrow()
		await Promise.resolve()
		expect(world.activeWorld.id).toBe('w2')
	})
})
