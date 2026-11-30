<template>
  <div class="receipts-shell">
    <div class="receipts-backdrop"></div>

    <DashboardAppBar
      :user="user"
      :status="isAdmin ? 'Administrateur connecté' : 'Compte actif'"
      :home-path="homePath"
      @logout="logout"
    />

    <header class="hero-card">
      <div>
        <p class="eyebrow">{{ isAdmin ? 'ARCHIVES ADMINISTRATEUR' : 'ARCHIVES PARENT' }}</p>
        <h1>Reçus</h1>
        <p class="hero-copy">
          {{
            isAdmin
              ? 'Retrouvez chaque reçu émis, vérifiez son statut et imprimez une copie officielle. Les informations affichées sont figées au moment de l’émission.'
              : 'Retrouvez les reçus de vos paiements, contrôlez leur authenticité et imprimez-les à tout moment. Les informations restent inchangées même après une mise à jour du dossier.'
          }}
        </p>
      </div>

      <div class="hero-actions">
        <button type="button" class="secondary-button icon-button" @click="router.push(homePath)" title="Retour au dashboard" aria-label="Retour au dashboard">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour au dashboard</span>
        </button>
        <RouterLink class="primary-button hero-link icon-button" to="/recus" title="Vérifier un reçu" aria-label="Vérifier un reçu">
          <AppIcon name="shield-check" />
          <span class="btn-label">Vérifier un reçu</span>
        </RouterLink>
      </div>
    </header>

    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]" role="status">
      {{ feedback.message }}
    </p>

    <section class="panel filter-panel" aria-labelledby="receipts-filters-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">FILTRES</p>
          <h2 id="receipts-filters-title">Recherche dans le registre</h2>
        </div>
        <span class="chip">{{ summary.total }} reçu(s)</span>
      </div>

      <form class="filters-grid" :class="{ 'filters-grid--admin': isAdmin }" @submit.prevent="applyFilters">
        <label class="field-group">
          <span>Recherche</span>
          <input
            v-model.trim="filters.search"
            type="search"
            name="search"
            placeholder="Code, référence, élève, école…"
            autocomplete="off"
          />
        </label>

        <label v-if="isAdmin" class="field-group">
          <span>École</span>
          <select v-model="filters.ecole_id" name="ecole_id">
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Statut du paiement</span>
          <select v-model="filters.statut" name="statut">
            <option value="">Tous les statuts</option>
            <option value="valide">Validé</option>
            <option value="en_attente">En attente</option>
            <option value="echoue">Échoué</option>
          </select>
        </label>

        <label class="field-group">
          <span>Émis du</span>
          <input v-model="filters.date_debut" type="date" name="date_debut" />
        </label>

        <label class="field-group">
          <span>Émis au</span>
          <input v-model="filters.date_fin" type="date" name="date_fin" />
        </label>

        <div class="filter-actions">
          <button type="submit" class="primary-button icon-button" :disabled="loading" title="Actualiser" aria-label="Actualiser">
            <AppIcon v-if="loading" name="loader" class="is-spinning" />
            <AppIcon v-else name="refresh" />
            <span class="btn-label">{{ loading ? 'Chargement…' : 'Actualiser' }}</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="resetFilters" title="Réinitialiser" aria-label="Réinitialiser">
            <AppIcon name="rotate-ccw" />
            <span class="btn-label">Réinitialiser</span>
          </button>
        </div>
      </form>

      <p class="inline-hint">
        La recherche porte sur le code du reçu, la référence de transaction, l’élève, l’école et la
        classe{{ isAdmin ? ', ainsi que le parent' : '' }}. Les dates correspondent à la date
        d’émission du reçu.
      </p>
    </section>

    <section class="stats-grid" aria-label="Résumé des reçus filtrés">
      <article class="stat-card ivory">
        <span class="stat-label">Reçus émis</span>
        <strong>{{ summary.total }}</strong>
        <p>Documents correspondant aux filtres</p>
      </article>

      <article class="stat-card dark">
        <span class="stat-label">Montant cumulé</span>
        <strong>{{ formatCurrency(summary.montant_total) }}</strong>
        <p>Montant total des reçus affichés</p>
      </article>

      <article class="stat-card gold">
        <span class="stat-label">Validés</span>
        <strong>{{ summary.valides }}</strong>
        <p>Paiements confirmés</p>
      </article>

      <article class="stat-card ivory">
        <span class="stat-label">En attente</span>
        <strong>{{ summary.en_attente }}</strong>
        <p>{{ summary.echoues }} reçu(s) avec paiement échoué</p>
      </article>
    </section>

    <section class="panel list-panel" aria-labelledby="receipts-list-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">REGISTRE</p>
          <h2 id="receipts-list-title">Reçus émis</h2>
        </div>
        <span class="chip">{{ pagination.total }} document(s)</span>
      </div>

      <p v-if="loading" class="empty-state">Chargement des reçus…</p>

      <div v-else-if="receipts.length" class="receipts-results">
        <div class="table-shell">
          <table>
            <caption class="visually-hidden">
              Liste des reçus émis, avec code, élève, école, montant et statut du paiement
            </caption>
            <thead>
              <tr>
                <th>Reçu</th>
                <th>Élève</th>
                <th>École</th>
                <th v-if="isAdmin">Parent</th>
                <th>Montant</th>
                <th>Statut</th>
                <th><span class="visually-hidden">Action</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="recu in receipts" :key="recu.id">
                <td class="receipt-cell">
                  <button type="button" class="code-button" @click="openReceipt(recu)">
                    <span class="receipt-code">{{ recu.code_formate || formatCode(recu.code) }}</span>
                    <span class="receipt-date">{{ formatDate(recu.emis_le) }}</span>
                  </button>
                </td>
                <td>
                  <strong class="cell-strong">{{ recu.eleve_nom }}</strong>
                  <small class="table-subtext">{{ recu.classe_nom || 'Classe non précisée' }}</small>
                </td>
                <td>{{ recu.ecole_nom || '—' }}</td>
                <td v-if="isAdmin" class="parent-cell">{{ recu.parent_nom || '—' }}</td>
                <td class="amount-cell">{{ formatCurrency(recu.montant) }}</td>
                <td>
                  <span :class="['status-chip', recu.statut_paiement]">
                    {{ statusLabel(recu.statut_paiement) }}
                  </span>
                </td>
                <td class="action-cell">
                  <button type="button" class="ghost-button compact-button icon-button" @click="openReceipt(recu)" title="Ouvrir" aria-label="Ouvrir">
                    <AppIcon name="external-link" />
                    <span class="btn-label">Ouvrir</span>
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="receipt-mobile-list">
          <button
            v-for="recu in receipts"
            :key="`mobile-${recu.id}`"
            type="button"
            class="mobile-receipt-card"
            :aria-label="`Ouvrir le reçu ${recu.code_formate || recu.code}`"
            @click="openReceipt(recu)"
          >
            <span class="mobile-card-head">
              <span class="receipt-code">{{ recu.code_formate || formatCode(recu.code) }}</span>
              <span :class="['status-chip', recu.statut_paiement]">
                {{ statusLabel(recu.statut_paiement) }}
              </span>
            </span>

            <span class="mobile-card-student">{{ recu.eleve_nom }}</span>
            <span class="mobile-card-school">{{ recu.ecole_nom || '—' }}</span>
            <span v-if="isAdmin" class="mobile-card-parent">Parent : {{ recu.parent_nom || 'Non précisé' }}</span>

            <span class="mobile-card-foot">
              <span>{{ formatDate(recu.emis_le) }}</span>
              <strong>{{ formatCurrency(recu.montant) }}</strong>
              <span class="mobile-card-open">Ouvrir</span>
            </span>
          </button>
        </div>
      </div>

      <p v-else class="empty-state">
        {{ filters.search || filters.statut || filters.ecole_id || filters.date_debut || filters.date_fin
          ? 'Aucun reçu ne correspond à ces filtres.'
          : 'Aucun reçu n’a encore été émis.' }}
      </p>

      <div v-if="pagination.last_page > 1" class="pagination" aria-label="Pagination des reçus">
        <button
          type="button"
          class="ghost-button icon-button"
          :disabled="loading || pagination.current_page <= 1"
          @click="loadReceipts(pagination.current_page - 1)"
          title="Précédent" aria-label="Précédent">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Précédent</span>
        </button>
        <span>
          Page {{ pagination.current_page }} sur {{ pagination.last_page }} ·
          {{ pagination.total }} reçu(s)
        </span>
        <button
          type="button"
          class="ghost-button icon-button"
          :disabled="loading || pagination.current_page >= pagination.last_page"
          @click="loadReceipts(pagination.current_page + 1)"
          title="Suivant" aria-label="Suivant">
          <AppIcon name="arrow-right" />
          <span class="btn-label">Suivant</span>
        </button>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  api,
  clearAuthSession,
  getApiErrorMessage,
  getStoredUser,
} from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'

