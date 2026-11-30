<template>
  <nav class="floating-appbar" aria-label="Barre de navigation SchoolPay">
    <div ref="profileRoot" class="appbar-side appbar-profile">
      <button
        ref="profileButton"
        type="button"
        class="profile-trigger"
        :aria-expanded="isProfileOpen"
        aria-haspopup="dialog"
        aria-controls="appbar-profile-panel"
        aria-label="Mon profil"
        title="Mon profil"
        @click="toggleProfile"
      >
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <circle cx="12" cy="8" r="3.25" />
          <path d="M5.5 20c.5-3.5 2.8-5.5 6.5-5.5s6 2 6.5 5.5" />
        </svg>
      </button>

      <transition name="profile-pop">
        <section
          v-if="isProfileOpen"
          id="appbar-profile-panel"
          class="profile-panel"
          role="dialog"
          aria-label="Informations du profil"
        >
          <div class="profile-panel-head">
            <span class="profile-avatar" aria-hidden="true">{{ initials }}</span>
            <div class="profile-identity">
              <span class="profile-role">{{ roleLabel }}</span>
              <strong>{{ user?.nom || 'Utilisateur' }}</strong>
            </div>
            <button type="button" class="profile-close" aria-label="Fermer le profil" @click="closeProfile">
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18" />
              </svg>
            </button>
          </div>

          <dl class="profile-details">
            <div>
              <dt>Email</dt>
              <dd>{{ user?.email || 'Non renseigné' }}</dd>
            </div>
            <div>
              <dt>Téléphone</dt>
              <dd>{{ user?.telephone || 'Non renseigné' }}</dd>
            </div>
            <div>
              <dt>Rôle</dt>
              <dd>{{ roleLabel }}</dd>
            </div>
          </dl>

          <button v-if="isParent" type="button" class="profile-edit" @click="editProfile">
            Modifier mon profil
          </button>
        </section>
      </transition>

      <RouterLink
        v-if="showReceipts"
        :to="receiptsPath"
        class="appbar-receipts"
        aria-label="Reçus"
        title="Reçus"
      >
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path d="M6 3h12a1 1 0 011 1v17l-3-2-2 2-2-2-2 2-2-2-3 2V4a1 1 0 011-1z" />
          <path d="M9 8h6M9 12h6M9 16h4" />
        </svg>
        <span>Reçus</span>
      </RouterLink>
    </div>

    <RouterLink :to="homePath" class="appbar-brand" aria-label="Accueil SchoolPay">
      <img :src="'/images/schoolpay-logo-full.png?v=20261022'" alt="" aria-hidden="true" />
    </RouterLink>

    <div class="appbar-side appbar-actions">
      <span class="account-status">
        <i aria-hidden="true"></i>
        <span class="status-label">{{ status }}</span>
      </span>
      <button type="button" class="logout-button" aria-label="Se déconnecter" title="Se déconnecter" @click="$emit('logout')">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path d="M10 17l5-5-5-5M15 12H3m10-9h6a2 2 0 012 2v14a2 2 0 01-2 2h-6" />
        </svg>
      </button>
    </div>
  </nav>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

const props = defineProps({
  user: {
    type: Object,
    default: null,
  },
  status: {
    type: String,
    default: 'Compte actif',
  },
  homePath: {
    type: String,
    required: true,
  },
  showReceipts: {
    type: Boolean,
    default: true,
  },
})

const emit = defineEmits(['logout', 'edit-profile'])

const isProfileOpen = ref(false)
const profileRoot = ref(null)
const profileButton = ref(null)

const roleLabel = computed(() =>
  props.user?.role === 'superadmin' ? 'Administrateur' : 'Parent',
)

const isParent = computed(() => props.user?.role === 'parent')

const receiptsPath = computed(() =>
  props.user?.role === 'superadmin' ? '/superadmin/recus' : '/parent/recus',
)

const initials = computed(() => {
  const name = String(props.user?.nom || '').trim()

  if (!name) {
    return 'SP'
  }

  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part.charAt(0).toUpperCase())
    .join('')
})

function toggleProfile() {
  isProfileOpen.value = !isProfileOpen.value
}

function closeProfile() {
  isProfileOpen.value = false
}

function editProfile() {
  closeProfile()
  emit('edit-profile')
}

function handlePointerDown(event) {
  if (!isProfileOpen.value || profileRoot.value?.contains(event.target)) {
    return
  }

  closeProfile()
}

function handleKeydown(event) {
  if (event.key !== 'Escape' || !isProfileOpen.value) {
    return
  }

  closeProfile()
  profileButton.value?.focus()
}

onMounted(() => {
  document.addEventListener('pointerdown', handlePointerDown)
  document.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', handlePointerDown)
  document.removeEventListener('keydown', handleKeydown)
})
</script>

<style scoped>
.floating-appbar {
  position: fixed;
  top: 18px;
  left: 50%;
  z-index: 50;
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: center;
  width: min(1180px, calc(100vw - 64px));
  height: 112px;
  margin: 0;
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
  isolation: isolate;
  transform: translateX(-50%);
}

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

.appbar-side {
  display: flex;
  align-items: center;
  min-width: 0;
}

.appbar-profile {
  position: relative;
  justify-self: start;
  height: 100%;
}

