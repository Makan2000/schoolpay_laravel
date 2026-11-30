<template>
  <div class="receipt-detail-shell">
    <div class="receipt-detail-backdrop"></div>

    <DashboardAppBar
      class="no-print"
      :user="user"
      :status="isAdmin ? 'Administrateur connecté' : 'Compte actif'"
      :home-path="homePath"
      @logout="logout"
    />

    <header class="hero-card no-print">
      <div>
        <p class="eyebrow">{{ isAdmin ? 'ARCHIVES ADMINISTRATEUR' : 'ARCHIVES PARENT' }}</p>
        <h1>Détail du reçu</h1>
        <p class="hero-copy">
          Consultez les informations figées au moment de l’émission, contrôlez l’authenticité du
          document puis imprimez une copie officielle.
        </p>
      </div>

      <div class="hero-actions">
        <button type="button" class="secondary-button icon-button" @click="router.push(listPath)" title="Retour aux reçus" aria-label="Retour aux reçus">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour aux reçus</span>
        </button>
        <button
          type="button"
          class="primary-button icon-button"
          :disabled="!recu"
          @click="printReceipt"
          title="Imprimer le reçu" aria-label="Imprimer le reçu">
          <AppIcon name="printer" />
          <span class="btn-label">Imprimer le reçu</span>
        </button>
      </div>
    </header>

    <p v-if="feedback.message" :class="['feedback-banner', feedback.type, 'no-print']" role="status">
      {{ feedback.message }}
    </p>

    <section v-if="loading" class="state-card no-print" aria-live="polite">
      <span class="state-spinner" aria-hidden="true"></span>
      <p class="eyebrow">CHARGEMENT</p>
      <h1>Ouverture du reçu…</h1>
      <p>Nous récupérons le document et son statut de validation.</p>
    </section>

    <section v-else-if="notFound" class="state-card no-print">
      <p class="eyebrow">REÇU INTROUVABLE</p>
      <h1>Ce reçu n’est pas disponible</h1>
      <p>
        Le reçu demandé n’existe pas ou n’appartient pas à cet espace. Vérifiez le code ou revenez
        au registre des reçus.
      </p>
      <div class="state-actions">
        <button type="button" class="primary-button icon-button" @click="router.push(listPath)" title="Retour aux reçus" aria-label="Retour aux reçus">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour aux reçus</span>
        </button>
        <RouterLink class="ghost-button link-button icon-button" to="/recus" title="Vérifier un reçu" aria-label="Vérifier un reçu">
          <AppIcon name="shield-check" />
          <span class="btn-label">Vérifier un reçu</span>
        </RouterLink>
      </div>
    </section>

    <section v-else-if="error" class="state-card no-print">
      <p class="eyebrow">ERREUR</p>
      <h1>Reçu indisponible</h1>
      <p>{{ error }}</p>
      <div class="state-actions">
        <button type="button" class="primary-button icon-button" @click="load" title="Réessayer" aria-label="Réessayer">
          <AppIcon name="refresh" />
          <span class="btn-label">Réessayer</span>
        </button>
        <button type="button" class="ghost-button icon-button" @click="router.push(listPath)" title="Retour aux reçus" aria-label="Retour aux reçus">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour aux reçus</span>
        </button>
      </div>
    </section>

    <main v-else-if="recu" class="receipt-layout">
      <article class="receipt-card">
        <header class="receipt-header">
          <div class="brand-lockup">
            <img
              class="receipt-logo"
              :src="'/images/schoolpay-logo.png?v=20261022'"
              alt="SchoolPay"
            />
            <div>
              <p class="receipt-overline">SCHOOLPAY · REÇU OFFICIEL</p>
              <h2>Reçu de paiement</h2>
              <p class="receipt-subtitle">{{ recu.ecole_nom }}</p>
            </div>
          </div>

          <div class="receipt-reference">
            <span>Numéro de reçu</span>
            <strong>{{ displayCode }}</strong>
            <span :class="['receipt-status', recu.statut_paiement]">
              {{ statusLabel(recu.statut_paiement) }}
            </span>
          </div>
        </header>

        <div v-if="!valide" class="invalid-banner" role="status">
          <strong>Ce reçu n’est plus valide</strong>
          <span>{{ message }}</span>
        </div>

        <section class="amount-panel" aria-label="Montant du reçu">
          <div class="amount-main">
            <span>Montant acquitté</span>
            <strong>{{ formatCurrency(recu.montant) }}</strong>
          </div>
          <div class="amount-meta">
            <span>Référence de transaction</span>
            <code>{{ recu.reference_transaction }}</code>
          </div>
        </section>

        <dl class="receipt-details">
          <div>
            <dt>Parent</dt>
            <dd>{{ recu.parent_nom || '—' }}</dd>
          </div>
          <div>
            <dt>Élève</dt>
            <dd>{{ recu.eleve_nom || '—' }}</dd>
          </div>
          <div>
            <dt>École</dt>
            <dd>{{ recu.ecole_nom || '—' }}</dd>
          </div>
          <div>
            <dt>Classe</dt>
            <dd>{{ recu.classe_nom || '—' }}</dd>
          </div>
          <div>
            <dt>Année scolaire</dt>
            <dd>{{ recu.annee_scolaire || 'Non précisée' }}</dd>
          </div>
          <div>
            <dt>Mode de paiement</dt>
            <dd>{{ modeLabel(recu.mode_paiement) }}</dd>
          </div>
          <div>
            <dt>Date du paiement</dt>
            <dd>{{ formatDate(recu.date_paiement) }}</dd>
          </div>
          <div>
            <dt>Reçu émis le</dt>
            <dd>{{ formatDate(recu.emis_le) }}</dd>
          </div>
          <div>
            <dt>Statut du paiement</dt>
            <dd>{{ statusLabel(recu.statut_paiement) }}</dd>
          </div>
        </dl>

        <div class="verification-block">
          <div>
            <span class="mini-label">Code de vérification</span>
            <strong class="receipt-code">{{ displayCode }}</strong>
            <p>
              Conservez ce code : il permet de contrôler l’authenticité du reçu sur la page
              publique SchoolPay.
            </p>
          </div>

          <div :class="['receipt-seal', { invalid: !valide }]">
            <span>{{ valide ? 'Vérifié' : 'Invalidé' }}</span>
            <small>{{ valide ? 'Paiement validé' : 'Paiement non validé' }}</small>
          </div>
        </div>

        <footer class="receipt-footer">
          <span>Document généré automatiquement par SchoolPay et conservé dans les archives.</span>
          <code>{{ publicUrl }}</code>
        </footer>
      </article>

      <aside class="side-panel no-print">
        <section class="panel status-panel" aria-labelledby="receipt-status-title">
          <p class="mini-label">CONTRÔLE</p>
          <h2 id="receipt-status-title">Authenticité du reçu</h2>

          <div :class="['status-hero', valide ? 'ok' : 'ko']">
            <strong>{{ valide ? 'Reçu valide' : 'Reçu invalidé' }}</strong>
            <p>{{ message || 'Le statut du paiement associé est vérifié automatiquement.' }}</p>
          </div>

          <dl class="status-list">
            <div>
              <dt>Reçu émis le</dt>
              <dd>{{ formatDate(recu.emis_le) }}</dd>
            </div>
            <div>
              <dt>Statut du paiement</dt>
              <dd>{{ statusLabel(recu.statut_paiement) }}</dd>
            </div>
            <div>
              <dt>Mode de paiement</dt>
              <dd>{{ modeLabel(recu.mode_paiement) }}</dd>
            </div>
          </dl>

          <div class="side-actions">
            <button type="button" class="primary-button icon-button" @click="printReceipt" title="Imprimer le reçu" aria-label="Imprimer le reçu">
              <AppIcon name="printer" />
              <span class="btn-label">Imprimer le reçu</span>
            </button>
            <button type="button" class="ghost-button icon-button" @click="copyCode" title="Copier le code" aria-label="Copier le code">
              <AppIcon v-if="copied" name="check" />
              <AppIcon v-else name="copy" />
              <span class="btn-label">{{ copied ? 'Code copié' : 'Copier le code' }}</span>
            </button>
            <RouterLink
              class="ghost-button link-button icon-button"
              :to="{ name: 'receipt-public', params: { code: recu.code } }"
              target="_blank"
              rel="noopener"
              title="Version publique" aria-label="Version publique">
              <AppIcon name="external-link" />
              <span class="btn-label">Version publique</span>
            </RouterLink>
            <button type="button" class="ghost-button icon-button" @click="router.push(listPath)" title="Retour à la liste" aria-label="Retour à la liste">
              <AppIcon name="arrow-left" />
              <span class="btn-label">Retour à la liste</span>
            </button>
          </div>
        </section>

        <p class="side-note">
          Le reçu conserve un instantané du paiement. Une modification ultérieure de l’élève, de
          l’école ou de la classe ne modifie pas ce document.
        </p>
      </aside>
    </main>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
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

