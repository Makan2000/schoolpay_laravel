<template>
  <!--
    Barre de navigation flottante commune aux espaces parent et super admin.

    Structure en trois colonnes égales (`1fr auto 1fr`) : le profil à gauche,
    le logo centré, les notifications et la déconnexion à droite. Cette grille
    garde le logo parfaitement centré quelle que soit la largeur des contenus
    latéraux.

    La barre est `position: fixed` et flotte au-dessus du contenu ; les pages
    réservent donc un espace en haut (voir `app.css`).

    Accessibilité : chaque bouton possède un `aria-label`, les panneaux sont
    des dialogues (`role="dialog"`) et les états ouverts/fermés sont exposés
    par `aria-expanded`.
  -->
  <nav class="floating-appbar" aria-label="Barre de navigation SchoolPay">
    <!-- Colonne de gauche : profil. -->
    <div ref="profileRoot" class="appbar-side appbar-profile">
      <!--
        Déclencheur du panneau de profil. `aria-controls` le relie au panneau
        et `aria-expanded` reflète son état.
      -->
      <button
        ref="profileButton"
        type="button"
        class="profile-trigger"
        :class="{ 'has-photo': photoUrl }"
        :aria-expanded="isProfileOpen"
        aria-haspopup="dialog"
        aria-controls="appbar-profile-panel"
        aria-label="Mon profil"
        title="Mon profil"
        @click="toggleProfile"
      >
        <!-- Photo si disponible, sinon silhouette générique. -->
        <img
          v-if="photoUrl"
          class="profile-trigger-photo"
          :src="photoUrl"
          alt=""
          aria-hidden="true"
        />
        <svg v-else viewBox="0 0 24 24" aria-hidden="true">
          <circle cx="12" cy="8" r="3.25" />
          <path d="M5.5 20c.5-3.5 2.8-5.5 6.5-5.5s6 2 6.5 5.5" />
        </svg>
        <!-- Point de présence, purement décoratif, superposé à la photo. -->
        <span class="presence-dot" title="En ligne" aria-hidden="true"></span>
      </button>

      <!-- Panneau de profil : transition d'ouverture, monté à la demande. -->
      <transition name="profile-pop">
        <section
          v-if="isProfileOpen"
          id="appbar-profile-panel"
          class="profile-panel"
          role="dialog"
          aria-label="Informations du profil"
        >
          <div class="profile-panel-head">
            <!-- Avatar : photo ou initiales calculées. -->
            <span v-if="photoUrl" class="profile-avatar has-photo" aria-hidden="true">
              <img :src="photoUrl" alt="" />
            </span>
            <span v-else class="profile-avatar" aria-hidden="true">{{ initials }}</span>
            <div class="profile-identity">
              <span class="profile-role">{{ roleLabel }}</span>
              <strong>{{ displayUser?.nom || 'Utilisateur' }}</strong>
              <span class="profile-presence">
                <i aria-hidden="true"></i>
                En ligne
              </span>
            </div>
            <!-- Fermeture explicite : le clic extérieur et Échap fonctionnent aussi. -->
            <button type="button" class="profile-close" aria-label="Fermer le profil" @click="closeProfile">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18" />
              </svg>
            </button>
          </div>

          <!-- Liste de définitions : structure sémantique paire libellé/valeur. -->
          <dl class="profile-details">
            <div>
              <dt>Email</dt>
              <dd>{{ displayUser?.email || 'Non renseigné' }}</dd>
            </div>
            <div>
              <dt>Téléphone</dt>
              <dd>{{ displayUser?.telephone || 'Non renseigné' }}</dd>
            </div>
            <div>
              <dt>Rôle</dt>
              <dd>{{ roleLabel }}</dd>
            </div>
          </dl>

          <div class="profile-photo-actions">
            <!--
              Champ fichier masqué : il est déclenché par le bouton visible.
              `accept` limite le sélecteur natif aux formats supportés ; le
              serveur revalide de toute façon le type réel.
            -->
            <input
              ref="photoInput"
              class="profile-photo-input"
              type="file"
              accept="image/png,image/jpeg,image/webp"
              aria-label="Choisir une photo de profil"
              @change="uploadPhoto"
            />
            <!-- Libellé et icône changent selon l'état (envoi en cours, photo existante). -->
            <button
              type="button"
              class="profile-photo-button icon-button"
              :disabled="photoUploading || photoRemoving"
              title="Changer la photo de profil"
              aria-label="Changer la photo de profil"
              @click="openPhotoPicker"
            >
              <AppIcon v-if="photoUploading" name="loader" class="is-spinning" />
              <AppIcon v-else name="camera" />
              <span class="btn-label">{{
                photoUploading ? 'Envoi...' : photoUrl ? 'Changer la photo' : 'Ajouter une photo'
              }}</span>
            </button>
          </div>

          <!-- Suppression proposée uniquement lorsqu'une photo existe. -->
          <button
            v-if="photoUrl"
            type="button"
            class="profile-photo-remove icon-button"
            :disabled="photoUploading || photoRemoving"
            title="Supprimer la photo de profil"
            aria-label="Supprimer la photo de profil"
            @click="removePhoto"
          >
            <AppIcon v-if="photoRemoving" name="loader" class="is-spinning" />
            <AppIcon v-else name="trash" />
            <span class="btn-label">Supprimer la photo</span>
          </button>

          <!-- Ouvre le formulaire d'édition (géré par la vue parente). -->
          <button type="button" class="profile-edit icon-button" @click="editProfile" title="Modifier mon profil" aria-label="Modifier mon profil">
            <AppIcon name="pencil" />
            <span class="btn-label">Modifier mon profil</span>
          </button>

          <!-- Bouton Paramètres : lien vers la page de paramètres du compte. -->
          <RouterLink
            :to="settingsPath"
            class="profile-settings icon-button"
            title="Paramètres du compte"
            aria-label="Paramètres du compte"
            @click="closeProfile"
          >
            <AppIcon name="settings" />
            <span class="btn-label">Paramètres</span>
          </RouterLink>

          <!-- `role="alert"` : l'erreur d'envoi est annoncée immédiatement. -->
          <p v-if="photoError" class="profile-photo-error" role="alert">
            {{ photoError }}
          </p>
        </section>
      </transition>
    </div>

    <!--
      Logo central, lien vers l'accueil du rôle. Le paramètre `v` force le
      renouvellement du cache navigateur après un changement d'image.
      L'image est décorative : le lien porte déjà un libellé explicite.
    -->
    <RouterLink :to="homePath" class="appbar-brand" aria-label="Accueil SchoolPay">
      <img :src="'/images/schoolpay-logo-appbar.png?v=20261027'" alt="" aria-hidden="true" />
    </RouterLink>

    <!-- Colonne de droite : notifications puis déconnexion. -->
    <div class="appbar-side appbar-actions">
      <div ref="notificationRoot" class="notification-root">
        <button
          type="button"
          class="notification-button"
          :aria-expanded="isNotificationsOpen"
          aria-haspopup="dialog"
          aria-label="Notifications"
          title="Notifications"
          @click="toggleNotifications"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M18 15.5H6c.95-1.05 1.5-2.5 1.5-4.2V9a4.5 4.5 0 0 1 9 0v2.3c0 1.7.55 3.15 1.5 4.2Z" />
            <path d="M10 18.5a2 2 0 0 0 4 0" />
          </svg>
          <!-- Compteur plafonné à « 9+ » pour ne pas déformer la pastille. -->
          <span v-if="unreadCount > 0" class="notification-badge">
            {{ unreadCount > 9 ? '9+' : unreadCount }}
          </span>
        </button>

        <transition name="profile-pop">
          <section
            v-if="isNotificationsOpen"
            class="notification-panel"
            role="dialog"
            aria-label="Notifications"
          >
            <div class="notification-panel-head">
              <strong>Notifications</strong>
              <!-- Action groupée, affichée seulement s'il reste des non-lues. -->
              <button
                v-if="unreadCount > 0"
                type="button"
                class="notification-mark-all"
                @click="markAllRead"
              >
                Tout lire
              </button>
            </div>

            <!-- Chaque élément est cliquable : un clic le marque comme lu. -->
            <ul v-if="notifications.length" class="notification-list">
              <li
                v-for="notification in notifications"
                :key="notification.id"
                :class="['notification-item', { unread: !notification.read_at }]"
                @click="markRead(notification)"
              >
                <strong>{{ notification.title }}</strong>
                <p>{{ notification.message }}</p>
                <small>{{ formatDate(notification.created_at) }}</small>
              </li>
            </ul>
            <p v-else class="notification-empty">Aucune notification pour le moment.</p>
          </section>
        </transition>
      </div>

      <!-- La déconnexion est déléguée à la vue parente (nettoyage + navigation). -->
      <button type="button" class="logout-button" aria-label="Se déconnecter" title="Se déconnecter" @click="$emit('logout')">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path d="M10 17l5-5-5-5M15 12H3m10-9h6a2 2 0 012 2v14a2 2 0 01-2 2h-6" />
        </svg>
      </button>
    </div>
  </nav>
