<template>
  <!--
    Années scolaires & frais (super administrateur).

    Définition des années scolaires et des barèmes applicables par école et
    par classe. Ces barèmes préparent les échéances, les soldes et les
    factures sans activer les paiements réels.
  -->
  <div class="fees-shell">
    <!-- Fond décoratif : grille estompée, sans interaction. -->
    <div class="fees-backdrop"></div>

    <!-- Barre de navigation de l'espace administrateur. -->
    <DashboardAppBar
      :user="user"
      status="Administrateur connecté"
      home-path="/superadmin"
      @logout="logout"
    />

    <!-- En-tête : retour au tableau de bord et création d'année. -->
    <header class="hero-card">
      <div>
        <p class="eyebrow">SCOLARITÉ & ÉCHÉANCES</p>
        <h1>Années & frais</h1>
        <p class="hero-copy">
          Définissez les années scolaires et les barèmes applicables par école et par classe.
          Ces barèmes préparent les échéances, les soldes et les factures sans activer les paiements réels.
        </p>
      </div>

      <div class="hero-actions">
        <button type="button" class="secondary-button icon-button" @click="router.push('/superadmin')" title="Retour au dashboard" aria-label="Retour au dashboard">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour au dashboard</span>
        </button>
        <button type="button" class="primary-button icon-button" @click="toggleYearForm" title="Ajouter une année" aria-label="Ajouter une année">
          <AppIcon v-if="showYearForm" name="x" />
          <AppIcon v-else name="calendar-plus" />
          <span class="btn-label">{{ showYearForm ? 'Fermer le formulaire' : 'Ajouter une année' }}</span>
        </button>
      </div>
    </header>

    <!-- Bandeau de retour (succès ou erreur). -->
    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]" aria-live="polite">
      {{ feedback.message }}
    </p>

    <section class="stats-grid" aria-label="Résumé des années et frais">
      <article class="stat-card teal">
        <span class="stat-label">Années scolaires</span>
        <strong>{{ years.length }}</strong>
        <p>Calendriers enregistrés</p>
      </article>

      <article class="stat-card blue">
        <span class="stat-label">Année active</span>
        <strong>{{ activeYear?.nom || 'Non définie' }}</strong>
        <p>{{ activeYearPeriod }}</p>
      </article>

      <article class="stat-card gold">
        <span class="stat-label">Barèmes filtrés</span>
        <strong>{{ pagination.total }}</strong>
        <p>Frais correspondant aux filtres</p>
      </article>

      <article class="stat-card dark">
        <span class="stat-label">Montant filtré</span>
        <strong>{{ formatCurrency(resume.montant_total) }}</strong>
        <p>Somme des barèmes affichés</p>
      </article>
    </section>

    <section class="panel years-panel" aria-labelledby="years-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">CALENDRIER</p>
          <h2 id="years-title">Années scolaires</h2>
        </div>
        <div class="head-actions">
          <span class="chip">{{ years.length }}</span>
          <button type="button" class="primary-button icon-button" @click="toggleYearForm" title="Ajouter une année" aria-label="Ajouter une année">
            <AppIcon v-if="showYearForm" name="x" />
            <AppIcon v-else name="calendar-plus" />
            <span class="btn-label">{{ showYearForm ? 'Fermer' : 'Ajouter une année' }}</span>
          </button>
        </div>
      </div>

      <transition name="fade-slide">
        <form v-if="showYearForm" ref="yearFormPanel" class="year-form" @submit.prevent="saveYear">
          <label class="field-group">
            <span>Libellé</span>
            <input
              v-model.trim="yearForm.nom"
              type="text"
              placeholder="Ex. 2026-2027"
              maxlength="50"
              required
            />
          </label>

          <label class="field-group">
            <span>Date de début</span>
            <input v-model="yearForm.date_debut" type="date" required />
          </label>

          <label class="field-group">
            <span>Date de fin</span>
            <input v-model="yearForm.date_fin" type="date" required />
          </label>

          <div class="form-actions full-span">
            <button type="submit" class="primary-button icon-button" :disabled="savingYear" title="Ajouter l’année" aria-label="Ajouter l’année">
              <AppIcon v-if="savingYear" name="loader" class="is-spinning" />
              <AppIcon v-else-if="editingYearId" name="save" />
              <AppIcon v-else name="calendar-plus" />
              <span class="btn-label">{{ savingYear ? 'Traitement...' : editingYearId ? 'Mettre à jour' : 'Ajouter l’année' }}</span>
            </button>
            <button type="button" class="ghost-button icon-button" @click="closeYearForm" title="Annuler" aria-label="Annuler">
              <AppIcon name="x" />
              <span class="btn-label">Annuler</span>
            </button>
          </div>

          <p class="inline-hint full-span">
            Une seule année peut être active. La première année créée est activée automatiquement ;
            les périodes ne peuvent pas se chevaucher.
          </p>
        </form>
      </transition>

      <div class="list-toolbar">
        <input
          v-model.trim="yearSearch"
          type="search"
          placeholder="Rechercher une année..."
          aria-label="Rechercher une année scolaire"
        />
        <span class="chip">{{ filteredYears.length }} affichée(s)</span>
      </div>

      <p v-if="loadingYears" class="empty-state">Chargement des années scolaires...</p>

      <div v-else-if="filteredYears.length" class="year-list">
        <article
          v-for="year in filteredYears"
          :key="year.id"
          class="year-card"
          :class="{ 'is-active': year.active }"
        >
          <div>
            <div class="year-title">
              <strong>{{ year.nom }}</strong>
              <span v-if="year.active" class="badge badge-active">Année active</span>
            </div>
            <p>
              Du {{ formatDateOnly(year.date_debut) }} au {{ formatDateOnly(year.date_fin) }}
            </p>
            <small>
              {{ Number(year.frais_scolaires_count || 0) }} barème(s) associé(s)
              · {{ Number(year.factures_count || 0) }} facture(s)
            </small>
          </div>

          <div class="record-actions">
            <button type="button" class="ghost-button compact-button icon-button" @click="editYear(year)" title="Modifier" aria-label="Modifier">
              <AppIcon name="pencil" />
              <span class="btn-label">Modifier</span>
            </button>
            <button
              v-if="!year.active"
              type="button"
              class="primary-button compact-button icon-button"
              :disabled="activatingYearId === year.id"
              @click="activateYear(year)"
              title="Activer" aria-label="Activer">
              <AppIcon v-if="activatingYearId === year.id" name="loader" class="is-spinning" />
              <AppIcon v-else name="check-circle" />
              <span class="btn-label">{{ activatingYearId === year.id ? 'Activation...' : 'Activer' }}</span>
            </button>
            <button
              type="button"
              class="danger-button compact-button icon-button"
              :disabled="deletingYearId === year.id"
              @click="deleteYear(year)"
              title="Supprimer" aria-label="Supprimer">
              <AppIcon v-if="deletingYearId === year.id" name="loader" class="is-spinning" />
              <AppIcon v-else name="trash" />
              <span class="btn-label">{{ deletingYearId === year.id ? 'Suppression...' : 'Supprimer' }}</span>
            </button>
          </div>
        </article>
      </div>

      <p v-else class="empty-state">
        {{ years.length ? 'Aucune année ne correspond à la recherche.' : 'Aucune année scolaire enregistrée.' }}
      </p>
    </section>

    <section class="panel fees-panel" aria-labelledby="fees-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">BARÈMES</p>
          <h2 id="fees-title">Frais scolaires</h2>
        </div>
        <div class="head-actions">
          <span class="chip">{{ pagination.total }} barème(s)</span>
          <button type="button" class="primary-button icon-button" @click="toggleFeeForm" title="Ajouter un frais" aria-label="Ajouter un frais">
            <AppIcon v-if="showFeeForm" name="x" />
            <AppIcon v-else name="banknote-plus" />
            <span class="btn-label">{{ showFeeForm ? 'Fermer' : 'Ajouter un frais' }}</span>
          </button>
        </div>
      </div>

      <transition name="fade-slide">
        <form v-if="showFeeForm" ref="feeFormPanel" class="fee-form" @submit.prevent="saveFee">
          <label class="field-group">
            <span>Année scolaire</span>
            <select v-model="feeForm.annee_scolaire_id" required>
              <option value="">Choisir une année</option>
              <option v-for="year in years" :key="year.id" :value="String(year.id)">
                {{ year.nom }}{{ year.active ? ' (active)' : '' }}
              </option>
            </select>
          </label>

          <label class="field-group">
            <span>École</span>
            <select v-model="feeForm.ecole_id" required @change="onFeeEcoleChange">
              <option value="">Choisir une école</option>
              <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
                {{ ecole.nom }}
              </option>
            </select>
          </label>

          <label class="field-group">
            <span>Classe</span>
            <select v-model="feeForm.classe_id" required :disabled="!feeForm.ecole_id">
              <option value="">Choisir une classe</option>
              <option v-for="classe in formClasses" :key="classe.id" :value="String(classe.id)">
                {{ classe.nom }}
              </option>
            </select>
          </label>

          <label class="field-group">
            <span>Libellé</span>
            <input
              v-model.trim="feeForm.libelle"
              type="text"
              placeholder="Ex. Frais de scolarité"
              maxlength="255"
              required
            />
          </label>

          <label class="field-group">
            <span>Montant (XOF)</span>
            <input
              v-model.number="feeForm.montant"
              type="number"
              min="100"
              step="100"
              placeholder="150000"
              required
            />
          </label>

          <label class="field-group">
            <span>Échéance</span>
            <input v-model="feeForm.date_echeance" type="date" />
          </label>

          <p class="inline-hint full-span">
            Le libellé doit être unique pour une année, une école et une classe.
            L’échéance doit rester comprise dans la période de l’année sélectionnée.
          </p>

          <div class="form-actions full-span">
            <button type="submit" class="primary-button icon-button" :disabled="savingFee" title="Ajouter le frais" aria-label="Ajouter le frais">
              <AppIcon v-if="savingFee" name="loader" class="is-spinning" />
              <AppIcon v-else-if="editingFeeId" name="save" />
              <AppIcon v-else name="banknote-plus" />
              <span class="btn-label">{{ savingFee ? 'Traitement...' : editingFeeId ? 'Mettre à jour' : 'Ajouter le frais' }}</span>
            </button>
            <button type="button" class="ghost-button icon-button" @click="closeFeeForm" title="Annuler" aria-label="Annuler">
              <AppIcon name="x" />
              <span class="btn-label">Annuler</span>
            </button>
          </div>
        </form>
      </transition>

      <form class="filters-grid" @submit.prevent="applyFilters">
        <label class="field-group search-field">
          <span>Recherche</span>
          <input
            v-model.trim="filters.search"
            type="search"
            placeholder="Libellé, année, école, classe..."
          />
        </label>

        <label class="field-group">
          <span>Année</span>
          <select v-model="filters.annee_scolaire_id" @change="applyFilters">
            <option value="">Toutes les années</option>
            <option v-for="year in years" :key="year.id" :value="String(year.id)">
              {{ year.nom }}
            </option>
          </select>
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
          <span>Par page</span>
          <select v-model.number="filters.per_page" @change="applyFilters">
            <option :value="10">10</option>
            <option :value="25">25</option>
            <option :value="50">50</option>
            <option :value="100">100</option>
          </select>
        </label>

        <div class="filter-actions">
          <button type="submit" class="primary-button icon-button" :disabled="loadingFees" title="Filtrer" aria-label="Filtrer">
            <AppIcon name="filter" />
            <span class="btn-label">Filtrer</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="resetFilters" title="Réinitialiser" aria-label="Réinitialiser">
            <AppIcon name="rotate-ccw" />
            <span class="btn-label">Réinitialiser</span>
          </button>
        </div>
      </form>

      <p v-if="loadingFees" class="empty-state">Chargement des barèmes...</p>

      <div v-else-if="frais.length" class="table-shell">
        <table>
          <thead>
            <tr>
              <th>Frais</th>
              <th>Année</th>
              <th>École</th>
              <th>Classe</th>
              <th>Montant</th>
              <th>Échéance</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in frais" :key="item.id">
              <td>
                <strong>{{ item.libelle }}</strong>
              </td>
              <td>{{ item.annee_scolaire?.nom || 'Année inconnue' }}</td>
              <td>{{ item.ecole?.nom || 'École inconnue' }}</td>
              <td>{{ item.classe?.nom || 'Classe inconnue' }}</td>
              <td>{{ formatCurrency(item.montant) }}</td>
              <td>
                {{ item.date_echeance ? formatDateOnly(item.date_echeance) : 'Non définie' }}
                <small
                  v-if="item.date_echeance"
                  class="table-subtext"
                >
                  <span class="status-chip" :class="deadlineStatus(item.date_echeance).cssClass">
                    {{ deadlineStatus(item.date_echeance).label }}
                  </span>
                </small>
              </td>
              <td>
                <div class="record-actions">
                  <button type="button" class="ghost-button compact-button icon-button" @click="editFee(item)" title="Modifier" aria-label="Modifier">
                    <AppIcon name="pencil" />
                    <span class="btn-label">Modifier</span>
                  </button>
                  <button
                    type="button"
                    class="danger-button compact-button icon-button"
                    :disabled="deletingFeeId === item.id"
                    @click="deleteFee(item)"
                    title="Supprimer" aria-label="Supprimer">
                    <AppIcon v-if="deletingFeeId === item.id" name="loader" class="is-spinning" />
                    <AppIcon v-else name="trash" />
                    <span class="btn-label">{{ deletingFeeId === item.id ? 'Suppression...' : 'Supprimer' }}</span>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p v-else class="empty-state">
        Aucun barème ne correspond aux filtres sélectionnés.
      </p>

      <div v-if="pagination.total > 0" class="pagination">
        <span>
          Page {{ pagination.current_page }} sur {{ pagination.last_page }} ·
          {{ pagination.total }} barème(s) · {{ formatCurrency(resume.montant_total) }}
        </span>
        <div class="pagination-actions">
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loadingFees || pagination.current_page <= 1"
            @click="loadFees(pagination.current_page - 1)"
            title="Précédent" aria-label="Précédent">
            <AppIcon name="arrow-left" />
            <span class="btn-label">Précédent</span>
          </button>
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loadingFees || pagination.current_page >= pagination.last_page"
            @click="loadFees(pagination.current_page + 1)"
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
 * Années scolaires & frais (super administrateur).
 *
 * Gestion des années scolaires et des barèmes par école / classe. Les
 * référentiels sont chargés en parallèle ; une erreur de référentiel n'empêche
 * pas le chargement des années déjà enregistrées.
 */
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, clearAuthSession, getStoredUser } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'
import { confirm } from '../composables/useConfirm'

