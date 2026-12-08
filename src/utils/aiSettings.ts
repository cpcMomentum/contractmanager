/**
 * Helpers for the AI-analysis settings block (#151).
 */

export type AiSource = 'own' | 'assistant'

export interface AiAssistantStatus {
	text: boolean
	ocr: boolean
}

export type AiStatusKind = 'own-active' | 'own-no-key' | 'own-disabled' | 'assistant-ready' | 'assistant-missing'

export interface AiSettingsLike {
	aiSource?: string | null
	aiAssistant?: AiAssistantStatus | null
	aiProvider?: string | null
	aiApiKey?: string | null
	aiApiUrl?: string | null
}

export const AI_DEFAULT_URLS: Record<string, string> = {
	claude: 'https://api.anthropic.com',
	openai_compatible: 'https://api.openai.com/v1',
}

// Must match AiSettings::DEFAULT_MODELS; both are tested against tests/fixtures/ai-default-models.json.
export const AI_DEFAULT_MODELS: Record<string, string> = {
	claude: 'claude-sonnet-5-5',
	openai_compatible: 'gpt-6-luna',
}

function isDefaultUrl(url: string, provider: string): boolean {
	const fallback = AI_DEFAULT_URLS[provider] ?? ''
	return fallback !== '' && url.replace(/\/+$/, '') === fallback.replace(/\/+$/, '')
}

function usesCustomUrl(settings: AiSettingsLike): boolean {
	const url = settings.aiApiUrl ?? ''
	return url !== '' && !isDefaultUrl(url, settings.aiProvider ?? '')
}

// The previous provider's default URL must not stick after a switch, or it counts as an own server.
export function urlAfterProviderSwitch(url: string, previousProvider: string): string {
	return isDefaultUrl(url, previousProvider) ? '' : url
}

// Unknown or missing values fall back to the own entry.
export function normalizeAiSource(source: string | null | undefined): AiSource {
	return source === 'assistant' ? 'assistant' : 'own'
}

// Mirrors AiSettings::isOwnConfigured(); with the assistant as source a text provider is enough.
export function isAiActive(settings: AiSettingsLike): boolean {
	if (normalizeAiSource(settings.aiSource) === 'assistant') {
		return settings.aiAssistant?.text === true
	}
	return !!settings.aiProvider && ((settings.aiApiKey ?? '') !== '' || usesCustomUrl(settings))
}

// Which status line the admin page shows.
export function aiStatusKind(settings: AiSettingsLike): AiStatusKind {
	if (normalizeAiSource(settings.aiSource) === 'assistant') {
		return isAiActive(settings) ? 'assistant-ready' : 'assistant-missing'
	}
	if (isAiActive(settings)) {
		return 'own-active'
	}
	return settings.aiProvider ? 'own-no-key' : 'own-disabled'
}