</template>

<script setup>
/**
 * Barre de navigation flottante.
 *
 * Composant autonome : il gère lui-même l'ouverture des panneaux, les clics
 * extérieurs, la touche Échap, le téléversement de la photo et le rafraîchis-
 * sement des notifications. La vue parente ne fournit que l'utilisateur, le
 * chemin d'accueil et les gestionnaires de déconnexion / édition.
 *
 * L'utilisateur est dupliqué localement (`localUser`) après une mise à jour de
 * photo : la réponse serveur fait foi, sans attendre que la vue parente
 * recharge ses données.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { api, getApiErrorMessage, setAuthSession } from '../api'
import { confirm, confirmState } from '../composables/useConfirm'

const props = defineProps({
  /**
   * Utilisateur connecté (nom, email, téléphone, rôle, photo_profil).
   */
  user: {
    type: Object,
    default: null,
  },
  /**
   * Statut affiché du compte. Conservé pour compatibilité d'API du composant.
   */
  status: {
    type: String,
    default: 'Compte actif',
  },
  /**
   * Destination du logo : `/parent` ou `/superadmin`.
   */
  homePath: {
    type: String,
    required: true,
  },
})

const emit = defineEmits(['logout', 'edit-profile', 'profile-updated'])

// États d'interface : panneaux ouverts, chargements, erreurs.
const isProfileOpen = ref(false)
const isNotificationsOpen = ref(false)
// Racines utilisées pour détecter un clic extérieur.
const profileRoot = ref(null)
const notificationRoot = ref(null)
// Déclencheur du profil, pour y rendre le focus après Échap.
const profileButton = ref(null)
// Champ fichier masqué.
const photoInput = ref(null)
// Copie locale de l'utilisateur, prioritaire sur la prop après mise à jour.
const localUser = ref(null)
const photoUploading = ref(false)
const photoRemoving = ref(false)
const photoError = ref('')
const notifications = ref([])
const unreadCount = ref(0)
// Identifiant de l'intervalle de rafraîchissement, pour le nettoyage.
let notificationTimer = null

