import { groupLabel } from './responsible'

export interface AccessEntry {
	type: 'user' | 'group'
	id: string
	displayName?: string
}

export interface AccessOption {
	id: string
	type: 'user' | 'group'
	uid?: string
	gid?: string
	displayName: string
	label: string
}

function label(type: string, name: string): string {
	return type === 'group' ? groupLabel(name) : name
}

export function accessToOptions(access: AccessEntry[] | null | undefined): AccessOption[] | null {
	if (!Array.isArray(access)) {
		return null
	}
	return access.map((entry) => {
		const name = entry.displayName || entry.id
		return entry.type === 'group'
			? { id: 'group:' + entry.id, type: 'group', gid: entry.id, displayName: name, label: label('group', name) }
			: { id: 'user:' + entry.id, type: 'user', uid: entry.id, displayName: name, label: label('user', name) }
	})
}

export function searchResultToOption(result: { type: string, uid?: string, gid?: string, displayName?: string }): AccessOption {
	const type = result.type === 'group' ? 'group' : 'user'
	const id = (type === 'group' ? result.gid : result.uid) || ''
	const name = result.displayName || id
	return { id: type + ':' + id, type, uid: type === 'user' ? id : undefined, gid: type === 'group' ? id : undefined, displayName: name, label: label(type, name) }
}

// null means "not loaded": the field is then left out and the server keeps what it has.
export function optionsToPayload(options: AccessOption[] | null): { access?: Array<{ type: 'user' | 'group', id: string }> } {
	if (options === null) {
		return {}
	}
	return { access: options.map((o) => ({ type: o.type, id: (o.type === 'group' ? o.gid : o.uid) || o.id.replace(/^(user|group):/, '') })) }
}
