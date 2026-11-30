import { nextTick, onBeforeUnmount, watch } from 'vue'

/**
 * Accessibilité des boîtes de dialogue (modales).
 *
 * Regroupe les comportements attendus d'une modale :
 *  - focus initial dans la boîte, sur `[data-autofocus="true"]` en priorité ;
 *  - piège de focus : Tab et Maj+Tab bouclent à l'intérieur ;
 *  - fermeture par Échap, sans propager l'événement au reste de la page ;
 *  - verrouillage du défilement du document ;
 *  - restauration du focus sur l'élément déclencheur à la fermeture.
 *
 * Le tout est géré via un composable plutôt qu'un composant : chaque vue
 * garde la maîtrise de son balisage et de ses transitions, et le comportement
 * reste identique partout.
 *
 * Les modales peuvent être empilées (confirmation par-dessus un formulaire) :
 * une pile d'identifiants garantit que seule la plus récente répond au clavier.
 */

// Éléments susceptibles de recevoir le focus. Les éléments désactivés et les
// champs cachés sont exclus dès la sélection.
const FOCUSABLE_SELECTOR = [
  'a[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
].join(',')

// Pile des modales ouvertes (du plus ancien au plus récent) et compteur d'ids.
const dialogStack = []
let dialogId = 0

/*
 * Dernier élément ayant réellement reçu le focus avant l'ouverture.
 *
 * Pourquoi un écouteur global en plus de `document.activeElement` ? Au moment
 * où la modale s'active, le focus est souvent déjà passé sur `body` (clic sur
 * un bouton non focusable, fermeture d'un menu). Ce suivi permet de retrouver
 * le déclencheur et de lui rendre le focus à la fermeture.
 *
 * L'écouteur est posé en phase de capture pour observer le focus avant que les
 * composants ne l'interceptent.
 */
let lastFocusedElement = null
if (typeof document !== 'undefined') {
  document.addEventListener(
    'focusin',
    (event) => {
      // `body` n'est pas une cible utile : on conserve la dernière vraie cible.
      if (event.target && event.target !== document.body) {
        lastFocusedElement = event.target
      }
    },
    true,
  )
}

/**
 * Rend une modale accessible : focus initial, piège de focus, Échap,
 * verrouillage du scroll et restauration du focus au déclencheur.
 *
 * @param {import('vue').Ref<boolean>} isOpen État d'ouverture réactif.
 * @param {import('vue').Ref<HTMLElement|null>} dialogRef Référence à la racine
 *   de la modale (celle qui porte `role="dialog"`).
 * @param {() => void} [onClose] Callback appelé sur Échap ; c'est à l'appelant
 *   de repasser `isOpen` à `false`.
 */