// La copie locale prend le dessus dès qu'elle existe.
const displayUser = computed(() => localUser.value || props.user)

/*
 * URL publique de la photo.
 *
 * Le serveur stocke un chemin relatif sur le disque `public` ; le fichier est
 * exposé via /storage. Une URL absolue est acceptée telle quelle (utile pour
 * un avatar externe ou un CDN). Les slashs initiaux sont retirés pour éviter
 * un double « // ».
 */
const photoUrl = computed(() => {
  const path = displayUser.value?.photo_profil

  if (!path) {
    return ''
  }

  if (/^https?:\/\//i.test(path)) {
    return path
  }

  return `/storage/${String(path).replace(/^\/+/, '')}`
})

/*
 * Si la source de vérité (prop) change de photo, la copie locale est obsolète :
 * on la libère pour réafficher les données du parent.
 */
watch(
  () => props.user?.photo_profil,
  () => {
    localUser.value = null
  }
)

// Libellé lisible du rôle.
const roleLabel = computed(() =>
  displayUser.value?.role === 'superadmin' ? 'Administrateur' : 'Parent',
)

// Destination de la page de paramètres du compte, selon le rôle.
const settingsPath = computed(() =>
  displayUser.value?.role === 'superadmin'
    ? '/superadmin/parametres'
    : '/parent/parametres',
)

/*
 * Initiales pour l'avatar de repli : deux premiers mots, première lettre en
 * majuscule. « SP » (SchoolPay) si le nom est vide.
 */
const initials = computed(() => {
  const name = String(displayUser.value?.nom || '').trim()

  if (!name) {
    return 'SP'
  }

  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part.charAt(0).toUpperCase())
    .join('')
})

/**
 * Applique un utilisateur renvoyé par l'API.
 *
 * Met à jour la copie locale, resynchronise le stockage (le nom ou la photo
 * peuvent avoir changé) puis prévient la vue parente. Le token existant est
 * réutilisé : cette opération ne modifie pas la session.
 *
 * @param {object|null} user Utilisateur renvoyé par le serveur.
 */
function applyUser(user) {
  if (!user) {
    return
  }

  localUser.value = user

  const token = localStorage.getItem('token')
  if (token) {
    setAuthSession({ token, user, role: user.role })
  }

  emit('profile-updated', user)
}

/**
 * Ouvre le sélecteur de fichier natif et efface l'erreur précédente.
 */
function openPhotoPicker() {
  photoError.value = ''
  photoInput.value?.click()
}

/**
 * Téléverse la photo choisie.
 *
 * Le contrôle de taille (2 Mo) est fait côté client pour un retour immédiat ;
 * le serveur applique sa propre limite et revalide le type MIME.
 *
 * @param {Event} event Événement `change` du champ fichier.
 */
async function uploadPhoto(event) {
  const file = event.target?.files?.[0]

  if (!file) {
    return
  }

  photoError.value = ''

  if (file.size > 2 * 1024 * 1024) {
    photoError.value = 'La photo ne doit pas dépasser 2 Mo.'

    // Réinitialise le champ pour permettre de rechoisir le même fichier.
    if (event.target) {
      event.target.value = ''
    }

    return
  }

  photoUploading.value = true

  try {
    // `FormData` déclenche la suppression du Content-Type JSON dans `api.js`,
    // afin que le navigateur ajoute la frontière multipart.
    const formData = new FormData()
    formData.append('photo', file)

    const { data } = await api.post('/me/photo', formData)
    applyUser(data.user)
  } catch (err) {
    photoError.value = getApiErrorMessage(err, "Impossible d'enregistrer la photo de profil.")
  } finally {
    // Le champ est toujours réinitialisé, en succès comme en échec.
    photoUploading.value = false

    if (event.target) {
      event.target.value = ''
    }
  }
}

/**
 * Supprime la photo de profil après confirmation dans la boîte de dialogue de
 * l'application (même style que le reste de l'interface).
 */
async function removePhoto() {
  if (!photoUrl.value) {
    return
  }

  const confirmed = await confirm({
    title: 'Supprimer la photo',
    message:
      'Votre photo de profil sera retirée de votre compte. Vous pourrez en ajouter une nouvelle à tout moment.',
    confirmLabel: 'Supprimer la photo',
    cancelLabel: 'Conserver',
    tone: 'danger',
  })

  if (!confirmed) {
    return
  }

  photoError.value = ''
  photoRemoving.value = true

  try {
    const { data } = await api.delete('/me/photo')
    applyUser(data.user)
  } catch (err) {
    photoError.value = getApiErrorMessage(err, 'Impossible de supprimer la photo de profil.')
  } finally {
    photoRemoving.value = false
  }
}

