<template>
  <!--
    Fiche détaillée d'un reçu, partagée entre l'espace parent et l'espace
    super administrateur.

    La prop `mode` détermine l'API interrogée (`/parent/recus` ou
    `/superadmin/recus`) et le chemin de retour. Le document lui-même est
    identique pour les deux rôles : il ne contient que des valeurs figées au
    moment de l'émission.

    Quatre états se succèdent dans le rendu : chargement, reçu introuvable,
    erreur, puis le document. Ils sont mutuellement exclusifs (`v-if` /
    `v-else-if`) pour ne jamais afficher deux états à la fois.

    Impression : tout ce qui n'appartient pas au document porte la classe
    `no-print`, masquée par le bloc `@media print` en fin de fichier.
  -->
  <div class="receipt-detail-shell">
    <!-- Fond décoratif : grille estompée, sans interaction. -->
    <div class="receipt-detail-backdrop"></div>

    <!-- Barre flottante commune ; masquée à l'impression. -->
    <DashboardAppBar
      class="no-print"
      :user="user"
      :status="isAdmin ? 'Administrateur connecté' : 'Compte actif'"
      :home-path="homePath"
      @logout="logout"
    />

    <!-- En-tête : contexte, retour au registre, impression et export PDF. -->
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
        <button
          type="button"
          class="ghost-button icon-button"
          :disabled="!recu || exportingPdf"
          @click="exportPdf"
          title="Exporter le reçu en PDF" aria-label="Exporter le reçu en PDF">
          <AppIcon name="download" />
          <span class="btn-label">{{ exportingPdf ? 'Export...' : 'Exporter en PDF' }}</span>
        </button>
      </div>
    </header>

    <!-- Bandeau de retour (copie de code, erreur d'export…), non imprimé. -->
    <p v-if="feedback.message" :class="['feedback-banner', feedback.type, 'no-print']" role="status">
      {{ feedback.message }}
    </p>

    <!-- État 1 : chargement initial du document. `aria-live` annonce le statut. -->
    <section v-if="loading" class="state-card no-print" aria-live="polite">
      <span class="state-spinner" aria-hidden="true"></span>
      <p class="eyebrow">CHARGEMENT</p>
      <h1>Ouverture du reçu…</h1>
      <p>Nous récupérons le document et son statut de validation.</p>
    </section>

    <!--
      État 2 : reçu inexistant ou hors périmètre (404). Le message reste
      volontairement neutre pour ne pas révéler l'existence d'un reçu d'un
      autre compte.
    -->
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

    <!-- État 3 : erreur réseau ou serveur, avec possibilité de réessayer. -->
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

    <!--
      État 4 : le reçu est chargé. Grille à deux colonnes sur écran large :
      le document à gauche, le panneau de contrôle à droite. Le panneau
      latéral est masqué à l'impression, seul le document est conservé.
    -->
    <main v-else-if="recu" class="receipt-layout">
      <article class="receipt-card">
        <!--
          En-tête du document : identité de l'école à gauche, numéro de reçu
          et statut à droite.
        -->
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

        <!-- Avertissement affiché uniquement si le paiement n'est plus valide. -->
        <div v-if="!valide" class="invalid-banner" role="status">
          <strong>Ce reçu n’est plus valide</strong>
          <span>{{ message }}</span>
        </div>

        <!-- Montant acquitté et référence de transaction, en évidence. -->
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

        <!--
          Détails figés du reçu : chaque valeur provient du snapshot enregistré
          à l'émission, jamais des entités courantes.
        -->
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

        <!--
          Bloc d'authentification : code de vérification public et cachet
          « Vérifié / Invalidé ». Le cachet suit l'état réel du paiement.
        -->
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

        <!-- Pied de document : mention d'archive et URL publique de contrôle. -->
        <footer class="receipt-footer">
          <span>Document généré automatiquement par SchoolPay et conservé dans les archives.</span>
          <code>{{ publicUrl }}</code>
        </footer>
      </article>

      <!--
        Panneau latéral (masqué à l'impression) : contrôle d'authenticité et
        actions secondaires. Il est collant (`position: sticky`) sur grand
        écran, pour rester visible pendant le défilement du document.
      -->
      <aside class="side-panel no-print">
        <!-- Synthèse du contrôle : état, dates et mode de paiement. -->
        <section class="panel status-panel" aria-labelledby="receipt-status-title">
          <p class="mini-label">CONTRÔLE</p>
          <h2 id="receipt-status-title">Authenticité du reçu</h2>

          <!-- Bandeau d'état : vert si valide, rouge sinon. -->
          <div :class="['status-hero', valide ? 'ok' : 'ko']">
            <strong>{{ valide ? 'Reçu valide' : 'Reçu invalidé' }}</strong>
            <p>{{ message || 'Le statut du paiement associé est vérifié automatiquement.' }}</p>
          </div>

          <!-- Rappel des informations clés, en liste libellé / valeur. -->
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

          <!--
            Actions secondaires : impression, copie du code, ouverture de la
            version publique dans un nouvel onglet, retour au registre.
          -->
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

        <!-- Rappel du caractère immuable du document. -->
        <p class="side-note">
          Le reçu conserve un instantané du paiement. Une modification ultérieure de l’élève, de
          l’école ou de la classe ne modifie pas ce document.
        </p>
      </aside>
    </main>
  </div>
</template>

<script setup>
/**
 * Fiche détaillée d'un reçu (parent ou super administrateur).
 *
 * Le chargement est piloté par un `watch` sur le couple
 * `[route.params.code, props.mode]`, avec `immediate: true` : la même instance
 * de composant est réutilisée lorsque l'on passe d'un reçu à un autre, il faut
 * donc réagir au changement de paramètre plutôt qu'au seul montage.
 *
 * Le document affiché est un instantané : la vue ne recalcule aucun montant ni
 * aucune identité, elle se contente de formater les valeurs reçues.
 */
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
  /**
   * Espace courant : `parent` ou `superadmin`. Détermine l'API interrogée et
   * le chemin de retour au registre.
   */
  mode: {
    type: String,
    default: 'parent',
    validator: (value) => ['parent', 'superadmin'].includes(value),
  },
})

