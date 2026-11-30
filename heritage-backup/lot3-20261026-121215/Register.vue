<template>
  <div class="auth-page">
    <img
      class="auth-logo"
      :src="'/images/SchoolPay_logo_anime.gif?v=20261022b'"
      alt="SchoolPay"
    />

    <div class="auth-card">
      <div>
        <p class="eyebrow">SchoolPay</p>
        <h1>Créer un compte parent</h1>
        <p class="description">
          Inscription rapide pour gérer les élèves et leurs paiements. Un email de vérification vous
          sera envoyé, puis un code SMS confirmera votre numéro de téléphone pour sécuriser votre
          compte avant les paiements.
        </p>
      </div>

      <form class="auth-form" @submit.prevent="handleRegister">
        <label>
          <span>Nom</span>
          <input v-model.trim="form.nom" type="text" placeholder="Votre nom" required />
        </label>

        <label>
          <span>Email</span>
          <input v-model.trim="form.email" type="email" placeholder="nom@exemple.com" required />
        </label>

        <label>
          <span>Téléphone</span>
          <input v-model.trim="form.telephone" type="text" placeholder="+223 ..." required />
          <small class="field-note">
            Un code SMS de vérification sera demandé depuis votre espace parent.
          </small>
        </label>

        <div class="password-field">
          <label for="register-password">Mot de passe</label>
          <span class="password-input">
            <input
              id="register-password"
              v-model="form.password"
              :type="showPassword ? 'text' : 'password'"
              placeholder="Au moins 8 caractères, lettres et chiffres"
              autocomplete="new-password"
              required
            />
            <button
              type="button"
              class="password-toggle"
              :aria-label="showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'"
              :title="showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'"
              @click="showPassword = !showPassword"
            >
              <svg v-if="showPassword" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M3 3l18 18" />
                <path
                  d="M10.6 6.2A9.8 9.8 0 0 1 12 6c6 0 9.5 6 9.5 6a17.6 17.6 0 0 1-3.2 3.7M6.2 6.7A17.8 17.8 0 0 0 2.5 12s3.5 6 9.5 6a9.7 9.7 0 0 0 4-.8"
                />
                <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" />
              </svg>
              <svg v-else viewBox="0 0 24 24" aria-hidden="true">
                <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" />
                <circle cx="12" cy="12" r="2.75" />
              </svg>
            </button>
          </span>
        </div>

        <p v-if="error" class="feedback error">{{ error }}</p>

        <button class="primary-button icon-button" type="submit" :disabled="loading" title="Créer le compte" aria-label="Créer le compte">
          <AppIcon v-if="loading" name="loader" class="is-spinning" />
          <AppIcon v-else name="user-plus" />
          <span class="btn-label">{{ loading ? 'Création en cours...' : 'Créer le compte' }}</span>
        </button>
      </form>

      <p class="helper">
        Vous avez déjà un compte ?
        <RouterLink to="/login">Se connecter</RouterLink>
      </p>
    </div>
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { api, setAuthSession } from '../api'

const router = useRouter()
const loading = ref(false)
const error = ref('')
const showPassword = ref(false)
const form = reactive({
  nom: '',
  email: '',
  telephone: '',
  password: '',
})

async function handleRegister() {
  loading.value = true
  error.value = ''

  try {
    const { data } = await api.post('/register', form)

    setAuthSession({
      token: data.token,
      user: data.user,
      role: data.role,
    })

    router.push('/parent')
  } catch (err) {
    const validationErrors = err.response?.data?.errors
    error.value = validationErrors
      ? Object.values(validationErrors).flat().join(' ')
      : err.response?.data?.message || 'Erreur lors de l’inscription.'
  } finally {
    loading.value = false
  }
}
</script>

<style scoped>
.auth-page {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 20px;
  padding: 24px;
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

.auth-logo {
  display: block;
  flex: 0 0 auto;
  width: clamp(190px, 25vh, 280px);
  height: auto;
}

.auth-card {
  width: min(100%, 460px);
  padding: 32px;
  border-radius: 24px;
  background: rgba(255, 255, 255, 0.96);
  box-shadow: 0 18px 48px rgba(7, 26, 43, 0.18);
}

.eyebrow {
  margin: 0 0 8px;
  text-transform: uppercase;
  letter-spacing: 0.12em;
  font-size: 0.78rem;
  color: #0f766e;
  font-weight: 700;
}

h1 {
  margin: 0 0 8px;
  color: #0f172a;
}

.description,
.helper {
  color: #475569;
}

.auth-form {
  display: grid;
  gap: 16px;
  margin-top: 24px;
}

label {
  display: grid;
  gap: 8px;
  color: #0f172a;
  font-weight: 600;
}

.password-field {
  display: grid;
  gap: 8px;
  color: #0f172a;
  font-weight: 600;
}

.password-field label {
  display: inline;
  cursor: pointer;
}

input {
  border: 1px solid #cbd5e1;
  border-radius: 14px;
  padding: 14px 16px;
  font-size: 1rem;
}

input:focus {
  outline: 2px solid #14b8a6;
  border-color: #14b8a6;
}

.password-input {
  position: relative;
  display: block;
}

.password-input input {
  width: 100%;
  padding-right: 54px;
}

.password-input input::-ms-reveal,
.password-input input::-ms-clear {
  display: none;
}

.password-toggle {
  position: absolute;
  top: 50%;
  right: 8px;
  display: grid;
  width: 38px;
  height: 38px;
  padding: 0;
  place-items: center;
  border: 0;
  border-radius: 10px;
  background: transparent;
  color: #64748b;
  cursor: pointer;
  transform: translateY(-50%);
  transition: background-color 160ms ease, color 160ms ease;
}

.password-toggle:hover {
  background: rgba(15, 118, 110, 0.1);
  color: #0f766e;
}

.password-toggle:focus-visible {
  outline: 2px solid #14b8a6;
  outline-offset: 2px;
}

.password-toggle svg {
  width: 20px;
  height: 20px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.8;
}

.field-note {
  color: #64748b;
  font-size: 0.82rem;
  font-weight: 500;
  line-height: 1.45;
}

.primary-button {
  border: none;
  border-radius: 14px;
  padding: 14px 18px;
  background: linear-gradient(135deg, #0f766e, #0ea5e9);
  color: white;
  font-size: 1rem;
  font-weight: 700;
  cursor: pointer;
}

.primary-button:disabled {
  opacity: 0.7;
  cursor: progress;
}

.feedback {
  margin: 0;
  padding: 12px 14px;
  border-radius: 14px;
}

.error {
  background: #fee2e2;
  color: #b91c1c;
}

.helper {
  margin: 20px 0 0;
}

.helper a {
  color: #0f766e;
  font-weight: 700;
}
</style>
