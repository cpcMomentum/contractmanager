/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const url = generateUrl('/apps/contractmanager/api/settings/mcp')

/** Antwort von `GET /api/settings/mcp`, nur fuer Nextcloud-Admins. */
export interface McpStatus {
	switchedOn: boolean
	/** Eingeschaltet, Clients und URL eingetragen und keine Befunde der Diagnose. */
	ready: boolean
	licensed: boolean
	resourceUrl: string
	clients: number
	/** Uebersetzte Hinweise, woran der Endpunkt scheitert. */
	problems: string[]
}

export default {
	async get(): Promise<McpStatus> {
		return (await axios.get<McpStatus>(url)).data
	},

	async setSwitchedOn(switchedOn: boolean): Promise<McpStatus> {
		return (await axios.put<McpStatus>(url, { switchedOn })).data
	},
}
