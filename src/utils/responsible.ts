import { translate as t } from '@nextcloud/l10n'

export interface ResponsiblePrincipal {
	id: string
	type: 'user' | 'group' | string
	uid?: string
	gid?: string
	displayName?: string
	label?: string
}

export function groupLabel(name: string): string {
	// Rendered as text by Vue, so HTML escaping here would show up as "&amp;".
	return t('contractmanager', '{name} (Gruppe)', { name: { value: name, escape: false } })
}

export function principalFromContract(contract: { responsibleUser?: string | null, responsibleGroup?: string | null }, groupName?: string | null): ResponsiblePrincipal | null {
	if (contract.responsibleUser) {
		const uid = contract.responsibleUser
		return { id: 'user:' + uid, uid, displayName: uid, label: uid, type: 'user' }
	}
	if (contract.responsibleGroup) {
		const gid = contract.responsibleGroup
		const name = groupName || gid
		return { id: 'group:' + gid, gid, displayName: name, label: groupLabel(name), type: 'group' }
	}
	return null
}

// Full-replace: the server needs both fields on every save.
export function principalToPayload(principal: ResponsiblePrincipal | null): { responsibleUser: string | null, responsibleGroup: string | null } {
	if (!principal) {
		return { responsibleUser: null, responsibleGroup: null }
	}
	if (principal.type === 'group') {
		return { responsibleUser: null, responsibleGroup: principal.gid || String(principal.id).replace('group:', '') }
	}
	return { responsibleUser: principal.uid || String(principal.id).replace('user:', ''), responsibleGroup: null }
}

export function saveErrorMessage(error: unknown, fallback: string): string {
	const data = (error as { response?: { data?: { error?: string, errors?: Record<string, string> } } })?.response?.data
	return data?.error || data?.errors?.responsibleGroup || data?.errors?.access || fallback
}
