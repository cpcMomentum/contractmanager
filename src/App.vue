<template>
	<NcContent app-name="contractmanager">
		<!-- Account without a VertragsWerk role: the server refuses all
		     contract data, so explain why instead of showing an empty app. -->
		<NcAppContent v-if="noAccess">
			<NcEmptyContent :name="t('contractmanager', 'Kein Zugriff auf VertragsWerk')"
				:description="t('contractmanager', 'Dir wurde noch keine Rolle in VertragsWerk zugewiesen. Bitte wende dich an deine Nextcloud-Administration.')">
				<template #icon>
					<AccountLockOutlineIcon :size="64" />
				</template>
				<template #action>
					<div class="no-access-keys">
						<McpKeysSettings :quiet="true" />
					</div>
				</template>
			</NcEmptyContent>
		</NcAppContent>

		<template v-else-if="permissionsChecked">
			<NcAppNavigation>
				<div class="nav-search">
					<NcTextField v-model="searchQuery"
						:label="t('contractmanager', 'Verträge durchsuchen …')"
						:show-trailing-button="searchQuery !== ''"
						trailing-button-icon="close"
						@trailing-button-click="searchQuery = ''">
						<template #icon>
							<MagnifyIcon :size="20" />
						</template>
					</NcTextField>
				</div>

				<NcAppNavigationItem :name="t('contractmanager', 'Verträge')"
					:class="{ active: currentView === 'contracts' && selectedCategoryId === null }"
					@click="showAllContracts">
					<template #icon>
						<FileDocumentIcon :size="20" />
					</template>
					<template #counter>
						<NcCounterBubble v-if="contractCount > 0" :count="contractCount" />
					</template>
				</NcAppNavigationItem>

				<!-- Category filters. Double as drop targets: dragging a contract row
				     onto one reassigns its category (#359). -->
				<NcAppNavigationItem v-for="category in allCategories"
					:key="category.id"
					:name="category.name"
					:class="{ active: currentView === 'contracts' && selectedCategoryId === category.id, 'nav-drop-target': dropTargetKey === category.id }"
					class="category-item"
					@click="filterByCategory(category.id)"
					@dragover.prevent="dropTargetKey = category.id"
					@dragenter.prevent="dropTargetKey = category.id"
					@dragleave="onCategoryDragLeave(category.id, $event)"
					@drop.prevent="onCategoryDrop(category.id, $event)">
					<template #icon>
						<TagIcon :size="20" />
					</template>
					<template #counter>
						<NcCounterBubble v-if="getCategoryContractCount(category.id) > 0" :count="getCategoryContractCount(category.id)" />
					</template>
				</NcAppNavigationItem>

				<NcAppNavigationItem v-if="uncategorizedCount > 0"
					:name="t('contractmanager', 'Ohne Kategorie')"
					:class="{ active: currentView === 'contracts' && selectedCategoryId === 'uncategorized', 'nav-drop-target': dropTargetKey === 'uncategorized' }"
					class="category-item"
					@click="filterByCategory('uncategorized')"
					@dragover.prevent="dropTargetKey = 'uncategorized'"
					@dragenter.prevent="dropTargetKey = 'uncategorized'"
					@dragleave="onCategoryDragLeave('uncategorized', $event)"
					@drop.prevent="onCategoryDrop('uncategorized', $event)">
					<template #icon>
						<TagIcon :size="20" />
					</template>
					<template #counter>
						<NcCounterBubble :count="uncategorizedCount" />
					</template>
				</NcAppNavigationItem>

				<NcAppNavigationItem :name="t('contractmanager', 'Archiv')"
					:class="{ active: currentView === 'archive' }"
					@click="currentView = 'archive'; selectedCategoryId = null">
					<template #icon>
						<ArchiveIcon :size="20" />
					</template>
					<template #counter>
						<NcCounterBubble v-if="archivedCount > 0" :count="archivedCount" />
					</template>
				</NcAppNavigationItem>

				<!-- Also shown to non-editors when something of theirs lies in the
				     trash (#438): an owner notified about a deletion must find it. -->
				<NcAppNavigationItem v-if="canEdit || trashedCount > 0"
					:name="t('contractmanager', 'Papierkorb')"
					:class="{ active: currentView === 'trash' }"
					@click="currentView = 'trash'; selectedCategoryId = null">
					<template #icon>
						<DeleteIcon :size="20" />
					</template>
					<template #counter>
						<NcCounterBubble v-if="trashedCount > 0" :count="trashedCount" />
					</template>
				</NcAppNavigationItem>

				<!-- Reihenfolge nach Design-System: Neuerungen · Einstellungen · Verwaltung · Quellcode -->
				<template #footer>
					<!-- Dauerhafter Zugang zu den Neuerungen (#427): oeffnet das
					     „Was ist neu?"-Fenster im Archiv-Modus (alle bisherigen Punkte).
					     Kein eigener View, nur ein Knopf. -->
					<NcAppNavigationItem :name="t('contractmanager', 'Neuerungen')"
						@click="openWhatsNew">
						<template #icon>
							<BullhornOutlineIcon :size="20" />
						</template>
					</NcAppNavigationItem>
					<NcAppNavigationItem :name="t('contractmanager', 'Einstellungen')"
						:class="{ active: currentView === 'settings' }"
						@click="currentView = 'settings'; selectedCategoryId = null">
						<template #icon>
							<CogIcon :size="20" />
						</template>
					</NcAppNavigationItem>
					<NcAppNavigationItem v-if="$isAdmin"
						:name="t('contractmanager', 'Verwaltung')"
						:class="{ active: currentView === 'admin' }"
						@click="currentView = 'admin'; selectedCategoryId = null">
						<template #icon>
							<ShieldAccountIcon :size="20" />
						</template>
					</NcAppNavigationItem>
					<SourceCodeLink />
				</template>
			</NcAppNavigation>

			<NcAppContent>
				<ContractList v-if="currentView === 'contracts'" :category-filter="selectedCategoryId" :search-query="searchQuery" />
				<ArchiveView v-else-if="currentView === 'archive'" />
				<TrashView v-else-if="currentView === 'trash'" />
				<SettingsView v-else-if="currentView === 'settings'" />
				<AdminView v-else-if="currentView === 'admin' && $isAdmin" />
			</NcAppContent>

			<!-- „Was ist neu?"-Fenster (#415): meldet sich selbst, wenn es etwas zu
			     berichten gibt, und bleibt sonst unsichtbar. -->
			<WhatsNewDialog ref="whatsNew" />
		</template>
	</NcContent>
</template>

<script>
import NcContent from '@nextcloud/vue/components/NcContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import FileDocumentIcon from 'vue-material-design-icons/FileDocument.vue'
import MagnifyIcon from 'vue-material-design-icons/Magnify.vue'
import AccountLockOutlineIcon from 'vue-material-design-icons/AccountLockOutline.vue'
import ArchiveIcon from 'vue-material-design-icons/Archive.vue'
import BullhornOutlineIcon from 'vue-material-design-icons/BullhornOutline.vue'
import CogIcon from 'vue-material-design-icons/Cog.vue'
import ShieldAccountIcon from 'vue-material-design-icons/ShieldAccount.vue'
import TagIcon from 'vue-material-design-icons/Tag.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import ContractList from './views/ContractList.vue'
import ArchiveView from './views/ArchiveView.vue'
import TrashView from './views/TrashView.vue'
import SettingsView from './views/SettingsView.vue'
import AdminView from './views/AdminView.vue'
import WhatsNewDialog from './components/WhatsNewDialog.vue'
import McpKeysSettings from './components/McpKeysSettings.vue'
import SourceCodeLink from './components/SourceCodeLink.vue'
import { mapState, mapActions } from 'pinia'
import { useContractsStore } from './store/contracts'
import { useCategoriesStore } from './store/categories'
import { parseContractId, resolveTargetCategoryId } from './utils/categoryDrop'
import { showSuccess, showError } from '@nextcloud/dialogs'

export default {
	name: 'App',
	components: {
		NcContent,
		NcAppNavigation,
		NcAppNavigationItem,
		NcAppContent,
		NcCounterBubble,
		NcEmptyContent,
		NcTextField,
		AccountLockOutlineIcon,
		FileDocumentIcon,
		MagnifyIcon,
		ArchiveIcon,
		BullhornOutlineIcon,
		CogIcon,
		ShieldAccountIcon,
		TagIcon,
		DeleteIcon,
		ContractList,
		ArchiveView,
		TrashView,
		SettingsView,
		AdminView,
		WhatsNewDialog,
		McpKeysSettings,
		SourceCodeLink,
	},
	data() {
		return {
			permissionsChecked: false,
			currentView: 'contracts',
			selectedCategoryId: null,
			searchQuery: '',
			// Key of the category entry currently hovered during a drag (#359).
			dropTargetKey: null,
		}
	},
	computed: {
		...mapState(useCategoriesStore, ['allCategories']),
		...mapState(useContractsStore, ['allContracts', 'archivedContracts', 'trashedContracts', 'canEdit', 'hasRole', 'permissionsLoaded']),
		noAccess() {
			return this.permissionsLoaded && !this.hasRole
		},
		contractCount() {
			return this.allContracts.filter(c => c.status !== 'archived').length
		},
		uncategorizedCount() {
			return this.allContracts.filter(c => c.status !== 'archived' && !c.categoryId).length
		},
		archivedCount() {
			return this.archivedContracts.length
		},
		trashedCount() {
			return this.trashedContracts.length
		},
	},
	async created() {
		// Permissions first: without a role every contract request is refused.
		// If the check itself fails, fall back to loading the app as before.
		await this.fetchPermissions()
		this.permissionsChecked = true
		if (this.noAccess) {
			return
		}
		this.fetchArchivedContracts()
		this.fetchTrashedContracts()
	},
	methods: {
		...mapActions(useContractsStore, ['fetchArchivedContracts', 'fetchPermissions', 'fetchTrashedContracts', 'setContractCategory']),
		// dragleave fires when the cursor crosses onto a child element too; only
		// clear the highlight when the pointer actually leaves the whole entry.
		onCategoryDragLeave(key, event) {
			if (event.currentTarget.contains(event.relatedTarget)) {
				return
			}
			if (this.dropTargetKey === key) {
				this.dropTargetKey = null
			}
		},
		// A contract row was dropped on a category (#359): reassign its category.
		async onCategoryDrop(key, event) {
			this.dropTargetKey = null
			const id = parseContractId(event.dataTransfer)
			if (id === null) {
				return
			}
			const targetCategoryId = resolveTargetCategoryId(key)
			const contract = this.allContracts.find(c => c.id === id)
			// No-op when already in the target category — avoids a needless save.
			if (contract && (contract.categoryId ?? null) === targetCategoryId) {
				return
			}
			try {
				await this.setContractCategory(id, targetCategoryId)
				showSuccess(targetCategoryId === null
					? t('contractmanager', 'Kategorie entfernt')
					: t('contractmanager', 'In Kategorie verschoben'))
			} catch (error) {
				console.error('Failed to reassign category:', error)
				showError(t('contractmanager', 'Fehler beim Ändern der Kategorie'))
			}
		},
		showAllContracts() {
			this.currentView = 'contracts'
			this.selectedCategoryId = null
		},
		filterByCategory(categoryId) {
			this.currentView = 'contracts'
			this.selectedCategoryId = categoryId
		},
		// „Was ist neu?"-Fenster im Archiv-Modus oeffnen (#427). Der Dialog stellt
		// openArchive per defineExpose bereit.
		openWhatsNew() {
			this.$refs.whatsNew?.openArchive()
		},
		getCategoryContractCount(categoryId) {
			return this.allContracts.filter(
				c => c.status !== 'archived' && c.categoryId === categoryId,
			).length
		},
	},
}
</script>

<style scoped>
.no-access-keys {
	width: min(720px, 100%);
	margin-inline: auto;
	text-align: start;
}

.active {
	background-color: var(--color-primary-element-light);
}

.category-item {
	padding-left: 16px;
}

/* Highlight the category entry a contract is being dragged onto (#359). The
   class sits on the <li> (child-component root gets the parent scope); the
   clickable link inside needs :deep to be reachable from scoped styles. */
.nav-drop-target :deep(.app-navigation-entry-link) {
	background-color: var(--color-primary-element-light);
	box-shadow: inset 3px 0 0 var(--color-primary-element);
	border-radius: var(--border-radius-large, 8px);
}

.nav-search {
	padding: 8px 10px;
}
</style>