const router = useRouter()
const user = ref(getStoredUser())
const years = ref([])
const ecoles = ref([])
const classes = ref([])
const frais = ref([])
const loadingYears = ref(false)
const loadingFees = ref(false)
const savingYear = ref(false)
const savingFee = ref(false)
const activatingYearId = ref(null)
const deletingYearId = ref(null)
const deletingFeeId = ref(null)
const showYearForm = ref(false)
const showFeeForm = ref(false)
const editingYearId = ref(null)
const editingFeeId = ref(null)
const yearFormPanel = ref(null)
const feeFormPanel = ref(null)
const yearSearch = ref('')

const feedback = reactive({
  message: '',
  type: 'success',
})

const yearForm = reactive({
  nom: '',
  date_debut: '',
  date_fin: '',
})

const feeForm = reactive({
  annee_scolaire_id: '',
  ecole_id: '',
  classe_id: '',
  libelle: '',
  montant: '',
  date_echeance: '',
})

const filters = reactive({
  search: '',
  annee_scolaire_id: '',
  ecole_id: '',
  classe_id: '',
  per_page: 25,
})

const pagination = reactive({
  current_page: 1,
  last_page: 1,
  total: 0,
})

const resume = reactive({
  nombre_frais: 0,
  montant_total: 0,
})

