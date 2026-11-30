<template>
  <div class="settings-shell">
    <div class="settings-backdrop"></div>

    <DashboardAppBar
      :user="user"
      :status="statusLabel"
      :home-path="homePath"
      @logout="logout"
      @profile-updated="applyUser"
    />

    <header class="hero-card">
      <div>
        <p class="eyebrow">PARAMÈTRES DU COMPTE</p>
        <h1>Paramètres</h1>
        <p class="hero-copy">
          Gérez vos informations personnelles et la sécurité de votre compte.
          La photo de profil reste accessible depuis la carte « Mon profil » de la barre de navigation.
        </p>
      </div>

      <div class="hero-actions">
        <button type="button" class="secondary-button icon-button" @click="router.push(homePath)" title="Retour au tableau de bord" aria-label="Retour au tableau de bord">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour au tableau de bord</span>
        </button>
      </div>
    </header>

    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]" aria-live="polite">
      {{ feedback.message }}
    </p>

    <nav class="settings-tabs" aria-label="Sections des paramètres">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        :class="{ active: activeTab === tab.key }"
        :aria-pressed="activeTab === tab.key"
        @click="activeTab = tab.key"
      >
        <AppIcon :name="tab.icon" />
        <span>{{ tab.label }}</span>
      </button>
    </nav>

    <!-- Mon compte -->
    <section v-if="activeTab === 'compte'" class="panel settings-panel" aria-labelledby="account-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">IDENTITÉ</p>
          <h2 id="account-title">Mon compte</h2>
        </div>
        <span class="chip">{{ roleLabel }}</span>
      </div>

      <form class="settings-form" @submit.prevent="saveProfile">
        <label class="field-group">
          <span>Nom complet</span>
          <input v-model.trim="profileForm.nom" type="text" autocomplete="name" required />
        </label>

        <div class="field-group">
          <span>Email</span>
          <div class="readonly-value">
            <span>{{ user?.email || 'Non renseigné' }}</span>
            <span class="status-chip" :class="user?.email_verified_at ? 'ok' : 'warn'">
              {{ user?.email_verified_at ? 'Vérifié' : 'Non vérifié' }}
            </span>
          </div>
          <button
            v-if="!user?.email_verified_at"
            type="button"
            class="ghost-button icon-button compact"
            :disabled="resendingEmail"
            @click="resendEmail"
          >
            <AppIcon v-if="resendingEmail" name="loader" class="is-spinning" />
            <AppIcon v-else name="mail" />
            <span>{{ resendingEmail ? 'Envoi...' : 'Renvoyer l’email de vérification' }}</span>
          </button>
          <small class="field-hint">L’adresse email ne peut pas être modifiée depuis cette page.</small>
        </div>

        <label class="field-group">
          <span>Téléphone</span>
          <input v-model.trim="profileForm.telephone" type="tel" autocomplete="tel" :required="isParent" />
          <small class="field-hint">Format local ou international ({{ otp.indicatif }}…).</small>
        </label>

        <div v-if="isParent" class="otp-block">
          <div class="otp-head">
            <span class="status-chip" :class="telephoneVerifie ? 'ok' : 'warn'">
              {{ telephoneVerifie ? 'Numéro vérifié' : 'Numéro non vérifié' }}
            </span>
            <button type="button" class="secondary-button icon-button compact" :disabled="otp.sending" @click="sendOtp">
              <AppIcon v-if="otp.sending" name="loader" class="is-spinning" />
              <AppIcon v-else name="smartphone" />
              <span>{{ otp.sending ? 'Envoi...' : 'Vérifier ce numéro' }}</span>
            </button>
          </div>

          <div v-if="otp.sent" class="otp-form">
            <label class="field-group">
              <span>Code reçu par SMS</span>
              <input v-model.trim="otp.code" inputmode="numeric" :maxlength="otp.code_length" autocomplete="one-time-code" placeholder="000000" />
            </label>
            <button type="button" class="primary-button icon-button" :disabled="otp.verifying" @click="verifyOtp">
              <AppIcon v-if="otp.verifying" name="loader" class="is-spinning" />
              <AppIcon v-else name="check" />
              <span>{{ otp.verifying ? 'Vérification...' : 'Valider le code' }}</span>
            </button>
          </div>

          <p v-if="otp.mode_sms === 'log'" class="inline-hint">
            Mode local : le code est écrit dans les logs du serveur.
          </p>
        </div>

        <div class="form-actions">
          <button type="submit" class="primary-button icon-button" :disabled="savingProfile">
            <AppIcon v-if="savingProfile" name="loader" class="is-spinning" />
            <AppIcon v-else name="save" />
            <span>{{ savingProfile ? 'Enregistrement...' : 'Enregistrer les modifications' }}</span>
          </button>
        </div>
      </form>
    </section>

    <!-- Sécurité -->
    <section v-else-if="activeTab === 'securite'" class="panel settings-panel" aria-labelledby="security-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">SÉCURITÉ</p>
          <h2 id="security-title">Mot de passe</h2>
        </div>
      </div>

      <form class="settings-form" @submit.prevent="savePassword">
        <label class="field-group">
          <span>Mot de passe actuel</span>
          <input v-model="passwordForm.current_password" type="password" autocomplete="current-password" required />
        </label>

        <label class="field-group">
          <span>Nouveau mot de passe</span>
          <input v-model="passwordForm.password" type="password" autocomplete="new-password" required />
          <small class="field-hint">{{ passwordHint }}</small>
        </label>

        <label class="field-group">
          <span>Confirmer le nouveau mot de passe</span>
          <input v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" required />
        </label>

        <div class="form-actions">
          <button type="submit" class="primary-button icon-button" :disabled="savingPassword">
            <AppIcon v-if="savingPassword" name="loader" class="is-spinning" />
            <AppIcon v-else name="key" />
            <span>{{ savingPassword ? 'Mise à jour...' : 'Mettre à jour le mot de passe' }}</span>
          </button>
        </div>
      </form>

      <p class="inline-hint">
        Pour votre sécurité, toutes les autres sessions seront déconnectées après le changement.
      </p>

      <div class="sessions-block">
        <p class="mini-label">SESSIONS ACTIVES</p>
        <p v-if="loadingSessions" class="inline-hint">Chargement…</p>
        <ul v-else class="session-list">
          <li v-for="session in sessions" :key="session.id" class="session-row">
            <div>
              <strong>{{ session.name || 'Session' }}</strong>
              <small>{{ session.current ? 'Session actuelle' : (session.last_used_at || 'Jamais utilisée') }}</small>
            </div>
            <button
              v-if="!session.current"
              type="button"
              class="ghost-button icon-button compact"
              :disabled="revokingId === session.id"
              @click="revokeSession(session.id)"
            >
              <AppIcon v-if="revokingId === session.id" name="loader" class="is-spinning" />
              <AppIcon v-else name="x" />
              <span>Révoquer</span>
            </button>
            <span v-else class="status-chip ok">Actuelle</span>
          </li>
        </ul>
      </div>

      <div class="twofa-block">
        <p class="mini-label">DOUBLE AUTHENTIFICATION</p>
        <p class="inline-hint">
          Protégez votre compte avec un code à usage unique généré par une application d'authentification (Google Authenticator, Authy…).
        </p>

        <div v-if="twoFactorEnabled" class="twofa-status">
          <span class="status-chip ok">Activée</span>
          <div class="field-group">
            <span>Mot de passe pour désactiver</span>
            <input v-model="twoFactorPassword" type="password" autocomplete="current-password" />
          </div>
          <button type="button" class="ghost-button icon-button compact" :disabled="twoFactorLoading" @click="disable2fa">
            <AppIcon v-if="twoFactorLoading" name="loader" class="is-spinning" />
            <AppIcon v-else name="x" />
            <span>Désactiver</span>
          </button>
        </div>

        <div v-else-if="!twoFactorSetup" class="form-actions">
          <button type="button" class="secondary-button icon-button" :disabled="twoFactorLoading" @click="setup2fa">
            <AppIcon v-if="twoFactorLoading" name="loader" class="is-spinning" />
            <AppIcon v-else name="shield-check" />
            <span>Activer la double authentification</span>
          </button>
        </div>

        <div v-else class="twofa-setup">
          <img v-if="twoFactorSetup.qr_code" :src="twoFactorSetup.qr_code" alt="QR code 2FA" class="twofa-qr" />
          <p class="field-hint">Secret : <code>{{ twoFactorSetup.secret }}</code></p>
          <label class="field-group">
            <span>Code à 6 chiffres</span>
            <input v-model.trim="twoFactorCode" type="text" inputmode="numeric" maxlength="6" placeholder="000000" />
          </label>
          <div class="form-actions">
            <button type="button" class="primary-button icon-button" :disabled="twoFactorLoading" @click="confirm2fa">
              <AppIcon v-if="twoFactorLoading" name="loader" class="is-spinning" />
              <AppIcon v-else name="check" />
              <span>Confirmer</span>
            </button>
            <button type="button" class="ghost-button icon-button" @click="twoFactorSetup = null">
              <span>Annuler</span>
            </button>
          </div>
        </div>

        <ul v-if="recoveryCodes.length" class="recovery-codes">
          <li v-for="code in recoveryCodes" :key="code"><code>{{ code }}</code></li>
        </ul>
        <p v-if="recoveryCodes.length" class="inline-hint">
          Conservez ces codes de récupération en lieu sûr. Ils ne seront plus affichés.
        </p>
      </div>
    </section>

    <!-- Plateforme (administrateur) -->
    <section v-if="!isParent && activeTab === 'plateforme'" class="panel settings-panel" aria-labelledby="platform-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">PLATEFORME</p>
          <h2 id="platform-title">Relances et audit</h2>
        </div>
      </div>

      <form class="settings-form" @submit.prevent="savePlatform">
        <label class="field-group">
          <span>Jours avant échéance</span>
          <input v-model.number="platformForm.jours_avant" type="number" min="1" max="30" required />
        </label>

        <label class="field-group">
          <span>Cooldown des relances (jours)</span>
          <input v-model.number="platformForm.cooldown_jours" type="number" min="1" max="60" required />
        </label>

        <label class="field-group">
          <span>Heure d'envoi automatique</span>
          <input v-model="platformForm.heure" type="time" required />
        </label>

        <label class="field-group">
          <span>Rétention du journal (jours)</span>
          <input v-model.number="platformForm.retention_jours" type="number" min="30" max="3650" required />
        </label>

        <div class="form-actions">
          <button type="submit" class="primary-button icon-button" :disabled="savingPlatform">
            <AppIcon v-if="savingPlatform" name="loader" class="is-spinning" />
            <AppIcon v-else name="save" />
            <span>{{ savingPlatform ? 'Enregistrement...' : 'Enregistrer' }}</span>
          </button>
        </div>
      </form>

      <div class="integration-block">
        <p class="mini-label">INTÉGRATIONS</p>
        <ul class="integration-list">
          <li><strong>SMS</strong> : {{ integrations.sms.driver || '—' }} — {{ integrations.sms.configure ? 'configuré' : 'non configuré' }}</li>
          <li><strong>Paiements</strong> : {{ integrations.paiement.driver || '—' }} ({{ integrations.paiement.devise || '—' }})</li>
          <li><strong>Email</strong> : {{ integrations.mail.driver || '—' }}</li>
        </ul>
        <small class="field-hint">Les secrets (clés, tokens) restent dans la configuration serveur et ne sont pas modifiables ici.</small>
      </div>
    </section>

    <!-- Notifications -->
    <section v-if="activeTab === 'notifications'" class="panel settings-panel" aria-labelledby="notif-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">NOTIFICATIONS</p>
          <h2 id="notif-title">Préférences</h2>
        </div>
      </div>

      <form class="settings-form" @submit.prevent="saveNotifications">
        <template v-if="isParent">
          <label class="toggle-row"><input type="checkbox" v-model="notifPrefs.relances" /> Recevoir les relances d'échéance par email</label>
          <label class="toggle-row"><input type="checkbox" v-model="notifPrefs.recus" /> Recevoir un email quand un reçu est disponible</label>
          <label class="toggle-row"><input type="checkbox" v-model="notifPrefs.annonces" /> Recevoir les annonces de la plateforme</label>
          <label class="toggle-row"><input type="checkbox" v-model="notifPrefs.canal_email" /> Canal email</label>
          <label class="toggle-row"><input type="checkbox" v-model="notifPrefs.canal_in_app" /> Notifications dans l'application</label>
        </template>
        <template v-else>
          <label class="toggle-row"><input type="checkbox" v-model="notifPrefs.alertes_paiement_echoue" /> Alertes : paiement échoué</label>
          <label class="toggle-row"><input type="checkbox" v-model="notifPrefs.alertes_relance_echouee" /> Alertes : relance échouée</label>
          <label class="toggle-row"><input type="checkbox" v-model="notifPrefs.nouveau_parent" /> Alertes : nouveau parent inscrit</label>
        </template>

        <div class="form-actions">
          <button type="submit" class="primary-button icon-button" :disabled="savingNotif">
            <AppIcon v-if="savingNotif" name="loader" class="is-spinning" />
            <AppIcon v-else name="save" />
            <span>{{ savingNotif ? 'Enregistrement...' : 'Enregistrer' }}</span>
          </button>
        </div>
      </form>
    </section>

    <!-- Données (parent) -->
    <section v-if="isParent && activeTab === 'donnees'" class="panel settings-panel" aria-labelledby="data-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">DONNÉES</p>
          <h2 id="data-title">Mes données</h2>
        </div>
      </div>
      <p class="inline-hint">
        Téléchargez une copie de vos données personnelles (profil, enfants, paiements) au format JSON.
      </p>
      <div class="form-actions">
        <button type="button" class="secondary-button icon-button" @click="exportData">
          <AppIcon name="download" />
          <span>Télécharger mes données</span>
        </button>
      </div>
    </section>
  </div>