// Contexte de navigation et utilisateur stocké localement (barre de navigation).
const route = useRoute()
const router = useRouter()
const user = ref(getStoredUser())

// Dérivations du mode : API, registre de retour, accueil du rôle.
const isAdmin = computed(() => props.mode === 'superadmin')
const apiBase = computed(() => (isAdmin.value ? '/superadmin/recus' : '/parent/recus'))
const listPath = computed(() => (isAdmin.value ? '/superadmin/recus' : '/parent/recus'))
const homePath = computed(() => (isAdmin.value ? '/superadmin' : '/parent'))

// États exclusifs du rendu : chargement, absence, erreur, puis document.
const loading = ref(true)
const notFound = ref(false)
const error = ref('')
const recu = ref(null)
// `valide` est décidé par le serveur : la vue ne déduit pas la validité du
// statut de paiement, elle affiche le verdict de l'API.
const valide = ref(false)
const message = ref('')
// Retour visuel temporaire après la copie du code.
const copied = ref(false)
const exportingPdf = ref(false)
// Bandeau de retour : `type` vaut `success` ou `error`.
const feedback = reactive({ message: '', type: 'success' })

// Identifiant du minuteur qui réinitialise `copied`, nettoyé au démontage.
let copyTimer = null

// Code affiché : version déjà formatée par l'API si elle existe, sinon
// reformatage local par groupes de quatre caractères.
const displayCode = computed(
  () => recu.value?.code_formate || formatCode(recu.value?.code),
)

/**
 * URL absolue de la version publique du reçu.
 *
 * Le chemin est résolu par le routeur (nom de route `receipt-public`) puis
 * préfixé par l'origine courante, pour obtenir une adresse copiable telle
 * quelle depuis le document imprimé.
 */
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

/**
 * Charge le reçu courant depuis l'API.
 *
 * Tous les états sont réinitialisés au départ, afin qu'un rechargement après
 * erreur ne laisse pas un ancien message ou un ancien document à l'écran.
 *
 * Trois réponses sont distinguées :
 *  - 401 → session purgée et retour à la connexion ;
 *  - 404 → état `notFound` (reçu inexistant ou hors périmètre du compte) ;
 *  - toute autre erreur → message générique et bouton « Réessayer ».
 */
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
    // Le code est encodé pour supporter d'éventuels caractères spéciaux.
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

