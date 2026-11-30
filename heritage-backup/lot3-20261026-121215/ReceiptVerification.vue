<template>
  <div class="verify-page">
    <RouterLink class="back-link" to="/login">Retour à la connexion</RouterLink>

    <main class="verify-shell">
      <div class="brand">
        <img
          :src="'/images/SchoolPay_logo_anime.gif?v=20261022b'"
          alt="SchoolPay"
        />
      </div>

      <section class="verify-card">
        <p class="eyebrow">Vérification publique</p>
        <h1>Vérifier un reçu</h1>
        <p class="description">
          Saisissez le code présent sur le reçu pour contrôler son authenticité et
          l’état du paiement associé.
        </p>

        <form class="verify-form" @submit.prevent="submit">
          <label>
            <span>Code du reçu</span>
            <input
              v-model.trim="code"
              type="text"
              inputmode="text"
              autocomplete="off"
              spellcheck="false"
              maxlength="40"
              placeholder="SPAB-CDEF-GHJK-LMNP"
              required
            />
          </label>

          <p v-if="error" class="feedback error" role="alert">{{ error }}</p>

          <button class="primary-button icon-button" type="submit" :disabled="loading" title="Vérifier le reçu" aria-label="Vérifier le reçu">
            <AppIcon v-if="loading" name="loader" class="is-spinning" />
            <AppIcon v-else name="shield-check" />
            <span class="btn-label">{{ loading ? 'Vérification...' : 'Vérifier le reçu' }}</span>
          </button>
        </form>

        <p class="helper">
          Le code se trouve dans le bloc « Code de vérification » du reçu. Il ne
          contient que des lettres et des chiffres ; les tirets sont facultatifs.
        </p>
      </section>

      <p class="privacy-note">
        La vérification est publique et limitée en débit. Aucune information de
        contact du parent n’est affichée.
      </p>
    </main>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import { api, getApiErrorMessage } from '../api'

const router = useRouter()
const code = ref('')
const loading = ref(false)
const error = ref('')

function normalizeCode(value) {
  return String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '')
}

async function submit() {
  const normalized = normalizeCode(code.value)

  if (normalized.length < 8) {
    error.value = 'Le code doit contenir au moins 8 lettres ou chiffres.'
    return
  }

  loading.value = true
  error.value = ''

  try {
    const { data } = await api.get(`/recus/${encodeURIComponent(normalized)}`)

    await router.push({
      name: 'receipt-public',
      params: { code: data.recu?.code || normalized },
    })
  } catch (err) {
    if (err.response?.status === 404) {
      error.value = 'Aucun reçu ne correspond à ce code. Vérifiez la saisie.'
    } else {
      error.value = getApiErrorMessage(
        err,
        'Impossible de vérifier ce reçu pour le moment.'
      )
    }
  } finally {
    loading.value = false
  }
}
</script>

<style scoped>
.verify-page {
  position: relative;
  min-height: 100vh;
  display: grid;
  place-items: center;
  overflow: hidden;
  padding: 32px 20px;
  background:
    radial-gradient(circle at 16% 12%, rgba(198, 161, 91, 0.16), transparent 28%),
    radial-gradient(circle at 84% 86%, rgba(16, 35, 63, 0.08), transparent 34%);
}

.verify-page::before {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(16, 35, 63, 0.035) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.035) 1px, transparent 1px);
  background-size: 42px 42px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.5), transparent 82%);
  content: '';
}

.back-link {
  position: absolute;
  top: 24px;
  left: 24px;
  z-index: 2;
  color: var(--sp-navy);
  font-size: 0.88rem;
  font-weight: 700;
  text-decoration: none;
}

.back-link:hover {
  text-decoration: underline;
}

.verify-shell {
  position: relative;
  z-index: 1;
  width: min(100%, 520px);
  display: grid;
  gap: 18px;
}

.brand {
  display: flex;
  justify-content: center;
}

.brand img {
  display: block;
  width: clamp(185px, 24vh, 245px);
  height: auto;
  filter: drop-shadow(0 18px 30px rgba(16, 35, 63, 0.12));
}

.verify-card {
  padding: 32px;
  border: 1px solid var(--sp-line);
  border-top: 4px solid var(--sp-gold);
  border-radius: 18px;
  background: var(--sp-paper);
  box-shadow: 0 28px 70px rgba(16, 35, 63, 0.14);
}

.eyebrow {
  margin: 0 0 8px;
  color: var(--sp-gold-dark);
  font-size: 0.76rem;
  font-weight: 700;
  letter-spacing: 0.18em;
  text-transform: uppercase;
}