.appbar-receipts {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 38px;
  margin-left: 10px;
  padding: 0 14px;
  border: 1px solid rgba(198, 161, 91, 0.46);
  border-radius: 12px;
  background: rgba(255, 253, 248, 0.56);
  color: #10233f;
  font-size: 0.8rem;
  font-weight: 800;
  letter-spacing: 0.02em;
  text-decoration: none;
  transition: background 180ms ease, border-color 180ms ease, transform 180ms ease;
}

.appbar-receipts:hover {
  border-color: rgba(198, 161, 91, 0.78);
  background: rgba(198, 161, 91, 0.18);
  transform: translateY(-1px);
}

.appbar-receipts:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.45);
  outline-offset: 3px;
}

.appbar-receipts svg {
  width: 17px;
  height: 17px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.7;
}

.profile-trigger {
  display: grid;
  flex: 0 0 auto;
  width: 40px;
  height: 40px;
  padding: 0;
  place-items: center;
  border: 1px solid rgba(198, 161, 91, 0.6);
  border-radius: 14px;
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
  width: 20px;
  height: 20px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.8;
}

.profile-panel {
  position: absolute;
  top: calc(100% + 10px);
  left: 0;
  z-index: 70;
  width: min(322px, calc(100vw - 40px));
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

.profile-edit {
  width: 100%;
  margin-top: 16px;
  padding: 11px 14px;
  border: 1px solid rgba(198, 161, 91, 0.7);
  border-radius: 10px;
  background: #10233f;
  box-shadow: 0 10px 22px rgba(16, 35, 63, 0.2);
  color: #fffdf8;
  font: inherit;
  font-size: 0.82rem;
  font-weight: 800;
  cursor: pointer;
  transition: background 180ms ease, box-shadow 180ms ease, transform 180ms ease;
}

.profile-edit:hover {
  background: #1b3558;
  box-shadow: 0 13px 26px rgba(16, 35, 63, 0.26);
  transform: translateY(-1px);
}

.profile-edit:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.45);
  outline-offset: 3px;
}

.profile-pop-enter-active,
.profile-pop-leave-active {
  transition: opacity 180ms ease, transform 180ms ease;
}

.profile-pop-enter-from,
.profile-pop-leave-to {
  opacity: 0;
  transform: translateY(-7px) scale(0.98);
}

.appbar-brand {
  position: relative;
  display: grid;
  justify-self: center;
  width: 112px;
  height: 100px;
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

.appbar-actions {
  justify-self: end;
  justify-content: flex-end;
  gap: 10px;
}

.account-status {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 36px;
  padding: 0 12px;
  border: 1px solid rgba(198, 161, 91, 0.44);
  border-radius: 999px;
  background: rgba(255, 253, 248, 0.56);
  color: #6d5426;
  font-size: 0.78rem;
  font-weight: 800;
  white-space: nowrap;
}

.account-status i {
  position: relative;
  flex: 0 0 auto;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #16a34a;
  box-shadow:
    0 0 0 4px rgba(22, 163, 74, 0.12),
    0 0 14px rgba(22, 163, 74, 0.48);
  animation: status-breathe 2.4s ease-in-out infinite;
}

.account-status i::after {
  position: absolute;
  inset: -3px;
  border: 1px solid rgba(22, 163, 74, 0.45);
  border-radius: 50%;
  content: '';
  animation: status-ring 2.4s ease-out infinite;
}

@keyframes status-breathe {
  0%,
  100% {
    box-shadow:
      0 0 0 4px rgba(22, 163, 74, 0.12),
      0 0 12px rgba(22, 163, 74, 0.38);
    transform: scale(1);
  }

  50% {
    box-shadow:
      0 0 0 5px rgba(22, 163, 74, 0.06),
      0 0 18px rgba(22, 163, 74, 0.62);
    transform: scale(1.16);
  }
}

@keyframes status-ring {
  0% {
    opacity: 0.75;
    transform: scale(0.72);
  }

  72%,
  100% {
    opacity: 0;
    transform: scale(1.9);
  }
}

.logout-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 38px;
  min-height: 38px;
  padding: 0;
  border: 1px solid rgba(255, 253, 248, 0.18);
  border-radius: 12px;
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
  width: 17px;
  height: 17px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 2;
}

@media (max-width: 760px) {
  .floating-appbar {
    top: 10px;
    width: calc(100vw - 24px);
    height: 104px;
    padding: 6px 9px 6px 12px;
    border-radius: 22px;
  }

  .status-label {
    display: none;
  }

  .profile-trigger {
    width: 36px;
    height: 36px;
    border-radius: 12px;
  }

  .appbar-receipts {
    justify-content: center;
    width: 36px;
    min-height: 36px;
    margin-left: 8px;
    padding: 0;
    border-radius: 12px;
  }

  .appbar-receipts span {
    display: none;
  }

  .profile-panel {
    padding: 16px;
    border-radius: 18px;
  }

  .appbar-brand {
    width: 100px;
    height: 92px;
  }

  .account-status {
    min-height: 32px;
    padding: 0 10px;
  }

  .logout-button {
    width: 36px;
    min-height: 36px;
    padding: 0;
    border-radius: 12px;
  }
}

@media (max-width: 380px) {
  .appbar-brand {
    width: 88px;
    height: 84px;
  }

  .appbar-actions {
    gap: 6px;
  }

  .account-status {
    padding-inline: 10px;
  }

}

@media (max-width: 1040px) and (min-width: 761px) {
  .status-label {
    display: none;
  }

  .account-status {
    padding-inline: 15px;
  }
}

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

  .account-status i,
  .account-status i::after {
    animation: none;
  }
}
</style>