/*
 * Recharge dès que le code ou le mode change.
 *
 * `immediate: true` déclenche le premier chargement sans attendre un montage
 * séparé ; le tableau de dépendances couvre la réutilisation du composant
 * entre deux reçus.
 */
watch(
  () => [route.params.code, props.mode],
  () => load(),
  { immediate: true },
)

/**
 * Lance l'impression du navigateur.
 *
 * Le CSS `@media print` masque la navigation et le panneau latéral : seule la
 * carte du reçu est rendue sur papier.
 */
function printReceipt() {
  window.print()
}

/**
 * Télécharge le reçu au format PDF.
 *
 * Le fichier est demandé en blob puis exposé via une URL temporaire, révoquée
 * immédiatement après le clic. Un échec affiche un message dans le bandeau,
 * sans interrompre la consultation du document.
 */
async function exportPdf() {
  if (!recu.value?.code || exportingPdf.value) {
    return
  }

  exportingPdf.value = true
  feedback.message = ''

  try {
    const response = await api.get(
      `${apiBase.value}/${encodeURIComponent(recu.value.code)}/pdf`,
      { responseType: 'blob' },
    )

    const url = URL.createObjectURL(response.data)
    const link = document.createElement('a')
    link.href = url
    link.download = `recu-${recu.value.code}.pdf`
    document.body.appendChild(link)
    link.click()
    link.remove()
    URL.revokeObjectURL(url)
  } catch (err) {
    feedback.message = 'Impossible d’exporter le reçu en PDF.'
    feedback.type = 'error'
  } finally {
    exportingPdf.value = false
  }
}

/**
 * Copie le code de vérification dans le presse-papiers.
 *
 * Le retour visuel (« Code copié ») dure 2,4 s. Si l'API Clipboard est
 * indisponible (contexte non sécurisé, permission refusée), le code est
 * affiché dans le bandeau pour une copie manuelle.
 */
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

/**
 * Traduit un statut de paiement en libellé français.
 *
 * @param {string} statut
 * @returns {string} « Inconnu » si le statut n'est pas reconnu.
 */
function statusLabel(statut) {
  return (
    {
      valide: 'Validé',
      en_attente: 'En attente',
      echoue: 'Échoué',
    }[statut] || 'Inconnu'
  )
}

/**
 * Traduit un mode de paiement en libellé français.
 *
 * Deux alias historiques (`carte` et `carte_bancaire`) pointent vers le même
 * libellé, pour rester compatible avec les anciennes données.
 *
 * @param {string|null} value
 * @returns {string}
 */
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

/**
 * Formate un montant en francs CFA, sans décimales (le XOF n'en a pas).
 *
 * @param {number|string} value
 * @returns {string}
 */
function formatCurrency(value) {
  return new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: 'XOF',
    maximumFractionDigits: 0,
  }).format(Number(value || 0))
}

/**
 * Formate une date ISO en date et heure longues françaises.
 *
 * @param {string|null} value
 * @returns {string} Tiret si la valeur est absente ou invalide.
 */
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

/**
 * Formate un code en groupes de quatre caractères majuscules.
 *
 * Utilisé en repli lorsque l'API ne fournit pas `code_formate`.
 *
 * @param {string} value
 * @returns {string} Tiret si le code est vide.
 */
function formatCode(value) {
  const normalized = String(value || '')
    .toUpperCase()
    .replace(/[^A-Z0-9]/g, '')

  return normalized.match(/.{1,4}/g)?.join('-') || '—'
}

/**
 * Déconnecte l'utilisateur et purge la session locale.
 *
 * La révocation serveur est tentée mais son échec n'empêche pas la
 * déconnexion côté client.
 */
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

// Annule le minuteur de copie si la vue est quittée avant son échéance.
onBeforeUnmount(() => {
  window.clearTimeout(copyTimer)
})
</script>

