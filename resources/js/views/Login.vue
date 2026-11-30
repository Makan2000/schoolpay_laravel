<template>
  <div class="auth-page">
    <img
      class="auth-logo"
      :src="'/images/schoolpay-logo-appbar.png?v=20261027'"
      alt="SchoolPay"
    />

    <div class="auth-card">
      <div>
        <p class="eyebrow">SchoolPay</p>
        <h1>Connexion</h1>
        <p class="description">Accédez à votre espace parent ou administrateur.</p>
      </div>

      <form v-if="!requires2fa" class="auth-form" @submit.prevent="handleLogin">
        <label>
          <span>Email</span>
          <input v-model.trim="form.email" type="email" placeholder="nom@exemple.com" required />
        </label>

        <div class="password-field">
          <span class="label-with-link">
            <label for="login-password">Mot de passe</label>
            <RouterLink to="/forgot-password">Mot de passe oublié ?</RouterLink>
          </span>
          <span class="password-input">
            <input
              id="login-password"
              v-model="form.password"
              :type="showPassword ? 'text' : 'password'"
              placeholder="Votre mot de passe"
              autocomplete="current-password"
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

        <button class="primary-button has-icon" type="submit" :disabled="loading" title="Se connecter" aria-label="Se connecter">
          <AppIcon v-if="loading" name="loader" class="is-spinning" />
          <AppIcon v-else name="log-in" />
          <span class="btn-label">{{ loading ? 'Connexion en cours...' : 'Se connecter' }}</span>
        </button>
      </form>

      <div v-if="requires2fa" class="auth-form">
        <p class="description">Saisissez le code à 6 chiffres de votre application d'authentification.</p>
        <label>
          <span>Code</span>
          <input v-model.trim="totpCode" type="text" inputmode="numeric" maxlength="8" placeholder="000000" autocomplete="one-time-code" required />
        </label>
        <p v-if="error" class="feedback error">{{ error }}</p>
        <button class="primary-button has-icon" type="button" :disabled="loading" @click="handleTwoFactor">
          <AppIcon v-if="loading" name="loader" class="is-spinning" />
          <AppIcon v-else name="key" />
          <span class="btn-label">{{ loading ? 'Vérification...' : 'Valider' }}</span>
        </button>
        <button class="ghost-button has-icon" type="button" @click="requires2fa = false; totpCode = ''; error = ''">
          <span class="btn-label">Retour</span>
        </button>
      </div>

      <p class="helper">
        Vous n'avez pas encore de compte ?
        <RouterLink to="/register">Créer un compte</RouterLink>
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
const requires2fa = ref(false)
const twoFactorToken = ref('')
const totpCode = ref('')
const form = reactive({
  email: '',
  password: '',
})

async function handleLogin() {
  loading.value = true
  error.value = ''

  try {
    const { data } = await api.post('/login', form)

    if (data.requires_2fa) {
      requires2fa.value = true
      twoFactorToken.value = data.two_factor_token
      return
    }

    setAuthSession({
      token: data.token,
      user: data.user,
      role: data.role,
    })

    router.push(data.role === 'superadmin' ? '/superadmin' : '/parent')
  } catch (err) {
    error.value = err.response?.data?.message || 'Email ou mot de passe incorrect.'
  } finally {
    loading.value = false
  }
}

async function handleTwoFactor() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await api.post('/login/2fa', {
      two_factor_token: twoFactorToken.value,
      code: totpCode.value,
    })
    setAuthSession({
      token: data.token,
      user: data.user,
      role: data.role,
    })
    router.push(data.role === 'superadmin' ? '/superadmin' : '/parent')
  } catch (err) {
    error.value = err.response?.data?.errors?.code?.[0] || err.response?.data?.message || 'Code incorrect.'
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
  width: min(100%, 420px);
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

.label-with-link {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
}

.label-with-link a {
  color: #0f766e;
  font-size: 0.82rem;
  font-weight: 600;
  text-decoration: none;
}

.label-with-link a:hover {
  text-decoration: underline;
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
