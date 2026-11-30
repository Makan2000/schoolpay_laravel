<template>
  <!--
    Gestion des élèves (super administrateur).

    Trois zones : le filtrage, le formulaire de création / modification (monté
    à la demande), puis l'annuaire paginé. Un dossier ne peut être supprimé
    que s'il n'a aucun historique de paiement ; sinon il est conservé pour
    préserver la traçabilité.
  -->
  <div class="students-shell">
    <!-- Fond décoratif : grille estompée, sans interaction. -->
    <div class="students-backdrop"></div>

    <!-- Barre de navigation de l'espace administrateur. -->
    <DashboardAppBar
      :user="user"
      status="Administrateur connecté"
      home-path="/superadmin"
      @logout="logout"
    />

    <!-- En-tête : retour au tableau de bord et bouton d'ajout. -->
    <header class="hero-card">
      <div>
        <p class="eyebrow">GESTION DES ÉLÈVES</p>
        <h1>Élèves</h1>
        <p class="hero-copy">
          Recherchez un dossier, filtrez par école, classe ou parent, puis créez, corrigez ou
          supprimez une fiche. Les dossiers liés à un historique de paiements restent protégés.
        </p>
      </div>

      <div class="hero-actions">
        <button type="button" class="secondary-button icon-button" @click="router.push('/superadmin')" title="Retour au dashboard" aria-label="Retour au dashboard">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour au dashboard</span>
        </button>
        <button type="button" class="primary-button icon-button" @click="toggleCreateForm" title="Ajouter un élève" aria-label="Ajouter un élève">
          <AppIcon v-if="showForm" name="x" />
          <AppIcon v-else name="user-plus" />
          <span class="btn-label">{{ showForm ? 'Fermer le formulaire' : 'Ajouter un élève' }}</span>
        </button>
      </div>
    </header>

    <!-- Bandeau de retour (succès ou erreur). -->
    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]" aria-live="polite">
      {{ feedback.message }}
    </p>

    <!-- Panneau de filtrage de l'annuaire. -->
    <section class="panel filter-panel" aria-labelledby="student-filters-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">RECHERCHE</p>
          <h2 id="student-filters-title">Filtrer les élèves</h2>
        </div>
        <span class="chip">{{ pagination.total }} élève(s)</span>
      </div>

      <form class="filters-grid" @submit.prevent="applyFilters">
        <label class="field-group search-field">
          <span>Recherche</span>
          <input
            v-model.trim="filters.search"
            type="search"
            placeholder="Nom, prénom, parent, email..."
          />
        </label>

        <label class="field-group">
          <span>École</span>
          <select v-model="filters.ecole_id" @change="onFilterEcoleChange">
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Classe</span>
          <select v-model="filters.classe_id">
            <option value="">Toutes les classes</option>
            <option v-for="classe in filterClasses" :key="classe.id" :value="String(classe.id)">
              {{ classe.nom }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Parent</span>
          <select v-model="filters.parent_id">
            <option value="">Tous les parents</option>
            <option v-for="parent in parents" :key="parent.id" :value="String(parent.id)">
              {{ parent.nom }} — {{ parent.email }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Par page</span>
          <select v-model.number="filters.per_page" @change="applyFilters">
            <option :value="10">10</option>
            <option :value="25">25</option>
            <option :value="50">50</option>
            <option :value="100">100</option>
          </select>
        </label>

        <div class="filter-actions">
          <button type="submit" class="primary-button icon-button" :disabled="loading" title="Filtrer" aria-label="Filtrer">
            <AppIcon name="filter" />
            <span class="btn-label">Filtrer</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="resetFilters" title="Réinitialiser" aria-label="Réinitialiser">
            <AppIcon name="rotate-ccw" />
            <span class="btn-label">Réinitialiser</span>
          </button>
        </div>
      </form>
    </section>

    <!--
      Formulaire de création / modification, monté uniquement à la demande.
      `ref=\"formPanel\"` permet de faire défiler jusqu'à lui à l'ouverture.
    -->
    <section
      v-if="showForm"
      ref="formPanel"
      class="panel form-panel"
      aria-labelledby="student-form-title"
    >
      <div class="panel-head">
        <div>
          <p class="mini-label">{{ editingId ? 'MODIFICATION' : 'NOUVEAU DOSSIER' }}</p>
          <h2 id="student-form-title">
            {{ editingId ? 'Modifier un élève' : 'Ajouter un élève' }}
          </h2>
        </div>
        <span v-if="editingId" class="chip">{{ editingLabel }}</span>
      </div>

      <form class="student-form" @submit.prevent="saveStudent">
        <label class="field-group">
          <span>Nom</span>
          <input v-model.trim="form.nom" type="text" required maxlength="255" />
        </label>

        <label class="field-group">
          <span>Prénom</span>
          <input v-model.trim="form.prenom" type="text" maxlength="255" />
        </label>

        <label class="field-group">
          <span>Date de naissance</span>
          <input v-model="form.date_naissance" type="date" />
        </label>

        <label class="field-group">
          <span>Parent</span>
          <select v-model="form.parent_id" required>
            <option value="">Choisir un parent</option>
            <option v-for="parent in parents" :key="parent.id" :value="String(parent.id)">
              {{ parent.nom }} — {{ parent.email }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>École</span>
          <select v-model="form.ecole_id" required @change="onFormEcoleChange">
            <option value="">Choisir une école</option>
            <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Classe</span>
          <select v-model="form.classe_id" required :disabled="!form.ecole_id">
            <option value="">Choisir une classe</option>
            <option v-for="classe in formClasses" :key="classe.id" :value="String(classe.id)">
              {{ classe.nom }}
            </option>
          </select>
        </label>

        <p class="inline-hint full-span">
          La classe doit appartenir à l'école sélectionnée. Le changement de parent est refusé
          lorsque l'élève possède déjà un historique de paiements.
        </p>

        <div class="form-actions full-span">
          <button type="submit" class="primary-button icon-button" :disabled="saving" title="Ajouter l’élève" aria-label="Ajouter l’élève">
            <AppIcon v-if="saving" name="loader" class="is-spinning" />
            <AppIcon v-else-if="editingId" name="save" />
            <AppIcon v-else name="user-plus" />
            <span class="btn-label">{{ saving ? 'Traitement...' : editingId ? 'Mettre à jour' : 'Ajouter l’élève' }}</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="closeForm" title="Annuler" aria-label="Annuler">
            <AppIcon name="x" />
            <span class="btn-label">Annuler</span>
          </button>
        </div>
      </form>
    </section>

    <!-- Tableau paginé des élèves. -->
    <section class="panel table-panel" aria-labelledby="student-list-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">ANNUAIRE</p>
          <h2 id="student-list-title">Liste des élèves</h2>
        </div>
        <span class="chip">{{ pagination.total }} dossier(s)</span>
      </div>

      <p v-if="loading" class="empty-state">Chargement des élèves...</p>

      <div v-else-if="students.length" class="table-shell">
        <table>
          <thead>
            <tr>
              <th>Élève</th>
              <th>Parent</th>
              <th>École</th>
              <th>Classe</th>
              <th>Naissance</th>
              <th>Paiements</th>
              <th>Factures</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="student in students" :key="student.id">
              <td>
                <strong>{{ student.nom }} {{ student.prenom || '' }}</strong>
              </td>
              <td>
                {{ student.parent?.nom || 'Parent inconnu' }}
                <small class="table-subtext">{{ student.parent?.email || 'Email non renseigné' }}</small>
              </td>
              <td>{{ student.ecole?.nom || 'École inconnue' }}</td>
              <td>{{ student.classe?.nom || 'Classe inconnue' }}</td>
              <td>{{ formatDateOnly(student.date_naissance) }}</td>
              <td>
                <span class="badge badge-soft">{{ Number(student.paiements_count || 0) }}</span>
              </td>
              <td>
                <span class="badge badge-soft">{{ Number(student.factures_count || 0) }}</span>
              </td>
              <td>
                <div class="record-actions">
                  <button type="button" class="ghost-button compact-button icon-button" @click="editStudent(student)" title="Modifier" aria-label="Modifier">
                    <AppIcon name="pencil" />
                    <span class="btn-label">Modifier</span>
                  </button>
                  <button
                    type="button"
                    class="danger-button compact-button icon-button"
                    :disabled="Number(student.paiements_count || 0) > 0 || Number(student.factures_count || 0) > 0 || deletingId === student.id"
                    :title="
                      Number(student.paiements_count || 0) > 0 || Number(student.factures_count || 0) > 0
                        ? 'Suppression impossible : un historique de paiements ou une facture est associé à cet élève.'
                        : 'Supprimer cet élève'
                    "
                    @click="deleteStudent(student)"
                    aria-label="Supprimer">
                    <AppIcon v-if="deletingId === student.id" name="loader" class="is-spinning" />
                    <AppIcon v-else name="trash" />
                    <span class="btn-label">{{ deletingId === student.id ? 'Suppression...' : 'Supprimer' }}</span>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p v-else class="empty-state">
        Aucun élève ne correspond aux filtres sélectionnés.
      </p>

      <div v-if="pagination.total > 0" class="pagination">
        <span>
          Page {{ pagination.current_page }} sur {{ pagination.last_page }} ·
          {{ pagination.total }} élève(s)
        </span>
        <div class="pagination-actions">
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loading || pagination.current_page <= 1"
            @click="loadStudents(pagination.current_page - 1)"
            title="Précédent" aria-label="Précédent">
            <AppIcon name="arrow-left" />
            <span class="btn-label">Précédent</span>
          </button>
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loading || pagination.current_page >= pagination.last_page"
            @click="loadStudents(pagination.current_page + 1)"
            title="Suivant" aria-label="Suivant">
            <AppIcon name="arrow-right" />
            <span class="btn-label">Suivant</span>
          </button>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
/**
 * Gestion des élèves (super administrateur).
 *
 * L'annuaire est entièrement piloté par le serveur : filtres, pagination,
 * référentiels. La vue conserve la cohérence locale (listes déroulantes
 * dépendantes école → classe) et délègue l'autorisation au backend.
 *
 * La suppression est refusée côté serveur si l'élève possède un historique
 * de paiements : le bouton reste donc visible mais l'API renvoie une erreur
 * explicite dans ce cas.
 */
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, clearAuthSession, getStoredUser } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'
import { confirm } from '../composables/useConfirm'

const router = useRouter()
const user = ref(getStoredUser())
const ecoles = ref([])
const classes = ref([])
const parents = ref([])
const students = ref([])
const loading = ref(false)
const saving = ref(false)
const deletingId = ref(null)
const showForm = ref(false)
const editingId = ref(null)
const formPanel = ref(null)

const feedback = reactive({
  message: '',
  type: 'success',
})

const filters = reactive({
  search: '',
  ecole_id: '',
  classe_id: '',
  parent_id: '',
  per_page: 25,
})

const pagination = reactive({
  current_page: 1,
  last_page: 1,
  total: 0,
})

const form = reactive({
  nom: '',
  prenom: '',
  date_naissance: '',
  parent_id: '',
  ecole_id: '',
  classe_id: '',
})

const filterClasses = computed(() => {
  if (!filters.ecole_id) {
    return classes.value
  }

  return classes.value.filter(
    (classe) => String(classe.ecole_id) === String(filters.ecole_id),
  )
})

const formClasses = computed(() => {
  if (!form.ecole_id) {
    return []
  }

  return classes.value.filter(
    (classe) => String(classe.ecole_id) === String(form.ecole_id),
  )
})

const editingLabel = computed(() => {
  return [form.nom, form.prenom].filter(Boolean).join(' ') || 'Élève sélectionné'
})

function setFeedback(message, type = 'success') {
  feedback.message = message
  feedback.type = type
}

function extractError(err, fallback) {
  const validationErrors = err.response?.data?.errors
  return validationErrors
    ? Object.values(validationErrors).flat().join(' ')
    : err.response?.data?.message || fallback
}

function formatDateOnly(value) {
  if (!value) {
    return '—'
  }

  const date = new Date(String(value).slice(0, 10))

  if (Number.isNaN(date.getTime())) {
    return '—'
  }

  return new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(date)
}

function resetForm() {
  editingId.value = null
  form.nom = ''
  form.prenom = ''
  form.date_naissance = ''
  form.parent_id = ''
  form.ecole_id = ''
  form.classe_id = ''
}

function scrollToForm() {
  nextTick(() => {
    formPanel.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  })
}

function toggleCreateForm() {
  if (showForm.value) {
    closeForm()
    return
  }

  resetForm()
  showForm.value = true
  scrollToForm()
}

function closeForm() {
  showForm.value = false
  resetForm()
}

function onFilterEcoleChange() {
  if (!filters.ecole_id) {
    return
  }

  const classe = classes.value.find(
    (item) => String(item.id) === String(filters.classe_id),
  )

  if (!classe || String(classe.ecole_id) !== String(filters.ecole_id)) {
    filters.classe_id = ''
  }
}

function onFormEcoleChange() {
  const classe = classes.value.find(
    (item) => String(item.id) === String(form.classe_id),
  )

  if (!classe || String(classe.ecole_id) !== String(form.ecole_id)) {
    form.classe_id = ''
  }
}

function buildFilterParams() {
  return {
    search: filters.search || undefined,
    ecole_id: filters.ecole_id || undefined,
    classe_id: filters.classe_id || undefined,
    parent_id: filters.parent_id || undefined,
    per_page: filters.per_page,
  }
}

async function loadReferenceData() {
  const [ecolesResponse, classesResponse, parentsResponse] = await Promise.all([
    api.get('/superadmin/ecoles'),
    api.get('/superadmin/classes'),
    api.get('/superadmin/parents'),
  ])

  ecoles.value = ecolesResponse.data
  classes.value = classesResponse.data
  parents.value = parentsResponse.data
}

async function loadStudents(page = 1) {
  loading.value = true

  try {
    const { data } = await api.get('/superadmin/eleves', {
      params: {
        ...buildFilterParams(),
        page,
      },
    })

    students.value = data.data || []
    pagination.current_page = data.current_page || 1
    pagination.last_page = data.last_page || 1
    pagination.total = data.total || 0
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    setFeedback(extractError(err, 'Impossible de charger les élèves.'), 'error')
  } finally {
    loading.value = false
  }
}

function applyFilters() {
  setFeedback('')
  loadStudents(1)
}

function resetFilters() {
  filters.search = ''
  filters.ecole_id = ''
  filters.classe_id = ''
  filters.parent_id = ''
  filters.per_page = 25
  applyFilters()
}

function editStudent(student) {
  setFeedback('')
  editingId.value = student.id
  form.nom = student.nom || ''
  form.prenom = student.prenom || ''
  form.date_naissance = student.date_naissance ? String(student.date_naissance).slice(0, 10) : ''
  form.parent_id = String(student.parent_id)
  form.ecole_id = String(student.ecole_id)
  form.classe_id = String(student.classe_id)
  showForm.value = true
  scrollToForm()
}

async function saveStudent() {
  saving.value = true
  setFeedback('')

  const isEditing = Boolean(editingId.value)
  const payload = {
    nom: form.nom,
    prenom: form.prenom || null,
    date_naissance: form.date_naissance || null,
    parent_id: Number(form.parent_id),
    ecole_id: Number(form.ecole_id),
    classe_id: Number(form.classe_id),
  }

  try {
    if (isEditing) {
      await api.put(`/superadmin/eleves/${editingId.value}`, payload)
    } else {
      await api.post('/superadmin/eleves', payload)
    }

    const pageToLoad = isEditing ? pagination.current_page : 1
    closeForm()
    await loadStudents(pageToLoad)
    setFeedback(isEditing ? 'Élève mis à jour avec succès.' : 'Élève ajouté avec succès.')
  } catch (err) {
    setFeedback(
      extractError(
        err,
        isEditing ? "Impossible de modifier l'élève." : "Impossible d'ajouter l'élève.",
      ),
      'error',
    )
  } finally {
    saving.value = false
  }
}

async function deleteStudent(student) {
  if (Number(student.paiements_count || 0) > 0 || Number(student.factures_count || 0) > 0) {
    setFeedback(
      'Impossible de supprimer cet élève : un historique de paiements ou une facture y est associé.',
      'error',
    )
    return
  }

  const label = `${student.nom} ${student.prenom || ''}`.trim()
  const confirmed = await confirm({
    title: 'Supprimer un élève',
    message: `${label} sera définitivement supprimé.`,
    confirmLabel: 'Supprimer',
    cancelLabel: 'Annuler',
    tone: 'danger',
  })

  if (!confirmed) {
    return
  }

  deletingId.value = student.id
  setFeedback('')

  try {
    await api.delete(`/superadmin/eleves/${student.id}`)

    if (editingId.value === student.id) {
      closeForm()
    }

    const pageToLoad =
      students.value.length === 1 && pagination.current_page > 1
        ? pagination.current_page - 1
        : pagination.current_page

    await loadStudents(pageToLoad)
    setFeedback('Élève supprimé avec succès.')
  } catch (err) {
    setFeedback(extractError(err, "Impossible de supprimer l'élève."), 'error')
  } finally {
    deletingId.value = null
  }
}

async function logout() {
  try {
    await api.post('/logout')
  } catch {
    // Session déjà expirée.
  } finally {
    clearAuthSession()
    router.push('/login')
  }
}

onMounted(async () => {
  let referenceError = ''

  try {
    await loadReferenceData()
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    referenceError = extractError(
      err,
      'Impossible de charger les écoles, les classes et les parents.',
    )
  }

  await loadStudents(1)

  if (referenceError && !feedback.message) {
    setFeedback(referenceError, 'error')
  }
})
</script>

<style scoped>
/*
 * Page de gestion : fond ivoire dégradé et espace supérieur pour la barre
 * flottante.
 */
.students-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

.students-backdrop {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.students-shell > :not(.students-backdrop):not(.floating-appbar) {
  position: relative;
  z-index: 1;
}

.hero-card,
.panel,
.table-shell {
  background: rgba(255, 253, 248, 0.9);
  border: 1px solid rgba(16, 35, 63, 0.16);
  box-shadow: 0 22px 60px rgba(16, 35, 63, 0.08);
  backdrop-filter: blur(16px);
}

.hero-card {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 24px;
  padding: clamp(24px, 3vw, 34px);
  border-radius: 24px;
}

.eyebrow,
.mini-label {
  margin: 0 0 10px;
  text-transform: uppercase;
  letter-spacing: 0.14em;
  font-size: 0.76rem;
  font-weight: 700;
  color: var(--sp-gold-dark);
}

.hero-card h1,
.panel h2 {
  margin: 0;
  color: var(--sp-ink);
}

.hero-card h1 {
  font-size: clamp(2rem, 3vw, 3rem);
}

.hero-copy {
  max-width: 700px;
  margin: 12px 0 0;
  color: var(--sp-muted);
  line-height: 1.6;
}

.hero-actions {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 12px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border-radius: 999px;
  padding: 10px 14px;
  background: #f1e7d3;
  color: var(--sp-gold-dark);
  font-weight: 700;
  white-space: nowrap;
}

.feedback-banner {
  margin: 20px 0 0;
  border-radius: 14px;
  padding: 14px 18px;
  font-weight: 700;
}

.feedback-banner.success {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.feedback-banner.error {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.panel {
  min-width: 0;
  padding: clamp(18px, 2.2vw, 24px);
  border-radius: 20px;
}

.filter-panel,
.form-panel,
.table-panel {
  margin-top: 24px;
}

.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  margin-bottom: 18px;
}

.filters-grid {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr)) auto;
  gap: 14px;
  align-items: end;
}

.field-group {
  display: grid;
  gap: 8px;
  min-width: 0;
  color: var(--sp-muted);
  font-size: 0.86rem;
  font-weight: 700;
}

.field-group span {
  padding-left: 2px;
}

.search-field {
  min-width: 180px;
}

.filter-actions,
.form-actions,
.record-actions,
.pagination-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.form-actions {
  justify-content: flex-start;
}

.student-form {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
}

.full-span {
  grid-column: 1 / -1;
}

.inline-hint {
  margin: 14px 0 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
  line-height: 1.45;
}

.table-shell {
  overflow: auto;
  border-radius: 18px;
}

.table-shell table {
  width: 100%;
  border-collapse: collapse;
}

.table-shell th,
.table-shell td {
  padding: 16px 18px;
  text-align: left;
  border-bottom: 1px solid var(--sp-neutral-soft);
  vertical-align: middle;
}

.table-shell th {
  color: var(--sp-muted);
  font-size: 0.8rem;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  white-space: nowrap;
}

.table-shell tbody tr:last-child td {
  border-bottom: 0;
}

.table-shell th:last-child,
.table-shell td:last-child {
  text-align: right;
}

.table-subtext {
  display: block;
  margin-top: 4px;
  color: var(--sp-muted);
  font-size: 0.76rem;
  font-weight: 500;
}

.badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 34px;
  border-radius: 999px;
  padding: 6px 10px;
  font-size: 0.78rem;
  font-weight: 800;
}

.badge-soft {
  background: var(--sp-ivory-warm);
  color: var(--sp-gold-dark);
}

.pagination {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-top: 18px;
  color: var(--sp-muted);
  font-size: 0.9rem;
}

.empty-state {
  margin: 18px 0 0;
  padding: 18px;
  border-radius: 14px;
  background: var(--sp-ivory-soft);
  color: var(--sp-muted);
  text-align: center;
}

input,
select,
button {
  font: inherit;
}

input,
select {
  width: 100%;
  border: 1px solid #ded5c5;
  border-radius: 12px;
  padding: 14px 16px;
  background: rgba(255, 253, 248, 0.96);
  color: var(--sp-ink);
}

input:focus,
select:focus {
  outline: 2px solid rgba(198, 161, 91, 0.2);
  border-color: var(--sp-gold);
}

button {
  border: none;
  border-radius: 12px;
  padding: 12px 16px;
  font-weight: 700;
  cursor: pointer;
}

.primary-button {
  background: linear-gradient(135deg, var(--sp-gold-dark), var(--sp-navy));
  color: white;
}

.secondary-button {
  background: linear-gradient(135deg, var(--sp-ink), var(--sp-muted));
  color: white;
}

.ghost-button {
  background: var(--sp-neutral-soft);
  color: var(--sp-ink);
}

.danger-button {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.compact-button {
  padding: 9px 12px;
  border-radius: 12px;
  font-size: 0.82rem;
}

button:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

button:focus-visible,
input:focus-visible,
select:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.3);
  outline-offset: 2px;
}