const props = defineProps({
  mode: {
    type: String,
    default: 'parent',
    validator: (value) => ['parent', 'superadmin'].includes(value),
  },
})

const router = useRouter()
const user = ref(getStoredUser())

const isAdmin = computed(() => props.mode === 'superadmin')
const apiBase = computed(() => (isAdmin.value ? '/superadmin/recus' : '/parent/recus'))
const homePath = computed(() => (isAdmin.value ? '/superadmin' : '/parent'))
const detailRoute = computed(() =>
  isAdmin.value ? 'superadmin-receipt' : 'parent-receipt',
)

const receipts = ref([])
const ecoles = ref([])
const loading = ref(false)
const feedback = reactive({ message: '', type: 'success' })

const summary = ref({
  total: 0,
  montant_total: 0,
  valides: 0,
  en_attente: 0,
  echoues: 0,
})

const pagination = reactive({
  current_page: 1,
  last_page: 1,
  total: 0,
  per_page: 25,
})

const filters = reactive({
  search: '',
  statut: '',
  ecole_id: '',
  date_debut: '',
  date_fin: '',
  per_page: 25,
})

function buildParams(page) {
  const params = { ...filters, page }

  return Object.fromEntries(
    Object.entries(params).filter(([, value]) => value !== '' && value !== null && value !== undefined),
  )
}