<style scoped>
/*
 * Page de détail : fond ivoire dégradé et espace supérieur de 154 px pour
 * laisser passer la barre flottante.
 */
.receipt-detail-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 44px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

/* Grille de fond estompée vers le bas par un masque, non interactive. */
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

/*
 * Tout le contenu passe au-dessus du fond décoratif, sauf le fond lui-même et
 * la barre flottante (qui gère son propre empilement).
 */
.receipt-detail-shell > :not(.receipt-detail-backdrop):not(.floating-appbar) {
  position: relative;
  z-index: 1;
}

/* Base commune des surfaces : bordure et ombre douces. */
.hero-card,
.panel,
.receipt-card,
.state-card {
  border: 1px solid rgba(16, 35, 63, 0.16);
  box-shadow: 0 22px 60px rgba(16, 35, 63, 0.08);
}

/* En-tête : texte à gauche, actions empilées à droite. */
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

/* Sur-titres : petites capitales dorées, partagés par quatre contextes. */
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

/* Titres : police d'affichage, interlignage serré. */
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

/* Accroche de l'en-tête : largeur bornée pour rester lisible. */
.hero-copy {
  max-width: 700px;
  margin: 12px 0 0;
  color: var(--sp-muted);
  line-height: 1.6;
}

/* Actions de l'en-tête : colonne alignée à droite, pleine largeur en mobile. */
.hero-actions {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 12px;
}

/* Bandeau de retour : vert pour un succès, rouge pour une erreur. */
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

/*
 * Grille principale : document large à gauche, panneau de contrôle étroit à
 * droite. `align-items: start` évite que le panneau ne s'étire.
 */
.receipt-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(300px, 0.42fr);
  gap: 24px;
  margin-top: 24px;
  align-items: start;
}

/*
 * Carte du reçu : liseré doré supérieur, fond papier et cerne circulaire
 * décoratif. `overflow: hidden` contient ce cerne.
 */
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

/* Cerne circulaire décoratif, partiellement hors cadre, sans interaction. */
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

/* En-tête du document : identité à gauche, référence à droite, filet de séparation. */
.receipt-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 26px;
  padding-bottom: 24px;
  border-bottom: 1px solid var(--sp-line-soft);
}

/* Bloc logo + titres ; `min-width: 0` autorise la troncature du texte. */
.brand-lockup {
  display: flex;
  align-items: flex-start;
  gap: 16px;
  min-width: 0;
}

/* Logo carré, sur fond ivoire, image contenue sans déformation. */
.receipt-logo {
  flex: 0 0 auto;
  width: 66px;
  height: 66px;
  padding: 7px;
  border-radius: 16px;
  background: var(--sp-ivory-soft);
  object-fit: contain;
}

/* Sur-titre du document : légèrement resserré sous le titre. */
.receipt-overline {
  margin-bottom: 6px;
}

.receipt-header h2 {
  font-size: clamp(1.7rem, 2.6vw, 2.3rem);
  line-height: 1.1;
}

/* Nom de l'école sous le titre principal. */
.receipt-subtitle {
  margin: 7px 0 0;
  color: var(--sp-muted);
  font-size: 0.92rem;
  line-height: 1.4;
}

/*
 * Bloc référence : numéro, code et pastille de statut, alignés à droite.
 * `min-width` garantit que le numéro reste lisible.
 */
.receipt-reference {
  display: grid;
  flex: 0 0 auto;
  justify-items: end;
  gap: 7px;
  min-width: 190px;
  text-align: right;
}

/* Libellé « Numéro de reçu ». */
.receipt-reference > span:first-child {
  color: var(--sp-muted);
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
}

/* Code du reçu : monospace, césure autorisée sur les petits écrans. */
.receipt-reference strong {
  color: var(--sp-navy);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 0.98rem;
  letter-spacing: 0.05em;
  overflow-wrap: anywhere;
}

/* Pastille de statut : neutre par défaut, colorée selon l'état du paiement. */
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

/* Bandeau d'invalidation : fond rouge clair, texte rouge. */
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

/* Panneau du montant : dégradé doré, montant en gros et référence en regard. */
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

/* Montant principal : taille fluide, police d'affichage. */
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