const activeYear = computed(() => years.value.find((year) => year.active) || null)

const activeYearPeriod = computed(() => {
  if (!activeYear.value) {
    return 'Aucune période active'
  }

  return `Du ${formatDateOnly(activeYear.value.date_debut)} au ${formatDateOnly(activeYear.value.date_fin)}`
})

const filteredYears = computed(() => {
  const search = yearSearch.value.toLowerCase()

  if (!search) {
    return years.value
  }

  return years.value.filter((year) => String(year.nom).toLowerCase().includes(search))
})

const formClasses = computed(() => {
  if (!feeForm.ecole_id) {
    return []
  }

  return classes.value.filter(
    (classe) => String(classe.ecole_id) === String(feeForm.ecole_id),
  )
})

const filterClasses = computed(() => {
  if (!filters.ecole_id) {
    return classes.value
  }

  return classes.value.filter(
    (classe) => String(classe.ecole_id) === String(filters.ecole_id),
  )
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

function formatCurrency(value) {
  return new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: 'XOF',
    maximumFractionDigits: 0,
  }).format(Number(value || 0))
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

function deadlineStatus(value) {
  if (!value) {
    return { label: 'Sans échéance', cssClass: 'neutral' }
  }

  const parts = String(value).slice(0, 10).split('-').map(Number)
  const due = new Date(parts[0], parts[1] - 1, parts[2])
  const today = new Date()
  today.setHours(0, 0, 0, 0)

  const days = Math.round((due.getTime() - today.getTime()) / 86400000)

  if (days < 0) {
    return { label: 'En retard', cssClass: 'echoue' }
  }

  if (days <= 7) {
    return { label: 'Échéance proche', cssClass: 'en_attente' }
  }

  return { label: 'À venir', cssClass: 'valide' }
}

function scrollTo(refName) {
  nextTick(() => {
    refName.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  })
}

function resetYearForm() {
  editingYearId.value = null
  yearForm.nom = ''
  yearForm.date_debut = ''
  yearForm.date_fin = ''
}

function toggleYearForm() {
  if (showYearForm.value) {
    closeYearForm()
    return
  }

  resetYearForm()
  showYearForm.value = true
  scrollTo(yearFormPanel)
}

function closeYearForm() {
  showYearForm.value = false
  resetYearForm()
}

function resetFeeForm() {
  editingFeeId.value = null
  feeForm.annee_scolaire_id = String(activeYear.value?.id || years.value[0]?.id || '')
  feeForm.ecole_id = ''
  feeForm.classe_id = ''
  feeForm.libelle = ''
  feeForm.montant = ''
  feeForm.date_echeance = ''
}

function toggleFeeForm() {
  if (showFeeForm.value) {
    closeFeeForm()
    return
  }

  resetFeeForm()
  showFeeForm.value = true
  scrollTo(feeFormPanel)
}

function closeFeeForm() {
  showFeeForm.value = false
  resetFeeForm()
}

function onFeeEcoleChange() {
  feeForm.classe_id = ''
}

function onFilterEcoleChange() {
  const classe = classes.value.find(
    (item) => String(item.id) === String(filters.classe_id),
  )

  if (!classe || String(classe.ecole_id) !== String(filters.ecole_id)) {
    filters.classe_id = ''
  }

  applyFilters()
}

function buildFilterParams() {
  return {
    search: filters.search || undefined,
    annee_scolaire_id: filters.annee_scolaire_id || undefined,
    ecole_id: filters.ecole_id || undefined,
    classe_id: filters.classe_id || undefined,
    per_page: filters.per_page,
  }
}

function syncFeeFormYear() {
  const yearStillExists = years.value.some(
    (year) => String(year.id) === String(feeForm.annee_scolaire_id),
  )

  if (!yearStillExists) {
    feeForm.annee_scolaire_id = String(activeYear.value?.id || years.value[0]?.id || '')
  }

  const filterYearStillExists = !filters.annee_scolaire_id || years.value.some(
    (year) => String(year.id) === String(filters.annee_scolaire_id),
  )

  if (!filterYearStillExists) {
    filters.annee_scolaire_id = ''
  }
}

async function loadYears() {
  loadingYears.value = true

  try {
    const { data } = await api.get('/superadmin/annees-scolaires?all=1')
    years.value = Array.isArray(data) ? data : data.data || []
    syncFeeFormYear()
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    setFeedback(extractError(err, 'Impossible de charger les années scolaires.'), 'error')
  } finally {
    loadingYears.value = false
  }
}

async function loadReferenceData() {
  const [ecolesResponse, classesResponse] = await Promise.all([
    api.get('/superadmin/ecoles?all=1'),
    api.get('/superadmin/classes?all=1'),
  ])

  ecoles.value = ecolesResponse.data
  classes.value = classesResponse.data
}

async function loadFees(page = 1) {
  loadingFees.value = true

  try {
    const { data } = await api.get('/superadmin/frais-scolaires', {
      params: {
        ...buildFilterParams(),
        page,
      },
    })

    const rows = Array.isArray(data) ? data : data.data || []

    if (!Array.isArray(data) && rows.length === 0 && page > 1) {
      return loadFees(page - 1)
    }

    frais.value = rows

    if (Array.isArray(data)) {
      pagination.current_page = 1
      pagination.last_page = 1
      pagination.total = rows.length
      resume.nombre_frais = rows.length
      resume.montant_total = rows.reduce((sum, item) => sum + Number(item.montant || 0), 0)
      return
    }

    pagination.current_page = Number(data.current_page || page)
    pagination.last_page = Number(data.last_page || 1)
    pagination.total = Number(data.total || 0)
    resume.nombre_frais = Number(data.resume?.nombre_frais || 0)
    resume.montant_total = Number(data.resume?.montant_total || 0)
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    setFeedback(extractError(err, 'Impossible de charger les barèmes de frais.'), 'error')
  } finally {
    loadingFees.value = false
  }
}

function applyFilters() {
  setFeedback('')
  loadFees(1)
}

function resetFilters() {
  filters.search = ''
  filters.annee_scolaire_id = ''
  filters.ecole_id = ''
  filters.classe_id = ''
  filters.per_page = 25
  applyFilters()
}

async function saveYear() {
  savingYear.value = true
  setFeedback('')

  const isEditing = Boolean(editingYearId.value)
  const payload = {
    nom: yearForm.nom,
    date_debut: yearForm.date_debut,
    date_fin: yearForm.date_fin,
  }

  try {
    if (isEditing) {
      await api.put(`/superadmin/annees-scolaires/${editingYearId.value}`, payload)
    } else {
      await api.post('/superadmin/annees-scolaires', payload)
    }

    closeYearForm()
    await loadYears()
    await loadFees(pagination.current_page)
    setFeedback(isEditing ? 'Année scolaire mise à jour avec succès.' : 'Année scolaire ajoutée avec succès.')
  } catch (err) {
    setFeedback(
      extractError(err, isEditing ? "Impossible de modifier l'année scolaire." : "Impossible d'ajouter l'année scolaire."),
      'error',
    )
  } finally {
    savingYear.value = false
  }
}

function editYear(year) {
  setFeedback('')
  editingYearId.value = year.id
  yearForm.nom = year.nom || ''
  yearForm.date_debut = String(year.date_debut || '').slice(0, 10)
  yearForm.date_fin = String(year.date_fin || '').slice(0, 10)
  showYearForm.value = true
  scrollTo(yearFormPanel)
}

async function activateYear(year) {
  activatingYearId.value = year.id
  setFeedback('')

  try {
    const { data } = await api.post(`/superadmin/annees-scolaires/${year.id}/activer`)
    await loadYears()
    await loadFees(pagination.current_page)
    setFeedback(data.message || 'Année scolaire activée avec succès.')
  } catch (err) {
    setFeedback(extractError(err, "Impossible d'activer l'année scolaire."), 'error')
  } finally {
    activatingYearId.value = null
  }
}

async function deleteYear(year) {
  const confirmed = await confirm({
    title: 'Supprimer une année scolaire',
    message: `L’année ${year.nom} sera définitivement supprimée. L’opération est refusée si des frais, des factures ou des paiements y sont associés.`,
    confirmLabel: 'Supprimer l’année',
    cancelLabel: 'Annuler',
    tone: 'danger',
  })

  if (!confirmed) {
    return
  }

  deletingYearId.value = year.id
  setFeedback('')

  try {
    await api.delete(`/superadmin/annees-scolaires/${year.id}`)

    if (editingYearId.value === year.id) {
      closeYearForm()
    }

    await loadYears()
    await loadFees(1)
    setFeedback('Année scolaire supprimée avec succès.')
  } catch (err) {
    setFeedback(extractError(err, "Impossible de supprimer l'année scolaire."), 'error')
  } finally {
    deletingYearId.value = null
  }
}

async function saveFee() {
  savingFee.value = true
  setFeedback('')

  const isEditing = Boolean(editingFeeId.value)
  const payload = {
    annee_scolaire_id: Number(feeForm.annee_scolaire_id),
    ecole_id: Number(feeForm.ecole_id),
    classe_id: Number(feeForm.classe_id),
    libelle: feeForm.libelle,
    montant: Number(feeForm.montant),
    date_echeance: feeForm.date_echeance || null,
  }

  try {
    if (isEditing) {
      await api.put(`/superadmin/frais-scolaires/${editingFeeId.value}`, payload)
    } else {
      await api.post('/superadmin/frais-scolaires', payload)
    }

    const pageToLoad = isEditing ? pagination.current_page : 1
    closeFeeForm()
    await Promise.all([loadFees(pageToLoad), loadYears()])
    setFeedback(isEditing ? 'Barème de frais mis à jour avec succès.' : 'Barème de frais ajouté avec succès.')
  } catch (err) {
    setFeedback(
      extractError(err, isEditing ? 'Impossible de modifier le barème.' : "Impossible d'ajouter le barème."),
      'error',
    )
  } finally {
    savingFee.value = false
  }
}

function editFee(item) {
  setFeedback('')
  editingFeeId.value = item.id
  feeForm.annee_scolaire_id = String(item.annee_scolaire_id)
  feeForm.ecole_id = String(item.ecole_id)
  feeForm.classe_id = String(item.classe_id)
  feeForm.libelle = item.libelle || ''
  feeForm.montant = item.montant !== null && item.montant !== undefined ? Number(item.montant) : ''
  feeForm.date_echeance = item.date_echeance ? String(item.date_echeance).slice(0, 10) : ''
  showFeeForm.value = true
  scrollTo(feeFormPanel)
}

async function deleteFee(item) {
  const confirmed = await confirm({
    title: 'Supprimer un barème',
    message: `Le barème « ${item.libelle} » sera définitivement supprimé.`,
    confirmLabel: 'Supprimer le barème',
    cancelLabel: 'Annuler',
    tone: 'danger',
  })

  if (!confirmed) {
    return
  }

  deletingFeeId.value = item.id
  setFeedback('')

  try {
    await api.delete(`/superadmin/frais-scolaires/${item.id}`)

    if (editingFeeId.value === item.id) {
      closeFeeForm()
    }

    const pageToLoad =
      frais.value.length === 1 && pagination.current_page > 1
        ? pagination.current_page - 1
        : pagination.current_page

    await Promise.all([loadFees(pageToLoad), loadYears()])
    setFeedback('Barème de frais supprimé avec succès.')
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de supprimer le barème.'), 'error')
  } finally {
    deletingFeeId.value = null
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

    referenceError = extractError(err, 'Impossible de charger les écoles et les classes.')
  }

  await loadYears()
  await loadFees(1)

  if (referenceError && !feedback.message) {
    setFeedback(referenceError, 'error')
  }
})
</script>

