<template>
  <!--
    Journal d'audit (super administrateur).

    Trace les actions administratives sensibles (créations, modifications,
    suppressions, changements de statut, campagnes de relances). Les données
    sensibles sont expurgées et la rétention est bornée par la configuration
    (`configuration.retention_jours`). Lecture seule.
  -->
  <div class="journal-shell">
    <!-- Fond décoratif : grille estompée, sans interaction. -->
    <div class="journal-backdrop"></div>

    <!-- Barre de navigation de l'espace administrateur. -->
    <DashboardAppBar
      :user="user"
      status="Administrateur connecté"
      home-path="/superadmin"
      @logout="logout"
    />

    <!-- En-tête : retour au tableau de bord et actualisation. -->
    <header class="hero-card">
      <div>
        <p class="eyebrow">SÉCURITÉ & TRAÇABILITÉ</p>
        <h1>Journal d’audit</h1>
        <p class="hero-copy">
          Consultez les actions administratives sensibles : créations, modifications,
          suppressions, changements de statut de paiement et campagnes de relances. Les données
          sensibles sont expurgées et les entrées sont conservées
          {{ configuration.retention_jours }} jours.
        </p>
      </div>

      <div class="hero-actions">
        <button type="button" class="secondary-button icon-button" @click="router.push('/superadmin')" title="Retour au dashboard" aria-label="Retour au dashboard">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour au dashboard</span>
        </button>
        <button type="button" class="primary-button icon-button" :disabled="loading" @click="loadJournal(1)" title="Actualiser" aria-label="Actualiser">
          <AppIcon v-if="loading" name="loader" class="is-spinning" />
          <AppIcon v-else name="refresh" />
          <span class="btn-label">{{ loading ? 'Chargement...' : 'Actualiser' }}</span>
        </button>
      </div>
    </header>

    <!-- Bandeau de retour (succès ou erreur). -->
    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]">
      {{ feedback.message }}
    </p>

    <section class="stats-grid" aria-label="Résumé du journal d’audit">
      <article class="stat-card teal">
        <span class="stat-label">Entrées</span>
        <strong>{{ resume.total }}</strong>
        <p>Actions correspondant aux filtres</p>
      </article>

      <article class="stat-card blue">
        <span class="stat-label">Succès</span>
        <strong>{{ resume.succes }}</strong>
        <p>Réponses HTTP 2xx</p>
      </article>

      <article class="stat-card gold">
        <span class="stat-label">Refus</span>
        <strong>{{ resume.refuses }}</strong>
        <p>Validation, droits ou conflits (4xx)</p>
      </article>

      <article class="stat-card dark">
        <span class="stat-label">Erreurs</span>
        <strong>{{ resume.erreurs }}</strong>
        <p>Réponses serveur (5xx)</p>
      </article>

      <article class="stat-card">
        <span class="stat-label">Dernier événement</span>
        <strong class="stat-date">{{ formatDateOnly(resume.dernier_evenement) }}</strong>
        <p>
          {{ formatTimeOnly(resume.dernier_evenement) }} · rétention
          {{ configuration.retention_jours }} jours
        </p>
      </article>
    </section>

    <section class="panel filter-panel" aria-labelledby="journal-filters-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">FILTRES</p>
          <h2 id="journal-filters-title">Rechercher dans le journal</h2>
        </div>
        <span class="chip">{{ pagination.total }} entrée(s)</span>
      </div>

      <form class="filters-grid" @submit.prevent="loadJournal(1)">
        <label class="field-group search-field">
          <span>Recherche</span>
          <input
            v-model.trim="filters.search"
            type="search"
            placeholder="Utilisateur, email, action, chemin, IP..."
          />
        </label>

        <label class="field-group">
          <span>Action</span>
          <select v-model="filters.action" @change="loadJournal(1)">
            <option value="">Toutes les actions</option>
            <option v-for="action in options.actions" :key="action.valeur" :value="action.valeur">
              {{ action.libelle }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Utilisateur</span>
          <select v-model="filters.user_id" @change="loadJournal(1)">
            <option value="">Tous les utilisateurs</option>
            <option
              v-for="utilisateur in options.utilisateurs"
              :key="utilisateur.id"
              :value="String(utilisateur.id)"
            >
              {{ utilisateur.nom }} · {{ utilisateur.email }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Résultat</span>
          <select v-model="filters.resultat" @change="loadJournal(1)">
            <option value="">Tous les résultats</option>
            <option value="succes">Succès (2xx)</option>
            <option value="refuse">Refusé (4xx)</option>
            <option value="erreur">Erreur (5xx)</option>
          </select>
        </label>

        <label class="field-group">
          <span>Méthode</span>
          <select v-model="filters.methode" @change="loadJournal(1)">
            <option value="">Toutes les méthodes</option>
            <option value="POST">POST</option>
            <option value="PUT">PUT</option>
            <option value="PATCH">PATCH</option>
            <option value="DELETE">DELETE</option>
          </select>
        </label>

        <label class="field-group">
          <span>Statut HTTP</span>
          <input
            v-model.trim="filters.statut"
            type="number"
            min="100"
            max="599"
            inputmode="numeric"
            placeholder="Ex. 422"
          />
        </label>

        <label class="field-group">
          <span>Du</span>
          <input v-model="filters.du" type="date" />
        </label>

        <label class="field-group">
          <span>Au</span>
          <input v-model="filters.au" type="date" />
        </label>

        <label class="field-group">
          <span>Par page</span>
          <select v-model.number="filters.per_page" @change="loadJournal(1)">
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
        Chaque action est enregistrée après la réponse HTTP, y compris les tentatives refusées.
        Les mots de passe, tokens et codes secrets ne sont jamais conservés en clair. La purge
        automatique s’exécute chaque jour à 03:15 et conserve
        {{ configuration.retention_jours }} jours d’historique.
      </p>
    </section>

    <section class="panel history-panel" aria-labelledby="journal-history-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">SUIVI</p>
          <h2 id="journal-history-title">Entrées du journal</h2>
        </div>
        <div class="head-actions">
          <span class="chip subtle">{{ pagination.total }} entrée(s)</span>
        </div>
      </div>

      <p v-if="loading" class="empty-state" role="status">Chargement du journal...</p>

      <div v-else-if="entries.length" class="table-shell">
        <table>
          <caption class="visually-hidden">
            Liste des actions administratives enregistrées dans le journal d’audit
          </caption>
          <thead>
            <tr>
              <th>Date</th>
              <th>Utilisateur</th>
              <th>Action</th>
              <th>Méthode</th>
              <th>Chemin</th>
              <th>Statut</th>
              <th>Adresse IP</th>
              <th>Détail</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="entry in entries" :key="entry.id">
              <td>
                <strong>{{ formatDateOnly(entry.cree_le) }}</strong>
                <small class="table-subtext">{{ formatTimeOnly(entry.cree_le) }}</small>
              </td>
              <td>
                <strong>{{ entry.utilisateur_nom || 'Utilisateur supprimé' }}</strong>
                <small class="table-subtext">
                  {{ entry.utilisateur_email || 'Trace conservée sans compte' }}
                </small>
              </td>
              <td>
                <strong>{{ entry.action_libelle }}</strong>
                <small class="table-subtext"><code>{{ entry.action }}</code></small>
              </td>
              <td>
                <span class="method-pill" :class="methodClass(entry.methode)">
                  {{ entry.methode }}
                </span>
              </td>
              <td>
                <code class="path-code">{{ entry.chemin }}</code>
              </td>
              <td>
                <span class="status-chip" :class="entry.resultat">
                  {{ entry.statut_http }}
                </span>
                <small class="table-subtext">{{ resultLabel(entry.resultat) }}</small>
              </td>
              <td>
                <code>{{ entry.ip_address || '—' }}</code>
              </td>
              <td>
                <button
                  type="button"
                  class="ghost-button compact-button icon-button"
                  @click="openDetail(entry.id)"
                  title="Détail" aria-label="Détail">
                  <AppIcon name="eye" />
                  <span class="btn-label">Détail</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p v-else class="empty-state">
        Aucune entrée ne correspond aux filtres sélectionnés. Les actions administratives
        apparaîtront ici dès qu’une mutation sera effectuée.
      </p>

      <div v-if="pagination.total > 0" class="pagination">
        <span>
          Page {{ pagination.current_page }} sur {{ pagination.last_page }} ·
          {{ pagination.total }} entrée(s)
        </span>
        <div class="pagination-actions">
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loading || pagination.current_page <= 1"
            @click="loadJournal(pagination.current_page - 1)"
            title="Précédent" aria-label="Précédent">
            <AppIcon name="arrow-left" />
            <span class="btn-label">Précédent</span>
          </button>
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loading || pagination.current_page >= pagination.last_page"
            @click="loadJournal(pagination.current_page + 1)"
            title="Suivant" aria-label="Suivant">
            <AppIcon name="arrow-right" />
            <span class="btn-label">Suivant</span>
          </button>
        </div>
      </div>
    </section>

    <div
      v-if="detail || detailLoading"
      class="detail-overlay"
      role="dialog"
      aria-modal="true"
      aria-labelledby="journal-detail-title"
      @click.self="closeDetail"
    >
      <article class="detail-card">
        <header class="detail-head">
          <div>
            <p class="mini-label">DÉTAIL DE L’ACTION</p>
            <h2 id="journal-detail-title">
              {{ detail?.action_libelle || 'Chargement de l’entrée...' }}
            </h2>
          </div>
          <button type="button" class="ghost-button compact-button icon-button" @click="closeDetail" title="Fermer" aria-label="Fermer">
            <AppIcon name="x" />
            <span class="btn-label">Fermer</span>
          </button>
        </header>

        <p v-if="detailLoading" class="empty-state" role="status">Chargement du détail...</p>

        <template v-else-if="detail">
          <div class="detail-grid">
            <div>
              <span class="detail-label">Date</span>
              <strong>{{ formatDateTime(detail.cree_le) }}</strong>
              <small>Entrée #{{ detail.id }}</small>
            </div>
            <div>
              <span class="detail-label">Utilisateur</span>
              <strong>{{ detail.utilisateur_nom || 'Utilisateur supprimé' }}</strong>
              <small>{{ detail.utilisateur_email || 'Trace conservée sans compte' }}</small>
            </div>
            <div>
              <span class="detail-label">Action</span>
              <strong>{{ detail.action_libelle }}</strong>
              <small><code>{{ detail.action }}</code></small>
            </div>
            <div>
              <span class="detail-label">Réponse HTTP</span>
              <strong>{{ detail.methode }} · {{ detail.statut_http }}</strong>
              <span class="status-chip" :class="detail.resultat">
                {{ resultLabel(detail.resultat) }}
              </span>
            </div>
            <div>
              <span class="detail-label">Chemin</span>
              <strong class="breakable"><code>{{ detail.chemin }}</code></strong>
              <small>{{ detail.route_nom || 'Route non nommée' }}</small>
            </div>
            <div>
              <span class="detail-label">Adresse IP</span>
              <strong>{{ detail.ip_address || 'Non renseignée' }}</strong>
              <small class="breakable">{{ detail.user_agent || 'User-agent non renseigné' }}</small>
            </div>
          </div>

          <section class="payload-block" aria-labelledby="journal-payload-title">
            <div class="panel-head">
              <div>
                <p class="mini-label">PAYLOAD EXPURGÉ</p>
                <h3 id="journal-payload-title">Données transmises</h3>
              </div>
              <span class="chip subtle">Secrets masqués</span>
            </div>

            <pre v-if="detail.payload" class="payload-code">{{ formatPayload(detail.payload) }}</pre>
            <p v-else class="empty-state">
              Aucune donnée n’a été transmise avec cette requête.
            </p>
          </section>

          <p class="inline-hint detail-note">
            Cette entrée est immuable depuis l’interface. Seule la commande de purge planifiée
            supprime les entrées au-delà de {{ configuration.retention_jours }} jours.
          </p>
        </template>
      </article>
    </div>
  </div>
</template>

<script setup>
/**
 * Journal d'audit (super administrateur).
 *
 * Les entrées sont chargées depuis l'API avec pagination et filtres. La vue
 * ne fait qu'afficher : l'expurgation des données sensibles et la rétention
 * sont appliquées côté serveur.
 */
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, clearAuthSession, getStoredUser } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'

const router = useRouter()
const user = ref(getStoredUser())
const entries = ref([])
const loading = ref(false)
const detail = ref(null)
const detailLoading = ref(false)

const feedback = reactive({
  message: '',
  type: 'success',
})

const filters = reactive({
  search: '',
  action: '',
  user_id: '',
  resultat: '',
  methode: '',
  statut: '',
  du: '',
  au: '',
  per_page: 25,
})

const pagination = reactive({
  current_page: 1,
  last_page: 1,
  total: 0,
})

const resume = reactive({
  total: 0,
  succes: 0,
  refuses: 0,
  erreurs: 0,
  dernier_evenement: null,
})

const options = reactive({
  actions: [],
  utilisateurs: [],
})

const configuration = reactive({
  retention_jours: 365,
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

function resultLabel(resultat) {
  return {
    succes: 'Succès',
    refuse: 'Refusé',
    erreur: 'Erreur',
    autre: 'Autre',
  }[resultat] || '—'
}

function methodClass(methode) {
  return String(methode || '').toLowerCase()
}

function formatPayload(payload) {
  try {
    return JSON.stringify(payload, null, 2)
  } catch {
    return 'Payload non affichable.'
  }
}

function buildFilterParams() {
  return {
    search: filters.search || undefined,
    action: filters.action || undefined,
    user_id: filters.user_id || undefined,
    resultat: filters.resultat || undefined,
    methode: filters.methode || undefined,
    statut: filters.statut || undefined,
    du: filters.du || undefined,
    au: filters.au || undefined,
    per_page: filters.per_page,
  }
}

async function loadJournal(page = 1) {
  loading.value = true
  setFeedback('')

  try {
    const { data } = await api.get('/superadmin/journal', {
      params: {
        ...buildFilterParams(),
        page,
      },
    })

    entries.value = Array.isArray(data.data) ? data.data : []

    pagination.current_page = Number(data.current_page || page)
    pagination.last_page = Number(data.last_page || 1)
    pagination.total = Number(data.total || 0)

    Object.assign(resume, {
      total: Number(data.resume?.total || 0),
      succes: Number(data.resume?.succes || 0),
      refuses: Number(data.resume?.refuses || 0),
      erreurs: Number(data.resume?.erreurs || 0),
      dernier_evenement: data.resume?.dernier_evenement || null,
    })

    options.actions = Array.isArray(data.options?.actions) ? data.options.actions : []
    options.utilisateurs = Array.isArray(data.options?.utilisateurs)
      ? data.options.utilisateurs
      : []

    configuration.retention_jours = Number(data.configuration?.retention_jours ?? 365)
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    entries.value = []
    pagination.total = 0
    setFeedback(extractError(err, 'Impossible de charger le journal d’audit.'), 'error')
  } finally {
    loading.value = false
  }
}

async function openDetail(id) {
  detail.value = null
  detailLoading.value = true
  setFeedback('')

  try {
    const { data } = await api.get(`/superadmin/journal/${id}`)
    detail.value = data.data || null
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    setFeedback(
      extractError(err, 'Impossible de charger le détail de cette entrée.'),
      'error',
    )
  } finally {
    detailLoading.value = false
  }
}

function closeDetail() {
  detail.value = null
  detailLoading.value = false
}

function resetFilters() {
  filters.search = ''
  filters.action = ''
  filters.user_id = ''
  filters.resultat = ''
  filters.methode = ''
  filters.statut = ''
  filters.du = ''
  filters.au = ''
  filters.per_page = 25
  loadJournal(1)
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

function handleKeydown(event) {
  if (event.key === 'Escape' && (detail.value || detailLoading.value)) {
    closeDetail()
  }
}

onMounted(() => {
  loadJournal(1)
  document.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  document.removeEventListener('keydown', handleKeydown)
})
</script>

<style scoped>
/*
 * Page du journal : fond ivoire dégradé et espace supérieur pour la barre
 * flottante.
 */
.journal-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

.journal-backdrop {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.journal-shell > :not(.journal-backdrop):not(.floating-appbar) {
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
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr));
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

.table-shell {
  margin-top: 18px;
  overflow: auto;
  border-radius: 18px;
}

.table-shell table {
  width: 100%;
  min-width: 1240px;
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
  overflow-wrap: anywhere;
}

.table-subtext code,
.path-code {
  color: var(--sp-gold-dark);
  font-size: 0.8rem;
  overflow-wrap: anywhere;
}

.path-code {
  display: inline-block;
  max-width: 360px;
  padding: 4px 8px;
  border-radius: 7px;
  background: var(--sp-ivory-warm);
}

.method-pill {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 66px;
  border-radius: 999px;
  padding: 6px 10px;
  background: var(--sp-neutral-soft);
  color: var(--sp-muted);
  font-size: 0.72rem;
  font-weight: 900;
  letter-spacing: 0.06em;
}

.method-pill.post {
  background: #dcefe6;
  color: var(--sp-green);
}

.method-pill.put,
.method-pill.patch {
  background: #fbf3e3;
  color: var(--sp-gold-dark);
}

.method-pill.delete {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.status-chip {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 52px;
  border-radius: 999px;
  padding: 6px 10px;
  font-size: 0.76rem;
  font-weight: 900;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.02em;
}

.status-chip.succes {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.status-chip.refuse {
  background: #fbf3e3;
  color: var(--sp-gold-dark);
}

.status-chip.erreur {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.status-chip.autre {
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
  font-size: 0.85rem;
}

.empty-state {
  margin: 18px 0 0;
  padding: 22px;
  border: 1px dashed #d8cfc0;
  border-radius: 14px;
  color: var(--sp-muted);
  text-align: center;
  line-height: 1.5;
}

.detail-overlay {
  position: fixed;
  inset: 0;
  z-index: 80;
  display: grid;
  place-items: center;
  padding: 24px;
  background: rgba(16, 35, 63, 0.45);
  backdrop-filter: blur(4px);
}

.detail-card {
  width: min(960px, 100%);
  max-height: 90vh;
  overflow: auto;
  padding: clamp(20px, 3vw, 30px);
  border-radius: 22px;
}

.detail-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 20px;
}

.detail-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
}

.detail-grid > div {
  display: grid;
  gap: 4px;
  padding: 14px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 12px;
  background: var(--sp-ivory-soft);
}

.detail-label {
  color: var(--sp-gold-dark);
  font-size: 0.68rem;
  font-weight: 900;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.detail-grid strong {
  color: var(--sp-ink);
  overflow-wrap: anywhere;
  line-height: 1.35;
}

.detail-grid small {
  color: var(--sp-muted);
  overflow-wrap: anywhere;
  font-size: 0.76rem;
  line-height: 1.4;
}

.breakable,
.breakable code {
  overflow-wrap: anywhere;
  word-break: break-word;
}

.payload-block {
  margin-top: 20px;
  padding: 16px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 16px;
  background: var(--sp-ivory-soft);
}

.payload-code {
  max-height: 340px;
  margin: 0;
  overflow: auto;
  padding: 16px;
  border-radius: 12px;
  background: var(--sp-navy);
  color: #e9d4a4;
  font-size: 0.82rem;
  line-height: 1.55;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.detail-note {
  margin-top: 16px;
}

.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

@media (max-width: 1100px) {
  .filters-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .detail-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 760px) {
  .journal-shell {
    padding-top: 134px;
  }

  .hero-card {
    flex-direction: column;
  }

  .hero-actions {
    width: 100%;
    flex-direction: row;
    align-items: stretch;
  }

  .hero-actions button {
    flex: 1 1 180px;
  }

  .filters-grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .search-field {
    grid-column: 1 / -1;
  }

  .detail-grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .detail-overlay {
    padding: 12px;
  }

  .detail-card {
    max-height: 94vh;
    padding: 18px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .stat-card,
  .panel,
  .hero-card,
  .detail-card {
    transition: none;
  }
}
</style>
