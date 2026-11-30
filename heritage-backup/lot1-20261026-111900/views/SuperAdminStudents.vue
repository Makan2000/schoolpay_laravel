<template>
  <div class="students-shell">
    <div class="students-backdrop"></div>

    <DashboardAppBar
      :user="user"
      status="Administrateur connecté"
      home-path="/superadmin"
      @logout="logout"
    />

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
        <button type="button" class="secondary-button" @click="router.push('/superadmin')">
          Retour au dashboard
        </button>
        <button type="button" class="primary-button" @click="toggleCreateForm">
          {{ showForm ? 'Fermer le formulaire' : 'Ajouter un élève' }}
        </button>
      </div>
    </header>

    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]" aria-live="polite">
      {{ feedback.message }}
    </p>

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
          <button type="submit" class="primary-button" :disabled="loading">Filtrer</button>
          <button type="button" class="ghost-button" @click="resetFilters">Réinitialiser</button>
        </div>
      </form>
    </section>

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
          <button type="submit" class="primary-button" :disabled="saving">
            {{ saving ? 'Traitement...' : editingId ? 'Mettre à jour' : 'Ajouter l’élève' }}
          </button>
          <button type="button" class="ghost-button" @click="closeForm">Annuler</button>
        </div>
      </form>
    </section>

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
                  <button type="button" class="ghost-button compact-button" @click="editStudent(student)">
                    Modifier
                  </button>
                  <button
                    type="button"
                    class="danger-button compact-button"
                    :disabled="Number(student.paiements_count || 0) > 0 || Number(student.factures_count || 0) > 0 || deletingId === student.id"
                    :title="
                      Number(student.paiements_count || 0) > 0 || Number(student.factures_count || 0) > 0
                        ? 'Suppression impossible : un historique de paiements ou une facture est associé à cet élève.'
                        : 'Supprimer cet élève'
                    "
                    @click="deleteStudent(student)"
                  >
                    {{ deletingId === student.id ? 'Suppression...' : 'Supprimer' }}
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
            class="ghost-button"
            :disabled="loading || pagination.current_page <= 1"
            @click="loadStudents(pagination.current_page - 1)"
          >
            Précédent
          </button>
          <button
            type="button"
            class="ghost-button"
            :disabled="loading || pagination.current_page >= pagination.last_page"
            @click="loadStudents(pagination.current_page + 1)"
          >
            Suivant
          </button>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, clearAuthSession, getStoredUser } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'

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
  const confirmed = window.confirm(`Voulez-vous vraiment supprimer ${label} ?`)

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
.students-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, #fbf8f1 0%, #fbf8f1 48%, #f4efe5 100%);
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
  color: #8a6a2f;
}

.hero-card h1,
.panel h2 {
  margin: 0;
  color: #14233b;
}

.hero-card h1 {
  font-size: clamp(2rem, 3vw, 3rem);
}

.hero-copy {
  max-width: 700px;
  margin: 12px 0 0;
  color: #5d564b;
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
  color: #8a6a2f;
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
  background: #e7f1ea;
  color: #1f6f5c;
}

.feedback-banner.error {
  background: #fdecea;
  color: #b33a2b;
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
  color: #5d564b;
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
  color: #746b5d;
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
  border-bottom: 1px solid #e7e0d4;
  vertical-align: middle;
}

.table-shell th {
  color: #5d564b;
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
  color: #746b5d;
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
  background: #f3eee4;
  color: #8a6a2f;
}

.pagination {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-top: 18px;
  color: #5d564b;
  font-size: 0.9rem;
}

.empty-state {
  margin: 18px 0 0;
  padding: 18px;
  border-radius: 14px;
  background: #fbf8f1;
  color: #746b5d;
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
  color: #14233b;
}

input:focus,
select:focus {
  outline: 2px solid rgba(198, 161, 91, 0.2);
  border-color: #c6a15b;
}

button {
  border: none;
  border-radius: 12px;
  padding: 12px 16px;
  font-weight: 700;
  cursor: pointer;
}