function setFeedback(message, type = 'success') {
  feedback.message = message
  feedback.type = type
}

async function loadReceipts(page = 1) {
  loading.value = true
  setFeedback('')

  try {
    const { data } = await api.get(apiBase.value, { params: buildParams(page) })

    receipts.value = data.data || []
    summary.value = data.summary || {
      total: 0,
      montant_total: 0,
      valides: 0,
      en_attente: 0,
      echoues: 0,
    }

    pagination.current_page = data.current_page || 1
    pagination.last_page = data.last_page || 1
    pagination.total = data.total || 0
    pagination.per_page = data.per_page || filters.per_page
  } catch (err) {
    if (err.response?.status === 401) {
      clearAuthSession()
      router.push('/login')
      return
    }

    receipts.value = []
    setFeedback(getApiErrorMessage(err, 'Impossible de charger les reçus.'), 'error')
  } finally {
    loading.value = false
  }
}

async function loadEcoles() {
  if (!isAdmin.value) {
    return
  }

  try {
    const { data } = await api.get('/superadmin/ecoles', { params: { all: 1 } })
    ecoles.value = Array.isArray(data) ? data : data.data || []
  } catch {
    ecoles.value = []
  }
}

function applyFilters() {
  loadReceipts(1)
}

function resetFilters() {
  filters.search = ''
  filters.statut = ''
  filters.ecole_id = ''
  filters.date_debut = ''
  filters.date_fin = ''
  loadReceipts(1)
}

function openReceipt(recu) {
  router.push({ name: detailRoute.value, params: { code: recu.code } })
}

function statusLabel(statut) {
  return (
    {
      valide: 'Validé',
      en_attente: 'En attente',
      echoue: 'Échoué',
    }[statut] || 'Inconnu'
  )
}

function formatCurrency(value) {
  return new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: 'XOF',
    maximumFractionDigits: 0,
  }).format(Number(value || 0))
}

