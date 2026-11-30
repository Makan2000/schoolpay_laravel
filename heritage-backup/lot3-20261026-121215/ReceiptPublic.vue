<template>
  <div class="receipt-page">
    <header class="receipt-nav no-print">
      <RouterLink class="brand-link" to="/recus" aria-label="Vérifier un autre reçu">
        <img :src="'/images/schoolpay-logo.png?v=20261022'" alt="SchoolPay" />
      </RouterLink>

      <nav class="nav-actions" aria-label="Navigation du reçu">
        <RouterLink to="/recus">Vérifier un reçu</RouterLink>
        <RouterLink v-if="isAuthenticated" :to="dashboardRoute">Tableau de bord</RouterLink>
        <RouterLink v-else to="/login">Connexion</RouterLink>
      </nav>
    </header>

    <main class="receipt-shell">
      <section v-if="loading" class="state-card" aria-live="polite">
        <span class="state-spinner" aria-hidden="true"></span>
        <h1>Vérification du reçu…</h1>
        <p>Nous contrôlons le code et l’état du paiement associé.</p>
      </section>

      <section v-else-if="notFound" class="state-card">
        <p class="eyebrow">Code introuvable</p>
        <h1>Ce reçu n’existe pas</h1>
        <p>
          Le code saisi ne correspond à aucun reçu SchoolPay. Vérifiez les
          caractères ou scannez à nouveau le code figurant sur le document.
        </p>
        <RouterLink class="primary-button icon-button" to="/recus" title="Vérifier un autre code" aria-label="Vérifier un autre code">
          <AppIcon name="shield-check" />
          <span class="btn-label">Vérifier un autre code</span>
        </RouterLink>
      </section>

      <section v-else-if="error" class="state-card">
        <p class="eyebrow">Vérification impossible</p>
        <h1>Une erreur est survenue</h1>
        <p>{{ error }}</p>
        <div class="state-actions">
          <button type="button" class="primary-button icon-button" @click="load" title="Réessayer" aria-label="Réessayer">
            <AppIcon name="refresh" />
            <span class="btn-label">Réessayer</span>
          </button>
          <RouterLink class="ghost-button icon-button" to="/recus" title="Saisir un autre code" aria-label="Saisir un autre code">
            <AppIcon name="key" />
            <span class="btn-label">Saisir un autre code</span>
          </RouterLink>
        </div>
      </section>

      <article v-else-if="recu" class="receipt-card">
        <div class="receipt-head">
          <div class="receipt-school">
            <img
              class="receipt-logo"
              :src="'/images/schoolpay-logo.png?v=20261022'"
              alt="SchoolPay"
            />
            <div>
              <p class="eyebrow">SchoolPay</p>
              <h1>Reçu de paiement</h1>
              <p class="school-name">{{ recu.ecole_nom }}</p>
            </div>
          </div>

          <div class="receipt-badge" :class="statutClass">
            <span class="status-dot" aria-hidden="true"></span>
            {{ statutLabel }}
          </div>
        </div>

        <div v-if="!valide" class="invalid-banner" role="status">
          <strong>Ce reçu n’est plus valide</strong>
          <span>{{ message }}</span>
        </div>

        <div class="amount-block">
          <span>Montant reçu</span>
          <strong>{{ formatCurrency(recu.montant) }}</strong>
          <small>Référence de transaction : {{ recu.reference_transaction }}</small>
        </div>

        <dl class="details-grid">
          <div>
            <dt>Élève</dt>
            <dd>{{ recu.eleve_nom }}</dd>
          </div>
          <div>
            <dt>Classe</dt>
            <dd>{{ recu.classe_nom }}</dd>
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
        </dl>

        <div class="verification-block">
          <div>
            <span class="mini-label">Code de vérification</span>
            <strong class="receipt-code">{{ recu.code_formate || formatCode(recu.code) }}</strong>
            <p>
              Conservez ce code : il permet de contrôler l’authenticité du reçu
              sur la page publique SchoolPay.
            </p>
          </div>

          <div class="receipt-seal" :class="{ invalid: !valide }">
            <span>{{ valide ? 'Vérifié' : 'Invalidé' }}</span>
            <small>{{ valide ? 'Paiement validé' : 'Paiement non validé' }}</small>
          </div>
        </div>

        <div class="receipt-foot">
          <span>Vérifiable sur</span>
          <code>{{ verificationUrl }}</code>
        </div>

        <div class="receipt-actions no-print">
          <button type="button" class="primary-button icon-button" @click="printReceipt" title="Imprimer le reçu" aria-label="Imprimer le reçu">
            <AppIcon name="printer" />
            <span class="btn-label">Imprimer le reçu</span>
          </button>
          <RouterLink class="ghost-button icon-button" to="/recus" title="Vérifier un autre reçu" aria-label="Vérifier un autre reçu">
            <AppIcon name="shield-check" />
            <span class="btn-label">Vérifier un autre reçu</span>
          </RouterLink>
          <RouterLink v-if="isAuthenticated" class="ghost-button icon-button" :to="dashboardRoute" title="Tableau de bord" aria-label="Tableau de bord">
            <AppIcon name="home" />
            <span class="btn-label">Tableau de bord</span>
          </RouterLink>
        </div>
      </article>
    </main>

    <p class="receipt-note no-print">
      Ce reçu est généré automatiquement par SchoolPay. Il atteste du paiement
      enregistré et ne remplace pas une facture.
    </p>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { api, getApiErrorMessage, getToken, getUserRole } from '../api'

