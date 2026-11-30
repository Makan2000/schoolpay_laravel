<template>
  <!--
    Relances d'échéances (super administrateur).

    Permet de lancer une campagne de relances pour les factures non soldées
    dont l'échéance est dépassée ou proche. L'envoi automatique quotidien est
    planifié à l'heure configurée ; une même facture n'est relancée qu'une
    fois par cooldown. La page présente aussi l'historique des relances
    envoyées.
  -->
  <div class="reminders-shell">
    <!-- Fond décoratif : grille estompée, sans interaction. -->
    <div class="reminders-backdrop"></div>

    <!-- Barre de navigation de l'espace administrateur. -->
    <DashboardAppBar
      :user="user"
      status="Administrateur connecté"
      home-path="/superadmin"
      @logout="logout"
    />

    <!-- En-tête : retour au tableau de bord et lancement de campagne. -->
    <header class="hero-card">
      <div>
        <p class="eyebrow">NOTIFICATIONS & RELANCES</p>
        <h1>Relances d’échéances</h1>
        <p class="hero-copy">
          Prévenez les parents des factures non soldées dont une échéance est dépassée ou arrive
          bientôt. L’envoi automatique quotidien est planifié à {{ configuration.heure }}, et une
          même facture n’est relancée qu’une fois tous les {{ configuration.cooldown_jours }} jours.
        </p>
      </div>

      <div class="hero-actions">
        <button type="button" class="secondary-button icon-button" @click="router.push('/superadmin')" title="Retour au dashboard" aria-label="Retour au dashboard">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour au dashboard</span>
        </button>
        <button type="button" class="primary-button icon-button" @click="toggleSendPanel" title="Lancer une campagne" aria-label="Lancer une campagne">
          <AppIcon v-if="showSendPanel" name="x" />
          <AppIcon v-else name="megaphone" />
          <span class="btn-label">{{ showSendPanel ? 'Fermer la campagne' : 'Lancer une campagne' }}</span>
        </button>
      </div>
    </header>

    <!-- Bandeau de retour (succès ou erreur). -->
    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]" aria-live="polite">
      {{ feedback.message }}
    </p>

    <section class="stats-grid" aria-label="Résumé des relances">
      <article class="stat-card teal">
        <span class="stat-label">Relances envoyées</span>
        <strong>{{ resume.nombre_envoyees || 0 }}</strong>
        <p>
          {{ resume.nombre_total || 0 }} opération(s) journalisée(s) ·
          {{ resume.nombre_echecs || 0 }} échec(s)
        </p>
      </article>

      <article class="stat-card blue">
        <span class="stat-label">Montant concerné</span>
        <strong>{{ formatCurrency(resume.montant_relance) }}</strong>
        <p>Soldes restants des factures relancées avec succès</p>
      </article>

      <article class="stat-card gold">
        <span class="stat-label">Dernière relance</span>
        <strong class="stat-date">{{ formatDateOnly(resume.derniere_relance) }}</strong>
        <p>{{ resume.derniere_relance ? formatTimeOnly(resume.derniere_relance) : 'Aucun envoi enregistré' }}</p>
      </article>

      <article class="stat-card dark">
        <span class="stat-label">Configuration</span>
        <strong>J+{{ configuration.jours_avant }}</strong>
        <p>
          Fenêtre avant échéance · envoi quotidien à {{ configuration.heure }} · délai de
          {{ configuration.cooldown_jours }} jour(s) entre deux relances
        </p>
      </article>
    </section>

    <section v-if="showSendPanel" ref="sendPanel" class="panel send-panel" aria-labelledby="send-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">CAMPAGNE MANUELLE</p>
          <h2 id="send-title">Envoyer les relances</h2>
        </div>
        <div class="head-actions">
          <span class="chip">Fenêtre {{ configuration.jours_avant }} jour(s)</span>
          <span class="chip subtle">Cooldown {{ configuration.cooldown_jours }} jour(s)</span>
        </div>
      </div>

      <form class="send-form" @submit.prevent="sendReminders">
        <label class="field-group">
          <span>Année scolaire</span>
          <select v-model="sendForm.annee_scolaire_id" required>
            <option value="">Choisir une année</option>
            <option v-for="annee in annees" :key="annee.id" :value="String(annee.id)">
              {{ annee.nom }}{{ annee.active ? ' (active)' : '' }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>École (optionnel)</span>
          <select v-model="sendForm.ecole_id" @change="onSendEcoleChange">
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Classe (optionnel)</span>
          <select v-model="sendForm.classe_id" :disabled="!sendForm.ecole_id">
            <option value="">Toutes les classes</option>
            <option v-for="classe in sendClasses" :key="classe.id" :value="String(classe.id)">
              {{ classe.nom }}
            </option>
          </select>
        </label>

        <p class="inline-hint full-span">
          Seules les factures non soldées avec une échéance dépassée ou dans les
          {{ configuration.jours_avant }} prochains jours seront relancées. Les factures déjà
          relancées pendant la période de refroidissement, soldées ou sans destinataire valide sont
          ignorées et comptabilisées dans le résultat.
        </p>

        <div class="form-actions full-span">
          <button type="submit" class="primary-button icon-button" :disabled="sending" title="Envoyer les relances" aria-label="Envoyer les relances">
            <AppIcon v-if="sending" name="loader" class="is-spinning" />
            <AppIcon v-else name="megaphone" />
            <span class="btn-label">{{ sending ? 'Envoi en cours...' : 'Envoyer les relances' }}</span>
          </button>
          <button type="button" class="ghost-button icon-button" :disabled="sending" @click="closeSendPanel" title="Annuler" aria-label="Annuler">
            <AppIcon name="x" />
            <span class="btn-label">Annuler</span>
          </button>
        </div>
      </form>

      <div v-if="sendResult" class="result-block" aria-live="polite">
        <div class="result-head">
          <div>
            <p class="mini-label">DERNIÈRE CAMPAGNE</p>
            <h3>Résultat de l’envoi</h3>
          </div>
          <span class="chip">{{ sendResult.factures_examinees }} facture(s) examinée(s)</span>
        </div>

        <div class="result-grid">
          <div class="result-item success">
            <span>Envoyées</span>
            <strong>{{ sendResult.relances_envoyees }}</strong>
          </div>
          <div class="result-item warning">
            <span>En retard</span>
            <strong>{{ sendResult.relances_retard }}</strong>
          </div>
          <div class="result-item info">
            <span>Échéance proche</span>
            <strong>{{ sendResult.relances_prochaines }}</strong>
          </div>
          <div class="result-item danger">
            <span>Échecs</span>
            <strong>{{ sendResult.echecs }}</strong>
          </div>
          <div class="result-item muted">
            <span>Déjà relancées</span>
            <strong>{{ sendResult.ignorees_recentes }}</strong>
          </div>
          <div class="result-item muted">
            <span>Soldées</span>
            <strong>{{ sendResult.ignorees_soldees }}</strong>
          </div>
          <div class="result-item muted">
            <span>Sans échéance</span>
            <strong>{{ sendResult.ignorees_sans_echeance }}</strong>
          </div>
          <div class="result-item muted">
            <span>Sans destinataire</span>
            <strong>{{ sendResult.ignorees_sans_destinataire }}</strong>
          </div>
        </div>

        <p class="inline-hint">
          Montant concerné par les relances réussies :
          <strong>{{ formatCurrency(sendResult.montant_relance) }}</strong>. Les échecs restent
          visibles dans le journal ci-dessous.
        </p>
      </div>
    </section>

    <section class="panel history-panel" aria-labelledby="history-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">SUIVI</p>
          <h2 id="history-title">Journal des relances</h2>
        </div>
        <div class="head-actions">
          <span class="chip">{{ pagination.total }} relance(s)</span>
          <button type="button" class="primary-button icon-button" @click="toggleSendPanel" title="Nouvelle campagne" aria-label="Nouvelle campagne">
            <AppIcon v-if="showSendPanel" name="x" />
            <AppIcon v-else name="megaphone" />
            <span class="btn-label">{{ showSendPanel ? 'Fermer' : 'Nouvelle campagne' }}</span>
          </button>
        </div>
      </div>

      <form class="filters-grid" @submit.prevent="loadHistory(1)">
        <label class="field-group search-field">
          <span>Recherche</span>
          <input
            v-model.trim="filters.search"
            type="search"
            placeholder="Référence, élève, destinataire..."
          />
        </label>

        <label class="field-group">
          <span>Année</span>
          <select v-model="filters.annee_scolaire_id" @change="loadHistory(1)">
            <option value="">Toutes les années</option>
            <option v-for="annee in annees" :key="annee.id" :value="String(annee.id)">
              {{ annee.nom }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Statut</span>
          <select v-model="filters.statut" @change="loadHistory(1)">
            <option value="">Tous les statuts</option>
            <option value="envoyee">Envoyée</option>
            <option value="echec">Échec</option>
          </select>
        </label>

        <label class="field-group">
          <span>Type</span>
          <select v-model="filters.type" @change="loadHistory(1)">
            <option value="">Tous les types</option>
            <option value="retard">Échéance dépassée</option>
            <option value="prochaine">Échéance proche</option>
          </select>
        </label>

        <label class="field-group">
          <span>Par page</span>
          <select v-model.number="filters.per_page" @change="loadHistory(1)">
            <option :value="10">10</option>
            <option :value="25">25</option>
            <option :value="50">50</option>
            <option :value="100">100</option>
          </select>
        </label>

        <div class="filter-actions full-span">
          <button type="submit" class="primary-button icon-button" :disabled="loading" title="Filtrer" aria-label="Filtrer">
            <AppIcon v-if="loading" name="loader" class="is-spinning" />
            <AppIcon v-else name="filter" />
            <span class="btn-label">{{ loading ? 'Chargement...' : 'Filtrer' }}</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="resetFilters" title="Réinitialiser" aria-label="Réinitialiser">
            <AppIcon name="rotate-ccw" />
            <span class="btn-label">Réinitialiser</span>
          </button>
        </div>
      </form>

      <p class="inline-hint config-hint">
        Envoi automatique quotidien à {{ configuration.heure }}. Une facture ne peut être relancée
        qu’une fois par période de {{ configuration.cooldown_jours }} jours, tous types confondus.
      </p>

      <p v-if="loading" class="empty-state" role="status">Chargement du journal...</p>

      <div v-else-if="relances.length" class="table-shell">
        <table>
          <thead>
            <tr>
              <th>Date</th>
              <th>Facture</th>
              <th>Élève / année</th>
              <th>Destinataire</th>
              <th>Type</th>
              <th>Échéances</th>
              <th>Solde</th>
              <th>Statut</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="relance in relances" :key="relance.id">
              <td>
                <strong>{{ formatDateOnly(relance.date_operation) }}</strong>
                <small class="table-subtext">{{ formatTimeOnly(relance.date_operation) }}</small>
              </td>
              <td>
                <strong>{{ relance.facture_reference }}</strong>
                <small class="table-subtext">{{ relance.facture_id ? 'Facture liée' : 'Facture supprimée' }}</small>
              </td>
              <td>
                {{ relance.eleve?.nom || 'Élève inconnu' }}
                <small class="table-subtext">{{ relance.annee_nom || 'Année supprimée' }}</small>
              </td>
              <td>
                {{ relance.destinataire }}
                <small class="table-subtext">{{ relance.canal === 'email' ? 'Email' : relance.canal }}</small>
              </td>
              <td>
                <span class="status-chip" :class="typeClass(relance.type)">
                  {{ typeLabel(relance.type) }}
                </span>
              </td>
              <td>
                <ul v-if="relance.echeances?.length" class="deadline-list">
                  <li v-for="echeance in relance.echeances.slice(0, 2)" :key="`${relance.id}-${echeance.id || echeance.libelle}`">
                    {{ echeance.libelle }} · {{ formatDateOnly(echeance.date_echeance) }}
                  </li>
                </ul>
                <small v-if="relance.echeances?.length > 2" class="table-subtext">
                  + {{ relance.echeances.length - 2 }} autre(s)
                </small>
                <span v-if="!relance.echeances?.length" class="table-subtext">—</span>
              </td>
              <td>{{ formatCurrency(relance.montant_solde) }}</td>
              <td>
                <span class="status-chip" :class="statusClass(relance.statut)">
                  {{ statusLabel(relance.statut) }}
                </span>
                <small v-if="relance.erreur" class="table-subtext error-text">Erreur journalisée</small>
              </td>
              <td>
                <button type="button" class="ghost-button compact-button icon-button" @click="openDetail(relance)" title="Détail" aria-label="Détail">
                  <AppIcon name="eye" />
                  <span class="btn-label">Détail</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p v-else class="empty-state">
        {{
          annees.length
            ? 'Aucune relance ne correspond aux filtres sélectionnés.'
            : 'Aucune année scolaire enregistrée. Créez d’abord une année et des factures.'
        }}
      </p>

      <div v-if="pagination.total > 0" class="pagination">
        <span>
          Page {{ pagination.current_page }} sur {{ pagination.last_page }} ·
          {{ pagination.total }} relance(s)
        </span>
        <div class="pagination-actions">
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loading || pagination.current_page <= 1"
            @click="loadHistory(pagination.current_page - 1)"
            title="Précédent" aria-label="Précédent">
            <AppIcon name="arrow-left" />
            <span class="btn-label">Précédent</span>
          </button>
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loading || pagination.current_page >= pagination.last_page"
            @click="loadHistory(pagination.current_page + 1)"
            title="Suivant" aria-label="Suivant">
            <AppIcon name="arrow-right" />
            <span class="btn-label">Suivant</span>
          </button>
        </div>
      </div>
    </section>

    <div v-if="detailRelance" class="detail-overlay" role="dialog" aria-modal="true" @click.self="closeDetail">
      <article class="detail-card">
        <header class="detail-head">
          <div>
            <p class="mini-label">DÉTAIL DE LA RELANCE</p>
            <h2>{{ detailRelance.facture_reference }}</h2>
          </div>
          <button type="button" class="ghost-button compact-button icon-button" @click="closeDetail" title="Fermer" aria-label="Fermer">
            <AppIcon name="x" />
            <span class="btn-label">Fermer</span>
          </button>
        </header>

        <div class="detail-grid">
          <div>
            <span class="detail-label">Élève</span>
            <strong>{{ detailRelance.eleve?.nom || 'Élève inconnu' }}</strong>
            <small>{{ detailRelance.annee_nom || 'Année non renseignée' }}</small>
          </div>
          <div>
            <span class="detail-label">Destinataire</span>
            <strong>{{ detailRelance.destinataire }}</strong>
            <small>{{ detailRelance.canal === 'email' ? 'Notification par email' : detailRelance.canal }}</small>
          </div>
          <div>
            <span class="detail-label">Type</span>
            <strong>{{ typeLabel(detailRelance.type) }}</strong>
            <span class="status-chip" :class="statusClass(detailRelance.statut)">
              {{ statusLabel(detailRelance.statut) }}
            </span>
          </div>
          <div>
            <span class="detail-label">Date de l’opération</span>
            <strong>{{ formatDateTime(detailRelance.date_operation) }}</strong>
            <small>Journée de campagne : {{ formatDateOnly(detailRelance.jour) }}</small>
          </div>
          <div>
            <span class="detail-label">Montant du solde</span>
            <strong>{{ formatCurrency(detailRelance.montant_solde) }}</strong>
          </div>
          <div>
            <span class="detail-label">Facture</span>
            <strong>{{ detailRelance.facture_reference }}</strong>
            <small>{{ detailRelance.facture_id ? `Identifiant #${detailRelance.facture_id}` : 'Facture supprimée du système' }}</small>
          </div>
        </div>

        <div v-if="detailRelance.echeances?.length" class="table-shell detail-lines">
          <table>
            <thead>
              <tr>
                <th>Libellé</th>
                <th>Échéance</th>
                <th>Montant</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="echeance in detailRelance.echeances" :key="echeance.id || echeance.libelle">
                <td>{{ echeance.libelle }}</td>
                <td>{{ formatDateOnly(echeance.date_echeance) }}</td>
                <td>{{ formatCurrency(echeance.montant) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <p v-else class="empty-state">Aucune échéance n’est détaillée pour cette relance.</p>

        <p v-if="detailRelance.erreur" class="feedback-banner error detail-error">
          {{ detailRelance.erreur }}
        </p>
      </article>
    </div>
  </div>
</template>

<script setup>
/**
 * Relances d'échéances (super administrateur).
 *
 * Permet de lancer une campagne et d'en suivre l'historique. Les règles
 * métier (cooldown, heure d'envoi planifiée) sont appliquées côté serveur ;
 * la vue se contente de transmettre les filtres et d'afficher le résultat.
 */
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, clearAuthSession, getStoredUser } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'
import { confirm } from '../composables/useConfirm'

const router = useRouter()
const user = ref(getStoredUser())
const annees = ref([])
const ecoles = ref([])
const classes = ref([])
const relances = ref([])
const loading = ref(false)
const sending = ref(false)
const showSendPanel = ref(false)
const sendPanel = ref(null)
const detailRelance = ref(null)
const sendResult = ref(null)

const feedback = reactive({
  message: '',
  type: 'success',
})

const filters = reactive({
  search: '',
  annee_scolaire_id: '',
  statut: '',
  type: '',
  per_page: 25,
})

const pagination = reactive({
  current_page: 1,
  last_page: 1,
  total: 0,
})

const resume = reactive({
  nombre_total: 0,
  nombre_envoyees: 0,
  nombre_echecs: 0,
  montant_relance: 0,
  derniere_relance: null,
})

const configuration = reactive({
  jours_avant: 7,
  cooldown_jours: 7,
  heure: '08:00',
})

const sendForm = reactive({
  annee_scolaire_id: '',
  ecole_id: '',
  classe_id: '',
})

const sendClasses = computed(() => {
  if (!sendForm.ecole_id) {
    return []
  }

  return classes.value.filter(
    (classe) => String(classe.ecole_id) === String(sendForm.ecole_id),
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

function formatTimeOnly(value) {
  if (!value) {
    return '—'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return '—'
  }

  return new Intl.DateTimeFormat('fr-FR', {
    hour: '2-digit',
    minute: '2-digit',
  }).format(date)
}

function formatDateTime(value) {
  if (!value) {
    return '—'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return '—'
  }

  return new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date)
}

function typeLabel(type) {
  return {
    retard: 'Échéance dépassée',
    prochaine: 'Échéance proche',
  }[type] || '—'
}

function typeClass(type) {
  return {
    retard: 'echoue',
    prochaine: 'en_attente',
  }[type] || 'neutral'
}

function statusLabel(status) {
  return {
    envoyee: 'Envoyée',
    echec: 'Échec',
  }[status] || '—'
}

function statusClass(status) {
  return {
    envoyee: 'valide',
    echec: 'echoue',
  }[status] || 'neutral'
}

function defaultYearId() {
  return String(
    annees.value.find((annee) => annee.active)?.id
      || annees.value[0]?.id
      || '',
  )
}

function syncConfiguration(data) {
  Object.assign(configuration, {
    jours_avant: Number(data?.jours_avant ?? 7),
    cooldown_jours: Number(data?.cooldown_jours ?? 7),
    heure: data?.heure || '08:00',
  })
}

function scrollToSendPanel() {
  nextTick(() => {
    sendPanel.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  })
}

function resetSendForm() {
  sendForm.annee_scolaire_id =
    filters.annee_scolaire_id || defaultYearId()
  sendForm.ecole_id = ''
  sendForm.classe_id = ''
}

function toggleSendPanel() {
  if (showSendPanel.value) {
    closeSendPanel()
    return
  }

  resetSendForm()
  sendResult.value = null
  showSendPanel.value = true
  scrollToSendPanel()
}

function closeSendPanel() {
  showSendPanel.value = false
}

function onSendEcoleChange() {
  sendForm.classe_id = ''
}

function buildFilterParams() {
  return {
    search: filters.search || undefined,
    annee_scolaire_id: filters.annee_scolaire_id || undefined,
    statut: filters.statut || undefined,
    type: filters.type || undefined,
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

async function loadHistory(page = 1) {
  loading.value = true
  setFeedback('')

  try {
    const { data } = await api.get('/superadmin/relances-echeances', {
      params: {
        ...buildFilterParams(),
        page,
      },
    })

    relances.value = Array.isArray(data.data) ? data.data : []
    annees.value = Array.isArray(data.annees) ? data.annees : []

    if (!sendForm.annee_scolaire_id) {
      sendForm.annee_scolaire_id = defaultYearId()
    }

    pagination.current_page = Number(data.current_page || page)
    pagination.last_page = Number(data.last_page || 1)
    pagination.total = Number(data.total || 0)

    Object.assign(resume, {
      nombre_total: Number(data.resume?.nombre_total || 0),
      nombre_envoyees: Number(data.resume?.nombre_envoyees || 0),
      nombre_echecs: Number(data.resume?.nombre_echecs || 0),
      montant_relance: Number(data.resume?.montant_relance || 0),
      derniere_relance: data.resume?.derniere_relance || null,
    })

    syncConfiguration(data.configuration)
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    relances.value = []
    setFeedback(extractError(err, 'Impossible de charger le journal des relances.'), 'error')
  } finally {
    loading.value = false
  }
}

function resetFilters() {
  filters.search = ''
  filters.annee_scolaire_id = ''
  filters.statut = ''
  filters.type = ''
  filters.per_page = 25
  loadHistory(1)
}

async function sendReminders() {
  if (!sendForm.annee_scolaire_id) {
    setFeedback('Sélectionnez l’année scolaire à relancer.', 'error')
    return
  }

  const annee = annees.value.find(
    (item) => String(item.id) === String(sendForm.annee_scolaire_id),
  )
  const ecole = ecoles.value.find(
    (item) => String(item.id) === String(sendForm.ecole_id),
  )
  const classe = sendClasses.value.find(
    (item) => String(item.id) === String(sendForm.classe_id),
  )
  const perimetre = [
    annee ? `année ${annee.nom}` : 'année sélectionnée',
    ecole ? `école ${ecole.nom}` : 'toutes les écoles',
    classe ? `classe ${classe.nom}` : 'toutes les classes',
  ].join(', ')

  const confirmed = await confirm({
    title: 'Envoyer les relances',
    message: `Les relances seront envoyées par email pour ${perimetre}. Les factures déjà relancées récemment seront ignorées.`,
    confirmLabel: 'Envoyer les relances',
    cancelLabel: 'Annuler',
    tone: 'primary',
  })

  if (!confirmed) {
    return
  }

  sending.value = true
  sendResult.value = null
  setFeedback('')

  try {
    const { data } = await api.post('/superadmin/relances-echeances/envoyer', {
      annee_scolaire_id: Number(sendForm.annee_scolaire_id),
      ecole_id: sendForm.ecole_id ? Number(sendForm.ecole_id) : undefined,
      classe_id: sendForm.classe_id ? Number(sendForm.classe_id) : undefined,
    })

    sendResult.value = data.resultat || null
    filters.annee_scolaire_id = String(sendForm.annee_scolaire_id)
    filters.statut = ''
    filters.type = ''
    filters.search = ''
    await loadHistory(1)

    const resultat = data.resultat || {}
    const details = [
      `${Number(resultat.relances_retard || 0)} en retard`,
      `${Number(resultat.relances_prochaines || 0)} à venir`,
      `${Number(resultat.echecs || 0)} échec(s)`,
    ].join(' · ')

    setFeedback(`${data.message || 'Campagne terminée.'} ${details}.`)
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    setFeedback(
      extractError(err, 'Impossible d’envoyer les relances. Réessayez dans quelques instants.'),
      'error',
    )
  } finally {
    sending.value = false
  }
}

function openDetail(relance) {
  detailRelance.value = relance
}

function closeDetail() {
  detailRelance.value = null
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
  await loadHistory(1)

  try {
    await loadReferenceData()
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    setFeedback(
      extractError(err, 'Impossible de charger les écoles et les classes.'),
      'error',
    )
  }
})
</script>

<style scoped>
/*
 * Page des relances : fond ivoire dégradé et espace supérieur pour la barre
 * flottante.
 */
.reminders-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

.reminders-backdrop {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.reminders-shell > :not(.reminders-backdrop):not(.floating-appbar) {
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
  color: var(--sp-gold-dark);
}

.hero-card h1,
.panel h2,
.panel h3,
.detail-card h2 {
  margin: 0;
  color: var(--sp-ink);
}

.hero-card h1 {
  font-size: clamp(2rem, 3vw, 3rem);
}

.hero-copy {
  max-width: 780px;
  margin: 12px 0 0;
  color: var(--sp-muted);
  line-height: 1.6;
}

.hero-actions,
.head-actions,
.form-actions,
.pagination-actions,
.filter-actions {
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

.stat-card .stat-date {
  font-size: clamp(1.2rem, 1.8vw, 1.6rem);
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

.chip.subtle {
  background: var(--sp-neutral-soft);
  color: var(--sp-muted);
}

.send-form {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
  padding: 18px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 16px;
  background: var(--sp-ivory-soft);
}

.filters-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  align-items: end;
  gap: 16px;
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
  grid-column: span 2;
  min-width: 180px;
}

.full-span {
  grid-column: 1 / -1;
}

.inline-hint {
  margin: 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
  line-height: 1.45;
}

.config-hint {
  margin-top: 14px;
  padding: 12px 16px;
  border-radius: 12px;
  background: var(--sp-ivory-soft);
  color: var(--sp-gold-dark);
}

.result-block {
  margin-top: 18px;
  padding: 18px;
  border: 1px solid #f1e7d3;
  border-radius: 16px;
  background: var(--sp-ivory-soft);
}

.result-head {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

.result-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 140px), 1fr));
  gap: 12px;
  margin: 16px 0;
}

.result-item {
  display: grid;
  gap: 4px;
  padding: 14px;
  border-radius: 12px;
  background: var(--sp-paper);
  border: 1px solid var(--sp-neutral-soft);
}

.result-item span {
  color: var(--sp-muted);
  font-size: 0.76rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
}

.result-item strong {
  color: var(--sp-ink);
  font-size: 1.35rem;
  font-variant-numeric: tabular-nums;
}

.result-item.success {
  border-color: #bbf7d0;
}

.result-item.warning {
  border-color: #fde68a;
}

.result-item.info {
  border-color: #bae6fd;
}

.result-item.danger {
  border-color: #f6d3ce;
}

.table-shell {
  margin-top: 18px;
  overflow: auto;
  border-radius: 18px;
}

.table-shell table {
  width: 100%;
  min-width: 1180px;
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

.error-text {
  color: var(--sp-red);
  font-weight: 700;
}

.deadline-list {
  margin: 0;
  padding: 0;
  list-style: none;
  display: grid;
  gap: 4px;
  color: var(--sp-muted);
  font-size: 0.82rem;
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

.status-chip.valide,
.status-chip.envoyee {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.status-chip.en_attente,
.status-chip.prochaine {
  background: #f7ecd5;
  color: var(--sp-gold-dark);
}

.status-chip.echoue,
.status-chip.retard {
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
  background: var(--sp-paper);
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
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 14px;
  background: var(--sp-ivory-soft);
}

.detail-grid strong,
.detail-grid small {
  display: block;
  overflow-wrap: anywhere;
}

.detail-grid strong {
  color: var(--sp-ink);
}

.detail-grid small {
  margin-top: 4px;
  color: var(--sp-muted);
}

.detail-label {
  display: block;
  margin-bottom: 6px;
  color: var(--sp-muted);
  font-size: 0.76rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.08em;
}

.detail-lines table {
  min-width: 620px;
}

.detail-error {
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

.primary-button:hover:not(:disabled),
.secondary-button:hover:not(:disabled) {
  box-shadow: 0 13px 26px rgba(138, 106, 47, 0.24);
  transform: translateY(-1px);
}

.ghost-button:hover:not(:disabled) {
  background: #e5ddcf;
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
  .send-form,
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
  .reminders-shell {
    padding: 132px 14px 28px;
  }

  .hero-card,
  .panel-head,
  .pagination,
  .detail-head,
  .result-head {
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

  .send-form,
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
  .reminders-shell {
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
  .form-actions button {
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