function formatDate(value) {
  if (!value) {
    return '—'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return '—'
  }

  return date.toLocaleDateString('fr-FR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  })
}

function formatCode(value) {
  const normalized = String(value || '')
    .toUpperCase()
    .replace(/[^A-Z0-9]/g, '')

  return normalized.match(/.{1,4}/g)?.join('-') || normalized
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

onMounted(() => {
  loadReceipts()
  loadEcoles()
})
</script>

<style scoped>
.receipts-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 44px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

.receipts-backdrop {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.receipts-shell > :not(.receipts-backdrop):not(.floating-appbar) {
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
}

.hero-card {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 24px;
  padding: clamp(24px, 3vw, 34px);
  border-radius: 24px;
  background:
    radial-gradient(circle at 92% 8%, rgba(198, 161, 91, 0.16), transparent 34%),
    linear-gradient(135deg, var(--sp-paper) 0%, #fbf6ec 70%, #f7f0e4 100%);
}

.eyebrow,
.mini-label,
.stat-label {
  margin: 0 0 10px;
  color: var(--sp-gold-dark);
  text-transform: uppercase;
  letter-spacing: 0.18em;
  font-size: 0.76rem;
  font-weight: 700;
}

.hero-card h1,
.panel h2 {
  margin: 0;
  color: var(--sp-ink);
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

.hero-link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 12px 18px;
  border-radius: 12px;
  text-decoration: none;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border: 1px solid rgba(198, 161, 91, 0.26);
  border-radius: 999px;
  padding: 10px 14px;
  background: #f6efdf;
  color: #6d5426;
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
  background: linear-gradient(180deg, var(--sp-paper) 0%, var(--sp-ivory-soft) 100%);
}

.filter-panel {
  margin-top: 24px;
  border-color: rgba(198, 161, 91, 0.2);
  background: var(--sp-ivory-soft);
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
  grid-template-columns: minmax(190px, 1.4fr) repeat(3, minmax(0, 1fr)) auto;
  gap: 14px;
  align-items: end;
}

.filters-grid--admin {
  grid-template-columns: minmax(180px, 1.3fr) repeat(4, minmax(0, 1fr)) auto;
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

.filter-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.inline-hint {
  margin: 14px 0 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
  line-height: 1.45;
}

.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr));
  gap: 24px;
  margin-top: 24px;
}

.stat-card {
  padding: 22px;
  border-radius: 20px;
}

.stat-card.ivory {
  background:
    radial-gradient(circle at 92% 10%, rgba(198, 161, 91, 0.14), transparent 40%),
    linear-gradient(160deg, var(--sp-paper) 0%, var(--sp-ivory-soft) 100%);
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

.stat-card strong {
  display: block;
  margin-top: 8px;
  color: var(--sp-ink);
  font-family: var(--sp-font-display);
  font-size: clamp(1.5rem, 2.4vw, 1.9rem);
  font-weight: 600;
  letter-spacing: -0.02em;
  overflow-wrap: anywhere;
}

.stat-card p {
  margin: 10px 0 0;
  color: var(--sp-muted);
}

.stat-card.dark,
.stat-card.dark strong,
.stat-card.dark p,
.stat-card.dark .stat-label {
  color: var(--sp-ivory-soft);
}

.stat-card.dark .stat-label {
  color: #e8d5a8;
}

.list-panel {
  margin-top: 24px;
}

.table-shell {
  max-width: 100%;
  overflow: auto;
  border-radius: 18px;
  background: var(--sp-paper);
}

.receipts-results {
  min-width: 0;
}

.receipt-mobile-list {
  display: none;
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
  border-bottom: 1px solid rgba(198, 161, 91, 0.3);
  background: rgba(247, 242, 232, 0.85);
  color: var(--sp-gold-dark);
  font-size: 0.8rem;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  white-space: nowrap;
}

.table-shell tbody tr:hover {
  background: rgba(198, 161, 91, 0.08);
}

.table-shell tbody tr:last-child td {
  border-bottom: 0;
}

.table-shell th:last-child,
.table-shell td:last-child {
  text-align: right;
}

.receipt-cell {
  min-width: 190px;
}

.code-button {
  display: grid;
  gap: 4px;
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
  color: inherit;
  text-align: left;
  cursor: pointer;
}

.code-button:hover .receipt-code {
  color: var(--sp-gold-dark);
}

.code-button:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.3);
  outline-offset: 4px;
}

.receipt-code {
  color: var(--sp-navy);
  font-family: ui-monospace, SFMono-Regular, Consolas, 'Liberation Mono', monospace;
  font-size: 0.82rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  overflow-wrap: anywhere;
  transition: color 160ms ease;
}

.receipt-date {
  color: var(--sp-muted);
  font-size: 0.78rem;
}

.cell-strong {
  display: block;
  color: var(--sp-ink);
  font-weight: 700;
  overflow-wrap: anywhere;
}

.table-subtext {
  display: block;
  margin-top: 4px;
  color: var(--sp-muted);
  font-size: 0.8rem;
}

.parent-cell {
  max-width: 190px;
  overflow-wrap: anywhere;
}

.amount-cell {
  font-weight: 800;
  white-space: nowrap;
}

.status-chip {
  display: inline-flex;
  align-items: center;
  border-radius: 999px;
  padding: 6px 10px;
  font-size: 0.78rem;
  font-weight: 800;
  white-space: nowrap;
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

.action-cell {
  white-space: nowrap;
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

.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

input,
select,
button {
  font: inherit;
}

input,
select {
  width: 100%;
  border: 1px solid var(--sp-line);
  border-radius: 12px;
  padding: 14px 16px;
  background: var(--sp-paper);
  color: var(--sp-ink);
}

input:focus,
select:focus {
  border-color: var(--sp-gold);
  outline: 3px solid rgba(198, 161, 91, 0.2);
}

button {
  border: none;
  border-radius: 12px;
  padding: 12px 16px;
  font-weight: 700;
  cursor: pointer;
}

.primary-button {
  border: 1px solid rgba(198, 161, 91, 0.75);
  background: var(--sp-navy);
  box-shadow: 0 10px 24px rgba(16, 35, 63, 0.18);
  color: var(--sp-paper);
  transition: background 180ms ease, box-shadow 180ms ease;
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

.compact-button {
  padding: 8px 12px;
  border-radius: 10px;
  font-size: 0.8rem;
}

button:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

button:focus-visible,
input:focus-visible,
select:focus-visible,
a:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.3);
  outline-offset: 2px;
}

@media (max-width: 1280px) {
  .filters-grid,
  .filters-grid--admin {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .filter-actions {
    grid-column: span 3;
  }
}

@media (max-width: 760px) {
  .receipts-shell {
    padding: 132px 14px 30px;
  }

  .hero-card,
  .panel-head,
  .pagination {
    flex-direction: column;
    align-items: flex-start;
  }

  .hero-actions {
    width: 100%;
    align-items: stretch;
  }

  .hero-link {
    width: 100%;
  }

  .filters-grid,
  .filters-grid--admin {
    grid-template-columns: 1fr;
  }

  .filter-actions {
    grid-column: auto;
  }

  .stats-grid {
    grid-template-columns: 1fr;
  }

  .table-shell {
    display: none;
  }

  .receipt-mobile-list {
    display: grid;
    gap: 12px;
  }

  .mobile-receipt-card {
    display: grid;
    gap: 8px;
    width: 100%;
    padding: 16px;
    border: 1px solid rgba(198, 161, 91, 0.26);
    border-radius: 16px;
    background:
      radial-gradient(circle at 100% 0, rgba(198, 161, 91, 0.1), transparent 45%),
      var(--sp-paper);
    color: inherit;
    text-align: left;
    cursor: pointer;
    transition: border-color 180ms ease, box-shadow 180ms ease, transform 180ms ease;
  }

  .mobile-receipt-card:hover {
    border-color: rgba(198, 161, 91, 0.55);
    box-shadow: 0 12px 26px rgba(16, 35, 63, 0.08);
    transform: translateY(-1px);
  }

  .mobile-card-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
  }

  .mobile-card-head .receipt-code {
    font-size: 0.78rem;
  }

  .mobile-card-student {
    color: var(--sp-ink);
    font-size: 1rem;
    font-weight: 800;
  }

  .mobile-card-school,
  .mobile-card-parent {
    color: var(--sp-muted);
    font-size: 0.83rem;
    line-height: 1.4;
  }

  .mobile-card-foot {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 6px 12px;
    margin-top: 4px;
    padding-top: 10px;
    border-top: 1px solid var(--sp-line-soft);
    color: var(--sp-muted);
    font-size: 0.8rem;
  }

  .mobile-card-foot strong {
    color: var(--sp-ink);
    font-size: 0.98rem;
  }

  .mobile-card-open {
    margin-left: auto;
    color: var(--sp-gold-dark);
    font-weight: 800;
  }

  .pagination {
    gap: 10px;
  }
}
</style>
