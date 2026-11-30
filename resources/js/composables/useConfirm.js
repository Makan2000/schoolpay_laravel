import { reactive } from 'vue'

/**
 * Boîte de confirmation globale, pilotée par une promesse.
 *
 * Permet d'écrire `if (!(await confirm({ message: '…' }))) return` au lieu de
 * dupliquer un état `showDialog` et des gestionnaires dans chaque vue.
 *
 * Le composant `ConfirmDialog` (monté dans `App.vue`) lit `confirmState` et
 * appelle `settleConfirm(true|false)` au clic. Comme l'état est déclaré au
 * niveau du module, il n'existe qu'une seule boîte à la fois, partagée par
 * toute l'application.
 *
 * Les champs préfixés `_` sont internes : `_resolve` porte la fonction de
 * résolution de la promesse en cours.
 */

/**
 * État réactif unique de la boîte de confirmation.
 *
 * Les valeurs par défaut correspondent au cas le plus courant : une action
 * destructrice à confirmer (`tone: 'danger'`).
 */
export const confirmState = reactive({
  open: false,
  title: 'Confirmation',
  message: '',
  confirmLabel: 'Confirmer',
  cancelLabel: 'Annuler',
  tone: 'danger',
  _resolve: null,
})

/**
 * Ouvre la boîte de confirmation et attend la décision de l'utilisateur.
 *
 * @param {object} [options]
 * @param {string} [options.title] Titre de la boîte.
 * @param {string} [options.message] Corps du message.
 * @param {string} [options.confirmLabel] Libellé du bouton de validation.
 * @param {string} [options.cancelLabel] Libellé du bouton d'annulation.
 * @param {'danger'|'primary'|string} [options.tone] Style visuel.
 * @returns {Promise<boolean>} `true` si confirmé, `false` sinon.
 */
export function confirm(options = {}) {
  // Une demande précédente encore en attente est annulée : sans cela, sa
  // promesse ne serait jamais résolue et l'appelant resterait suspendu.
  if (confirmState._resolve) {
    confirmState._resolve(false)
    confirmState._resolve = null
  }

  // Réinitialise les valeurs par défaut, applique les options fournies, puis
  // force l'ouverture en dernier (un appelant ne peut pas la refermer).
  Object.assign(
    confirmState,
    {
      title: 'Confirmation',
      message: '',
      confirmLabel: 'Confirmer',
      cancelLabel: 'Annuler',
      tone: 'danger',
    },
    options,
    { open: true },
  )

  return new Promise((resolve) => {
    confirmState._resolve = resolve
  })
}

/**
 * Clôt la boîte et résout la promesse en cours.
 *
 * Idempotent : si aucune demande n'est en attente, seul l'état d'ouverture est
 * remis à `false` (utile pour une fermeture par Échap ou clic sur le fond).
 *
 * @param {boolean} value Décision de l'utilisateur.
 */
export function settleConfirm(value) {
  const resolve = confirmState._resolve
  // La référence est effacée avant l'appel : `resolve` peut déclencher du code
  // qui rouvrirait immédiatement une confirmation.
  confirmState._resolve = null
  confirmState.open = false

  if (resolve) {
    resolve(value)
  }
}