const route = useRoute()
const loading = ref(true)
const error = ref('')
const notFound = ref(false)
const recu = ref(null)
const valide = ref(false)
const message = ref('')

const isAuthenticated = computed(() => Boolean(getToken()))
const dashboardRoute = computed(() =>
  getUserRole() === 'superadmin' ? '/superadmin' : '/parent'
)

const statutLabel = computed(() => {
  const labels = {
    valide: 'Validé',
    en_attente: 'En attente',
    echoue: 'Échoué',
  }

  return labels[recu.value?.statut_paiement] || 'Statut inconnu'
})

const statutClass = computed(() => recu.value?.statut_paiement || 'inconnu')

const verificationUrl = computed(() => {
  if (typeof window === 'undefined') {
    return ''
  }

  return window.location.href
})

async function load() {
  loading.value = true
  error.value = ''
  notFound.value = false
  recu.value = null
  valide.value = false
  message.value = ''

  try {
    const code = String(route.params.code || '')
    const { data } = await api.get(`/recus/${encodeURIComponent(code)}`)

    recu.value = data.recu
    valide.value = Boolean(data.valide)
    message.value = data.message || ''
  } catch (err) {
    if (err.response?.status === 404) {
      notFound.value = true
    } else {
      error.value = getApiErrorMessage(
        err,
        'Impossible de charger ce reçu pour le moment.'
      )
    }
  } finally {
    loading.value = false
  }
}

watch(
  () => route.params.code,
  () => load(),
  { immediate: true }
)

function printReceipt() {
  window.print()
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
  const normalized = String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '')

  return normalized.match(/.{1,4}/g)?.join('-') || normalized
}

function modeLabel(value) {
  const labels = {
    mobile_money: 'Mobile Money',
    carte: 'Carte bancaire',
    carte_bancaire: 'Carte bancaire',
    especes: 'Espèces',
    virement: 'Virement bancaire',
    cheque: 'Chèque',
  }

  return labels[value] || value || 'Non précisé'
}
</script>

<style scoped>
.receipt-page {
  position: relative;
  min-height: 100vh;
  overflow: hidden;
  padding: 26px 24px 40px;
  background:
    radial-gradient(circle at 12% 8%, rgba(198, 161, 91, 0.16), transparent 28%),
    radial-gradient(circle at 88% 92%, rgba(16, 35, 63, 0.08), transparent 30%);
}

.receipt-page::before {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 44px 44px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.45), transparent 78%);
  content: '';
  pointer-events: none;
}

.receipt-nav {
  position: relative;
  z-index: 2;
  width: min(100%, 920px);
  margin: 0 auto 22px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
}

.brand-link img {
  display: block;
  width: clamp(145px, 18vw, 190px);
  height: auto;
}

.nav-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px 16px;
  font-size: 0.86rem;
  font-weight: 700;
}

.nav-actions a {
  color: var(--sp-navy);
  text-decoration: none;
}

.nav-actions a:hover {
  text-decoration: underline;
}