<style scoped>
/*
 * Page des frais : fond ivoire dégradé et espace supérieur pour la barre
 * flottante.
 */
.fees-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

.fees-backdrop {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.fees-shell > :not(.fees-backdrop):not(.floating-appbar) {
  position: relative;
  z-index: 1;
}

.hero-card,
.panel,
.stat-card,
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
  max-width: 720px;
  margin: 12px 0 0;
  color: var(--sp-muted);
  line-height: 1.6;
}

.hero-actions,
.head-actions,
.record-actions,
.form-actions,
.pagination-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.hero-actions {
  flex-direction: column;
  align-items: flex-end;
}

.head-actions {
  align-items: center;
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

.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
  gap: 24px;
  margin-top: 24px;
}

.stat-card {
  position: relative;
  display: flex;
  flex-direction: column;
  min-height: 150px;
  overflow: hidden;
  padding: 24px;
  border-radius: 20px;
}

.stat-label {
  text-transform: uppercase;
  letter-spacing: 0.14em;
  font-size: 0.72rem;
  font-weight: 800;
  color: var(--sp-muted);
}

.stat-card strong {
  display: block;
  margin-top: 8px;
  overflow-wrap: anywhere;
  color: var(--sp-ink);
  font-size: clamp(1.4rem, 2.1vw, 1.9rem);
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.025em;
  line-height: 1.12;
}