const route = useRoute()
const router = useRouter()
const user = ref(getStoredUser())

const isAdmin = computed(() => props.mode === 'superadmin')
const apiBase = computed(() => (isAdmin.value ? '/superadmin/recus' : '/parent/recus'))
const listPath = computed(() => (isAdmin.value ? '/superadmin/recus' : '/parent/recus'))
const homePath = computed(() => (isAdmin.value ? '/superadmin' : '/parent'))

const loading = ref(true)
const notFound = ref(false)
const error = ref('')
const recu = ref(null)
const valide = ref(false)
const message = ref('')
const copied = ref(false)
const feedback = reactive({ message: '', type: 'success' })

let copyTimer = null

const displayCode = computed(
  () => recu.value?.code_formate || formatCode(recu.value?.code),
)

const publicUrl = computed(() => {
  if (!recu.value?.code || typeof window === 'undefined') {
    return ''
  }

  const path = router.resolve({
    name: 'receipt-public',
    params: { code: recu.value.code },
  }).href

  return `${window.location.origin}${path}`
})

async function load() {
  loading.value = true
  notFound.value = false
  error.value = ''
  recu.value = null
  valide.value = false
  message.value = ''
  copied.value = false
  feedback.message = ''

  try {
    const code = String(route.params.code || '')
    const { data } = await api.get(`${apiBase.value}/${encodeURIComponent(code)}`)

    recu.value = data.recu
    valide.value = Boolean(data.valide)
    message.value = data.message || ''
  } catch (err) {
    if (err.response?.status === 401) {
      clearAuthSession()
      router.push('/login')
      return
    }

    if (err.response?.status === 404) {
      notFound.value = true
      return
    }

    error.value = getApiErrorMessage(err, 'Impossible de charger ce reçu pour le moment.')
  } finally {
    loading.value = false
  }
}

