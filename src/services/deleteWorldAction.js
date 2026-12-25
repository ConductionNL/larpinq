/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Worlds index row action "Delete", registered as a `kind: 'handler'`
 * entry in src/registry.js and named from the manifest in place of the
 * built-in delete. It opens the guarded delete dialog for the row, and reloads
 * the list when the world was deleted.
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
 */

import { spawnDialog } from '@nextcloud/vue/functions/dialog'
import DeleteWorldDialog from '../dialogs/DeleteWorldDialog.vue'

/**
 * Open the guarded delete dialog for one world.
 *
 * @param {{item: object}} scope The row action scope from the index page.
 * @return {Promise<void>}
 *
 * @spec openspec/specs/setting-management/spec.md#requirement-setting-deletion-must-be-guarded-archiving-is-the-end-of-campaign-path
 */
export async function deleteWorldAction(scope) {
	const item = scope?.item
	const id = String(item?.id ?? item?.['@self']?.id ?? '')
	if (id === '') {
		return
	}
	const deleted = await spawnDialog(DeleteWorldDialog, {
		world: { id, name: item?.name },
	})
	if (deleted === true) {
		window.location.reload()
	}
}
