/**
 * Infobulles légères, sans dépendance externe.
 *
 * Un unique élément `.sp-tooltip` est créé au chargement puis déplacé et
 * rempli à la demande. Cette approche évite d'instancier un composant Vue par
 * bouton et garde le survol instantané, y compris sur du contenu injecté
 * dynamiquement.
 *
 * Sources de texte, par ordre de priorité : attribut `data-tooltip`, puis
 * `title` (supprimé au passage pour éviter l'infobulle native), puis
 * `aria-label`. Le libellé accessible reste ainsi la référence unique.
 *
 * Comportement :
 *  - affichage différé de 120 ms : un survol rapide ne déclenche rien ;
 *  - masquage différé de 60 ms : le déplacement de la souris entre le bouton
 *    et l'infobulle ne provoque pas de clignotement ;
 *  - positionnement au-dessus de la cible, basculé en dessous si l'espace
 *    manque, et borné horizontalement à la fenêtre.
 */

// Élément unique réutilisé pour toutes les infobulles.
const tooltip = document.createElement('div')
tooltip.className = 'sp-tooltip'
// `role="tooltip"` permet aux lecteurs d'écran de l'annoncer comme tel.
tooltip.setAttribute('role', 'tooltip')
document.body.appendChild(tooltip)

// Minuteurs d'affichage / masquage, annulés mutuellement pour éviter qu'un
// survol rapide ne laisse l'infobulle bloquée dans un état intermédiaire.
let showTimer = null
let hideTimer = null
// Dernière cible survolée ou focalisée ; sert de marqueur interne.
let activeTarget = null

/**
 * Copie le libellé de la cible dans `data-tooltip` et retire `title`.
 *
 * Idempotent : une cible déjà traitée n'est pas réécrite, ce qui préserve un
 * éventuel `data-tooltip` explicite différent de `title`/`aria-label`.
 *
 * @param {Element} target Élément porteur du libellé.
 */
function ensureData(target) {
  if (!target.hasAttribute('data-tooltip')) {
    const text = target.getAttribute('title') || target.getAttribute('aria-label')
    if (text) target.setAttribute('data-tooltip', text)
  }
  // Supprime l'infobulle native du navigateur, qui ferait doublon.
  if (target.hasAttribute('title')) target.removeAttribute('title')
}

/**
 * Place l'infobulle au-dessus de la cible, centrée, avec un repli en dessous
 * si le haut de la fenêtre est atteint, puis la contraint aux bords.
 *
 * Les dimensions sont lues après remplissage du texte : `getBoundingClientRect`
 * reflète donc la taille réelle du contenu.
 *
 * @param {Element} target Élément de référence.
 */
function position(target) {
  const rect = target.getBoundingClientRect()
  const tipRect = tooltip.getBoundingClientRect()
  const gap = 8
  let top = rect.top - tipRect.height - gap
  let left = rect.left + rect.width / 2 - tipRect.width / 2
  // Pas assez de place au-dessus : bascule sous la cible.
  if (top < 8) top = rect.bottom + gap
  // Garde une marge de 8 px sur les côtés.
  if (left < 8) left = 8
  if (left + tipRect.width > window.innerWidth - 8) left = window.innerWidth - tipRect.width - 8
  tooltip.style.top = `${top}px`
  tooltip.style.left = `${left}px`
}

/**
 * Programme l'affichage de l'infobulle de la cible.
 *
 * @param {Element} target Élément survolé ou focalisé.
 */
function show(target) {
  ensureData(target)
  const text = target.getAttribute('data-tooltip')
  // Cible sans libellé : rien à afficher.
  if (!text) return
  // Annule les minuteurs en cours : le dernier mouvement fait foi.
  if (showTimer) clearTimeout(showTimer)
  if (hideTimer) clearTimeout(hideTimer)
  showTimer = setTimeout(() => {
    tooltip.textContent = text
    tooltip.classList.add('is-visible')
    // Positionnement après insertion du texte, donc avec la bonne taille.
    position(target)
    activeTarget = target
  }, 120)
}

/**
 * Programme le masquage de l'infobulle.
 *
 * Le délai court permet de passer d'un bouton à l'autre sans clignotement.
 */
function hide() {
  if (showTimer) clearTimeout(showTimer)
  hideTimer = setTimeout(() => {
    tooltip.classList.remove('is-visible')
    activeTarget = null
  }, 60)
}

/**
 * Prépare tous les boutons-icônes descendants d'un nœud.
 *
 * Utilisé au démarrage sur `document` puis à chaque insertion dynamique. Note :
 * seuls les descendants sont traités, pas le nœud racine lui-même — un bouton
 * ajouté seul est donc couvert au premier survol par `ensureData`.
 *
 * @param {Node} rootNode Nœud racine à parcourir.
 */
function processTree(rootNode) {
  if (!rootNode || !rootNode.querySelectorAll) return
  rootNode.querySelectorAll('.icon-button').forEach(ensureData)
}

/**
 * Initialise les infobulles et les écouteurs globaux.
 *
 * À appeler une seule fois, après le montage de l'application. Les écouteurs
 * sont délégués au document : ils fonctionnent pour tout bouton présent ou
 * futur, sans avoir à les réattacher.
 */
export function initTooltips() {
  processTree(document)

  // Surveille les ajouts de nœuds (navigation, listes, modales) pour préparer
  // les nouveaux boutons sans attendre leur premier survol.
  const observer = new MutationObserver((mutations) => {
    for (const mutation of mutations) {
      for (const node of mutation.addedNodes) {
        // `nodeType === 1` = nœud élément (ignore les nœuds texte).
        if (node.nodeType === 1) processTree(node)
      }
    }
  })
  observer.observe(document.body, { childList: true, subtree: true })

  // Souris : `closest` remonte depuis l'élément réellement survolé (l'icône
  // SVG interne, par exemple) jusqu'au bouton.
  document.addEventListener('mouseover', (event) => {
    const target = event.target.closest?.('.icon-button')
    if (target) show(target)
  })
  document.addEventListener('mouseout', (event) => {
    const target = event.target.closest?.('.icon-button')
    // `relatedTarget` évite de masquer lors d'un déplacement interne au bouton.
    if (target && !target.contains(event.relatedTarget)) hide()
  })

  // Clavier : même comportement au focus, pour l'accessibilité.
  document.addEventListener('focusin', (event) => {
    const target = event.target.closest?.('.icon-button')
    if (target) show(target)
  })
  document.addEventListener('focusout', (event) => {
    const target = event.target.closest?.('.icon-button')
    if (target && !target.contains(event.relatedTarget)) hide()
  })
}