.stat-card p {
  margin: auto 0 0;
  padding-top: 12px;
  color: var(--sp-muted);
  line-height: 1.45;
}

.stat-card.teal {
  background: linear-gradient(160deg, var(--sp-ivory-soft), var(--sp-paper));
}

.stat-card.blue {
  background: linear-gradient(160deg, var(--sp-ivory), var(--sp-paper));
}

.stat-card.gold {
  background: linear-gradient(160deg, #fbf3e3, var(--sp-paper));
}

.stat-card.dark {
  background: linear-gradient(135deg, var(--sp-ink), var(--sp-navy-soft));
}

.stat-card.dark .stat-label,
.stat-card.dark strong,
.stat-card.dark p {
  color: var(--sp-ivory-soft);
}

.panel {
  margin-top: 24px;
  padding: clamp(18px, 2.2vw, 24px);
  border-radius: 20px;
}

.panel-head {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  margin-bottom: 18px;
}

.chip,
.badge {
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

.badge-active {
  padding: 5px 10px;
  font-size: 0.72rem;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.year-form,
.fee-form,
.filters-grid {
  display: grid;
  gap: 16px;
}

.year-form {
  grid-template-columns: repeat(3, minmax(0, 1fr));
  padding: 18px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 16px;
  background: var(--sp-ivory-soft);
}

.fee-form {
  grid-template-columns: repeat(3, minmax(0, 1fr));
  padding: 18px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 16px;
  background: var(--sp-ivory-soft);
}

.filters-grid {
  grid-template-columns: repeat(5, minmax(0, 1fr)) auto;
  align-items: end;
  margin-top: 18px;
  padding: 16px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 16px;
  background: var(--sp-ivory-soft);
}

.field-group {
  display: grid;
  gap: 8px;
  min-width: 0;
  color: var(--sp-muted);
  font-size: 0.86rem;
  font-weight: 700;
}

.search-field {
  min-width: 180px;
}

.full-span {
  grid-column: 1 / -1;
}

.filter-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.list-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  margin-top: 18px;
  padding: 12px 14px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 14px;
  background: var(--sp-ivory-soft);
}

.list-toolbar input[type='search'] {
  flex: 1 1 260px;
  min-width: 180px;
}

.list-toolbar .chip {
  margin-left: auto;
}

.year-list {
  display: grid;
  gap: 14px;
  margin-top: 18px;
}

.year-card {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 16px;
  padding: 18px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 16px;
  background: var(--sp-paper);
}

.year-card.is-active {
  border-color: rgba(198, 161, 91, 0.45);
  background: linear-gradient(145deg, var(--sp-ivory-soft), var(--sp-paper));
  box-shadow: 0 10px 26px rgba(138, 106, 47, 0.08);
}

.year-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}

.year-title strong {
  color: var(--sp-ink);
  font-size: 1.05rem;
}

.year-card p {
  margin: 6px 0 0;
  color: var(--sp-muted);
}

.year-card small {
  display: block;
  margin-top: 6px;
  color: var(--sp-muted);
  font-weight: 600;
}

.inline-hint {
  margin: 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
  line-height: 1.45;
}

.table-shell {
  margin-top: 18px;
  overflow: auto;
  border-radius: 18px;
}

.table-shell table {
  width: 100%;
  min-width: 980px;
  border-collapse: collapse;
}

.table-shell th,
.table-shell td {
  padding: 15px 18px;
  text-align: left;
  border-bottom: 1px solid var(--sp-neutral-soft);
  vertical-align: middle;
}

.table-shell th {
  background: var(--sp-ivory-soft);
  color: var(--sp-muted);
  font-size: 0.8rem;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  white-space: nowrap;
}

.table-shell td {
  color: var(--sp-muted);
  font-size: 0.9rem;
  line-height: 1.45;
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
  margin-top: 6px;
  color: var(--sp-muted);
  font-size: 0.76rem;
}

.status-chip {
  display: inline-flex;
  align-items: center;
  border-radius: 999px;
  padding: 4px 9px;
  font-size: 0.72rem;
  font-weight: 800;
}

.status-chip.valide {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.status-chip.en_attente {
  background: #f7ecd5;
  color: var(--sp-gold-dark);
}

.status-chip.echoue {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.status-chip.neutral {
  background: var(--sp-neutral-soft);
  color: var(--sp-muted);
}

.pagination {
  display: flex;
  flex-wrap: wrap;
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

select:disabled {
  background: var(--sp-ivory-warm);
  color: var(--sp-muted);
  cursor: not-allowed;
}

button {
  border: none;
  border-radius: 12px;
  padding: 12px 16px;
  font-weight: 700;
  cursor: pointer;
  transition:
    transform 180ms ease,
    box-shadow 180ms ease,
    background-color 180ms ease,
    opacity 180ms ease;
}

.primary-button {
  background: linear-gradient(135deg, var(--sp-gold-dark), var(--sp-navy));
  box-shadow: 0 9px 20px rgba(138, 106, 47, 0.16);
  color: white;
}

.secondary-button {
  background: linear-gradient(135deg, var(--sp-ink), var(--sp-muted));
  box-shadow: 0 9px 20px rgba(16, 35, 63, 0.14);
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

.primary-button:hover:not(:disabled),
.secondary-button:hover:not(:disabled) {
  box-shadow: 0 13px 26px rgba(138, 106, 47, 0.24);
  transform: translateY(-1px);
}

.ghost-button:hover:not(:disabled) {
  background: #e5ddcf;
}

.danger-button:hover:not(:disabled) {
  background: #f6d3ce;
}

button:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.compact-button {
  padding: 9px 12px;
  border-radius: 12px;
  font-size: 0.82rem;
}

button:focus-visible,
input:focus-visible,
select:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.3);
  outline-offset: 2px;
}

.fade-slide-enter-active,
.fade-slide-leave-active {
  transition: all 0.25s ease;
}

.fade-slide-enter-from,
.fade-slide-leave-to {
  opacity: 0;
  transform: translateY(-10px);
}

@media (max-width: 1180px) {
  .filters-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .filter-actions {
    grid-column: span 3;
  }
}

@media (max-width: 900px) {
  .year-form,
  .fee-form {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 760px) {
  .fees-shell {
    padding: 132px 14px 28px;
  }

  .hero-card,
  .panel-head,
  .pagination,
  .year-card {
    grid-template-columns: 1fr;
    flex-direction: column;
    align-items: flex-start;
  }

  .hero-actions {
    width: 100%;
    align-items: flex-start;
  }

  .head-actions {
    width: 100%;
  }

  .year-form,
  .fee-form,
  .filters-grid {
    grid-template-columns: 1fr;
  }

  .filter-actions {
    grid-column: auto;
  }

  .year-card {
    display: flex;
  }

  .year-card .record-actions {
    width: 100%;
  }

  .list-toolbar .chip {
    margin-left: 0;
  }

  .pagination-actions {
    width: 100%;
  }

  .table-shell th,
  .table-shell td {
    padding: 12px;
    white-space: nowrap;
  }
}

@media (max-width: 480px) {
  .fees-shell {
    padding-inline: 10px;
  }

  .hero-card,
  .panel,
  .stat-card {
    border-radius: 16px;
  }

  .hero-card h1 {
    font-size: 1.75rem;
  }

  .panel-head .primary-button,
  .form-actions button,
  .year-card .record-actions button {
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