/**
 * Bascule l'ouverture du panneau de profil.
 */
function toggleProfile() {
  isProfileOpen.value = !isProfileOpen.value
}

/**
 * Ferme le panneau de profil.
 */
function closeProfile() {
  isProfileOpen.value = false
}

/**
 * Ferme le panneau puis demande l'ouverture du formulaire d'édition.
 *
 * L'événement est émis après fermeture pour que le panneau ne reste pas
 * ouvert derrière la modale d'édition.
 */
function editProfile() {
  closeProfile()
  emit('edit-profile')
}

/**
 * Bascule le panneau de notifications et recharge la liste à l'ouverture.
 */
function toggleNotifications() {
  isNotificationsOpen.value = !isNotificationsOpen.value

  if (isNotificationsOpen.value) {
    fetchNotifications()
  }
}

/**
 * Charge les notifications de l'utilisateur connecté.
 *
 * Appelée à l'ouverture du panneau et toutes les 30 s. Les erreurs sont
 * ignorées volontairement : une panne de notifications ne doit jamais bloquer
 * la navigation ni afficher une alerte intempestive.
 */
async function fetchNotifications() {
  // Sans token, l'appel renverrait 401 et déclencherait une redirection.
  if (!localStorage.getItem('token')) {
    return
  }

  try {
    const { data } = await api.get('/notifications')

    notifications.value = Array.isArray(data.notifications) ? data.notifications : []
    unreadCount.value = Number(data.unread_count || 0)
  } catch {
    // Les notifications ne doivent pas bloquer l'interface.
  }
}

/**
 * Marque une notification comme lue.
 *
 * La mise à jour locale est optimiste : l'élément est grisé immédiatement et
 * le compteur décrémenté, sans recharger la liste. Un échec réseau laisse
 * l'interface dans un état temporairement inexact, corrigé au prochain
 * rafraîchissement.
 *
 * @param {object} notification Notification cliquée.
 */
async function markRead(notification) {
  if (!notification || notification.read_at) {
    return
  }

  try {
    await api.post(`/notifications/${notification.id}/read`)
    notification.read_at = new Date().toISOString()
    unreadCount.value = Math.max(0, unreadCount.value - 1)
  } catch {
    // Ignorer silencieusement.
  }
}

/**
 * Marque toutes les notifications comme lues.
 */
async function markAllRead() {
  try {
    await api.post('/notifications/read-all')
    // Les dates déjà présentes sont conservées ; les autres reçoivent l'instant
    // courant pour un affichage cohérent.
    notifications.value = notifications.value.map((notification) => ({
      ...notification,
      read_at: notification.read_at || new Date().toISOString(),
    }))
    unreadCount.value = 0
  } catch {
    // Ignorer silencieusement.
  }
}

/**
 * Formate une date ISO en date/heure française courte.
 *
 * @param {string|null} value Date ISO.
 * @returns {string} Chaîne vide si la valeur est absente.
 */