watch(
  () => [route.params.code, props.mode],
  () => load(),
  { immediate: true },
)

function printReceipt() {
  window.print()
}

async function copyCode() {
  const code = displayCode.value

  if (!code) {
    return
  }

  try {
    if (!navigator.clipboard?.writeText) {
      throw new Error('Clipboard unavailable')
    }

    await navigator.clipboard.writeText(code)
    copied.value = true
    feedback.message = ''
    window.clearTimeout(copyTimer)
    copyTimer = window.setTimeout(() => {
      copied.value = false
    }, 2400)
  } catch {
    feedback.message = `Copiez le code manuellement : ${code}`
    feedback.type = 'error'
  }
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

function modeLabel(value) {
  return (
    {
      mobile_money: 'Mobile Money',
      carte: 'Carte bancaire',
      carte_bancaire: 'Carte bancaire',
      especes: 'Espèces',
      virement: 'Virement bancaire',
      cheque: 'Chèque',
    }[value] || value || 'Non précisé'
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

  return date.toLocaleString('fr-FR', {
    day: '2-digit',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function formatCode(value) {
  const normalized = String(value || '')
    .toUpperCase()
    .replace(/[^A-Z0-9]/g, '')

  return normalized.match(/.{1,4}/g)?.join('-') || '—'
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

onBeforeUnmount(() => {
  window.clearTimeout(copyTimer)
})
</script>

<style scoped>
.receipt-detail-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 44px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

.receipt-detail-backdrop {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.receipt-detail-shell > :not(.receipt-detail-backdrop):not(.floating-appbar) {
  position: relative;
  z-index: 1;
}

.hero-card,
.panel,
.receipt-card,
.state-card {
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
.amount-main span,
.receipt-overline {
  margin: 0 0 10px;
  color: var(--sp-gold-dark);
  text-transform: uppercase;
  letter-spacing: 0.18em;
  font-size: 0.72rem;
  font-weight: 800;
}

.hero-card h1,
.panel h2,
.receipt-header h2,
.state-card h1 {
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

.receipt-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(300px, 0.42fr);
  gap: 24px;
  margin-top: 24px;
  align-items: start;
}

.receipt-card {
  position: relative;
  overflow: hidden;
  padding: clamp(26px, 3.4vw, 44px);
  border-top: 6px solid var(--sp-gold);
  border-radius: 22px;
  background:
    radial-gradient(circle at 100% 100%, rgba(198, 161, 91, 0.12), transparent 38%),
    linear-gradient(180deg, var(--sp-paper) 0%, #fdfaf3 100%);
}

.receipt-card::after {
  position: absolute;
  right: -150px;
  bottom: -180px;
  width: 420px;
  height: 420px;
  border: 1px solid rgba(198, 161, 91, 0.2);
  border-radius: 50%;
  content: '';
  pointer-events: none;
}

.receipt-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 26px;
  padding-bottom: 24px;
  border-bottom: 1px solid var(--sp-line-soft);
}

.brand-lockup {
  display: flex;
  align-items: flex-start;
  gap: 16px;
  min-width: 0;
}

.receipt-logo {
  flex: 0 0 auto;
  width: 66px;
  height: 66px;
  padding: 7px;
  border-radius: 16px;
  background: var(--sp-ivory-soft);
  object-fit: contain;
}

.receipt-overline {
  margin-bottom: 6px;
}

.receipt-header h2 {
  font-size: clamp(1.7rem, 2.6vw, 2.3rem);
  line-height: 1.1;
}

.receipt-subtitle {
  margin: 7px 0 0;
  color: var(--sp-muted);
  font-size: 0.92rem;
  line-height: 1.4;
}

.receipt-reference {
  display: grid;
  flex: 0 0 auto;
  justify-items: end;
  gap: 7px;
  min-width: 190px;
  text-align: right;
}

.receipt-reference > span:first-child {
  color: var(--sp-muted);
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
}

.receipt-reference strong {
  color: var(--sp-navy);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 0.98rem;
  letter-spacing: 0.05em;
  overflow-wrap: anywhere;
}

.receipt-status {
  display: inline-flex;
  border-radius: 999px;
  padding: 6px 11px;
  background: #f1ece2;
  color: var(--sp-muted);
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.receipt-status.valide {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.receipt-status.en_attente {
  background: #f7ecd5;
  color: var(--sp-gold-dark);
}

.receipt-status.echoue {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.invalid-banner {
  display: grid;
  gap: 4px;
  margin-top: 22px;
  padding: 14px 16px;
  border: 1px solid rgba(179, 58, 43, 0.2);
  border-radius: 14px;
  background: var(--sp-red-soft);
  color: var(--sp-red);
  line-height: 1.45;
}

.invalid-banner strong {
  font-size: 0.92rem;
}

.invalid-banner span {
  font-size: 0.86rem;
}

.amount-panel {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 24px;
  margin-top: 24px;
  padding: 22px 24px;
  border: 1px solid rgba(198, 161, 91, 0.32);
  border-radius: 16px;
  background: linear-gradient(135deg, rgba(198, 161, 91, 0.16), rgba(255, 253, 248, 0.92));
}

.amount-main {
  min-width: 0;
}

.amount-main span {
  display: block;
  margin-bottom: 4px;
}

.amount-main strong {
  color: var(--sp-navy);
  font-family: var(--sp-font-display);
  font-size: clamp(2rem, 4.2vw, 2.9rem);
  font-weight: 600;
  letter-spacing: -0.03em;
  line-height: 1.05;
}

.amount-meta {
  display: grid;
  justify-items: end;
  gap: 6px;
  min-width: 0;
  text-align: right;
}

.amount-meta span {
  color: var(--sp-muted);
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
}

.amount-meta code {
  color: var(--sp-muted);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 0.8rem;
  overflow-wrap: anywhere;
}

.receipt-details {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 22px 26px;
  margin: 28px 0 0;
}

.receipt-details div {
  min-width: 0;
}

.receipt-details dt {
  margin-bottom: 5px;
  color: var(--sp-muted);
  font-size: 0.7rem;
  font-weight: 800;
  letter-spacing: 0.09em;
  text-transform: uppercase;
}

.receipt-details dd {
  margin: 0;
  color: var(--sp-ink);
  font-size: 0.94rem;
  font-weight: 600;
  line-height: 1.45;
  overflow-wrap: anywhere;
}

.verification-block {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 24px;
  margin-top: 30px;
  padding: 22px 24px;
  border: 1px dashed rgba(16, 35, 63, 0.22);
  border-radius: 16px;
  background: rgba(251, 248, 241, 0.72);
}

.verification-block > div:first-child {
  min-width: 0;
}

.verification-block p {
  margin: 7px 0 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
  line-height: 1.5;
}

.receipt-code {
  display: block;
  color: var(--sp-navy);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: clamp(1.15rem, 2.6vw, 1.5rem);
  font-weight: 800;
  letter-spacing: 0.09em;
  overflow-wrap: anywhere;
}

.receipt-seal {
  display: grid;
  flex: 0 0 auto;
  place-items: center;
  gap: 3px;
  width: 118px;
  min-height: 80px;
  padding: 12px;
  border: 2px solid var(--sp-green);
  border-radius: 14px;
  color: var(--sp-green);
  text-align: center;
  transform: rotate(-3deg);
}

.receipt-seal span {
  font-size: 0.98rem;
  font-weight: 900;
  letter-spacing: 0.09em;
  text-transform: uppercase;
}

.receipt-seal small {
  font-size: 0.64rem;
  font-weight: 700;
  line-height: 1.3;
  text-transform: uppercase;
}

.receipt-seal.invalid {
  border-color: var(--sp-red);
  color: var(--sp-red);
}

.receipt-footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 6px 14px;
  margin-top: 22px;
  padding-top: 16px;
  border-top: 1px solid var(--sp-line-soft);
  color: var(--sp-muted);
  font-size: 0.72rem;
  line-height: 1.5;
}

.receipt-footer code {
  color: var(--sp-navy);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  overflow-wrap: anywhere;
}

.side-panel {
  position: sticky;
  top: 150px;
  display: grid;
  gap: 14px;
}

.panel {
  min-width: 0;
  padding: clamp(18px, 2.2vw, 24px);
  border-radius: 20px;
  background: linear-gradient(180deg, var(--sp-paper) 0%, var(--sp-ivory-soft) 100%);
}

.panel h2 {
  font-size: clamp(1.25rem, 1.5vw, 1.45rem);
  line-height: 1.2;
}

.status-hero {
  display: grid;
  gap: 6px;
  margin-top: 16px;
  padding: 15px 16px;
  border: 1px solid rgba(31, 111, 92, 0.18);
  border-radius: 14px;
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.status-hero.ko {
  border-color: rgba(179, 58, 43, 0.18);
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.status-hero strong {
  font-size: 0.98rem;
}

.status-hero p {
  margin: 0;
  font-size: 0.83rem;
  line-height: 1.45;
}

.status-list {
  display: grid;
  gap: 12px;
  margin: 18px 0 0;
}

.status-list div {
  display: flex;
  justify-content: space-between;
  gap: 14px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--sp-line-soft);
}

.status-list dt {
  color: var(--sp-muted);
  font-size: 0.78rem;
  font-weight: 700;
}

.status-list dd {
  margin: 0;
  color: var(--sp-ink);
  font-size: 0.82rem;
  font-weight: 700;
  text-align: right;
}

.side-actions {
  display: grid;
  gap: 10px;
  margin-top: 18px;
}

.side-actions > * {
  width: 100%;
}

.side-note {
  margin: 0;
  padding: 0 4px;
  color: var(--sp-muted);
  font-size: 0.78rem;
  line-height: 1.55;
}

.state-card {
  display: grid;
  justify-items: start;
  gap: 12px;
  margin-top: 24px;
  padding: clamp(28px, 4vw, 44px);
  border-top: 5px solid var(--sp-gold);
  border-radius: 22px;
  background: var(--sp-paper);
}

.state-card h1 {
  font-size: clamp(1.8rem, 3.4vw, 2.4rem);
}

.state-card > p:not(.eyebrow) {
  max-width: 620px;
  margin: 0;
  color: var(--sp-muted);
  line-height: 1.6;
}

.state-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 8px;
}

.state-spinner {
  width: 34px;
  height: 34px;
  border: 3px solid rgba(198, 161, 91, 0.25);
  border-top-color: var(--sp-gold);
  border-radius: 50%;
  animation: spin 900ms linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

.link-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 12px 16px;
  border-radius: 12px;
  text-decoration: none;
}

input,
button {
  font: inherit;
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

button:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

button:focus-visible,
a:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.3);
  outline-offset: 2px;
}

@media (max-width: 1080px) {
  .receipt-layout {
    grid-template-columns: 1fr;
  }

  .side-panel {
    position: static;
  }
}

@media (max-width: 760px) {
  .receipt-detail-shell {
    padding: 132px 14px 30px;
  }

  .hero-card {
    flex-direction: column;
    align-items: flex-start;
  }

  .hero-actions {
    width: 100%;
    align-items: stretch;
  }

  .receipt-card {
    padding: 25px 20px;
  }

  .receipt-header {
    flex-direction: column;
    gap: 18px;
  }

  .receipt-reference {
    justify-items: start;
    min-width: 0;
    text-align: left;
  }

  .receipt-logo {
    width: 58px;
    height: 58px;
  }

  .amount-panel {
    flex-direction: column;
    align-items: flex-start;
    gap: 16px;
  }

  .amount-meta {
    justify-items: start;
    text-align: left;
  }

  .receipt-details {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .verification-block {
    flex-direction: column;
    align-items: flex-start;
  }

  .receipt-seal {
    align-self: center;
  }
}

@media (max-width: 480px) {
  .receipt-details {
    grid-template-columns: 1fr;
  }

  .side-actions > * {
    width: 100%;
  }
}

@media print {
  @page {
    margin: 10mm;
    size: A4;
  }

  :global(html),
  :global(body),
  :global(#app) {
    height: auto !important;
    min-height: 0 !important;
    background: #fff !important;
  }

  .no-print {
    display: none !important;
  }

  .receipt-detail-shell {
    min-height: auto;
    padding: 0;
    background: #fff !important;
  }

  .receipt-detail-backdrop {
    display: none;
  }

  .receipt-layout {
    display: block;
    margin: 0;
  }

  .receipt-card {
    width: 100%;
    padding: 12mm 14mm;
    border: 1px solid #b8ab95;
    border-top: 6px solid var(--sp-gold);
    border-radius: 0;
    background: #fff;
    box-shadow: none;
  }

  .receipt-card::after {
    display: none;
  }

  .receipt-header {
    padding-bottom: 16px;
  }

  .receipt-logo {
    width: 56px;
    height: 56px;
    padding: 6px;
  }

  .receipt-header h2 {
    font-size: 1.9rem;
  }

  .amount-panel {
    margin-top: 16px;
    padding: 14px 18px;
  }

  .amount-main strong {
    font-size: 2.1rem;
  }

  .receipt-details {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    margin-top: 18px;
    gap: 14px 22px;
  }

  .receipt-details dd {
    font-size: 0.88rem;
  }

  .verification-block {
    margin-top: 18px;
    padding: 14px 18px;
  }

  .receipt-seal {
    width: 104px;
    min-height: 70px;
    padding: 8px;
  }

  .receipt-code {
    font-size: 1.1rem;
  }

  .receipt-footer {
    margin-top: 12px;
    padding-top: 10px;
  }

  .receipt-seal,
  .receipt-status,
  .invalid-banner {
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
}
</style>