export function useDialogA11y(isOpen, dialogRef, onClose) {
  // Identifiant unique de cette instance, utilisé dans la pile.
  const id = ++dialogId
  // Élément à re-focus à la fermeture, propre à cette instance.
  let previouslyFocused = null
  // Valeur d'`overflow` du body avant verrouillage (restaurée telle quelle).
  let previousOverflow = ''
  // Évite les doubles activations / désactivations.
  let active = false

  /**
   * Liste les éléments focusables visibles de la modale.
   *
   * Le filtre de visibilité (`offsetWidth`/`offsetHeight`) écarte les éléments
   * masqués par `display: none`, qui ne doivent pas recevoir le focus.
   *
   * @returns {HTMLElement[]}
   */
  function getFocusable() {
    const root = dialogRef.value

    if (!root) {
      return []
    }

    return Array.from(root.querySelectorAll(FOCUSABLE_SELECTOR)).filter((element) => {
      if (element.hasAttribute('disabled') || element.getAttribute('aria-hidden') === 'true') {
        return false
      }

      // Un élément de dimension nulle est invisible ; on tolère le cas de
      // l'élément déjà focalisé, qui peut être en cours de transition.
      return element.offsetWidth > 0 || element.offsetHeight > 0 || element === document.activeElement
    })
  }

  /**
   * Place le focus dans la modale.
   *
   * Priorité : élément marqué `data-autofocus`, sinon premier focusable,
   * sinon la modale elle-même (qui doit alors porter `tabindex="-1"`).
   * `preventScroll` évite un saut de page lors du focus.
   */
  function focusInitial() {
    const root = dialogRef.value

    if (!root) {
      return
    }

    const preferred = root.querySelector('[data-autofocus="true"]')
    const target = preferred || getFocusable()[0] || root

    if (typeof target.focus === 'function') {
      target.focus({ preventScroll: true })
    }
  }

  /**
   * Gère Échap et le piège de focus.
   *
   * Seule la modale au sommet de la pile réagit : une confirmation ouverte
   * par-dessus un formulaire capte le clavier sans que le formulaire réagisse.
   *
   * @param {KeyboardEvent} event
   */
  function handleKeydown(event) {
    if (!active || dialogStack[dialogStack.length - 1] !== id) {
      return
    }

    if (event.key === 'Escape') {
      // `stopPropagation` empêche un autre gestionnaire (menu, tiroir) de se
      // fermer en même temps.
      event.preventDefault()
      event.stopPropagation()
      onClose?.()
      return
    }

    if (event.key !== 'Tab') {
      return
    }

    const focusable = getFocusable()

    // Aucun élément focusable : le focus reste sur la modale.
    if (!focusable.length) {
      event.preventDefault()
      dialogRef.value?.focus?.({ preventScroll: true })
      return
    }

    const first = focusable[0]
    const last = focusable[focusable.length - 1]

    // Le focus s'est échappé (clic sur le fond, script) : on le ramène.
    if (!dialogRef.value?.contains(document.activeElement)) {
      event.preventDefault()
      ;(event.shiftKey ? last : first).focus()
      return
    }

    // Bouclage aux extrémités.
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault()
      last.focus()
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault()
      first.focus()
    }
  }

  /**
   * Active les comportements de la modale à l'ouverture.
   */
  function activate() {
    if (active) {
      return
    }

    active = true
    previouslyFocused = document.activeElement
    // Si le focus est déjà sur `body` (cas fréquent), on reprend le dernier
    // élément réellement focalisé, mémorisé par l'écouteur global.
    if (
      (previouslyFocused === document.body || !document.contains(previouslyFocused)) &&
      lastFocusedElement &&
      document.contains(lastFocusedElement)
    ) {
      previouslyFocused = lastFocusedElement
    }

    // Verrouille le défilement de l'arrière-plan en conservant la valeur
    // d'origine, qui peut ne pas être vide selon le contexte.
    previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    dialogStack.push(id)
    // Capture : l'événement est traité avant les gestionnaires des vues.
    document.addEventListener('keydown', handleKeydown, true)

    // Le focus ne peut être placé qu'après le rendu du contenu (transition,
    // `v-if`). Un second essai au frame suivant couvre les transitions CSS
    // qui retardent l'affichage effectif.
    nextTick(() => {
      focusInitial()

      requestAnimationFrame(() => {
        if (active && !dialogRef.value?.contains(document.activeElement)) {
          focusInitial()
        }
      })
    })
  }

  /**
   * Désactive les comportements à la fermeture et restaure l'état initial.
   */
  function deactivate() {
    if (!active) {
      return
    }

    active = false
    const index = dialogStack.lastIndexOf(id)

    if (index !== -1) {
      dialogStack.splice(index, 1)
    }

    document.removeEventListener('keydown', handleKeydown, true)
    document.body.style.overflow = previousOverflow

    // Rend le focus au déclencheur, s'il est toujours dans le document.
    if (previouslyFocused?.focus && document.contains(previouslyFocused)) {
      previouslyFocused.focus({ preventScroll: true })
    }

    previouslyFocused = null
  }

  /*
   * Réagit aux changements d'ouverture.
   *
   * `immediate: true` couvre le cas d'une modale montée déjà ouverte.
   * `flush: 'post'` garantit que le DOM est à jour avant de chercher les
   * éléments focusables.
   */
  watch(
    isOpen,
    (open) => {
      if (open) {
        activate()
      } else {
        deactivate()
      }
    },
    { immediate: true, flush: 'post' },
  )

  // Filet de sécurité : une modale démontée alors qu'elle est ouverte ne doit
  // pas laisser le body verrouillé ni un écouteur clavier orphelin.
  onBeforeUnmount(() => {
    deactivate()
  })
}