function formatDate(value) {
  if (!value) {
    return ''
  }

  return new Date(value).toLocaleString('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

/**
 * Ferme les panneaux ouverts lors d'un clic hors de leur racine.
 *
 * `pointerdown` (et non `click`) réagit avant que le clic n'atteigne sa cible :
 * un clic sur un autre bouton ferme le panneau puis active ce bouton, sans
 * nécessiter deux clics.
 *
 * @param {PointerEvent} event
 */
function handlePointerDown(event) {
  if (
    isProfileOpen.value &&
    !confirmState.open &&
    !profileRoot.value?.contains(event.target)
  ) {
    closeProfile()
  }

  if (isNotificationsOpen.value && !notificationRoot.value?.contains(event.target)) {
    isNotificationsOpen.value = false
  }
}

/**
 * Ferme les panneaux avec Échap et rend le focus au déclencheur du profil.
 *
 * @param {KeyboardEvent} event
 */
function handleKeydown(event) {
  if (event.key !== 'Escape') {
    return
  }

  if (isProfileOpen.value) {
    closeProfile()
    // Restaure le focus pour ne pas le perdre dans le document.
    profileButton.value?.focus()
  }

  if (isNotificationsOpen.value) {
    isNotificationsOpen.value = false
  }
}

/*
 * Cycle de vie : écouteurs globaux, premier chargement, puis sondage.
 *
 * Le sondage de 30 s maintient le compteur à jour sans websocket. Il est
 * arrêté au démontage pour éviter une fuite (composant recréé à chaque
 * changement de vue).
 */
onMounted(() => {
  document.addEventListener('pointerdown', handlePointerDown)
  document.addEventListener('keydown', handleKeydown)
  fetchNotifications()
  notificationTimer = window.setInterval(fetchNotifications, 30000)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', handlePointerDown)
  document.removeEventListener('keydown', handleKeydown)

  if (notificationTimer !== null) {
    window.clearInterval(notificationTimer)
    notificationTimer = null
  }
})
</script>

<style scoped>
/*
 * Barre flottante : centrée, largeur plafonnée à 1180 px, verre dépoli.
 *
 * `grid-template-columns: 1fr auto 1fr` centre le logo indépendamment du
 * contenu des colonnes latérales. `overflow: visible` est indispensable : les
 * panneaux déroulants débordent volontairement de la barre.
 */
.floating-appbar {
  position: fixed;
  top: 18px;
  left: 0;
  right: 0;
  z-index: 50;
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: center;
  width: min(1180px, calc(100vw - 64px));
  height: 112px;
  margin: 0 auto;
  padding: 7px 10px 7px 16px;
  overflow: visible;
  border: 1px solid rgba(198, 161, 91, 0.38);
  border-radius: 22px;
  background:
    linear-gradient(135deg, rgba(255, 253, 248, 0.6) 0%, rgba(255, 253, 248, 0.32) 58%, rgba(251, 246, 236, 0.42) 100%);
  box-shadow:
    0 18px 44px rgba(16, 35, 63, 0.14),
    0 2px 8px rgba(16, 35, 63, 0.05),
    inset 0 1px 0 rgba(255, 255, 255, 0.82);
  -webkit-backdrop-filter: blur(22px) saturate(165%);
  backdrop-filter: blur(22px) saturate(165%);
  /* Isole les empilements internes (panneaux) du reste de la page. */
  isolation: isolate;
}

/*
 * Reflet décoratif au-dessus du fond. `z-index: -1` le place derrière le
 * contenu mais devant le fond de la barre, grâce à l'isolation.
 */
.floating-appbar::before {
  position: absolute;
  z-index: -1;
  inset: 0;
  background:
    radial-gradient(circle at 50% 0, rgba(255, 255, 255, 0.5), transparent 52%),
    linear-gradient(110deg, rgba(198, 161, 91, 0.1), transparent 38%, rgba(255, 255, 255, 0.2));
  content: '';
  border-radius: inherit;
  pointer-events: none;
}

/* Colonnes latérales : alignement vertical et rétrécissement autorisé. */
.appbar-side {
  display: flex;
  align-items: center;
  min-width: 0;
}

/* Colonne de gauche : ancre des panneaux positionnés en absolu. */
.appbar-profile {
  position: relative;
  justify-self: start;
  height: 100%;
}

/* Ancre du panneau de notifications. */
.notification-root {
  position: relative;
}

/* Bouton cloche : carré doré, identique visuellement au bouton profil. */
.notification-button {
  position: relative;
  display: grid;
  width: 50px;
  height: 50px;
  padding: 0;
  place-items: center;
  border: 1px solid rgba(198, 161, 91, 0.6);
  border-radius: 16px;
  background: linear-gradient(145deg, #d9b873, #b98e45);
  box-shadow: 0 10px 22px rgba(198, 161, 91, 0.22);
  color: #10233f;
  cursor: pointer;
  transition: box-shadow 180ms ease, transform 180ms ease;
}

.notification-button:hover {
  box-shadow: 0 13px 26px rgba(198, 161, 91, 0.32);
  transform: translateY(-1px);
}

.notification-button svg {
  width: 24px;
  height: 24px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.8;
}

/* Pastille rouge des non-lues, positionnée en débord du bouton. */
.notification-badge {
  position: absolute;
  top: -6px;
  right: -6px;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: 999px;
  background: #b33a2b;
  color: #fffdf8;
  font-size: 0.68rem;
  font-weight: 800;
  line-height: 18px;
  text-align: center;
}

/*
 * Panneau de notifications : largeur adaptative, hauteur plafonnée et
 * défilement interne. Le `z-index` le place au-dessus du contenu de page.
 */
.notification-panel {
  position: absolute;
  top: calc(100% + 10px);
  right: 0;
  z-index: 70;
  width: min(340px, calc(100vw - 40px));
  max-height: 420px;
  overflow: auto;
  padding: 14px;
  border: 1px solid rgba(16, 35, 63, 0.14);
  border-top: 3px solid #c6a15b;
  border-radius: 16px;
  background: #fffdf8;
  box-shadow: 0 28px 64px rgba(16, 35, 63, 0.24), 0 4px 12px rgba(16, 35, 63, 0.06);
  color: #14233b;
}

.notification-panel-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-bottom: 10px;
  border-bottom: 1px solid rgba(16, 35, 63, 0.1);
}

/* Lien « Tout lire », volontairement discret. */
.notification-mark-all {
  border: 0;
  background: transparent;
  color: #8a6a2f;
  font-size: 0.78rem;
  font-weight: 700;
  cursor: pointer;
}

.notification-list {
  list-style: none;
  margin: 10px 0 0;
  padding: 0;
  display: grid;
  gap: 8px;
}

.notification-item {
  padding: 10px;
  border: 1px solid rgba(16, 35, 63, 0.1);
  border-radius: 10px;
  background: #fbf8f1;
  cursor: pointer;
}

/* Non lue : fond doré et bordure accentuée. */
.notification-item.unread {
  border-color: rgba(198, 161, 91, 0.5);
  background: #f7ecd5;
}

.notification-item strong {
  display: block;
  font-size: 0.86rem;
}

.notification-item p {
  margin: 4px 0;
  font-size: 0.8rem;
  color: #5d564b;
}

.notification-item small {
  font-size: 0.72rem;
  color: #8a6a2f;
}

.notification-empty {
  margin: 12px 0 0;
  color: #746b5d;
  font-size: 0.84rem;
}

/* Déclencheur du profil : mêmes dimensions et traitement que la cloche. */
.profile-trigger {
  position: relative;
  display: grid;
  flex: 0 0 auto;
  width: 50px;
  height: 50px;
  padding: 0;
  place-items: center;
  border: 1px solid rgba(198, 161, 91, 0.6);
  border-radius: 16px;
  background: linear-gradient(145deg, #d9b873, #b98e45);
  box-shadow: 0 10px 22px rgba(198, 161, 91, 0.22);
  color: #10233f;
  cursor: pointer;
  transition: box-shadow 180ms ease, transform 180ms ease;
}

.profile-trigger:hover {
  box-shadow: 0 13px 26px rgba(198, 161, 91, 0.32);
  transform: translateY(-1px);
}

.profile-trigger:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.45);
  outline-offset: 3px;
}

.profile-trigger svg {
  width: 24px;
  height: 24px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.8;
}

/*
 * Photo du déclencheur : déborde de 1 px pour couvrir la bordure du bouton et
 * s'aligner exactement sur ses angles arrondis.
 */
.profile-trigger-photo {
  position: absolute;
  inset: -1px;
  display: block;
  width: calc(100% + 2px);
  height: calc(100% + 2px);
  border-radius: 16px;
  object-fit: cover;
}

/*
 * Variante avec photo : le bouton devient un simple médaillon rond. Le fond
 * doré, la bordure et l'ombre de la carte sont neutralisés pour que seule la
 * photo reste visible.
 */
.profile-trigger.has-photo {
  border: 0;
  border-radius: 50%;
  background: transparent;
  box-shadow: none;
}

.profile-trigger.has-photo:hover {
  box-shadow: 0 8px 20px rgba(16, 35, 63, 0.18);
}

.profile-trigger.has-photo .profile-trigger-photo {
  inset: 0;
  width: 100%;
  height: 100%;
  border-radius: 50%;
}

/*
 * Point de présence « en ligne » : pastille verte avec halo animé. Il reste
 * au-dessus de la photo (`z-index: 2`) et n'intercepte aucun clic.
 */
.presence-dot {
  position: absolute;
  right: 3px;
  bottom: 3px;
  z-index: 2;
  width: 10px;
  height: 10px;
  border: 2px solid #fffdf8;
  border-radius: 50%;
  background: #16a34a;
  box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.16), 0 0 8px rgba(22, 163, 74, 0.4);
  pointer-events: none;
  animation: presence-breathe 2.4s ease-in-out infinite;
}

