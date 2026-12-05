/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { copyText } from './clipboard'

vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showError: vi.fn() }))

describe('copyText', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('copies and confirms', async () => {
		const writeText = vi.fn().mockResolvedValue(undefined)
		vi.stubGlobal('navigator', { clipboard: { writeText } })

		await copyText('abc')

		expect(writeText).toHaveBeenCalledWith('abc')
		expect(showSuccess).toHaveBeenCalledWith('In die Zwischenablage kopiert')
	})

	it('reports when the clipboard is blocked', async () => {
		vi.stubGlobal('navigator', { clipboard: { writeText: vi.fn().mockRejectedValue(new Error('blocked')) } })

		await copyText('abc')

		expect(showError).toHaveBeenCalledWith('Kopieren nicht möglich – bitte manuell markieren')
		expect(showSuccess).not.toHaveBeenCalled()
	})
})