.receipt-shell {
  position: relative;
  z-index: 1;
  width: min(100%, 920px);
  margin: 0 auto;
}

.receipt-card,
.state-card {
  border: 1px solid var(--sp-line);
  border-top: 5px solid var(--sp-gold);
  border-radius: 20px;
  background: var(--sp-paper);
  box-shadow: 0 30px 80px rgba(16, 35, 63, 0.14);
}

.receipt-card {
  position: relative;
  overflow: hidden;
  padding: 38px;
}

.receipt-card::after {
  position: absolute;
  right: -120px;
  bottom: -150px;
  width: 340px;
  height: 340px;
  border: 1px solid rgba(198, 161, 91, 0.22);
  border-radius: 50%;
  content: '';
  pointer-events: none;
}

.receipt-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 24px;
  padding-bottom: 26px;
  border-bottom: 1px solid var(--sp-line-soft);
}

.receipt-school {
  display: flex;
  align-items: flex-start;
  gap: 18px;
  min-width: 0;
}

.receipt-logo {
  flex: 0 0 auto;
  width: 72px;
  height: 72px;
  object-fit: contain;
  border-radius: 16px;
  background: var(--sp-ivory-soft);
  padding: 8px;
}

.eyebrow,
.mini-label {
  margin: 0 0 7px;
  color: var(--sp-gold-dark);
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.17em;
  text-transform: uppercase;
}

h1 {
  margin: 0;
  color: var(--sp-ink);
  font-family: var(--sp-font-display);
  font-size: clamp(1.8rem, 4vw, 2.5rem);
  font-weight: 600;
  letter-spacing: -0.02em;
}

.school-name {
  margin: 6px 0 0;
  color: var(--sp-muted);
  font-size: 0.94rem;
  line-height: 1.4;
}

.receipt-badge {
  display: inline-flex;
  flex: 0 0 auto;
  align-items: center;
  gap: 8px;
  padding: 9px 13px;
  border-radius: 999px;
  background: #f1ece2;
  color: var(--sp-muted);
  font-size: 0.78rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.receipt-badge.valide {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.receipt-badge.en_attente {
  background: #f7ecd5;
  color: #8a6a2f;
}

.receipt-badge.echoue {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.status-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: currentColor;
}

.invalid-banner {
  display: grid;
  gap: 4px;
  margin-top: 22px;
  padding: 15px 17px;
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

.amount-block {
  display: grid;
  gap: 4px;
  margin-top: 26px;
  padding: 24px;
  border: 1px solid rgba(198, 161, 91, 0.28);
  border-radius: 16px;
  background:
    linear-gradient(135deg, rgba(198, 161, 91, 0.12), rgba(255, 253, 248, 0.85));
}

.amount-block span {
  color: var(--sp-gold-dark);
  font-size: 0.76rem;
  font-weight: 800;
  letter-spacing: 0.14em;
  text-transform: uppercase;
}

.amount-block strong {
  color: var(--sp-navy);
  font-family: var(--sp-font-display);
  font-size: clamp(2rem, 5vw, 3rem);
  font-weight: 600;
  letter-spacing: -0.03em;
}

.amount-block small {
  color: var(--sp-muted);
  font-size: 0.84rem;
  overflow-wrap: anywhere;
}

.details-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 22px 26px;
  margin: 28px 0 0;
}

.details-grid div {
  min-width: 0;
}

.details-grid dt {
  margin-bottom: 5px;
  color: var(--sp-muted);
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.09em;
  text-transform: uppercase;
}

.details-grid dd {
  margin: 0;
  color: var(--sp-ink);
  font-size: 0.96rem;
  font-weight: 600;
  line-height: 1.45;
  overflow-wrap: anywhere;
}

.verification-block {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
  margin-top: 30px;
  padding: 22px 24px;
  border: 1px dashed rgba(16, 35, 63, 0.2);
  border-radius: 16px;
  background: rgba(251, 248, 241, 0.72);
}

.verification-block > div:first-child {
  min-width: 0;
}

.receipt-code {
  display: block;
  color: var(--sp-navy);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: clamp(1.2rem, 3vw, 1.55rem);
  font-weight: 800;
  letter-spacing: 0.1em;
  overflow-wrap: anywhere;
}

.verification-block p {
  margin: 7px 0 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
  line-height: 1.5;
}

.receipt-seal {
  flex: 0 0 auto;
  display: grid;
  place-items: center;
  gap: 3px;
  width: 122px;
  min-height: 82px;
  padding: 12px;
  border: 2px solid var(--sp-green);
  border-radius: 14px;
  color: var(--sp-green);
  text-align: center;
  transform: rotate(-3deg);
}

.receipt-seal span {
  font-size: 1rem;
  font-weight: 900;
  letter-spacing: 0.09em;
  text-transform: uppercase;
}

.receipt-seal small {
  font-size: 0.66rem;
  font-weight: 700;
  line-height: 1.3;
  text-transform: uppercase;
}

.receipt-seal.invalid {
  border-color: var(--sp-red);
  color: var(--sp-red);
}

.receipt-foot {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 10px;
  margin-top: 22px;
  padding-top: 16px;
  border-top: 1px solid var(--sp-line-soft);
  color: var(--sp-muted);
  font-size: 0.72rem;
  line-height: 1.5;
}

.receipt-foot code {
  color: var(--sp-navy);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  overflow-wrap: anywhere;
}

.receipt-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 26px;
}

.primary-button,
.ghost-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 12px;
  padding: 12px 18px;
  font-size: 0.9rem;
  font-weight: 700;
  text-decoration: none;
  cursor: pointer;
  transition: background 180ms ease, box-shadow 180ms ease, transform 180ms ease;
}