/* Référence de transaction : monospace, césure autorisée. */
.amount-meta code {
  color: var(--sp-muted);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 0.8rem;
  overflow-wrap: anywhere;
}

/*
 * Détails du reçu : grille de trois colonnes, césure automatique des longs
 * libellés.
 */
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

/*
 * Bloc de vérification : code public à gauche, cachet rotatif à droite.
 * Le cadre en pointillés le distingue du reste du document.
 */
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

/* Code de vérification : monospace, taille fluide. */
.receipt-code {
  display: block;
  color: var(--sp-navy);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: clamp(1.15rem, 2.6vw, 1.5rem);
  font-weight: 800;
  letter-spacing: 0.09em;
  overflow-wrap: anywhere;
}

/*
 * Cachet de validation : cadre vert avec inclinaison de -3°, rouge si
 * le paiement n'est plus valide.
 */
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

/* Pied du document : mention d'archive et URL publique, séparés par un filet. */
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

/*
 * Panneau latéral : collant en haut de page sur grand écran, grille d'espacement
 * uniforme entre ses sections.
 */
.side-panel {
  position: sticky;
  top: 150px;
  display: grid;
  gap: 14px;
}

/* Panneau générique : fond papier vers ivoire, coins arrondis. */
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

/*
 * Bandeau d'état du contrôle : vert si valide, rouge sinon. Le fond et la
 * bordure changent avec la classe `.ko`.
 */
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

/* Liste des informations de contrôle, sous forme de paires libellé / valeur. */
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

/* Colonne d'actions secondaires, toutes pleine largeur. */
.side-actions {
  display: grid;
  gap: 10px;
  margin-top: 18px;
}

.side-actions > * {
  width: 100%;
}

/* Note explicative sous le panneau de contrôle. */
.side-note {
  margin: 0;
  padding: 0 4px;
  color: var(--sp-muted);
  font-size: 0.78rem;
  line-height: 1.55;
}

/* Carte d'état (chargement, erreur, introuvable) : liseré doré supérieur. */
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

/* Indicateur de chargement : arc tournant. */
.state-spinner {
  width: 34px;
  height: 34px;
  border: 3px solid rgba(198, 161, 91, 0.25);
  border-top-color: var(--sp-gold);
  border-radius: 50%;
  animation: spin 900ms linear infinite;
}

/* Rotation continue de l'indicateur. */
@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

/* Lien stylé en bouton (version publique). */
.link-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 12px 16px;
  border-radius: 12px;
  text-decoration: none;
}

/* Contrôles de formulaire et boutons de base. */
input,
button {
  font: inherit;
}

/* Bouton de base : marine sur papier, coins arrondis. */
button {
  border: none;
  border-radius: 12px;
  padding: 12px 16px;
  font-weight: 700;
  cursor: pointer;
}

/* Bouton principal : marine sur papier, ombre portée. */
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

/* Bouton secondaire : contour neutre, fond papier. */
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

/* Bouton fantôme : action tertiaire, fond ivoire chaud. */
.ghost-button {
  border: 1px solid rgba(16, 35, 63, 0.14);
  background: var(--sp-ivory-warm);
  color: var(--sp-navy);
}

.ghost-button:hover:not(:disabled) {
  background: #ece4d5;
}

/* Bouton désactivé : grisé et non cliquable. */
button:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

/* Anneau de focus visible au clavier uniquement. */
button:focus-visible,
a:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.3);
  outline-offset: 2px;
}

/* Tablette : document sur une colonne, panneau statique. */
@media (max-width: 1080px) {
  .receipt-layout {
    grid-template-columns: 1fr;
  }

  .side-panel {
    position: static;
  }
}

/* Mobile : marges réduites, en-tête et panneaux empilés. */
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

/* Très petits écrans : détails sur une seule colonne. */
@media (max-width: 480px) {
  .receipt-details {
    grid-template-columns: 1fr;
  }

  .side-actions > * {
    width: 100%;
  }
}

/*
 * Impression : mise en page A4, suppression de tout ce qui n'est pas le
 * document (navigation, panneau latéral, fonds). Les couleurs sont forcées
 * pour les éléments qui en dépendent (`print-color-adjust`).
 */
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
