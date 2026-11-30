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
        <h1>Mot de passe oublié</h1>
        <p class="description">
          Indiquez l'adresse email de votre compte. Si elle est reconnue, vous recevrez un lien pour
          choisir un nouveau mot de passe.
        </p>
      </div>

      <form v-if="!submitted" class="auth-form" @submit.prevent="handleSubmit">
        <label>
          <span>Email</span>
          <input
            v-model.trim="email"
            type="email"
            autocomplete="email"
            placeholder="nom@exemple.com"
            required
          />
        </label>

        <p v-if="error" class="feedback error" role="alert">{{ error }}</p>

        <button class="primary-button icon-button" type="submit" :disabled="loading" title="Envoyer le lien" aria-label="Envoyer le lien">
          <AppIcon v-if="loading" name="loader" class="is-spinning" />
          <AppIcon v-else name="mail" />
          <span class="btn-label">{{ loading ? 'Envoi en cours...' : 'Envoyer le lien' }}</span>
        </button>
      </form>

      <div v-else class="feedback success" role="status">
        <strong>Demande envoyée.</strong>
        <p>
          Si un compte est associé à <span class="email-highlight">{{ submittedEmail }}</span>, un
          lien de réinitialisation vient d'être envoyé. Pensez à vérifier vos spams.
        </p>
        <button type="button" class="text-button icon-button" @click="resetForm" title="Utiliser une autre adresse" aria-label="Utiliser une autre adresse">
          <AppIcon name="mail" />
          <span class="btn-label">Utiliser une autre adresse</span>
        </button>
      </div>

      <p class="helper">
        <RouterLink to="/login">Retour à la connexion</RouterLink>
      </p>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { RouterLink } from 'vue-router'
import { api, getApiErrorMessage } from '../api'

const email = ref('')
const submittedEmail = ref('')
const loading = ref(false)
const error = ref('')
const submitted = ref(false)

async function handleSubmit() {
  loading.value = true
  error.value = ''

  try {
    await api.post('/forgot-password', { email: email.value })
    submittedEmail.value = email.value
    submitted.value = true
  } catch (err) {
    error.value = getApiErrorMessage(
      err,
      "Impossible d'envoyer la demande pour le moment. Réessayez plus tard.",
    )
  } finally {
    loading.value = false
  }
}

function resetForm() {
  submitted.value = false
  error.value = ''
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

.email-highlight {
  font-weight: 700;
  word-break: break-word;
}

.text-button {
  margin-top: 12px;
  padding: 0;
  border: 0;
  background: none;
  color: #0f766e;
  font: inherit;
  font-weight: 700;
  text-decoration: underline;
  cursor: pointer;
}

.helper {
  margin: 20px 0 0;
}

.helper a {
  color: #0f766e;
  font-weight: 700;
}
</style>