</template>

<script setup>
/**
 * Page de paramètres du compte.
 *
 * La prop `mode` adapte le périmètre et la politique de mot de passe :
 *  - `parent` : téléphone obligatoire et vérification OTP disponible ;
 *  - `superadmin` : téléphone facultatif, politique de mot de passe renforcée.
 *
 * Les modifications passent par `PUT /api/me/profil`, route partagée qui
 * conserve l'email et le rôle intacts.
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, clearAuthSession, getApiErrorMessage, getToken, getStoredUser, setAuthSession } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'

const props = defineProps({
  mode: {
    type: String,
    default: 'parent',
  },
})

const router = useRouter()
const isParent = computed(() => props.mode === 'parent')
const homePath = computed(() => (isParent.value ? '/parent' : '/superadmin'))
const statusLabel = computed(() => (isParent.value ? 'Compte actif' : 'Administrateur connecté'))
const roleLabel = computed(() => (isParent.value ? 'Parent' : 'Administrateur'))
const passwordHint = computed(() =>
  isParent.value
    ? '8 caractères minimum, avec au moins une lettre et un chiffre.'
    : '12 caractères minimum, avec majuscule, minuscule, chiffre et symbole.',
)

const user = ref(getStoredUser())
const activeTab = ref('compte')
const feedback = reactive({ message: '', type: 'success' })
const savingProfile = ref(false)
const savingPassword = ref(false)
const resendingEmail = ref(false)

const profileForm = reactive({ nom: '', telephone: '' })
const passwordForm = reactive({ current_password: '', password: '', password_confirmation: '' })

const platformForm = reactive({ jours_avant: 7, cooldown_jours: 7, heure: '08:00', retention_jours: 365 })
const integrations = reactive({ sms: { driver: '', configure: false }, paiement: { driver: '', devise: '' }, mail: { driver: '' } })
const notifPrefs = reactive({
  relances: true,
  recus: true,
  annonces: true,
  canal_email: true,
  canal_in_app: true,
  alertes_paiement_echoue: true,
  alertes_relance_echouee: true,
  nouveau_parent: true,
})
const savingPlatform = ref(false)
const savingNotif = ref(false)

const sessions = ref([])
const loadingSessions = ref(false)
const revokingId = ref(null)

const twoFactorEnabled = computed(() => Boolean(user.value?.two_factor_confirmed_at))
const twoFactorSetup = ref(null)
const twoFactorCode = ref('')
const twoFactorPassword = ref('')
const twoFactorLoading = ref(false)
const recoveryCodes = ref([])

const tabs = computed(() => {
  const list = [
    { key: 'compte', label: 'Mon compte', icon: 'user' },
    { key: 'securite', label: 'Sécurité', icon: 'key' },
  ]
  if (!isParent.value) {
    list.push({ key: 'plateforme', label: 'Plateforme', icon: 'settings' })
  }
  list.push({ key: 'notifications', label: 'Notifications', icon: 'inbox' })
  if (isParent.value) {
    list.push({ key: 'donnees', label: 'Données', icon: 'download' })
  }
  return list
})

const otp = reactive({
  indicatif: '+223',
  code_length: 6,
  mode_sms: 'log',
  sending: false,
  verifying: false,
  sent: false,
  code: '',
})

const telephoneVerifie = computed(
  () => Boolean(user.value?.telephone_verified_at) && String(profileForm.telephone || '').trim() === String(user.value?.telephone || '').trim(),
)

function setFeedback(message, type = 'success') {
  feedback.message = message
  feedback.type = type
}

function applyUser(nextUser) {
  if (!nextUser) {
    return
  }
  user.value = nextUser
  profileForm.nom = nextUser.nom || ''
  profileForm.telephone = nextUser.telephone || ''
  const token = getToken()
  if (token) {
    setAuthSession({ token, user: nextUser, role: nextUser.role })
  }
}

async function loadUser() {
  try {
    const { data } = await api.get('/me')
    applyUser(data)
    const prefs = data.preferences_notifications || {}
    Object.keys(notifPrefs).forEach((key) => {
      if (prefs[key] !== undefined) {
        notifPrefs[key] = prefs[key]
      }
    })
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible de charger votre profil.'), 'error')
  }
  if (isParent.value) {
    await loadTelephoneStatus()
  } else {
    await loadPlatform()
  }
  await loadSessions()
}

async function loadPlatform() {
  try {
    const { data } = await api.get('/superadmin/parametres')
    const p = data.parametres || {}
    platformForm.jours_avant = Number(p['relances.jours_avant']?.valeur ?? platformForm.jours_avant)
    platformForm.cooldown_jours = Number(p['relances.cooldown_jours']?.valeur ?? platformForm.cooldown_jours)
    platformForm.heure = p['relances.heure']?.valeur ?? platformForm.heure
    platformForm.retention_jours = Number(p['audit.retention_jours']?.valeur ?? platformForm.retention_jours)
    Object.assign(integrations.sms, data.integrations?.sms || {})
    Object.assign(integrations.paiement, data.integrations?.paiement || {})
    Object.assign(integrations.mail, data.integrations?.mail || {})
    const prefs = data.preferences || {}
    Object.keys(notifPrefs).forEach((key) => {
      if (prefs[key] !== undefined) {
        notifPrefs[key] = prefs[key]
      }
    })
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible de charger les paramètres.'), 'error')
  }
}

async function savePlatform() {
  savingPlatform.value = true
  setFeedback('')
  try {
    await api.put('/superadmin/parametres', {
      parametres: [
        { cle: 'relances.jours_avant', valeur: platformForm.jours_avant },
        { cle: 'relances.cooldown_jours', valeur: platformForm.cooldown_jours },
        { cle: 'relances.heure', valeur: platformForm.heure },
        { cle: 'audit.retention_jours', valeur: platformForm.retention_jours },
      ],
    })
    setFeedback('Paramètres de la plateforme mis à jour.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible de mettre à jour les paramètres.'), 'error')
  } finally {
    savingPlatform.value = false
  }
}

async function saveNotifications() {
  savingNotif.value = true
  setFeedback('')
  try {
    if (isParent.value) {
      await api.put('/parent/preferences', {
        relances: notifPrefs.relances,
        recus: notifPrefs.recus,
        annonces: notifPrefs.annonces,
        canal_email: notifPrefs.canal_email,
        canal_in_app: notifPrefs.canal_in_app,
      })
    } else {
      await api.put('/superadmin/parametres/preferences', {
        alertes_paiement_echoue: notifPrefs.alertes_paiement_echoue,
        alertes_relance_echouee: notifPrefs.alertes_relance_echouee,
        nouveau_parent: notifPrefs.nouveau_parent,
      })
    }
    setFeedback('Préférences de notification mises à jour.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible de mettre à jour les préférences.'), 'error')
  } finally {
    savingNotif.value = false
  }
}

async function loadTelephoneStatus() {
  try {
    const { data } = await api.get('/parent/telephone/statut')
    otp.indicatif = data.indicatif || otp.indicatif
    otp.code_length = Number(data.code_length || otp.code_length)
    otp.mode_sms = data.mode_sms || otp.mode_sms
  } catch (error) {
    // Silencieux : le statut est déjà reflété par l'utilisateur.
  }
}

async function saveProfile() {
  savingProfile.value = true
  setFeedback('')
  const telephoneAvant = String(user.value?.telephone || '').trim()
  try {
    const { data } = await api.put('/me/profil', {
      nom: profileForm.nom,
      telephone: profileForm.telephone || null,
    })
    const token = data.token || getToken()
    if (token) {
      setAuthSession({ token, user: data.user, role: data.user.role })
    }
    applyUser(data.user)
    if (isParent.value && telephoneAvant !== String(data.user?.telephone || '').trim()) {
      otp.sent = false
      otp.code = ''
    }
    setFeedback('Profil mis à jour.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible de mettre à jour le profil.'), 'error')
  } finally {
    savingProfile.value = false
  }
}

async function savePassword() {
  savingPassword.value = true
  setFeedback('')
  try {
    const { data } = await api.put('/me/profil', {
      nom: profileForm.nom,
      telephone: profileForm.telephone || null,
      current_password: passwordForm.current_password,
      password: passwordForm.password,
      password_confirmation: passwordForm.password_confirmation,
    })
    if (data.token) {
      setAuthSession({ token: data.token, user: data.user, role: data.user.role })
    }
    applyUser(data.user)
    passwordForm.current_password = ''
    passwordForm.password = ''
    passwordForm.password_confirmation = ''
    setFeedback('Mot de passe mis à jour. Les autres sessions ont été déconnectées.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible de mettre à jour le mot de passe.'), 'error')
  } finally {
    savingPassword.value = false
  }
}

async function resendEmail() {
  resendingEmail.value = true
  setFeedback('')
  try {
    await api.post('/email/verification-notification')
    setFeedback('Un nouvel email de vérification a été envoyé.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible d’envoyer l’email de vérification.'), 'error')
  } finally {
    resendingEmail.value = false
  }
}

async function sendOtp() {
  otp.sending = true
  setFeedback('')
  try {
    const { data } = await api.post('/parent/telephone/envoyer-code', {
      telephone: profileForm.telephone,
    })
    otp.sent = true
    otp.code = ''
    setFeedback(`Un code a été envoyé au ${data.telephone_masque || profileForm.telephone}.`, 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible d’envoyer le code.'), 'error')
  } finally {
    otp.sending = false
  }
}

async function verifyOtp() {
  if (!otp.code) {
    setFeedback('Saisissez le code reçu.', 'error')
    return
  }
  otp.verifying = true
  setFeedback('')
  try {
    const { data } = await api.post('/parent/telephone/verifier-code', { code: otp.code })
    applyUser(data.user)
    otp.sent = false
    otp.code = ''
    setFeedback('Numéro de téléphone vérifié.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Code invalide ou expiré.'), 'error')
  } finally {
    otp.verifying = false
  }
}

async function logout() {
  try {
    await api.post('/logout')
  } catch (error) {
    // La déconnexion locale reste prioritaire même si l'API échoue.
  } finally {
    clearAuthSession()
    router.push('/login')
  }
}

async function loadSessions() {
  loadingSessions.value = true
  try {
    const { data } = await api.get('/me/sessions')
    sessions.value = data.sessions || []
  } catch (error) {
    // Silencieux : la liste est facultative.
  } finally {
    loadingSessions.value = false
  }
}

async function revokeSession(id) {
  revokingId.value = id
  try {
    await api.delete(`/me/sessions/${id}`)
    sessions.value = sessions.value.filter((s) => s.id !== id)
    setFeedback('Session révoquée.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible de révoquer cette session.'), 'error')
  } finally {
    revokingId.value = null
  }
}

async function exportData() {
  try {
    const { data } = await api.get('/parent/export')
    const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = 'schoolpay-donnees.json'
    link.click()
    URL.revokeObjectURL(url)
    setFeedback('Export téléchargé.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible d’exporter les données.'), 'error')
  }
}

async function setup2fa() {
  twoFactorLoading.value = true
  setFeedback('')
  try {
    const { data } = await api.post('/me/2fa/setup')
    twoFactorSetup.value = data
    twoFactorCode.value = ''
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible de démarrer la configuration.'), 'error')
  } finally {
    twoFactorLoading.value = false
  }
}

async function confirm2fa() {
  if (!twoFactorCode.value) {
    setFeedback('Saisissez le code affiché par votre application.', 'error')
    return
  }
  twoFactorLoading.value = true
  setFeedback('')
  try {
    const { data } = await api.post('/me/2fa/confirm', { code: twoFactorCode.value })
    twoFactorSetup.value = null
    twoFactorCode.value = ''
    recoveryCodes.value = data.recovery_codes || []
    await loadUser()
    setFeedback('Double authentification activée.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Code incorrect.'), 'error')
  } finally {
    twoFactorLoading.value = false
  }
}

async function disable2fa() {
  if (!twoFactorPassword.value) {
    setFeedback('Saisissez votre mot de passe pour désactiver.', 'error')
    return
  }
  twoFactorLoading.value = true
  setFeedback('')
  try {
    await api.delete('/me/2fa', { data: { password: twoFactorPassword.value } })
    twoFactorPassword.value = ''
    recoveryCodes.value = []
    await loadUser()
    setFeedback('Double authentification désactivée.', 'success')
  } catch (error) {
    setFeedback(getApiErrorMessage(error, 'Impossible de désactiver.'), 'error')
  } finally {
    twoFactorLoading.value = false
  }
}

onMounted(() => {
  loadUser()
})
</script>

<style scoped>
.settings-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

.settings-backdrop {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.settings-shell > :not(.settings-backdrop):not(.floating-appbar) {
  position: relative;
  z-index: 1;
}

.hero-card {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 24px;
  padding: clamp(24px, 3vw, 34px);
  border-radius: 24px;
}

.hero-actions {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 12px;
}



.settings-tabs {
  display: flex;
  gap: 10px;
  margin: 24px 0;
  flex-wrap: wrap;
}

.settings-tabs button {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 16px;
  border: 1px solid rgba(16, 35, 63, 0.14);
  border-radius: 12px;
  background: rgba(255, 253, 248, 0.9);
  color: var(--sp-muted);
  font: inherit;
  font-size: 0.88rem;
  font-weight: 700;
  cursor: pointer;
  transition: background 160ms ease, color 160ms ease, box-shadow 160ms ease;
}

.settings-tabs button.active {
  background: #10233f;
  color: #fffdf8;
  box-shadow: 0 10px 22px rgba(16, 35, 63, 0.2);
}

.settings-panel {
  margin-top: 0;
}



.settings-form {
  display: grid;
  gap: 16px;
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



.field-hint {
  margin: 0;
  color: var(--sp-muted);
  font-size: 0.8rem;
  font-weight: 400;
  line-height: 1.4;
}

.readonly-value {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 12px 14px;
  border: 1px solid rgba(16, 35, 63, 0.12);
  border-radius: 12px;
  background: rgba(255, 253, 248, 0.6);
  color: var(--sp-ink);
  font-weight: 600;
}

.status-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: 999px;
  font-size: 0.76rem;
  font-weight: 800;
}

.status-chip.ok {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.status-chip.warn {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.otp-block {
  display: grid;
  gap: 12px;
  padding: 14px;
  border: 1px dashed rgba(16, 35, 63, 0.18);
  border-radius: 14px;
  background: rgba(255, 253, 248, 0.5);
}

.otp-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}

.otp-form {
  display: grid;
  gap: 12px;
}

.inline-hint {
  margin: 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
  line-height: 1.45;
}

.form-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
}



.primary-button {
  border-color: rgba(198, 161, 91, 0.75);
  background: linear-gradient(135deg, #10233f, #1b3558);
  color: #fffdf8;
  box-shadow: 0 10px 22px rgba(16, 35, 63, 0.18);
}

.primary-button:hover:not(:disabled) {
  transform: translateY(-1px);
  box-shadow: 0 13px 26px rgba(16, 35, 63, 0.24);
}

.secondary-button {
  border-color: rgba(16, 35, 63, 0.2);
  background: #fffdf8;
  color: #10233f;
}

.secondary-button:hover:not(:disabled) {
  transform: translateY(-1px);
  box-shadow: 0 8px 18px rgba(16, 35, 63, 0.12);
}

.ghost-button {
  border-color: rgba(16, 35, 63, 0.14);
  background: rgba(255, 253, 248, 0.7);
  color: var(--sp-muted);
}

.ghost-button:hover:not(:disabled) {
  color: #10233f;
}

.primary-button:disabled,
.secondary-button:disabled,
.ghost-button:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
  box-shadow: none;
}

.icon-button {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.compact {
  padding: 8px 12px;
  font-size: 0.82rem;
}

.toggle-row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid rgba(16, 35, 63, 0.1);
  border-radius: 12px;
  background: rgba(255, 253, 248, 0.7);
  color: var(--sp-ink);
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
}

.toggle-row input {
  width: 18px;
  height: 18px;
  accent-color: #10233f;
}

.integration-block {
  margin-top: 18px;
  padding: 14px;
  border: 1px dashed rgba(16, 35, 63, 0.18);
  border-radius: 14px;
  background: rgba(255, 253, 248, 0.5);
}

.integration-list {
  margin: 8px 0 0;
  padding: 0;
  list-style: none;
  display: grid;
  gap: 6px;
  color: var(--sp-ink);
  font-size: 0.9rem;
}

.integration-list li {
  padding: 4px 0;
}

.sessions-block {
  margin-top: 18px;
  padding-top: 14px;
  border-top: 1px solid rgba(16, 35, 63, 0.1);
}

.session-list {
  list-style: none;
  margin: 10px 0 0;
  padding: 0;
  display: grid;
  gap: 10px;
}

.session-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 12px;
  border: 1px solid rgba(16, 35, 63, 0.1);
  border-radius: 12px;
  background: rgba(255, 253, 248, 0.7);
}

.session-row div {
  display: grid;
  gap: 2px;
}

.session-row small {
  color: var(--sp-muted);
  font-size: 0.8rem;
  font-weight: 400;
}

.twofa-block {
  margin-top: 18px;
  padding-top: 14px;
  border-top: 1px solid rgba(16, 35, 63, 0.1);
  display: grid;
  gap: 12px;
}

.twofa-status {
  display: grid;
  gap: 10px;
}

.twofa-setup {
  display: grid;
  gap: 12px;
  justify-items: start;
}

.twofa-qr {
  width: 180px;
  height: 180px;
  border-radius: 12px;
  border: 1px solid rgba(16, 35, 63, 0.12);
  background: #fff;
}

.recovery-codes {
  list-style: none;
  margin: 8px 0 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  gap: 8px;
}

.recovery-codes li {
  padding: 8px 10px;
  border: 1px dashed rgba(16, 35, 63, 0.2);
  border-radius: 10px;
  background: rgba(255, 253, 248, 0.7);
  text-align: center;
}

.recovery-codes code {
  font-family: ui-monospace, SFMono-Regular, Consolas, 'Liberation Mono', monospace;
  font-weight: 700;
  color: var(--sp-ink);
}

@media (max-width: 760px) {
  .hero-card {
    flex-direction: column;
    align-items: stretch;
  }

  .hero-actions {
    align-items: stretch;
  }

  .form-actions {
    justify-content: stretch;
  }

  .form-actions button {
    width: 100%;
  }
}
</style>