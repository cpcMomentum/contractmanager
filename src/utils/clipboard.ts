/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as t } from '@nextcloud/l10n'
import { showError, showSuccess } from '@nextcloud/dialogs'

/** Text in die Zwischenablage legen und das Ergebnis melden. */
export async function copyText(text: string): Promise<void> {
	try {
		await navigator.clipboard.writeText(text)
		showSuccess(t('contractmanager', 'In die Zwischenablage kopiert'))
	} catch {
		showError(t('contractmanager', 'Kopieren nicht möglich – bitte manuell markieren'))
	}
}
