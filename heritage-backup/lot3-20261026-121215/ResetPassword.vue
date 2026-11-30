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
        <h1>Nouveau mot de passe</h1>
        <p class="description">Choisissez un nouveau mot de passe pour sécuriser votre compte.</p>
      </div>

      <div v-if="invalidLink" class="feedback error" role="alert">
        <strong>Lien incomplet.</strong>
        <p>Ce lien de réinitialisation est invalide ou incomplet. Demandez un nouveau lien.</p>
      </div>

      <div v-else-if="success" class="feedback success" role="status">
        <strong>Mot de passe réinitialisé.</strong>
        <p>
          Votre mot de passe a été modifié et toutes vos anciennes sessions ont été déconnectées.
          Vous pouvez maintenant vous connecter.
        </p>
        <RouterLink class="primary-button button-link icon-button" to="/login" title="Se connecter" aria-label="Se connecter">
          <AppIcon name="log-in" />
          <span class="btn-label">Se connecter</span>
        </RouterLink>
      </div>

      <form v-else class="auth-form" @submit.prevent="handleSubmit">
        <label>
          <span>Email</span>
          <input :value="email" type="email" disabled />
        </label>

        <label>
          <span>Nouveau mot de passe</span>
          <input
            v-model="form.password"
            type="password"
            minlength="8"
            autocomplete="new-password"
            placeholder="Votre nouveau mot de passe"
            required
          />
        </label>

        <label>
          <span>Confirmer le mot de passe</span>
          <input
            v-model="form.password_confirmation"
            type="password"
            minlength="8"
            autocomplete="new-password"
            placeholder="Confirmez le mot de passe"
            required
          />
        </label>

        <p class="field-hint">
          Au moins 8 caractères, avec des lettres et des chiffres. Les comptes administrateurs
          doivent respecter la politique renforcée : 12 caractères minimum, avec majuscules,
          minuscules, chiffres et symboles.
        </p>

        <p v-if="error" class="feedback error" role="alert">{{ error }}</p>

        <button class="primary-button icon-button" type="submit" :disabled="loading" title="Réinitialiser le mot de passe" aria-label="Réinitialiser le mot de passe">
          <AppIcon v-if="loading" name="loader" class="is-spinning" />
          <AppIcon v-else name="key" />
          <span class="btn-label">{{ loading ? 'Réinitialisation...' : 'Réinitialiser le mot de passe' }}</span>
        </button>
      </form>

      <p class="helper">
        <template v-if="!success">
          <RouterLink to="/forgot-password">Demander un nouveau lien</RouterLink>
          <span class="helper-separator">·</span>
        </template>
        <RouterLink to="/login">Retour à la connexion</RouterLink>
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { api, clearAuthSession, getApiErrorMessage } from '../api'

const route = useRoute()
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))
const email = computed(() => (typeof route.query.email === 'string' ? route.query.email : ''))
const invalidLink = computed(() => !token.value || !email.value)

const form = reactive({
  password: '',
  password_confirmation: '',
})
const loading = ref(false)
const error = ref('')
const success = ref(false)

async function handleSubmit() {
  if (invalidLink.value) {
    return
  }

  loading.value = true
  error.value = ''

  try {
    await api.post('/reset-password', {
      token: token.value,
      email: email.value,
      password: form.password,
      password_confirmation: form.password_confirmation,
    })

    clearAuthSession()
    form.password = ''
    form.password_confirmation = ''
    success.value = true
  } catch (err) {
    error.value = getApiErrorMessage(
      err,
      'Impossible de réinitialiser le mot de passe. Le lien est peut-être expiré.',
    )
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

input:disabled {
  background: #f1f5f9;
  color: #475569;
  cursor: not-allowed;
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

.button-link {
  display: block;
  margin-top: 16px;
  text-align: center;
  text-decoration: none;
}

.feedback {
  margin: 0;
  padding: 12px 14px;
  border-radius: 14px;
}

.feedback p {
  margin: 8px 0 0;
  line-height: 1.5;
}

.error {
  background: #fee2e2;
  color: #b91c1c;
}

.success {
  background: #e7f1ea;
  color: #1f6f5c;
}

.success strong {
  display: block;
}

.field-hint {
  margin: -4px 0 0;
  color: #64748b;
  font-size: 0.82rem;
  line-height: 1.5;
}

.helper {
  margin: 20px 0 0;
  font-size: 0.9rem;
  line-height: 1.5;
}

.helper a {
  color: #0f766e;
  font-weight: 700;
}

.helper-separator {
  margin: 0 8px;
  color: #cbd5e1;
}
</style>