h1 {
  margin: 0 0 10px;
  color: var(--sp-ink);
  font-family: var(--sp-font-display);
  font-size: clamp(2rem, 4vw, 2.35rem);
  font-weight: 600;
  letter-spacing: -0.02em;
}

.description,
.helper,
.privacy-note {
  color: var(--sp-muted);
}

.description {
  margin: 0;
  font-size: 0.94rem;
  line-height: 1.6;
}

.verify-form {
  display: grid;
  gap: 16px;
  margin-top: 24px;
}

label {
  display: grid;
  gap: 8px;
  color: var(--sp-ink);
  font-weight: 600;
}

input {
  border: 1px solid var(--sp-line);
  border-radius: 12px;
  padding: 14px 16px;
  background: var(--sp-paper);
  color: var(--sp-ink);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 1rem;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

input:focus {
  border-color: var(--sp-gold);
  outline: 3px solid rgba(198, 161, 91, 0.2);
}

.primary-button {
  border: 1px solid var(--sp-gold);
  border-radius: 12px;
  padding: 14px 18px;
  background: var(--sp-navy);
  box-shadow: 0 12px 26px rgba(16, 35, 63, 0.18);
  color: var(--sp-paper);
  font-size: 1rem;
  font-weight: 700;
  cursor: pointer;
  transition: background 180ms ease, box-shadow 180ms ease, transform 180ms ease;
}

.primary-button:hover:not(:disabled) {
  background: var(--sp-navy-soft);
  box-shadow: 0 16px 30px rgba(16, 35, 63, 0.24);
  transform: translateY(-1px);
}

.primary-button:disabled {
  opacity: 0.7;
  cursor: progress;
}

.feedback {
  margin: 0;
  padding: 12px 14px;
  border-radius: 12px;
}

.error {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.helper {
  margin: 20px 0 0;
  padding-top: 18px;
  border-top: 1px solid var(--sp-line-soft);
  font-size: 0.88rem;
  line-height: 1.55;
}

.privacy-note {
  margin: 0;
  text-align: center;
  font-size: 0.8rem;
  line-height: 1.5;
}

@media (max-width: 640px) {
  .verify-page {
    padding: 72px 16px 28px;
  }

  .back-link {
    top: 20px;
    left: 20px;
  }

  .verify-card {
    padding: 26px 22px;
  }
}
/* ===== Ancien design public ===== */
.verify-page {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
}

.verify-page::before {
  display: none;
}

.back-link,
.back-link:hover {
  color: #fff;
}

.back-link:hover {
  text-decoration: underline;
}

.verify-shell {
  width: min(100%, 460px);
}

.brand img {
  filter: drop-shadow(0 12px 24px rgba(7, 26, 43, 0.22));
}

.verify-card {
  padding: 32px;
  border: 1px solid rgba(255, 255, 255, 0.6);
  border-top: 0;
  border-radius: 24px;
  background: rgba(255, 255, 255, 0.96);
  box-shadow: 0 18px 48px rgba(7, 26, 43, 0.18);
}

.eyebrow {
  color: #0f766e;
  font-size: 0.78rem;
  letter-spacing: 0.12em;
}

h1 {
  color: #0f172a;
  font-family: 'Inter', system-ui, sans-serif;
  font-size: clamp(1.9rem, 4vw, 2.3rem);
  font-weight: 700;
  letter-spacing: -0.02em;
}

.description,
.helper {
  color: #475569;
}

label {
  color: #0f172a;
}

input {
  border: 1px solid #cbd5e1;
  border-radius: 14px;
  background: #fff;
  color: #0f172a;
}

input:focus {
  border-color: #14b8a6;
  outline: 3px solid rgba(20, 184, 166, 0.22);
}

.primary-button {
  border: 0;
  border-radius: 14px;
  background: linear-gradient(135deg, #0f766e, #0ea5e9);
  box-shadow: 0 12px 24px rgba(14, 116, 144, 0.22);
  color: #fff;
}

.primary-button:hover:not(:disabled) {
  background: linear-gradient(135deg, #0d6b63, #0b95d1);
  box-shadow: 0 16px 28px rgba(14, 116, 144, 0.28);
}

.feedback {
  border-radius: 14px;
}

.error {
  background: #fee2e2;
  color: #b91c1c;
}

.helper {
  border-top: 1px solid #e2e8f0;
}

.privacy-note {
  color: rgba(255, 255, 255, 0.82);
  text-shadow: 0 1px 2px rgba(7, 26, 43, 0.16);
}

@media (max-width: 640px) {
  .verify-card {
    padding: 28px 22px;
  }
}
</style>