.primary-button {
  background: linear-gradient(135deg, #8a6a2f, #10233f);
  color: white;
}

.secondary-button {
  background: linear-gradient(135deg, #14233b, #5d564b);
  color: white;
}

.ghost-button {
  background: #e7e0d4;
  color: #14233b;
}

.danger-button {
  background: #fdecea;
  color: #b33a2b;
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
    linear-gradient(135deg, #fffdf8 0%, #fbf6ec 70%, #f7f0e4 100%);
}

.panel {
  background: linear-gradient(180deg, #fffdf8 0%, #fbf8f1 100%);
}

.stat-card.teal,
.stat-card.violet {
  background:
    radial-gradient(circle at 92% 10%, rgba(198, 161, 91, 0.14), transparent 40%),
    linear-gradient(160deg, #fffdf8 0%, #fbf8f1 100%);
}

.stat-card.blue {
  background:
    radial-gradient(circle at 92% 10%, rgba(16, 35, 63, 0.09), transparent 40%),
    linear-gradient(160deg, #fffdf8 0%, #f6f1e7 100%);
}

.stat-card.gold {
  background:
    radial-gradient(circle at 92% 10%, rgba(198, 161, 91, 0.2), transparent 40%),
    linear-gradient(160deg, #fffdf8 0%, #faf3e4 100%);
}

.stat-card.dark {
  background:
    radial-gradient(circle at 92% 12%, rgba(198, 161, 91, 0.2), transparent 40%),
    linear-gradient(135deg, #10233f, #1b3558);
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
  background: #10233f;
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
  background: #fffdf8;
}

.student-toolbar,
.list-toolbar,
.list-pagination,
.fees-toolbar {
  border-color: rgba(198, 161, 91, 0.24);
  background: linear-gradient(145deg, #fbf8f1, #f7f2e8);
}

.profile-security,
.filter-panel {
  border-color: rgba(198, 161, 91, 0.2);
  background: #fbf8f1;
}

.table-shell th {
  border-bottom: 1px solid rgba(198, 161, 91, 0.3);
  background: rgba(247, 242, 232, 0.85);
  color: #8a6a2f;
}

.table-shell tbody tr:hover {
  background: rgba(198, 161, 91, 0.08);
}

.school-code {
  border-color: rgba(16, 35, 63, 0.12);
  background: #f3eee4;
  color: #10233f;
}

.empty-state {
  background: #fbf8f1;
  color: #746b5d;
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
  background: #10233f;
  box-shadow: 0 10px 24px rgba(16, 35, 63, 0.18);
  color: #fffdf8;
}

.primary-button:hover:not(:disabled) {
  background: #1b3558;
  box-shadow: 0 14px 30px rgba(16, 35, 63, 0.24);
}

.secondary-button {
  border: 1px solid rgba(16, 35, 63, 0.22);
  background: #fffdf8;
  box-shadow: 0 6px 16px rgba(16, 35, 63, 0.07);
  color: #10233f;
}

.secondary-button:hover:not(:disabled) {
  border-color: rgba(198, 161, 91, 0.6);
  background: #f7f2e8;
}

.ghost-button {
  border: 1px solid rgba(16, 35, 63, 0.14);
  background: #f3eee4;
  color: #10233f;
}

.ghost-button:hover:not(:disabled) {
  background: #ece4d5;
}

.danger-button {
  border: 1px solid rgba(179, 58, 43, 0.18);
  background: #fdecea;
  color: #b33a2b;
}

.danger-button:hover:not(:disabled) {
  background: #f6d3ce;
}

.status-chip.valide,
.status-chip.payee,
.status-chip.soldee {
  background: #e7f1ea;
  color: #1f6f5c;
}

.status-chip.en_attente,
.status-chip.partielle,
.status-chip.proche {
  background: #f7ecd5;
  color: #8a6a2f;
}

.status-chip.echoue,
.status-chip.impayee,
.status-chip.en_retard {
  background: #fdecea;
  color: #b33a2b;
}

.status-chip.neutral,
.status-chip.non_facturee,
.status-chip.sans_echeance {
  background: #e7e0d4;
  color: #5d564b;
}

.status-chip.a_venir {
  background: #f3eee4;
  color: #8a6a2f;
}

</style>