/* Anneau qui s'élargit puis disparaît, pour suggérer l'activité. */
.presence-dot::after {
  position: absolute;
  inset: -3px;
  border: 1px solid rgba(22, 163, 74, 0.45);
  border-radius: 50%;
  content: '';
  animation: presence-ring 2.4s ease-out infinite;
}

/*
 * Panneau de profil : largeur plafonnée, hauteur bornée par le viewport pour
 * rester entièrement visible et défiler si nécessaire.
 */
.profile-panel {
  position: absolute;
  top: calc(100% + 10px);
  left: 0;
  z-index: 70;
  width: min(322px, calc(100vw - 40px));
  max-height: calc(100vh - 170px);
  overflow-y: auto;
  padding: 18px;
  border: 1px solid rgba(16, 35, 63, 0.14);
  border-top: 3px solid #c6a15b;
  border-radius: 16px;
  background: #fffdf8;
  box-shadow:
    0 28px 64px rgba(16, 35, 63, 0.24),
    0 4px 12px rgba(16, 35, 63, 0.06);
  color: #14233b;
}

.profile-panel-head {
  display: flex;
  align-items: center;
  gap: 12px;
  padding-bottom: 14px;
  border-bottom: 1px solid rgba(16, 35, 63, 0.1);
}

/* Avatar de repli : initiales sur fond marine. */
.profile-avatar {
  display: grid;
  flex: 0 0 auto;
  width: 44px;
  height: 44px;
  place-items: center;
  border: 1px solid rgba(198, 161, 91, 0.45);
  border-radius: 12px;
  background: linear-gradient(145deg, #10233f, #1b3558);
  box-shadow: 0 8px 18px rgba(16, 35, 63, 0.2);
  color: #e9d4a4;
  font-size: 0.82rem;
  font-weight: 900;
  letter-spacing: 0.02em;
}

/* Variante photo : l'image remplit le cadre, sans débordement. */
.profile-avatar.has-photo {
  overflow: hidden;
  padding: 0;
  background: #10233f;
}

.profile-avatar img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

/* Mention « En ligne » du panneau. */
.profile-presence {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  margin-top: 2px;
  color: #2f7d4a;
  font-size: 0.68rem;
  font-weight: 800;
}

.profile-presence i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #16a34a;
  box-shadow: 0 0 0 3px rgba(22, 163, 74, 0.12);
}

/* Bloc identité : largeur contrainte pour permettre le retour à la ligne. */
.profile-identity {
  display: grid;
  min-width: 0;
  gap: 3px;
}

.profile-role {
  color: #8a6a2f;
  font-size: 0.66rem;
  font-weight: 900;
  letter-spacing: 0.12em;
  text-transform: uppercase;
}

/* `overflow-wrap` : un nom très long ne déborde pas du panneau. */
.profile-identity strong {
  overflow-wrap: anywhere;
  color: #14233b;
  font-size: 0.96rem;
  line-height: 1.25;
}