@media (max-width: 1180px) {
  .filters-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .filter-actions {
    grid-column: span 3;
  }

  .student-form {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 760px) {
  .students-shell {
    padding: 132px 14px 28px;
  }

  .hero-card,
  .panel-head,
  .pagination {
    flex-direction: column;
    align-items: flex-start;
  }

  .hero-actions {
    width: 100%;
    align-items: flex-start;
  }

  .filters-grid,
  .student-form {
    grid-template-columns: 1fr;
  }

  .filter-actions {
    grid-column: auto;
  }

  .pagination-actions {
    width: 100%;
  }
}
/* ===== Thème Héritage académique ===== */
.hero-card h1,
.panel h2,
.stat-card strong,
.fees-total strong,
.year-title strong {
  font-family: var(--sp-font-display);
  font-weight: 600;
  letter-spacing: -0.015em;
}

.hero-card h1 {
  font-size: clamp(2.1rem, 3vw, 3rem);
  line-height: 1.08;
}

.panel h2 {
  font-size: clamp(1.3rem, 1.6vw, 1.55rem);
  line-height: 1.2;
}

.eyebrow,
.mini-label,
.stat-label {
  color: var(--sp-gold-dark);
  letter-spacing: 0.18em;
}

.hero-card,
.panel,
.stat-card {
  backdrop-filter: none;
  -webkit-backdrop-filter: none;
}

.hero-card {
  background:
    radial-gradient(circle at 92% 8%, rgba(198, 161, 91, 0.16), transparent 34%),
    linear-gradient(135deg, var(--sp-paper) 0%, #fbf6ec 70%, #f7f0e4 100%);
}

.panel {
  background: linear-gradient(180deg, var(--sp-paper) 0%, var(--sp-ivory-soft) 100%);
}

.stat-card.teal,
.stat-card.violet {
  background:
    radial-gradient(circle at 92% 10%, rgba(198, 161, 91, 0.14), transparent 40%),
    linear-gradient(160deg, var(--sp-paper) 0%, var(--sp-ivory-soft) 100%);
}

.stat-card.blue {
  background:
    radial-gradient(circle at 92% 10%, rgba(16, 35, 63, 0.09), transparent 40%),
    linear-gradient(160deg, var(--sp-paper) 0%, #f6f1e7 100%);
}

.stat-card.gold {
  background:
    radial-gradient(circle at 92% 10%, rgba(198, 161, 91, 0.2), transparent 40%),
    linear-gradient(160deg, var(--sp-paper) 0%, #faf3e4 100%);
}

.stat-card.dark {
  background:
    radial-gradient(circle at 92% 12%, rgba(198, 161, 91, 0.2), transparent 40%),
    linear-gradient(135deg, var(--sp-navy), var(--sp-navy-soft));
}

.identity-chip,
.chip,
.badge-soft {
  border: 1px solid rgba(198, 161, 91, 0.26);
  background: #f6efdf;
  color: #6d5426;
}

.badge-dark {
  border: 1px solid rgba(198, 161, 91, 0.45);
  background: var(--sp-navy);
  color: #f2e4c4;
}

.record-card,
.payment-row,
.student-card,
.fee-child-card,
.fee-line,
.breakdown-row,
.year-card,
.table-shell {
  border-color: rgba(16, 35, 63, 0.12);
  background: var(--sp-paper);
}

.student-toolbar,
.list-toolbar,
.list-pagination,
.fees-toolbar {
  border-color: rgba(198, 161, 91, 0.24);
  background: linear-gradient(145deg, var(--sp-ivory-soft), var(--sp-ivory));
}

.profile-security,
.filter-panel {
  border-color: rgba(198, 161, 91, 0.2);
  background: var(--sp-ivory-soft);
}

.table-shell th {
  border-bottom: 1px solid rgba(198, 161, 91, 0.3);
  background: rgba(247, 242, 232, 0.85);
  color: var(--sp-gold-dark);
}

.table-shell tbody tr:hover {
  background: rgba(198, 161, 91, 0.08);
}

.school-code {
  border-color: rgba(16, 35, 63, 0.12);
  background: var(--sp-ivory-warm);
  color: var(--sp-navy);
}

.empty-state {
  background: var(--sp-ivory-soft);
  color: var(--sp-muted);
}

.inline-hint,
.field-hint,
.table-subtext,
.record-card p,
.payment-row p,
.fee-child-head p,
.fee-line small,
.year-card p,
.year-card small,
.breakdown-row p {
  color: var(--sp-muted);
}

input,
select,
textarea {
  border-color: var(--sp-line);
  background: var(--sp-paper);
  color: var(--sp-ink);
}

input:focus,
select:focus,
textarea:focus {
  border-color: var(--sp-gold);
  outline: 3px solid rgba(198, 161, 91, 0.2);
}

.primary-button {
  border: 1px solid rgba(198, 161, 91, 0.75);
  background: var(--sp-navy);
  box-shadow: 0 10px 24px rgba(16, 35, 63, 0.18);
  color: var(--sp-paper);
}

.primary-button:hover:not(:disabled) {
  background: var(--sp-navy-soft);
  box-shadow: 0 14px 30px rgba(16, 35, 63, 0.24);
}

.secondary-button {
  border: 1px solid rgba(16, 35, 63, 0.22);
  background: var(--sp-paper);
  box-shadow: 0 6px 16px rgba(16, 35, 63, 0.07);
  color: var(--sp-navy);
}

.secondary-button:hover:not(:disabled) {
  border-color: rgba(198, 161, 91, 0.6);
  background: var(--sp-ivory);
}

.ghost-button {
  border: 1px solid rgba(16, 35, 63, 0.14);
  background: var(--sp-ivory-warm);
  color: var(--sp-navy);
}

.ghost-button:hover:not(:disabled) {
  background: #ece4d5;
}

.danger-button {
  border: 1px solid rgba(179, 58, 43, 0.18);
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.danger-button:hover:not(:disabled) {
  background: #f6d3ce;
}

.status-chip.valide,
.status-chip.payee,
.status-chip.soldee {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.status-chip.en_attente,
.status-chip.partielle,
.status-chip.proche {
  background: #f7ecd5;
  color: var(--sp-gold-dark);
}

.status-chip.echoue,
.status-chip.impayee,
.status-chip.en_retard {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.status-chip.neutral,
.status-chip.non_facturee,
.status-chip.sans_echeance {
  background: var(--sp-neutral-soft);
  color: var(--sp-muted);
}

.status-chip.a_venir {
  background: var(--sp-ivory-warm);
  color: var(--sp-gold-dark);
}

</style>
