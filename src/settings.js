/**
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
import { registerTranslations } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { createApp, h } from 'vue'
import AdminSettings from './views/settings/Settings.vue'
import { whenLibraryTranslated } from './utils/whenLibraryTranslated.js'

// Library CSS. This entry is a separate bundle from main.js, so the import in
// main.js does not reach the admin page: without this line CnAdminSettingsShell
// renders unstyled on /settings/admin/larpinq.
// The library stylesheet is linked by templates/settings/admin.php
// (css/nextcloud-vue.css, copied by LibraryStylesheetCopy).

// The library's own catalogue (version card, shell chrome). main.js registers
// it for the app pages; this entry is a separate bundle.
const libraryTranslationsReady = registerTranslations({ appId: 'larpinq' })

// Vue 3: `new Vue().$mount()` is `createApp().mount()`, and a global mixin is
// installed on the app instance rather than on the Vue constructor.
const app = createApp({
	render: () => h(AdminSettings),
})

app.mixin({ methods: { t, n } })
whenLibraryTranslated(libraryTranslationsReady, () => app.mount('#settings'))