.profile-close {
  display: grid;
  flex: 0 0 auto;
  width: 30px;
  height: 30px;
  margin-left: auto;
  padding: 0;
  place-items: center;
  border: 0;
  border-radius: 9px;
  background: #f3eee4;
  color: #746b5d;
  cursor: pointer;
  transition: background 160ms ease, color 160ms ease;
}

.profile-close:hover {
  background: #e7e0d4;
  color: #14233b;
}

.profile-close:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.4);
  outline-offset: 2px;
}

.profile-close svg {
  width: 14px;
  height: 14px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-width: 2;
}

/* Coordonnées : grille de paires libellé / valeur. */
.profile-details {
  display: grid;
  gap: 11px;
  margin: 14px 0 0;
  padding: 0;
}

.profile-details div {
  display: grid;
  gap: 2px;
}

.profile-details dt {
  color: #8a6a2f;
  font-size: 0.64rem;
  font-weight: 900;
  letter-spacing: 0.1em;
  text-transform: uppercase;
}

.profile-details dd {
  margin: 0;
  overflow-wrap: anywhere;
  color: #14233b;
  font-size: 0.84rem;
  font-weight: 700;
  line-height: 1.35;
}

.profile-photo-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 14px;
}

/* Le champ fichier est déclenché par programme, jamais affiché. */
.profile-photo-input {
  display: none;
}

/* Bouton « Changer / Ajouter une photo ». */
.profile-photo-button {
  display: inline-flex;
  flex: 1;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  min-height: 38px;
  padding: 0 12px;
  border: 1px solid rgba(198, 161, 91, 0.6);
  border-radius: 10px;
  background: #f6efe1;
  color: #6d5426;
  font: inherit;
  font-size: 0.78rem;
  font-weight: 800;
  cursor: pointer;
  transition: background 160ms ease, border-color 160ms ease;
}

.profile-photo-button:hover:not(:disabled) {
  border-color: rgba(198, 161, 91, 0.9);
  background: #efe4cf;
}

/* Pendant un envoi ou une suppression : curseur d'attente et opacité réduite. */
.profile-photo-button:disabled,
.profile-photo-remove:disabled {
  cursor: wait;
  opacity: 0.6;
}

.profile-photo-button:focus-visible,
.profile-photo-remove:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.4);
  outline-offset: 2px;
}

/* Bouton de suppression : rouge, pleine largeur. */
.profile-photo-remove {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  min-height: 38px;
  margin-top: 8px;
  padding: 0 12px;
  border: 1px solid rgba(179, 58, 43, 0.75);
  border-radius: 10px;
  background: #b33a2b;
  box-shadow: 0 10px 22px rgba(179, 58, 43, 0.22);
  color: #fffdf8;
  font: inherit;
  font-size: 0.78rem;
  font-weight: 800;
  cursor: pointer;
  transition: background 160ms ease, border-color 160ms ease;
}

.profile-photo-remove:hover:not(:disabled) {
  border-color: #9a3124;
  background: #9a3124;
}

.profile-photo-remove:focus-visible {
  outline-color: rgba(179, 58, 43, 0.35);
}

/* Message d'erreur de téléversement. */
.profile-photo-error {
  margin: 8px 0 0;
  color: #b33a2b;
  font-size: 0.76rem;
  font-weight: 700;
  line-height: 1.35;
}

/* Dans le panneau profil, les actions gardent un libellé et la même taille. */
.profile-panel .profile-photo-button.icon-button,
.profile-panel .profile-photo-remove.icon-button,
.profile-panel .profile-edit.icon-button,
.profile-panel .profile-settings.icon-button {
  width: 100% !important;
  min-width: 0 !important;
  height: 38px;
  min-height: 38px;
  padding: 0 12px !important;
}

/*
 * Les classes globales `.icon-button` masquent le libellé au profit d'une
 * infobulle ; dans ce panneau, le libellé doit rester visible. Les
 * `!important` neutralisent explicitement ces règles globales.
 */
.profile-panel .profile-photo-button.icon-button .btn-label,
.profile-panel .profile-photo-remove.icon-button .btn-label,
.profile-panel .profile-edit.icon-button .btn-label,
.profile-panel .profile-settings.icon-button .btn-label {
  position: static !important;
  width: auto !important;
  height: auto !important;
  margin: 0 !important;
  padding: 0 !important;
  overflow: visible !important;
  clip: auto !important;
  clip-path: none !important;
  border: 0 !important;
  white-space: normal !important;
}

/* Bouton principal « Modifier mon profil ». */
.profile-edit {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  min-height: 38px;
  margin-top: 8px;
  padding: 0 12px;
  border: 1px solid rgba(198, 161, 91, 0.7);
  border-radius: 10px;
  background: #10233f;
  box-shadow: 0 10px 22px rgba(16, 35, 63, 0.2);
  color: #fffdf8;
  font: inherit;
  font-size: 0.78rem;
  font-weight: 800;
  cursor: pointer;
  transition: background 180ms ease, box-shadow 180ms ease, transform 180ms ease;
}

.profile-edit:hover {
  background: #1b3558;
  box-shadow: 0 13px 26px rgba(16, 35, 63, 0.26);
  transform: translateY(-1px);
}

