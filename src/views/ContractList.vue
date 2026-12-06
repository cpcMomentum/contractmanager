<template>
	<div class="contract-list">
		<div class="contract-list__header">
			<h2>{{ t('contractmanager', 'Verträge') }}</h2>
			<div class="contract-list__header-actions">
				<NcActions :force-menu="true" variant="secondary" :menu-name="activeSortLabel">
					<template #icon>
						<SortAscendingIcon v-if="sortDirection === 'asc'" :size="20" />
						<SortDescendingIcon v-else :size="20" />
					</template>
					<NcActionButton v-for="option in sortOptions"
						:key="option.key"
						:close-after-click="true"
						@click="handleSortClick(option)">
						<template #icon>
							<component :is="getSortIcon(option)" :size="20" />
						</template>
						{{ option.label }}
					</NcActionButton>
				</NcActions>
				<NcButton variant="secondary" @click="showReportDialog = true">
					<template #icon>
						<FileChartIcon :size="20" />
					</template>
					{{ t('contractmanager', 'Berichte') }}
				</NcButton>
				<NcButton :variant="hasActiveFilters ? 'warning' : 'secondary'"
					@click="toggleFilters">
					<template #icon>
						<FilterOffIcon v-if="showFilters" :size="20" />
						<FilterIcon v-else :size="20" />
					</template>
					{{ t('contractmanager', 'Filter') }}
				</NcButton>
				<NcButton v-if="canEdit" variant="primary" @click="showCreateForm = true">
					<template #icon>
						<PlusIcon :size="20" />
					</template>
					{{ t('contractmanager', 'Neuer Vertrag') }}
				</NcButton>
			</div>
		</div>

		<div v-if="!loading && allContracts.length && kpiScopeActive" class="kpi-scope">
			<FilterIcon :size="14" /> {{ kpiScopeLabel }}
		</div>
		<div v-if="!loading && allContracts.length" class="contract-kpis">
			<div class="kpi">
				<div class="kpi__lab">
					<FileDocumentIcon :size="15" /> {{ t('contractmanager', 'Aktive Verträge') }}
				</div>
				<div class="kpi__num">
					{{ kpiActiveCount }}
				</div>
				<div class="kpi__sub">
					{{ kpiTypeSub }}
				</div>
			</div>
			<div class="kpi">
				<div class="kpi__lab">
					<CashMultipleIcon :size="15" /> {{ t('contractmanager', 'Monatliche Kosten') }}
				</div>
				<div class="kpi__num">
					{{ kpiMonthlyLabel }}
				</div>
				<div class="kpi__sub">
					{{ kpiMonthlySub }}
				</div>
			</div>
			<div class="kpi" :class="{ 'kpi--warn': kpiEndingSoon > 0 }">
				<div class="kpi__lab">
					<BellRingIcon :size="15" /> {{ t('contractmanager', 'Kündigungsfrist endet') }}
				</div>
				<div class="kpi__num">
					{{ kpiEndingSoon }}
				</div>
				<div class="kpi__sub">
					{{ t('contractmanager', 'innerhalb der Vorlaufzeit') }}
				</div>
			</div>
		</div>

		<div v-show="showFilters" class="contract-list__filters">
			<NcSelect v-model="filterVendor"
				:options="vendorOptions"
				:placeholder="t('contractmanager', 'Vertragspartner')"
				:clearable="true"
				input-id="filter-vendor"
				@update:model-value="persistFilters" />
			<NcSelect :model-value="statusSummary"
				:options="statusOptions"
				:placeholder="t('contractmanager', 'Status')"
				:clearable="true"
				:keep-open="true"
				label="label"
				track-by="id"
				input-id="filter-status"
				@update:model-value="onStatusPick">
				<template #option="option">
					<span class="status-option">
						<CheckboxMarkedIcon v-if="filterStatuses.includes(option.id)" :size="20" fill-color="var(--color-primary-element)" />
						<CheckboxBlankOutlineIcon v-else :size="20" />
						{{ option.label }}
					</span>
				</template>
			</NcSelect>
			<NcSelect v-model="filterContractType"
				:options="contractTypeOptions"
				:placeholder="t('contractmanager', 'Vertragstyp')"
				:clearable="true"
				label="label"
				track-by="id"
				:reduce="option => option.id"
				input-id="filter-type"
				@update:model-value="persistFilters" />
			<NcSelect v-model="filterResponsible"
				:options="responsibleOptions"
				label="label"
				track-by="id"
				:reduce="option => option.id"
				:placeholder="t('contractmanager', 'Zuständig')"
				:clearable="true"
				input-id="filter-responsible"
				@update:model-value="persistFilters">
				<template #option="option">
					<span class="responsible-option">{{ option.label }}</span>
				</template>
			</NcSelect>
			<NcSelect v-model="filterDeadlineWithin"
				:options="deadlineWithinOptions"
				:placeholder="t('contractmanager', 'Frist / Ende in')"
				:clearable="true"
				label="label"
				track-by="id"
				:reduce="option => option.id"
				input-id="filter-deadline-within"
				@update:model-value="persistFilters" />
			<NcTextField v-model="filterMinMonthlyCostText"
				class="filter-min-cost"
				:label="t('contractmanager', 'Monatskosten ab')"
				inputmode="decimal"
				:error="minMonthlyCostInvalid"
				:helper-text="minMonthlyCostInvalid ? t('contractmanager', 'Ungültiger Betrag') : ''"
				:show-trailing-button="filterMinMonthlyCostText !== ''"
				trailing-button-icon="close"
				@trailing-button-click="filterMinMonthlyCostText = ''" />
			<NcCheckboxRadioSwitch v-if="isAdmin"
				:model-value="filterOwnerMissing"
				type="switch"
				class="filter-owner-missing"
				@update:model-value="onOwnerMissingChange">
				{{ t('contractmanager', 'Ohne aktiven Eigentümer') }}
			</NcCheckboxRadioSwitch>
			<NcButton v-if="hasActiveFilters"
				variant="tertiary"
				@click="resetFilters">
				<template #icon>
					<CloseIcon :size="20" />
				</template>
				{{ t('contractmanager', 'Zurücksetzen') }}
			</NcButton>
		</div>

		<div v-if="loading" class="contract-list__loading">
			<NcLoadingIcon :size="44" />
		</div>

		<!-- Leerzustand: solange Filter, Kategorie oder Suche greifen, darf hier
		     nicht "noch keinen Vertrag angelegt" stehen (#332). -->
		<NcEmptyContent v-else-if="contracts.length === 0"
			:name="viewIsNarrowed
				? t('contractmanager', 'Kein Vertrag passt zur aktuellen Auswahl')
				: t('contractmanager', 'Keine Verträge')"
			:description="viewIsNarrowed
				? t('contractmanager', 'Filter, Kategorie oder Suche schränken die Liste ein. Hebe die Einschränkung auf, um alle Verträge zu sehen.')
				: t('contractmanager', 'Erstelle deinen ersten Vertrag, um zu beginnen.')">
			<template #icon>
				<FilterOffIcon v-if="viewIsNarrowed" :size="64" />
				<FileDocumentIcon v-else :size="64" />
			</template>
			<template #action>
				<NcButton v-if="hasActiveFilters" variant="primary" @click="resetFilters">
					<template #icon>
						<FilterOffIcon :size="20" />
					</template>
					{{ t('contractmanager', 'Filter zurücksetzen') }}
				</NcButton>
				<NcButton v-else-if="!viewIsNarrowed && canEdit" variant="primary" @click="showCreateForm = true">
					<template #icon>
						<PlusIcon :size="20" />
					</template>
					{{ t('contractmanager', 'Neuer Vertrag') }}
				</NcButton>
			</template>
		</NcEmptyContent>

		<div v-else class="contract-list__table">
			<div class="contract-list__thead">
				<span class="col-name">{{ t('contractmanager', 'Vertrag') }}</span>
				<span>{{ t('contractmanager', 'Status') }}</span>
				<span class="col-cost">{{ t('contractmanager', 'Kosten') }}</span>
				<span>{{ t('contractmanager', 'Frist / Ende') }}</span>
				<span aria-hidden="true" />
			</div>
			<div class="contract-list__items">
				<ContractListItem v-for="contract in contracts"
					:key="contract.id"
					:contract="contract"
					:default-reminder-days="defaultReminderDays"
					@edit="handleEdit"
					@duplicate="handleDuplicate"
					@view="handleView"
					@archive="handleArchive" />
			</div>
		</div>

		<ContractForm :show="showCreateForm || showEditForm"
			:contract="editingContract"
			:loading="formLoading"
			@close="closeForm"
			@submit="handleFormSubmit" />

		<ContractForm :show="showViewForm"
			:contract="viewingContract"
			:read-only="true"
			@close="closeForm" />

		<ReportDialog v-if="showReportDialog"
			:contract-ids="contracts.map(c => c.id)"
			@close="showReportDialog = false" />

		<NcDialog v-if="showArchiveDialog"
			:name="t('contractmanager', 'Vertrag archivieren')"
			@close="showArchiveDialog = false">
			<p>{{ t('contractmanager', 'Vertrag "{name}" wirklich archivieren?', { name: archivingContract ? archivingContract.name : '' }) }}</p>
			<template #actions>
				<NcButton @click="showArchiveDialog = false">
					{{ t('contractmanager', 'Abbrechen') }}
				</NcButton>
				<NcButton variant="warning" @click="confirmArchive">
					{{ t('contractmanager', 'Archivieren') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script>
import { mapState, mapActions } from 'pinia'
import { useContractsStore } from '../store/contracts'
import { useCategoriesStore } from '../store/categories'
import { loadState } from '@nextcloud/initial-state'
import { userDefaults } from '../userPreferences'
import { getCanonicalLocale, translatePlural as n } from '@nextcloud/l10n'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import FileDocumentIcon from 'vue-material-design-icons/FileDocument.vue'
import SortAscendingIcon from 'vue-material-design-icons/SortAscending.vue'
import SortDescendingIcon from 'vue-material-design-icons/SortDescending.vue'
import CircleSmallIcon from 'vue-material-design-icons/CircleSmall.vue'
import FilterIcon from 'vue-material-design-icons/Filter.vue'
import FilterOffIcon from 'vue-material-design-icons/FilterOff.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import CheckboxMarkedIcon from 'vue-material-design-icons/CheckboxMarked.vue'
import CheckboxBlankOutlineIcon from 'vue-material-design-icons/CheckboxBlankOutline.vue'
import CashMultipleIcon from 'vue-material-design-icons/CashMultiple.vue'
import BellRingIcon from 'vue-material-design-icons/BellRing.vue'
import ContractListItem from '../components/ContractListItem.vue'
import { getDeadlineInfo, getEffectiveEndDate } from '../utils/periodUtils.js'
import { DEFAULT_REMINDER_DAYS_1, getDisplayStatus, isEndingSoon, isPlanned } from '../utils/contractStatus'
import { contractForDuplicate } from '../utils/contractDuplicate'
import { hasMonthlyEquivalent } from '../utils/costInterval'
import { monthlyTotals } from '../utils/income'
import { normalizeCostInput } from '../utils/costFormat'
import { toLocalDate } from '../utils/dateUtils.js'
import { DEADLINE_WITHIN_OPTIONS, GROUP_FILTER_PREFIX, hasMonthlyCostAtLeast, isDeadlineWithin, matchesResponsibleFilter } from '../utils/listFilters'
import { groupLabel, saveErrorMessage } from '../utils/responsible'
import ContractForm from '../components/ContractForm.vue'
import ReportDialog from '../components/ReportDialog.vue'
import FileChartIcon from 'vue-material-design-icons/FileChart.vue'
import SettingsService from '../services/SettingsService'
import { showInfo, showError } from '@nextcloud/dialogs'

export default {
	name: 'ContractList',
	components: {
		NcActions,
		NcActionButton,
		NcButton,
		NcDialog,
		NcLoadingIcon,
		NcEmptyContent,
		NcSelect,
		NcCheckboxRadioSwitch,
		NcTextField,
		PlusIcon,
		FileDocumentIcon,
		SortAscendingIcon,
		SortDescendingIcon,
		CircleSmallIcon,
		FilterIcon,
		FilterOffIcon,
		CloseIcon,
		CheckboxMarkedIcon,
		CheckboxBlankOutlineIcon,
		CashMultipleIcon,
		BellRingIcon,
		ContractListItem,
		ContractForm,
		ReportDialog,
		FileChartIcon,
	},
	props: {
		categoryFilter: {
			type: [Number, String],
			default: null,
		},
		searchQuery: {
			type: String,
			default: '',
		},
	},
	data() {
		const defaultPrefs = {
			sortBy: 'endDate',
			sortDirection: 'asc',
			filters: { vendor: '', statuses: [], contractType: '' },
		}
		const prefs = loadState('contractmanager', 'userPreferences', defaultPrefs)
		const filters = prefs.filters || defaultPrefs.filters
		return {
			showCreateForm: false,
			showEditForm: false,
			showViewForm: false,
			showArchiveDialog: false,
			showReportDialog: false,
			editingContract: null,
			viewingContract: null,
			archivingContract: null,
			formLoading: false,
			sortBy: prefs.sortBy,
			sortDirection: prefs.sortDirection,
			sortOptions: [
				{ key: 'endDate', label: t('contractmanager', 'Enddatum'), defaultDirection: 'asc' },
				{ key: 'name', label: t('contractmanager', 'Name'), defaultDirection: 'asc' },
				{ key: 'updatedAt', label: t('contractmanager', 'Zuletzt geändert'), defaultDirection: 'desc' },
				{ key: 'cost', label: t('contractmanager', 'Kosten'), defaultDirection: 'desc' },
				{ key: 'cancellationDeadline', label: t('contractmanager', 'Frist / Ende'), defaultDirection: 'asc' },
			],
			showFilters: false,
			filterVendor: filters.vendor || null,
			filterStatuses: filters.statuses || [],
			filterContractType: filters.contractType || null,
			filterResponsible: filters.responsible || null,
			filterDeadlineWithin: filters.deadlineWithin || null,
			filterMinMonthlyCostText: typeof filters.minMonthlyCost === 'number' ? String(filters.minMonthlyCost) : '',
			minMonthlyCostSaveTimer: null,
			// Admin-only (#299): contracts whose effective owner no longer has
			// an account. Bewusst nicht aus den gespeicherten Filtern gelesen
			// und nie mitgespeichert (#332): ein Diagnosewerkzeug, das im
			// Normalbetrieb null Treffer liefert, darf nicht monatelang stumm
			// weiterfiltern. Gilt nur fuer die laufende Ansicht.
			filterOwnerMissing: false,
			// Window the badge / filter uses for "Kündigungsfrist endet". Defaults to the
			// constant in utils/contractStatus; gets overridden once the admin
			// setting comes back from the user-settings endpoint.
			defaultReminderDays: DEFAULT_REMINDER_DAYS_1,
			statusOptions: [
				{ id: 'planned', label: t('contractmanager', 'Geplant') },
				{ id: 'active', label: t('contractmanager', 'Laufend') },
				{ id: 'ending_soon', label: t('contractmanager', 'Kündigungsfrist endet') },
				{ id: 'ending', label: t('contractmanager', 'endet') },
				{ id: 'cancelled', label: t('contractmanager', 'Gekündigt') },
				{ id: 'ended', label: t('contractmanager', 'Beendet') },
			],
			contractTypeOptions: [
				{ id: 'fixed', label: t('contractmanager', 'Befristet') },
				{ id: 'auto_renewal', label: t('contractmanager', 'Automatische Verlängerung') },
				{ id: 'unlimited', label: t('contractmanager', 'Unbefristet') },
			],
		}
	},
	computed: {
		statusSummary() {
			if (this.filterStatuses.length === 0) return null
			const count = this.filterStatuses.length
			const label = count > 2
				? n('contractmanager', '%n Status', '%n Status', count)
				: this.statusOptions
					.filter(o => this.filterStatuses.includes(o.id))
					.map(o => o.label)
					.join(', ')
			return { id: '__summary', label }
		},
		...mapState(useContractsStore, {
			allContracts: 'allContracts',
			loading: 'isLoading',
			canEdit: 'canEdit',
			isAdmin: 'isAdmin',
			groupResponsibleAvailable: 'groupResponsibleAvailable',
			contractAccessAvailable: 'contractAccessAvailable',
		}),
		...mapState(useCategoriesStore, ['allCategories']),
		vendorOptions() {
			const vendors = this.allContracts
				.map(c => c.vendor)
				.filter(v => v && v.trim() !== '')
			return [...new Set(vendors)].sort((a, b) => a.localeCompare(b))
		},
		responsibleOptions() {
			const users = [...new Set(this.allContracts
				.map(c => c.responsibleUser)
				.filter(u => u && u.trim() !== ''))]
				.sort((a, b) => a.localeCompare(b))
				.map(u => ({ id: u, label: u }))
			const groupNames = new Map()
			this.allContracts
				.filter(c => c.responsibleGroup && c.responsibleGroup.trim() !== '')
				.forEach(c => groupNames.set(c.responsibleGroup, c.responsibleGroupName || c.responsibleGroup))
			const groups = [...groupNames]
				.sort((a, b) => a[1].localeCompare(b[1]))
				.map(([gid, name]) => ({ id: GROUP_FILTER_PREFIX + gid, label: groupLabel(name) }))
			return [...users, ...groups]
		},
		activeSortLabel() {
			const option = this.sortOptions.find(o => o.key === this.sortBy)
			return option ? option.label : ''
		},
		deadlineWithinOptions() {
			return DEADLINE_WITHIN_OPTIONS.map(days => ({
				id: days,
				label: t('contractmanager', 'Frist / Ende in {days} Tagen', { days }),
			}))
		},
		filterMinMonthlyCost() {
			const normalized = normalizeCostInput(this.filterMinMonthlyCostText)
			if (normalized === '') return null
			const amount = Number(normalized)
			return Number.isFinite(amount) && amount >= 0 ? amount : null
		},
		minMonthlyCostInvalid() {
			return this.filterMinMonthlyCostText.trim() !== '' && this.filterMinMonthlyCost === null
		},
		hasActiveFilters() {
			if (this.filterVendor) return true
			if (this.filterStatuses.length > 0) return true
			if (this.filterContractType) return true
			if (this.filterResponsible) return true
			if (this.filterDeadlineWithin) return true
			if (this.filterMinMonthlyCost !== null) return true
			if (this.filterOwnerMissing) return true
			return false
		},
		// --- KPI-Kennzahlen: beziehen sich auf die aktuell ANGEZEIGTE (gefilterte)
		// Menge, damit Kategorie-Auswahl, Filter und Suche durchschlagen. ---
		kpiBaseContracts() {
			return this.contracts
		},
		// Ob die Ansicht ueberhaupt eingeschraenkt ist: Filterleiste, Kategorie
		// in der Seitenleiste oder Suche (#332). Entscheidet zusaetzlich, was
		// der Leerzustand sagt - "noch keinen Vertrag angelegt" waere sonst
		// gelogen, sobald eine dieser drei Einschraenkungen greift.
		viewIsNarrowed() {
			return this.hasActiveFilters
				|| this.categoryFilter !== null
				|| this.searchQuery.trim() !== ''
		},
		kpiScopeActive() {
			return this.viewIsNarrowed
		},
		kpiScopeLabel() {
			if (this.categoryFilter === 'uncategorized') {
				return t('contractmanager', 'Kennzahlen für Verträge ohne Kategorie')
			}
			if (this.categoryFilter !== null) {
				const cat = this.allCategories.find(c => c.id === this.categoryFilter)
				if (cat) {
					return t('contractmanager', 'Kennzahlen für Kategorie „{name}“', { name: cat.name })
				}
			}
			return t('contractmanager', 'Kennzahlen für die gefilterte Ansicht')
		},
		kpiRunningContracts() {
			return this.kpiBaseContracts.filter(c => ['active', 'ending_soon', 'ending'].includes(getDisplayStatus(c, this.defaultReminderDays)))
		},
		kpiActiveCount() {
			return this.kpiRunningContracts.length
		},
		kpiTypeSub() {
			const auto = this.kpiRunningContracts.filter(c => c.contractType === 'auto_renewal').length
			const rest = this.kpiActiveCount - auto
			return t('contractmanager', '{auto} mit autom. Verlängerung · {rest} weitere', { auto, rest })
		},
		kpiEndingSoon() {
			return this.kpiBaseContracts.filter(c => isEndingSoon(c, this.defaultReminderDays)).length
		},
		// Verträge der Ansicht, die noch laufende Kosten verursachen: aktive UND
		// gekündigte, deren Laufzeit noch nicht abgelaufen ist. Einmalzahlungen,
		// beendete und archivierte zählen nicht.
		kpiCostContracts() {
			const today = new Date()
			today.setHours(0, 0, 0, 0)
			return this.kpiBaseContracts.filter(c => {
				if (c.status === 'ended' || c.status === 'archived') return false
				// Planned contracts (#109) have not started yet — they show as
				// „Geplant" and are excluded from the active count, so they must
				// not inflate the „laufende Kosten" sum either.
				if (isPlanned(c)) return false
				if (!hasMonthlyEquivalent(c.costInterval)) return false
				if (!Number.isFinite(parseFloat(c.cost))) return false
				// Use the EFFECTIVE end date: getEffectiveEndDate rolls auto_renewal
				// contracts forward and respects cancelledTo. The old code used the
				// raw endDate, which silently dropped renewing contracts entered with
				// a past original end date from the cost sum (#215).
				const end = getEffectiveEndDate(c.endDate, c.contractType, c.renewalPeriod, { status: c.status, cancelledTo: c.cancelledTo })
				if (end) {
					end.setHours(0, 0, 0, 0)
					if (end < today) return false
				}
				return true
			})
		},
		kpiLeadCurrency() {
			return userDefaults.defaultCurrency
		},
		kpiMonthlyTotals() {
			return monthlyTotals(this.kpiCostContracts.filter(c => (c.currency || 'EUR') === this.kpiLeadCurrency))
		},
		kpiMonthlyTotal() {
			return this.kpiMonthlyTotals.costs
		},
		kpiForeignCurrencyCount() {
			return this.kpiCostContracts.filter(c => (c.currency || 'EUR') !== this.kpiLeadCurrency).length
		},
		kpiAmountTypeMixed() {
			const inLeadCurrency = this.kpiCostContracts.filter(c => (c.currency || 'EUR') === this.kpiLeadCurrency)
			const hasNetto = inLeadCurrency.some(c => (c.amountType || 'netto') === 'netto')
			const hasBrutto = inLeadCurrency.some(c => (c.amountType || 'netto') === 'brutto')
			return hasNetto && hasBrutto
		},
		kpiMonthlyLabel() {
			// "ca." signals deliberately that this is a rough monthly estimate, not
			// a cent-exact figure (netto/brutto mixing, part-month expiry, etc. — #215).
			const formatted = new Intl.NumberFormat(getCanonicalLocale(), { style: 'currency', currency: this.kpiLeadCurrency }).format(this.kpiMonthlyTotal)
			return t('contractmanager', 'ca. {amount}', { amount: formatted })
		},
		kpiMonthlySub() {
			const parts = [t('contractmanager', 'Grobe Orientierung · laufende Verträge auf den Monat')]
			if (this.kpiMonthlyTotals.incomeCount > 0) {
				const income = new Intl.NumberFormat(getCanonicalLocale(), { style: 'currency', currency: this.kpiLeadCurrency }).format(this.kpiMonthlyTotals.income)
				parts.push(t('contractmanager', 'Einnahmen ca. {amount}', { amount: income }))
			}
			if (this.kpiAmountTypeMixed) {
				parts.push(t('contractmanager', 'netto und brutto gemischt'))
			}
			if (this.kpiForeignCurrencyCount > 0) {
				parts.push(t('contractmanager', '+ {n} in anderer Währung', { n: this.kpiForeignCurrencyCount }))
			}
			return parts.join(' · ')
		},
		contracts() {
			let filtered = this.allContracts.filter(c => c.status !== 'archived')

			// Volltextsuche (Sidebar-Suchfeld)
			if (this.searchQuery.trim()) {
				const query = this.searchQuery.trim().toLowerCase()
				filtered = filtered.filter(c => {
					return (c.name || '').toLowerCase().includes(query)
						|| (c.vendor || '').toLowerCase().includes(query)
						|| (c.notes || '').toLowerCase().includes(query)
						|| (c.customField1 || '').toLowerCase().includes(query)
						|| (c.customField2 || '').toLowerCase().includes(query)
						|| (c.customField3 || '').toLowerCase().includes(query)
						|| (c.responsibleUser || '').toLowerCase().includes(query)
						|| (c.responsibleGroup || '').toLowerCase().includes(query)
						|| (c.responsibleGroupName || '').toLowerCase().includes(query)
				})
			}

			// Kategorie-Filter (Sidebar)
			if (this.categoryFilter === 'uncategorized') {
				filtered = filtered.filter(c => !c.categoryId)
			} else if (this.categoryFilter !== null) {
				filtered = filtered.filter(c => c.categoryId === this.categoryFilter)
			}

			// Status-Filter (leer = kein Filter = alle anzeigen), gleicher Schlüssel wie der Chip.
			if (this.filterStatuses.length > 0) {
				const reminderDays = this.defaultReminderDays
				filtered = filtered.filter(c => this.filterStatuses.includes(getDisplayStatus(c, reminderDays)))
			}

			// Vertragspartner-Filter
			if (this.filterVendor) {
				filtered = filtered.filter(c => c.vendor === this.filterVendor)
			}

			// Vertragstyp-Filter
			if (this.filterContractType) {
				filtered = filtered.filter(c => c.contractType === this.filterContractType)
			}

			// Zuständig-Filter
			if (this.filterResponsible) {
				filtered = filtered.filter(c => matchesResponsibleFilter(c, this.filterResponsible))
			}

			if (this.filterDeadlineWithin) {
				filtered = filtered.filter(c => isDeadlineWithin(c, this.filterDeadlineWithin))
			}

			if (this.filterMinMonthlyCost !== null) {
				filtered = filtered.filter(c => hasMonthlyCostAtLeast(c, this.filterMinMonthlyCost))
			}

			// Verwaiste Verträge (nur Admins, #299). isAdmin wird zusätzlich
			// geprüft, damit ein noch gespeicherter Filterwert nach dem Entzug
			// der Admin-Rolle nicht zu einer leeren, unerklärten Liste führt -
			// die Checkbox ist dann ja ausgeblendet und nicht mehr abwählbar.
			if (this.filterOwnerMissing && this.isAdmin) {
				filtered = filtered.filter(c => c.ownerMissing)
			}

			return this.sortContracts(filtered)
		},
	},
	watch: {
		// Typing must not save on every keystroke.
		filterMinMonthlyCost() {
			clearTimeout(this.minMonthlyCostSaveTimer)
			this.minMonthlyCostSaveTimer = setTimeout(() => this.persistFilters(), 600)
		},
	},
	beforeUnmount() {
		clearTimeout(this.minMonthlyCostSaveTimer)
	},
	created() {
		// Wait for contracts AND permissions before resolving a deep link, so the
		// edit-vs-view decision sees the real canEdit value (not the default false).
		Promise.all([this.fetchContracts(), this.fetchPermissions()]).then(() => this.handleDeepLink())
		this.loadReminderWindow()
		this.fetchCategories()
		if (this.hasActiveFilters) {
			this.showFilters = true
		}
	},
	methods: {
		...mapActions(useContractsStore, ['fetchContracts', 'fetchPermissions', 'createContract', 'updateContract', 'archiveContract']),
		...mapActions(useCategoriesStore, ['fetchCategories']),

		async loadReminderWindow() {
			try {
				const settings = await SettingsService.getUserSettings()
				const days = Number(settings.reminderDays1)
				if (Number.isFinite(days) && days > 0) {
					this.defaultReminderDays = days
				}
			} catch (e) {
				// Falls die Settings nicht erreichbar sind, bleibt der Default
				// (DEFAULT_REMINDER_DAYS_1) bestehen — kein Blocker für die Liste.
				console.debug('Failed to load reminder window setting:', e)
			}
		},

		handleEdit(contract) {
			this.editingContract = contract
			this.showEditForm = true
		},

		handleDuplicate(contract) {
			// Laufzeit- und Kuendigungsdaten sowie der Archiv-Zustand gehoeren
			// zum Original, nicht zur Kopie (#307).
			this.editingContract = contractForDuplicate(contract, t('contractmanager', 'Kopie'), this.groupResponsibleAvailable, this.contractAccessAvailable)
			this.showCreateForm = true
		},

		handleView(contract) {
			this.viewingContract = contract
			this.showViewForm = true
		},

		// Open a specific contract when arriving from a reminder email
		// (…/apps/contractmanager/?contract=ID). Read once on load; the param is
		// stripped afterwards so a reload doesn't reopen the contract.
		handleDeepLink() {
			const params = new URLSearchParams(window.location.search)
			const idParam = params.get('contract')
			if (!idParam) {
				return
			}
			params.delete('contract')
			const query = params.toString()
			window.history.replaceState({}, '', window.location.pathname + (query ? '?' + query : ''))

			const id = parseInt(idParam, 10)
			const contract = Number.isNaN(id) ? null : this.allContracts.find(c => c.id === id)
			if (!contract) {
				showInfo(t('contractmanager', 'Der Vertrag aus der Erinnerung ist nicht mehr vorhanden.'))
				return
			}
			// Mirror the normal list-click behaviour: editors land in the editable
			// form (so they can act on the reminder right away), viewers get the
			// read-only details.
			if (this.canEdit) {
				this.handleEdit(contract)
			} else {
				this.handleView(contract)
			}
		},

		handleArchive(contract) {
			this.archivingContract = contract
			this.showArchiveDialog = true
		},

		async confirmArchive() {
			if (!this.archivingContract) return
			try {
				await this.archiveContract(this.archivingContract.id)
			} catch (error) {
				console.error('Failed to archive contract:', error)
				showError(t('contractmanager', 'Fehler beim Archivieren'))
			} finally {
				this.showArchiveDialog = false
				this.archivingContract = null
			}
		},

		closeForm() {
			this.showCreateForm = false
			this.showEditForm = false
			this.showViewForm = false
			this.editingContract = null
			this.viewingContract = null
		},

		async handleFormSubmit(data) {
			this.formLoading = true
			try {
				if (this.editingContract && this.editingContract.id) {
					await this.updateContract({
						id: this.editingContract.id,
						data,
					})
				} else {
					await this.createContract(data)
				}
				this.closeForm()
			} catch (error) {
				console.error('Failed to save contract:', error)
				showError(saveErrorMessage(error, t('contractmanager', 'Fehler beim Speichern')))
			} finally {
				this.formLoading = false
			}
		},

		// Date used to sort the "Frist / Ende" column. Uses the SAME helper the
		// column display uses (ContractListItem.deadlineInfo) so the sort order
		// always matches what the column shows.
		cancellationSortValue(c) {
			return getDeadlineInfo(c).date
		},

		sortContracts(contracts) {
			const sorted = [...contracts]
			const dir = this.sortDirection === 'asc' ? 1 : -1

			sorted.sort((a, b) => {
				let cmp = 0
				switch (this.sortBy) {
				case 'endDate': {
					if (!a.endDate && !b.endDate) { cmp = 0; break }
					if (!a.endDate) { cmp = 1; break }
					if (!b.endDate) { cmp = -1; break }
					cmp = toLocalDate(a.endDate).getTime() - toLocalDate(b.endDate).getTime()
					break
				}
				case 'name':
					cmp = (a.name || '').localeCompare(b.name || '')
					break
				case 'updatedAt': {
					const updA = a.updatedAt ? new Date(a.updatedAt).getTime() : 0
					const updB = b.updatedAt ? new Date(b.updatedAt).getTime() : 0
					cmp = updA - updB
					break
				}
				case 'cost':
					cmp = (parseFloat(a.cost) || 0) - (parseFloat(b.cost) || 0)
					break
				case 'cancellationDeadline': {
					// Sort by the SAME value the "Frist / Ende" column displays:
					// the cancellation deadline for auto_renewal, otherwise the
					// effective end date. Using calculateCancellationDeadline alone
					// dropped fixed contracts (no cancellationPeriod → null) to the
					// bottom even though their end date is shown in the column (#217).
					const deadlineA = this.cancellationSortValue(a)
					const deadlineB = this.cancellationSortValue(b)
					if (!deadlineA && !deadlineB) { cmp = 0; break }
					if (!deadlineA) { cmp = 1; break }
					if (!deadlineB) { cmp = -1; break }
					cmp = deadlineA.getTime() - deadlineB.getTime()
					break
				}
				default:
					cmp = 0
				}
				return cmp * dir
			})
			return sorted
		},

		handleSortClick(option) {
			if (this.sortBy === option.key) {
				this.sortDirection = this.sortDirection === 'asc' ? 'desc' : 'asc'
			} else {
				this.sortBy = option.key
				this.sortDirection = option.defaultDirection
			}
			this.persistSortPreference()
		},

		getSortIcon(option) {
			if (this.sortBy !== option.key) {
				return 'CircleSmallIcon'
			}
			return this.sortDirection === 'asc' ? 'SortAscendingIcon' : 'SortDescendingIcon'
		},

		async persistSortPreference() {
			try {
				await SettingsService.updateUserSettings({
					sortBy: this.sortBy,
					sortDirection: this.sortDirection,
				})
			} catch (error) {
				console.error('Failed to persist sort preference:', error)
			}
		},

		toggleFilters() {
			this.showFilters = !this.showFilters
		},

		onStatusPick(option) {
			if (!option) {
				this.filterStatuses = []
			} else if (this.filterStatuses.includes(option.id)) {
				this.filterStatuses = this.filterStatuses.filter(id => id !== option.id)
			} else {
				this.filterStatuses = [...this.filterStatuses, option.id]
			}
			this.persistFilters()
		},

		resetFilters() {
			this.filterVendor = null
			this.filterStatuses = []
			this.filterContractType = null
			this.filterResponsible = null
			this.filterDeadlineWithin = null
			this.filterMinMonthlyCostText = ''
			this.filterOwnerMissing = false
			this.persistFilters()
		},

		// Wirkt nur auf die laufende Ansicht, kein persistFilters (#332).
		onOwnerMissingChange(value) {
			this.filterOwnerMissing = value
		},

		async persistFilters() {
			try {
				await SettingsService.updateUserSettings({
					filters: {
						vendor: this.filterVendor || '',
						statuses: this.filterStatuses,
						contractType: this.filterContractType || '',
						responsible: this.filterResponsible || '',
						deadlineWithin: this.filterDeadlineWithin || 0,
						minMonthlyCost: this.filterMinMonthlyCost,
					},
				})
			} catch (error) {
				console.error('Failed to persist filters:', error)
			}
		},
	},
}
</script>

<style scoped lang="scss">
.status-option {
	display: flex;
	align-items: center;
	gap: 8px;
}

// Long group names wrap instead of being cut in the middle.
.responsible-option {
	white-space: normal;
	overflow-wrap: anywhere;
}

.contract-list {
	padding: 20px;
	padding-left: 50px;
	height: 100%;

	&__header {
		display: flex;
		justify-content: space-between;
		align-items: center;
		margin-bottom: 20px;

		h2 {
			margin: 0;
			font-size: 20px;
			font-weight: 600;
		}

		&-actions {
			display: flex;
			align-items: center;
			gap: 8px;
		}
	}

	&__filters {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 8px;
		margin-bottom: 16px;
		padding: 12px;
		background-color: var(--color-background-dark);
		border-radius: var(--border-radius-large);

		.v-select {
			min-width: 180px;
			max-width: 300px;
			flex: 1;
		}

		// The selects above grow (flex: 1); without this the switch would be
		// squeezed and its label wrapped.
		.filter-owner-missing {
			flex: 0 0 auto;
		}

		.filter-min-cost {
			flex: 0 0 180px;
			// Same bottom margin as NcSelect, so the row centres all fields alike.
			margin-block-end: var(--default-grid-baseline);
		}
	}

	&__loading {
		display: flex;
		justify-content: center;
		align-items: center;
		height: 200px;
	}

	&__table {
		background: var(--color-main-background);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large, 12px);
		overflow: hidden;
	}

	&__thead {
		display: grid;
		grid-template-columns: minmax(0, 1fr) 150px 110px 120px 116px;
		gap: 14px;
		align-items: center;
		padding: 11px 0;
		border-bottom: 1px solid var(--color-border);
		font-size: 12px;
		font-weight: 600;
		color: var(--color-text-maxcontrast);

		.col-name { padding-left: 18px; }
		.col-cost { text-align: right; }
	}

	&__items {
		display: block;
	}
}

.kpi-scope {
	display: flex;
	align-items: center;
	gap: 5px;
	max-width: 920px;
	margin: 0 0 8px;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}

.contract-kpis {
	display: grid;
	grid-template-columns: repeat(3, 1fr);
	gap: 12px;
	margin-bottom: 18px;
	max-width: 920px;

	.kpi {
		background: var(--color-main-background);
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large, 12px);
		padding: 14px 16px;
	}

	.kpi__lab {
		display: flex;
		align-items: center;
		gap: 7px;
		font-size: 13px;
		font-weight: 600;
		color: var(--color-text-maxcontrast);
	}

	.kpi__num {
		font-size: 26px;
		font-weight: 700;
		line-height: 1;
		margin-top: 8px;
		font-variant-numeric: tabular-nums;
	}

	.kpi--warn .kpi__num { color: #9a6c25; }

	.kpi__sub {
		font-size: 12.5px;
		color: var(--color-text-maxcontrast);
		margin-top: 5px;
	}
}

@media (max-width: 768px) {
	.contract-kpis { grid-template-columns: 1fr; }
}
</style>
