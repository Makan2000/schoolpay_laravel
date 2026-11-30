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
        <h1>{{ success ? 'Adresse email vérifiée' : 'Lien de vérification invalide' }}</h1>
        <p class="description">
          <template v-if="success">
            Votre adresse email a bien été confirmée. Vous pouvez maintenant ajouter ou modifier vos
            élèves et régler leurs frais de scolarité.
          </template>
          <template v-else>
            Ce lien de vérification est invalide ou a expiré. Connectez-vous à votre espace pour
            demander un nouvel email de vérification.
          </template>
        </p>
      </div>

      <div v-if="success" class="feedback success" role="status">
        <strong>Vérification réussie.</strong>
        <p>Votre compte est maintenant autorisé à effectuer les actions sensibles.</p>
        <RouterLink class="primary-button button-link icon-button" :to="destination" title="Se connecter" aria-label="Se connecter">
          <AppIcon v-if="isAuthenticated" name="arrow-right" />
          <AppIcon v-else name="log-in" />
          <span class="btn-label">{{ isAuthenticated ? 'Accéder à mon espace' : 'Se connecter' }}</span>
        </RouterLink>
      </div>

      <div v-else class="feedback error" role="alert">
        <strong>La vérification n’a pas pu être effectuée.</strong>
        <p>Le lien est peut-être incomplet ou expiré. Demandez un nouvel email depuis votre espace.</p>
        <RouterLink class="primary-button button-link icon-button" :to="destination" title="Se connecter" aria-label="Se connecter">
          <AppIcon v-if="isAuthenticated" name="arrow-left" />
          <AppIcon v-else name="log-in" />
          <span class="btn-label">{{ isAuthenticated ? 'Retour à mon espace' : 'Se connecter' }}</span>
        </RouterLink>
      </div>

      <p class="helper">
        <RouterLink to="/login">Retour à la connexion</RouterLink>
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { getToken, getUserRole } from '../api'

const route = useRoute()

const success = computed(() => route.query.status === 'success')
const isAuthenticated = computed(() => Boolean(getToken()))
const destination = computed(() => {
  if (!isAuthenticated.value) {
    return '/login'
  }

  return getUserRole() === 'superadmin' ? '/superadmin' : '/parent'
})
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

.feedback {
  margin: 24px 0 0;
  padding: 16px;
  border-radius: 14px;
}

.feedback p {
  margin: 8px 0 0;
  line-height: 1.5;
}

.success {
  background: #e7f1ea;
  color: #1f6f5c;
}

.error {
  background: #fee2e2;
  color: #b91c1c;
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

.button-link {
  display: block;
  margin-top: 16px;
  text-align: center;
  text-decoration: none;
}

.helper {
  margin: 20px 0 0;
}

.helper a {
  color: #0f766e;
  font-weight: 700;
}
</style>