/* Bouton Paramètres : secondaire, fond ivoire. */
.profile-settings {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  min-height: 38px;
  margin-top: 8px;
  padding: 0 12px;
  border: 1px solid rgba(16, 35, 63, 0.18);
  border-radius: 10px;
  background: #fffdf8;
  color: #10233f;
  font: inherit;
  font-size: 0.78rem;
  font-weight: 800;
  text-decoration: none;
  cursor: pointer;
  transition: background 180ms ease, box-shadow 180ms ease, transform 180ms ease;
}

.profile-settings:hover {
  background: #f3eee4;
  box-shadow: 0 8px 18px rgba(16, 35, 63, 0.12);
  transform: translateY(-1px);
}

.profile-settings:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.45);
  outline-offset: 3px;
}

/* Apparition des panneaux : léger glissement vers le bas et mise à l'échelle. */
.profile-pop-enter-active,
.profile-pop-leave-active {
  transition: opacity 180ms ease, transform 180ms ease;
}

.profile-pop-enter-from,
.profile-pop-leave-to {
  opacity: 0;
  transform: translateY(-7px) scale(0.98);
}

/* Zone du logo, centrée par la grille. */
.appbar-brand {
  position: relative;
  display: grid;
  justify-self: center;
  width: 122px;
  height: 104px;
  place-items: center;
  padding: 2px;
  border-radius: 20px;
  transition: transform 180ms ease, filter 180ms ease;
}

.appbar-brand:hover {
  filter: drop-shadow(0 8px 14px rgba(198, 161, 91, 0.28));
  transform: translateY(-2px) scale(1.02);
}

.appbar-brand:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.45);
  outline-offset: 3px;
}

.logout-button:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.55);
  outline-offset: 3px;
}

/*
 * Le logo remplit la zone en conservant ses proportions (`contain`). Les
 * `max-width`/`max-height` neutres annulent d'éventuelles règles globales sur
 * les images.
 */
.appbar-brand img {
  position: absolute;
  inset: 0;
  display: block;
  width: 100%;
  max-width: none;
  height: 100%;
  max-height: none;
  object-fit: contain;
  object-position: center;
}

/* Colonne de droite alignée sur le bord. */
.appbar-actions {
  justify-self: end;
  justify-content: flex-end;
  gap: 10px;
}

/* Respiration du point de présence : halo et très légère mise à l'échelle. */
@keyframes presence-breathe {
  0%,
  100% {
    box-shadow:
      0 0 0 2px rgba(22, 163, 74, 0.16),
      0 0 8px rgba(22, 163, 74, 0.4);
    transform: scale(1);
  }

  50% {
    box-shadow:
      0 0 0 4px rgba(22, 163, 74, 0.08),
      0 0 12px rgba(22, 163, 74, 0.62);
    transform: scale(1.12);
  }
}

/* Onde de l'anneau : expansion puis disparition. */
@keyframes presence-ring {
  0% {
    opacity: 0.7;
    transform: scale(0.7);
  }

  72%,
  100% {
    opacity: 0;
    transform: scale(1.9);
  }
}

/* Bouton de déconnexion : rouge, aligné sur les autres contrôles. */
.logout-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 50px;
  min-height: 50px;
  padding: 0;
  border: 1px solid rgba(255, 253, 248, 0.18);
  border-radius: 16px;
  background: #b33a2b;
  box-shadow: 0 10px 20px rgba(179, 58, 43, 0.28);
  color: #fffdf8;
  cursor: pointer;
  transition: background 180ms ease, transform 180ms ease;
}

.logout-button:hover {
  background: #9a3124;
  transform: translateY(-1px);
}

.logout-button svg {
  width: 22px;
  height: 22px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}

/* Tablette et mobile : barre plus proche des bords, logo réduit. */
@media (max-width: 760px) {
  .floating-appbar {
    top: 10px;
    width: calc(100vw - 24px);
    height: 104px;
    padding: 6px 9px 6px 12px;
    border-radius: 22px;
  }

  .profile-panel {
    padding: 16px;
    border-radius: 18px;
  }

  .appbar-brand {
    width: 96px;
    height: 88px;
  }
}

/* Très petits écrans : nouvelle réduction du logo et des espacements. */
@media (max-width: 380px) {
  .appbar-brand {
    width: 78px;
    height: 74px;
  }

  .appbar-actions {
    gap: 6px;
  }
}

/* Écrans étroits : contrôles ramenés à 44 px (cible tactile minimale). */
@media (max-width: 350px) {
  .appbar-brand {
    width: 72px;
    height: 68px;
  }

  .appbar-actions {
    gap: 4px;
  }

  .profile-trigger,
  .notification-button,
  .logout-button {
    width: 44px;
    height: 44px;
    min-height: 44px;
  }
}

/*
 * Respect de `prefers-reduced-motion` : suppression des transitions et des
 * animations pour les utilisateurs sensibles au mouvement.
 */
@media (prefers-reduced-motion: reduce) {
  .appbar-brand,
  .logout-button,
  .profile-trigger,
  .profile-edit,
  .profile-close {
    transition: none;
  }

  .profile-pop-enter-active,
  .profile-pop-leave-active {
    transition: none;
  }

  .presence-dot,
  .presence-dot::after {
    animation: none;
  }
}
</style>
