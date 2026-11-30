<template>
  <div class="invoices-shell">
    <div class="invoices-backdrop"></div>

    <DashboardAppBar
      :user="user"
      status="Administrateur connecté"
      home-path="/superadmin"
      @logout="logout"
    />

    <header class="hero-card">
      <div>
        <p class="eyebrow">FACTURATION & SOLDES</p>
        <h1>Factures</h1>
        <p class="hero-copy">
          Générez les factures à partir des barèmes de l’année, suivez les montants payés et les
          soldes de chaque élève. Les lignes sont figées à l’émission et les paiements validés
          mettent les soldes à jour automatiquement.
        </p>
      </div>

      <div class="hero-actions">
        <button type="button" class="secondary-button" @click="router.push('/superadmin')">
          Retour au dashboard
        </button>
        <button type="button" class="secondary-button" @click="router.push('/superadmin/relances')">
          Relances d’échéances
        </button>
        <button type="button" class="primary-button" @click="toggleGenerationForm">
          {{ showGenerationForm ? 'Fermer la génération' : 'Générer des factures' }}
        </button>
      </div>
    </header>

    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]" aria-live="polite">
      {{ feedback.message }}
    </p>

    <section class="stats-grid" aria-label="Résumé des factures">
      <article class="stat-card teal">
        <span class="stat-label">Factures filtrées</span>
        <strong>{{ resume.nombre_factures || 0 }}</strong>
        <p>{{ resume.nombre_impayees || 0 }} impayée(s) · {{ resume.nombre_partielles || 0 }} partielle(s)</p>
      </article>

      <article class="stat-card blue">
        <span class="stat-label">Total facturé</span>
        <strong>{{ formatCurrency(resume.total_facture) }}</strong>
        <p>Montant des factures affichées</p>
      </article>

      <article class="stat-card gold">
        <span class="stat-label">Total payé</span>
        <strong>{{ formatCurrency(resume.total_paye) }}</strong>
        <p>Paiements validés rattachés à l’année</p>
      </article>

      <article class="stat-card dark">
        <span class="stat-label">Solde restant</span>
        <strong>{{ formatCurrency(resume.solde_total) }}</strong>
        <p>{{ resume.nombre_en_retard || 0 }} facture(s) en retard d’échéance</p>
      </article>
    </section>

    <section v-if="showGenerationForm" class="panel generation-panel" aria-labelledby="generation-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">ÉMISSION</p>
          <h2 id="generation-title">Générer les factures</h2>
        </div>
        <span class="chip">Idempotent</span>
      </div>

      <form class="generation-form" @submit.prevent="generateInvoices">
        <label class="field-group">
          <span>Année scolaire</span>
          <select v-model="generation.annee_scolaire_id" required>
            <option value="">Choisir une année</option>
            <option v-for="annee in annees" :key="annee.id" :value="String(annee.id)">
              {{ annee.nom }}{{ annee.active ? ' (active)' : '' }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>École (optionnel)</span>
          <select v-model="generation.ecole_id" @change="onGenerationEcoleChange">
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Classe (optionnel)</span>
          <select v-model="generation.classe_id" :disabled="!generation.ecole_id">
            <option value="">Toutes les classes</option>
            <option v-for="classe in generationClasses" :key="classe.id" :value="String(classe.id)">
              {{ classe.nom }}
            </option>
          </select>
        </label>

        <p class="inline-hint full-span">
          Seuls les élèves dont la classe possède des barèmes sur l’année reçoivent une facture.
          Une facture déjà émise n’est jamais recalculée ni dupliquée : modifiez les barèmes pour
          les prochaines émissions, les lignes existantes restent inchangées.
        </p>

        <div class="form-actions full-span">
          <button type="submit" class="primary-button" :disabled="generating">
            {{ generating ? 'Génération...' : 'Générer les factures' }}
          </button>
          <button type="button" class="ghost-button" @click="closeGenerationForm">Annuler</button>
        </div>
      </form>
    </section>

    <section class="panel invoices-panel" aria-labelledby="invoices-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">SUIVI</p>
          <h2 id="invoices-title">Factures & soldes</h2>
        </div>
        <div class="head-actions">
          <span class="chip">{{ pagination.total }} facture(s)</span>
          <button type="button" class="primary-button" @click="toggleGenerationForm">
            {{ showGenerationForm ? 'Fermer' : 'Générer' }}
          </button>
        </div>
      </div>

      <form class="filters-grid" @submit.prevent="applyFilters">
        <label class="field-group search-field">
          <span>Recherche</span>
          <input
            v-model.trim="filters.search"
            type="search"
            placeholder="Référence, élève, parent, école..."
          />
        </label>

        <label class="field-group">
          <span>Année</span>
          <select v-model="filters.annee_scolaire_id" @change="applyFilters">
            <option value="">Année active</option>
            <option v-for="annee in annees" :key="annee.id" :value="String(annee.id)">
              {{ annee.nom }}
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
          <select v-model="filters.classe_id" :disabled="!filters.ecole_id" @change="applyFilters">
            <option value="">Toutes les classes</option>
            <option v-for="classe in filterClasses" :key="classe.id" :value="String(classe.id)">
              {{ classe.nom }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Statut</span>
          <select v-model="filters.statut" @change="applyFilters">
            <option value="">Tous les statuts</option>
            <option value="impayee">Impayée</option>
            <option value="partielle">Partielle</option>
            <option value="payee">Payée</option>
          </select>
        </label>

        <label class="field-group">
          <span>Échéance</span>
          <select v-model="filters.echeance" @change="applyFilters">
            <option value="">Toutes les échéances</option>
            <option value="en_retard">En retard</option>
            <option value="proche">Proche</option>
            <option value="a_venir">À venir</option>
            <option value="sans_echeance">Sans échéance</option>
            <option value="soldee">Soldée</option>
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

        <div class="filter-actions full-span">
          <button type="submit" class="primary-button" :disabled="loading">Filtrer</button>
          <button type="button" class="ghost-button" @click="resetFilters">Réinitialiser</button>
        </div>
      </form>

      <p v-if="loading" class="empty-state" role="status">Chargement des factures...</p>

      <div v-else-if="factures.length" class="table-shell">
        <table>
          <thead>
            <tr>
              <th>Facture</th>
              <th>Élève</th>
              <th>École / classe</th>
              <th>Total</th>
              <th>Payé</th>
              <th>Solde</th>
              <th>Échéance</th>
              <th>Statut</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="facture in factures" :key="facture.id">
              <td>
                <strong>{{ facture.reference }}</strong>
                <small class="table-subtext">
                  Émise le {{ formatDateOnly(facture.date_emission) }}
                </small>
              </td>
              <td>
                <strong>{{ facture.eleve?.nom || 'Élève inconnu' }} {{ facture.eleve?.prenom || '' }}</strong>
                <small class="table-subtext">
                  {{ facture.parent?.nom || 'Parent non renseigné' }}
                </small>
              </td>
              <td>
                {{ facture.ecole?.nom || 'École inconnue' }}
                <small class="table-subtext">{{ facture.classe?.nom || 'Classe inconnue' }}</small>
              </td>
              <td>{{ formatCurrency(facture.total) }}</td>
              <td>{{ formatCurrency(facture.resume?.montant_paye) }}</td>
              <td>
                <strong>{{ formatCurrency(facture.resume?.solde) }}</strong>
                <small v-if="Number(facture.resume?.trop_percu || 0) > 0" class="table-subtext overpaid">
                  Trop-perçu : {{ formatCurrency(facture.resume?.trop_percu) }}
                </small>
              </td>
              <td>
                {{ facture.resume?.prochaine_echeance ? formatDateOnly(facture.resume.prochaine_echeance) : '—' }}
                <small class="table-subtext">
                  <span class="status-chip" :class="deadlineClass(facture.resume?.statut_echeance)">
                    {{ deadlineLabel(facture.resume?.statut_echeance) }}
                  </span>
                </small>
              </td>
              <td>
                <span class="status-chip" :class="invoiceClass(facture.resume?.statut)">
                  {{ invoiceLabel(facture.resume?.statut) }}
                </span>
              </td>
              <td>
                <div class="record-actions">
                  <button type="button" class="ghost-button compact-button" @click="openDetail(facture)">
                    Détail
                  </button>
                  <button
                    type="button"
                    class="danger-button compact-button"
                    :disabled="deletingInvoiceId === facture.id"
                    @click="deleteInvoice(facture)"
                  >
                    {{ deletingInvoiceId === facture.id ? 'Suppression...' : 'Supprimer' }}
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p v-else class="empty-state">
        {{ annees.length ? 'Aucune facture ne correspond aux filtres sélectionnés.' : 'Aucune année scolaire enregistrée. Créez d’abord une année et des barèmes.' }}
      </p>

      <div v-if="pagination.total > 0" class="pagination">
        <span>
          Page {{ pagination.current_page }} sur {{ pagination.last_page }} ·
          {{ pagination.total }} facture(s) · solde {{ formatCurrency(resume.solde_total) }}
        </span>
        <div class="pagination-actions">
          <button
            type="button"
            class="ghost-button"
            :disabled="loading || pagination.current_page <= 1"
            @click="loadFactures(pagination.current_page - 1)"
          >
            Précédent
          </button>
          <button
            type="button"
            class="ghost-button"
            :disabled="loading || pagination.current_page >= pagination.last_page"
            @click="loadFactures(pagination.current_page + 1)"
          >
            Suivant
          </button>
        </div>
      </div>
    </section>

    <div v-if="detailFacture" class="detail-overlay" role="dialog" aria-modal="true" @click.self="closeDetail">
      <article class="detail-card">
        <header class="detail-head">
          <div>
            <p class="mini-label">DÉTAIL DE FACTURE</p>
            <h2>{{ detailFacture.reference }}</h2>
          </div>
          <button type="button" class="ghost-button compact-button" @click="closeDetail">Fermer</button>
        </header>

        <div class="detail-grid">
          <div>
            <span class="detail-label">Élève</span>
            <strong>{{ detailFacture.eleve?.nom }} {{ detailFacture.eleve?.prenom || '' }}</strong>
          </div>
          <div>
            <span class="detail-label">Parent</span>
            <strong>{{ detailFacture.parent?.nom || 'Non renseigné' }}</strong>
            <small>{{ detailFacture.parent?.email || '' }}</small>
          </div>
          <div>
            <span class="detail-label">École</span>
            <strong>{{ detailFacture.ecole?.nom || '—' }}</strong>
            <small>{{ detailFacture.classe?.nom || '' }}</small>
          </div>
          <div>
            <span class="detail-label">Année scolaire</span>
            <strong>{{ detailFacture.annee_scolaire?.nom || '—' }}</strong>
          </div>
          <div>
            <span class="detail-label">Émise le</span>
            <strong>{{ formatDateOnly(detailFacture.date_emission) }}</strong>
          </div>
          <div>
            <span class="detail-label">Statut</span>
            <span class="status-chip" :class="invoiceClass(detailFacture.resume?.statut)">
              {{ invoiceLabel(detailFacture.resume?.statut) }}
            </span>
          </div>
        </div>

        <div class="table-shell detail-lines">
          <table>
            <thead>
              <tr>
                <th>Libellé</th>
                <th>Échéance</th>
                <th>Montant</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="ligne in detailFacture.lignes" :key="ligne.id">
                <td>{{ ligne.libelle }}</td>
                <td>{{ ligne.date_echeance ? formatDateOnly(ligne.date_echeance) : 'Non définie' }}</td>
                <td>{{ formatCurrency(ligne.montant) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="detail-summary">
          <div>
            <span>Total facturé</span>
            <strong>{{ formatCurrency(detailFacture.resume?.total) }}</strong>
          </div>
          <div>
            <span>Montant payé</span>
            <strong>{{ formatCurrency(detailFacture.resume?.montant_paye) }}</strong>
          </div>
          <div>
            <span>Solde restant</span>
            <strong>{{ formatCurrency(detailFacture.resume?.solde) }}</strong>
          </div>
          <div>
            <span>Échéance</span>
            <strong>{{ detailFacture.resume?.prochaine_echeance ? formatDateOnly(detailFacture.resume.prochaine_echeance) : '—' }}</strong>
            <span class="status-chip" :class="deadlineClass(detailFacture.resume?.statut_echeance)">
              {{ deadlineLabel(detailFacture.resume?.statut_echeance) }}
            </span>
          </div>
        </div>

        <p v-if="Number(detailFacture.resume?.trop_percu || 0) > 0" class="inline-hint">
          Un trop-perçu de {{ formatCurrency(detailFacture.resume.trop_percu) }} est constaté sur cette
          facture. Il pourra être reporté sur une prochaine échéance.
        </p>

        <div class="form-actions detail-actions">
          <button
            type="button"
            class="danger-button"
            :disabled="deletingInvoiceId === detailFacture.id"
            @click="deleteInvoice(detailFacture)"
          >
            {{ deletingInvoiceId === detailFacture.id ? 'Suppression...' : 'Supprimer cette facture' }}
          </button>
        </div>
      </article>
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, clearAuthSession, getStoredUser } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'

const router = useRouter()
const user = ref(getStoredUser())
const annees = ref([])
const ecoles = ref([])
const classes = ref([])
const factures = ref([])
const loading = ref(false)
const generating = ref(false)
const deletingInvoiceId = ref(null)
const showGenerationForm = ref(false)
const generationPanel = ref(null)
const detailFacture = ref(null)

const feedback = reactive({
  message: '',
  type: 'success',
})

const generation = reactive({
  annee_scolaire_id: '',
  ecole_id: '',
  classe_id: '',
})

const filters = reactive({
  search: '',
  annee_scolaire_id: '',
  ecole_id: '',
  classe_id: '',
  statut: '',
  echeance: '',
  per_page: 25,
})

const pagination = reactive({
  current_page: 1,
  last_page: 1,
  total: 0,
})

const resume = reactive({
  nombre_factures: 0,
  total_facture: 0,
  total_paye: 0,
  solde_total: 0,
  trop_percu_total: 0,
  nombre_impayees: 0,
  nombre_partielles: 0,
  nombre_payees: 0,
  nombre_en_retard: 0,
})

const filterClasses = computed(() => {
  if (!filters.ecole_id) {
    return classes.value
  }

  return classes.value.filter(
    (classe) => String(classe.ecole_id) === String(filters.ecole_id),
  )
})

const generationClasses = computed(() => {
  if (!generation.ecole_id) {
    return []
  }

  return classes.value.filter(
    (classe) => String(classe.ecole_id) === String(generation.ecole_id),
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

  const parts = String(value).slice(0, 10).split('-').map(Number)

  if (parts.length !== 3 || parts.some((part) => Number.isNaN(part))) {
    return '—'
  }

  return new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(new Date(parts[0], parts[1] - 1, parts[2]))
}

function invoiceLabel(status) {
  return {
    impayee: 'Impayée',
    partielle: 'Partielle',
    payee: 'Payée',
  }[status] || '—'
}

function invoiceClass(status) {
  return {
    impayee: 'impayee',
    partielle: 'partielle',
    payee: 'payee',
  }[status] || 'neutral'
}

function deadlineLabel(status) {
  return {
    en_retard: 'En retard',
    proche: 'Échéance proche',
    a_venir: 'À venir',
    sans_echeance: 'Sans échéance',
    soldee: 'Soldée',
  }[status] || '—'
}

function deadlineClass(status) {
  return {
    en_retard: 'echoue',
    proche: 'en_attente',
    a_venir: 'a_venir',
    sans_echeance: 'neutral',
    soldee: 'soldee',
  }[status] || 'neutral'
}

function scrollTo(refName) {
  nextTick(() => {
    refName.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  })
}

function resetGenerationForm() {
  generation.annee_scolaire_id = String(
    filters.annee_scolaire_id
      || annees.value.find((annee) => annee.active)?.id
      || annees.value[0]?.id
      || '',
  )
  generation.ecole_id = ''
  generation.classe_id = ''
}

function toggleGenerationForm() {
  if (showGenerationForm.value) {
    closeGenerationForm()
    return
  }

  resetGenerationForm()
  showGenerationForm.value = true
  scrollTo(generationPanel)
}

function closeGenerationForm() {
  showGenerationForm.value = false
}

function onGenerationEcoleChange() {
  generation.classe_id = ''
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
    statut: filters.statut || undefined,
    echeance: filters.echeance || undefined,
    per_page: filters.per_page,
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

async function loadFactures(page = 1) {
  loading.value = true
  setFeedback('')

  try {
    const { data } = await api.get('/superadmin/factures', {
      params: {
        ...buildFilterParams(),
        page,
      },
    })

    factures.value = Array.isArray(data.data) ? data.data : []
    annees.value = Array.isArray(data.annees) ? data.annees : []

    if (!filters.annee_scolaire_id && data.annee_selectionnee) {
      filters.annee_scolaire_id = String(data.annee_selectionnee.id)
    }

    if (!generation.annee_scolaire_id && data.annee_selectionnee) {
      generation.annee_scolaire_id = String(data.annee_selectionnee.id)
    }

    pagination.current_page = Number(data.current_page || page)
    pagination.last_page = Number(data.last_page || 1)
    pagination.total = Number(data.total || 0)

    Object.assign(resume, {
      nombre_factures: Number(data.resume?.nombre_factures || 0),
      total_facture: Number(data.resume?.total_facture || 0),
      total_paye: Number(data.resume?.total_paye || 0),
      solde_total: Number(data.resume?.solde_total || 0),
      trop_percu_total: Number(data.resume?.trop_percu_total || 0),
      nombre_impayees: Number(data.resume?.nombre_impayees || 0),
      nombre_partielles: Number(data.resume?.nombre_partielles || 0),
      nombre_payees: Number(data.resume?.nombre_payees || 0),
      nombre_en_retard: Number(data.resume?.nombre_en_retard || 0),
    })
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    factures.value = []
    setFeedback(extractError(err, 'Impossible de charger les factures.'), 'error')
  } finally {
    loading.value = false
  }
}

function applyFilters() {
  loadFactures(1)
}

function resetFilters() {
  filters.search = ''
  filters.annee_scolaire_id = ''
  filters.ecole_id = ''
  filters.classe_id = ''
  filters.statut = ''
  filters.echeance = ''
  filters.per_page = 25
  applyFilters()
}

async function generateInvoices() {
  generating.value = true
  setFeedback('')

  try {
    const { data } = await api.post('/superadmin/factures/generer', {
      annee_scolaire_id: Number(generation.annee_scolaire_id),
      ecole_id: generation.ecole_id ? Number(generation.ecole_id) : undefined,
      classe_id: generation.classe_id ? Number(generation.classe_id) : undefined,
    })

    const resultat = data.resultat || {}
    const details = [
      `${Number(resultat.factures_creees || 0)} créée(s)`,
      `${Number(resultat.ignorees_existantes || 0)} déjà existante(s)`,
      `${Number(resultat.ignorees_sans_frais || 0)} sans barème`,
    ].join(' · ')

    filters.annee_scolaire_id = String(generation.annee_scolaire_id)
    closeGenerationForm()
    await loadFactures(1)
    setFeedback(`${data.message || 'Génération terminée.'} ${details}.`)
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de générer les factures.'), 'error')
  } finally {
    generating.value = false
  }
}

function openDetail(facture) {
  detailFacture.value = facture
}

function closeDetail() {
  detailFacture.value = null
}

async function deleteInvoice(facture) {
  const confirmed = window.confirm(
    `Voulez-vous vraiment supprimer la facture ${facture.reference} ? Cette action est refusée si des paiements y sont rattachés.`,
  )

  if (!confirmed) {
    return
  }

  deletingInvoiceId.value = facture.id
  setFeedback('')

  try {
    await api.delete(`/superadmin/factures/${facture.id}`)

    if (detailFacture.value?.id === facture.id) {
      closeDetail()
    }

    const pageToLoad =
      factures.value.length === 1 && pagination.current_page > 1
        ? pagination.current_page - 1
        : pagination.current_page

    await loadFactures(pageToLoad)
    setFeedback('Facture supprimée avec succès.')
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de supprimer la facture.'), 'error')
  } finally {
    deletingInvoiceId.value = null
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
  try {
    await loadReferenceData()
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    setFeedback(extractError(err, 'Impossible de charger les écoles et les classes.'), 'error')
  }

  await loadFactures(1)
})
</script>

<style scoped>
.invoices-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, #fbf8f1 0%, #fbf8f1 48%, #f4efe5 100%);
}

.invoices-backdrop {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.invoices-shell > :not(.invoices-backdrop):not(.floating-appbar) {
  position: relative;
  z-index: 1;
}

.hero-card,
.panel,
.stat-card,
.table-shell,
.detail-card {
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
.panel h2,
.detail-card h2 {
  margin: 0;
  color: #14233b;
}

.hero-card h1 {
  font-size: clamp(2rem, 3vw, 3rem);
}

.hero-copy {
  max-width: 780px;
  margin: 12px 0 0;
  color: #5d564b;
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
  background: #e7f1ea;
  color: #1f6f5c;
}

.feedback-banner.error {
  background: #fdecea;
  color: #b33a2b;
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
  color: #5d564b;
}

.stat-card strong {
  display: block;
  margin-top: 8px;
  overflow-wrap: anywhere;
  color: #14233b;
  font-size: clamp(1.4rem, 2.1vw, 1.9rem);
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.025em;
  line-height: 1.12;
}

.stat-card p {
  margin: auto 0 0;
  padding-top: 12px;
  color: #746b5d;
  line-height: 1.45;
}

.stat-card.teal {
  background: linear-gradient(160deg, #fbf8f1, #fffdf8);
}

.stat-card.blue {
  background: linear-gradient(160deg, #f7f2e8, #fffdf8);
}

.stat-card.gold {
  background: linear-gradient(160deg, #fbf3e3, #fffdf8);
}

.stat-card.dark {
  background: linear-gradient(135deg, #14233b, #1b3558);
}

.stat-card.dark .stat-label,
.stat-card.dark strong,
.stat-card.dark p {
  color: #fbf8f1;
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

.generation-form,
.filters-grid {
  display: grid;
  gap: 16px;
}

.generation-form {
  grid-template-columns: repeat(3, minmax(0, 1fr));
  padding: 18px;
  border: 1px solid #e7e0d4;
  border-radius: 16px;
  background: #fbf8f1;
}

.filters-grid {
  grid-template-columns: repeat(4, minmax(0, 1fr));
  align-items: end;
  padding: 16px;
  border: 1px solid #e7e0d4;
  border-radius: 16px;
  background: #fbf8f1;
}

.field-group {
  display: grid;
  gap: 8px;
  min-width: 0;
  color: #5d564b;
  font-size: 0.86rem;
  font-weight: 700;
}

.search-field {
  grid-column: span 2;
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

.inline-hint {
  margin: 0;
  color: #746b5d;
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
  min-width: 1120px;
  border-collapse: collapse;
}

.table-shell th,
.table-shell td {
  padding: 15px 18px;
  text-align: left;
  border-bottom: 1px solid #e7e0d4;
  vertical-align: middle;
}

.table-shell th {
  background: #fbf8f1;
  color: #5d564b;
  font-size: 0.8rem;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  white-space: nowrap;
}

.table-shell td {
  color: #5d564b;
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
  color: #746b5d;
  font-size: 0.76rem;
}

.overpaid {
  color: #8a6a2f;
}

.status-chip {
  display: inline-flex;
  align-items: center;
  border-radius: 999px;
  padding: 4px 9px;
  font-size: 0.72rem;
  font-weight: 800;
  white-space: nowrap;
}

.status-chip.payee,
.status-chip.soldee,
.status-chip.valide {
  background: #e7f1ea;
  color: #1f6f5c;
}

.status-chip.partielle,
.status-chip.proche,
.status-chip.en_attente {
  background: #f7ecd5;
  color: #8a6a2f;
}

.status-chip.impayee,
.status-chip.en_retard,
.status-chip.echoue {
  background: #fdecea;
  color: #b33a2b;
}

.status-chip.a_venir {
  background: #f3eee4;
  color: #8a6a2f;
}

.status-chip.neutral,
.status-chip.sans_echeance,
.status-chip.non_facturee {
  background: #e7e0d4;
  color: #5d564b;
}

.pagination {
  display: flex;
  flex-wrap: wrap;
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

.detail-overlay {
  position: fixed;
  inset: 0;
  z-index: 40;
  display: grid;
  place-items: center;
  padding: 24px;
  background: rgba(16, 35, 63, 0.52);
  backdrop-filter: blur(6px);
}

.detail-card {
  width: min(980px, 100%);
  max-height: min(88vh, 860px);
  overflow: auto;
  padding: clamp(20px, 2.4vw, 28px);
  border-radius: 20px;
  background: #fffdf8;
}

.detail-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
}

.detail-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
  margin-top: 20px;
}

.detail-grid > div {
  min-width: 0;
  padding: 14px 16px;
  border: 1px solid #e7e0d4;
  border-radius: 14px;
  background: #fbf8f1;
}

.detail-grid strong,
.detail-grid small {
  display: block;
  overflow-wrap: anywhere;
}

.detail-grid strong {
  color: #14233b;
}

.detail-grid small {
  margin-top: 4px;
  color: #746b5d;
}

.detail-label {
  display: block;
  margin-bottom: 6px;
  color: #746b5d;
  font-size: 0.76rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.08em;
}

.detail-lines table {
  min-width: 620px;
}

.detail-summary {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
  gap: 14px;
  margin-top: 18px;
}

.detail-summary > div {
  display: grid;
  gap: 6px;
  padding: 16px;
  border-radius: 14px;
  background: #fbf8f1;
  color: #8a6a2f;
}

.detail-summary span {
  font-size: 0.78rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
}

.detail-summary strong {
  color: #14233b;
  font-size: 1.15rem;
  font-variant-numeric: tabular-nums;
}

.detail-actions {
  justify-content: flex-end;
  margin-top: 18px;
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

select:disabled {
  background: #f3eee4;
  color: #746b5d;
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
  background: linear-gradient(135deg, #8a6a2f, #10233f);
  box-shadow: 0 9px 20px rgba(138, 106, 47, 0.16);
  color: white;
}

.secondary-button {
  background: linear-gradient(135deg, #14233b, #5d564b);
  box-shadow: 0 9px 20px rgba(16, 35, 63, 0.14);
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

@media (max-width: 1180px) {
  .filters-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .search-field {
    grid-column: span 3;
  }
}

@media (max-width: 900px) {
  .generation-form,
  .detail-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .filters-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .search-field {
    grid-column: span 2;
  }
}

@media (max-width: 760px) {
  .invoices-shell {
    padding: 132px 14px 28px;
  }

  .hero-card,
  .panel-head,
  .pagination,
  .detail-head {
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

  .generation-form,
  .filters-grid,
  .detail-grid {
    grid-template-columns: 1fr;
  }

  .search-field {
    grid-column: auto;
  }

  .pagination-actions {
    width: 100%;
  }

  .detail-overlay {
    padding: 12px;
  }

  .table-shell th,
  .table-shell td {
    padding: 12px;
    white-space: nowrap;
  }
}

@media (max-width: 480px) {
  .invoices-shell {
    padding-inline: 10px;
  }

  .hero-card,
  .panel,
  .stat-card,
  .detail-card {
    border-radius: 16px;
  }

  .hero-card h1 {
    font-size: 1.75rem;
  }

  .panel-head .primary-button,
  .form-actions button,
  .detail-actions button {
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
