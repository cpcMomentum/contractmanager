/**
 * Helpers for the AI-analysis settings block (#151).
 */

export interface AiSettingsLike {
	aiProvider?: string | null
	aiApiKey?: string | null
	aiApiUrl?: string | null
}

export const AI_DEFAULT_URLS: Record<string, string> = {
	claude: 'https://api.anthropic.com',
	openai_compatible: 'https://api.openai.com/v1',
}

// Must match SettingsService::DEFAULT_AI_MODELS; both are tested against tests/fixtures/ai-default-models.json.
export const AI_DEFAULT_MODELS: Record<string, string> = {
	claude: 'claude-sonnet-5-5',
	openai_compatible: 'gpt-4o',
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

// Mirrors SettingsService::isAiConfigured(): provider plus key, or provider plus own server URL.
export function isAiActive(settings: AiSettingsLike): boolean {
	return !!settings.aiProvider && ((settings.aiApiKey ?? '') !== '' || usesCustomUrl(settings))
}
