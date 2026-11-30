<template>
  <!--
    Boîte de confirmation globale.

    `Teleport` la place directement dans `body` : elle échappe ainsi aux
    contextes d'empilement (`overflow`, `transform`) des conteneurs parents,
    qui pourraient sinon la rogner ou la coincer sous d'autres éléments.

    `Transition` gère le fondu d'entrée/sortie. Le contenu n'existe dans le
    DOM que lorsque `state.open` est vrai.
  -->
  <Teleport to="body">
    <Transition name="confirm-fade">
      <!-- `@click.self` : seul un clic sur le fond (pas sur la carte) annule. -->
      <div v-if="state.open" class="confirm-overlay" @click.self="cancel">
        <!--
          `role="alertdialog"` (et non `dialog`) : la boîte interrompt
          l'utilisateur pour une décision importante. Les liens ARIA pointent
          vers le titre et le message, lus automatiquement à l'ouverture.
          `tabindex="-1"` permet de focaliser la carte si aucun contrôle ne
          peut l'être.
        -->
        <section
          ref="dialog"
          class="confirm-card sp-ui"
          role="alertdialog"
          aria-modal="true"
          aria-labelledby="sp-confirm-title"
          aria-describedby="sp-confirm-message"
          tabindex="-1"
        >
          <!-- Icône décorative : le sens est porté par le texte et la couleur. -->
          <span class="confirm-icon" :class="state.tone" aria-hidden="true">
            <AppIcon :name="state.tone === 'danger' ? 'trash' : 'check-circle'" />
          </span>

          <div class="confirm-copy">
            <p class="eyebrow">Confirmation</p>
            <h2 id="sp-confirm-title">{{ state.title }}</h2>
            <p id="sp-confirm-message">{{ state.message }}</p>
          </div>

          <div class="confirm-actions">
            <!--
              Le bouton d'annulation reçoit le focus à l'ouverture
              (`data-autofocus`) : l'action destructrice n'est jamais validée
              par une simple pression sur Entrée.
            -->
            <button
              type="button"
              class="ghost-button icon-button"
              data-autofocus="true"
              @click="cancel"
              :title="state.cancelLabel"
              :aria-label="state.cancelLabel"
            >
              <AppIcon name="x" />
              <span class="btn-label">{{ state.cancelLabel }}</span>
            </button>
            <!-- Le style du bouton dépend du ton : danger ou confirmation simple. -->
            <button
              type="button"
              class="icon-button"
              :class="state.tone === 'danger' ? 'danger-button' : 'primary-button'"
              @click="accept"
              :title="state.confirmLabel"
              :aria-label="state.confirmLabel"
            >
              <AppIcon :name="state.tone === 'danger' ? 'trash' : 'check'" />
              <span class="btn-label">{{ state.confirmLabel }}</span>
            </button>
          </div>
        </section>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
/**
 * Boîte de confirmation pilotée par `useConfirm`.
 *
 * Montée une seule fois dans `App.vue`, elle lit l'état partagé du composable
 * et résout la promesse en attente :
 *  - `accept()` → `true` ;
 *  - `cancel()` → `false` (bouton, fond, ou touche Échap).
 *
 * Aucune prop : tout passe par l'état réactif global, ce qui permet d'appeler
 * `confirm()` depuis n'importe quelle vue sans câblage.
 */
import { computed, ref } from 'vue'
import { confirmState as state, settleConfirm } from '../composables/useConfirm'
import { useDialogA11y } from '../composables/useDialogA11y'

// Référence à la carte : utilisée pour le focus initial et le piège de focus.
const dialog = ref(null)
// `useDialogA11y` attend une source réactive d'ouverture.
const isOpen = computed(() => state.open)

/**
 * Refuse la demande en cours.
 */
function cancel() {
  settleConfirm(false)
}

/**
 * Accepte la demande en cours.
 */
function accept() {
  settleConfirm(true)
}

// Échap est traité comme une annulation.
useDialogA11y(isOpen, dialog, cancel)
</script>

<style scoped>
/*
 * Voile plein écran. `inset: 0` couvre tout le viewport, y compris sous les
 * barres d'outils. Le flou d'arrière-plan renforce la séparation visuelle,
 * avec le préfixe `-webkit-` pour Safari.
 */
.confirm-overlay {
  position: fixed;
  inset: 0;
  z-index: var(--sp-z-toast, 70);
  display: grid;
  place-items: center;
  padding: 20px;
  background: rgba(16, 35, 63, 0.52);
  -webkit-backdrop-filter: blur(6px);
  backdrop-filter: blur(6px);
}

/*
 * Carte de dialogue : largeur plafonnée à 460 px, mais toujours fluide sur
 * petit écran (`min`). Le padding s'adapte à la largeur du viewport.
 */
.confirm-card {
  display: grid;
  gap: 18px;
  width: min(460px, 100%);
  padding: clamp(22px, 4vw, 28px);
  border: 1px solid var(--sp-card-border);
  border-radius: var(--sp-radius-lg);
  background: var(--sp-paper);
  box-shadow: 0 28px 80px rgba(16, 35, 63, 0.24);
}

/* Pastille circulaire portant l'icône d'état. */
.confirm-icon {
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: 50%;
}

/* `:deep` : l'icône est rendue par un composant enfant (SVG scopé). */
.confirm-icon :deep(svg) {
  width: 22px;
  height: 22px;
}

/* Ton « danger » : action destructrice. */
.confirm-icon.danger {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

/* Ton « info » : confirmation neutre ou positive. */
.confirm-icon.info {
  background: var(--sp-gold-soft);
  color: var(--sp-gold-dark);
}

/* Sur-titre en petites capitales espacées. */
.confirm-copy .eyebrow {
  margin: 0 0 6px;
  color: var(--sp-gold-dark);
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.17em;
  text-transform: uppercase;
}

/* Titre : police d'affichage, taille fluide. */
.confirm-copy h2 {
  margin: 0;
  color: var(--sp-ink);
  font-family: var(--sp-font-display);
  font-size: clamp(1.3rem, 3vw, 1.6rem);
  font-weight: 600;
  line-height: 1.2;
}

/* Message : texte courant, interligne aéré pour la lisibilité. */
.confirm-copy p {
  margin: 10px 0 0;
  color: var(--sp-muted);
  line-height: 1.55;
}

/* Actions alignées à droite, avec retour à la ligne si nécessaire. */
.confirm-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 10px;
}

/* Fondu simple : 160 ms, assez court pour rester réactif. */
.confirm-fade-enter-active,
.confirm-fade-leave-active {
  transition: opacity 160ms ease;
}

.confirm-fade-enter-from,
.confirm-fade-leave-to {
  opacity: 0;
}

/*
 * Mobile : les boutons passent en colonne inversée pour placer l'action
 * principale en haut (ordre visuel), tout en gardant un ordre de tabulation
 * cohérent avec le DOM.
 */
@media (max-width: 480px) {
  .confirm-actions {
    flex-direction: column-reverse;
  }

  .confirm-actions button {
    width: 100%;
  }
}
</style>