.primary-button {
  border: 1px solid var(--sp-gold);
  background: var(--sp-navy);
  box-shadow: 0 12px 26px rgba(16, 35, 63, 0.18);
  color: var(--sp-paper);
}

.primary-button:hover {
  background: var(--sp-navy-soft);
  box-shadow: 0 16px 30px rgba(16, 35, 63, 0.24);
  transform: translateY(-1px);
}

.ghost-button {
  border: 1px solid var(--sp-line);
  background: #e7e0d4;
  color: var(--sp-navy);
}

.ghost-button:hover {
  background: #e5ddcf;
}

.state-card {
  display: grid;
  justify-items: start;
  gap: 12px;
  padding: 42px;
}

.state-card h1 {
  font-size: clamp(1.8rem, 4vw, 2.35rem);
}

.state-card p:not(.eyebrow) {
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

.receipt-note {
  position: relative;
  z-index: 1;
  width: min(100%, 920px);
  margin: 18px auto 0;
  color: var(--sp-muted);
  font-size: 0.78rem;
  line-height: 1.5;
  text-align: center;
}

@media (max-width: 760px) {
  .receipt-page {
    padding: 20px 14px 30px;
  }

  .receipt-nav {
    align-items: flex-start;
    flex-direction: column;
  }

  .nav-actions {
    justify-content: flex-start;
  }

  .receipt-card {
    padding: 25px 20px;
  }

  .receipt-head {
    flex-direction: column;
    gap: 18px;
  }

  .receipt-school {
    gap: 14px;
  }

  .receipt-logo {
    width: 60px;
    height: 60px;
  }

  .details-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .verification-block {
    align-items: flex-start;
    flex-direction: column;
  }

  .receipt-seal {
    align-self: center;
  }

  .state-card {
    padding: 28px 22px;
  }
}

@media (max-width: 480px) {
  .details-grid {
    grid-template-columns: 1fr;
  }

  .receipt-actions > * {
    width: 100%;
  }
}

@media print {
  @page {
    margin: 12mm;
    size: A4;
  }

  :global(body) {
    background: #fff;
  }

  .receipt-page {
    min-height: auto;
    padding: 0;
    background: #fff;
  }

  .receipt-page::before,
  .no-print {
    display: none !important;
  }

  .receipt-shell {
    width: 100%;
    max-width: none;
  }

  .receipt-card {
    padding: 22mm 18mm;
    border: 1px solid #b8ab95;
    border-top: 5px solid var(--sp-gold);
    border-radius: 0;
    box-shadow: none;
  }

  .receipt-card::after {
    display: none;
  }

  .invalid-banner {
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }

  .receipt-seal {
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }

  .details-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}
/* ===== Ancien design public ===== */
.receipt-page {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

.receipt-page::before {
  display: none;
}

.brand-link img {
  filter: drop-shadow(0 10px 20px rgba(7, 26, 43, 0.22));
}

.nav-actions a {
  color: rgba(255, 255, 255, 0.9);
}

.nav-actions a:hover {
  color: #fff;
}

.receipt-card,
.state-card {
  border: 1px solid rgba(255, 255, 255, 0.55);
  border-top: 0;
  border-radius: 24px;
  background: rgba(255, 255, 255, 0.97);
  box-shadow: 0 18px 48px rgba(7, 26, 43, 0.18);
}

.receipt-card {
  padding: 38px;
}

.receipt-card::after {
  border-color: rgba(14, 165, 233, 0.14);
}

.receipt-head {
  border-bottom-color: #e2e8f0;
}

.receipt-logo {
  border-radius: 16px;
  background: #f1f5f9;
}

.eyebrow,
.mini-label {
  color: #0f766e;
  letter-spacing: 0.12em;
}

h1 {
  color: #0f172a;
  font-family: 'Inter', system-ui, sans-serif;
  font-size: clamp(1.9rem, 4vw, 2.4rem);
  font-weight: 700;
  letter-spacing: -0.02em;
}

.school-name {
  color: #475569;
}

.receipt-badge {
  background: #f1f5f9;
  color: #475569;
}

.receipt-badge.valide {
  background: #dcfce7;
  color: #166534;
}

.receipt-badge.en_attente {
  background: #fef3c7;
  color: #92400e;
}

.receipt-badge.echoue {
  background: #fee2e2;
  color: #b91c1c;
}

.invalid-banner {
  border-color: #fecaca;
  border-radius: 14px;
  background: #fee2e2;
  color: #b91c1c;
}

.amount-block {
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  background: linear-gradient(135deg, #f0fdfa, #f8fafc);
}

.amount-block span {
  color: #0f766e;
  letter-spacing: 0.12em;
}

.amount-block strong {
  color: #0f172a;
  font-family: 'Inter', system-ui, sans-serif;
  font-weight: 800;
}

.amount-block small {
  color: #64748b;
}

.details-grid dt {
  color: #64748b;
  letter-spacing: 0.08em;
}

.details-grid dd {
  color: #0f172a;
}

.verification-block {
  border: 1px dashed #cbd5e1;
  border-radius: 16px;
  background: #f8fafc;
}

.receipt-code {
  color: #0f766e;
}

.verification-block p {
  color: #64748b;
}

.receipt-seal {
  border-color: #0f766e;
  border-radius: 14px;
  color: #0f766e;
}

.receipt-seal.invalid {
  border-color: #b91c1c;
  color: #b91c1c;
}

.receipt-foot {
  border-top-color: #e2e8f0;
  color: #64748b;
}

.receipt-foot code {
  color: #0f766e;
}

.primary-button {
  border: 0;
  border-radius: 14px;
  background: linear-gradient(135deg, #0f766e, #0ea5e9);
  box-shadow: 0 12px 24px rgba(14, 116, 144, 0.22);
  color: #fff;
}

.primary-button:hover {
  background: linear-gradient(135deg, #0d6b63, #0b95d1);
  box-shadow: 0 16px 28px rgba(14, 116, 144, 0.28);
}

.ghost-button {
  border: 1px solid #cbd5e1;
  background: #f1f5f9;
  color: #0f172a;
}

.ghost-button:hover {
  background: #e2e8f0;
}

.state-card h1 {
  font-size: clamp(1.8rem, 4vw, 2.3rem);
}

.state-card p:not(.eyebrow) {
  color: #475569;
}

.state-spinner {
  border-color: rgba(20, 184, 166, 0.2);
  border-top-color: #14b8a6;
}

.receipt-note {
  color: rgba(255, 255, 255, 0.82);
  text-shadow: 0 1px 2px rgba(7, 26, 43, 0.16);
}

@media screen and (max-width: 480px) {
  .receipt-code {
    font-size: 1.05rem;
    letter-spacing: 0.06em;
  }
}

@media print {
  .receipt-page {
    background: #fff;
  }

  .receipt-card {
    border: 1px solid #cbd5e1;
    border-top: 5px solid #0f766e;
    border-radius: 0;
    box-shadow: none;
  }
}
</style>
