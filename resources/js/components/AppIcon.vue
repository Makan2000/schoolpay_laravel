<template>
  <!--
    Jeu d'icônes SVG de l'application, sans dépendance externe.

    Chaque icône est un tracé dessiné dans une grille de 24×24, en contour
    (`fill="none"`, `stroke="currentColor"`) : la couleur suit donc la couleur
    de texte du parent, ce qui simplifie les états hover/actif.

    `aria-hidden="true"` et `focusable="false"` sont volontaires : l'icône est
    décorative. Le libellé accessible doit être porté par le bouton parent
    (`aria-label` ou texte visible), jamais par le SVG. Cela évite qu'un
    lecteur d'écran annonce deux fois la même information.

    Icônes disponibles (prop `name`) :
      actions        : plus, x, pencil, trash, camera
      états          : check, check-circle, shield-check, smartphone-check,
                       smartphone
      saisie         : save, calendar-plus, calendar, banknote-plus, banknote
      personnes      : user-plus, user, school, users, graduation-cap
      documents      : receipt, printer, copy, download, file-plus, file-text
      échanges       : megaphone, send, key, mail, log-in, credit-card
      listes         : refresh, rotate-ccw, filter, eye, external-link
      navigation     : arrow-left, arrow-right, power, home, bar-chart,
                       clipboard-list, clock, inbox, settings
      divers         : loader (indicateur de chargement), cercle (repli)
      divers         : loader (indicateur de chargement), cercle (repli)

    Le rendu est conditionnel (`v-if`/`v-else-if`) plutôt qu'un registre
    d'objets : le template reste lisible et le compilateur élimine les branches
    inutilisées à l'exécution.
  -->
  <svg
    class="app-icon"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.8"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    focusable="false"
  >
    <!-- Actions courantes : créer, fermer, modifier, supprimer, photo. -->
    <template v-if="name === 'plus'">
      <path d="M12 5v14M5 12h14" />
    </template>
    <template v-else-if="name === 'x'">
      <path d="M18 6 6 18M6 6l12 12" />
    </template>
    <template v-else-if="name === 'pencil'">
      <path d="M12 20h9" />
      <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" />
    </template>
    <template v-else-if="name === 'trash'">
      <path d="M3 6h18" />
      <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
      <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
      <path d="M10 11v6M14 11v6" />
    </template>
    <template v-else-if="name === 'camera'">
      <path d="M4.5 7.5h2.8l1.4-2.2h6.6l1.4 2.2h2.8A1.5 1.5 0 0 1 21 9v9a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 18V9a1.5 1.5 0 0 1 1.5-1.5Z" />
      <circle cx="12" cy="13" r="3.2" />
    </template>

    <!-- États : validation, compte protégé, téléphone vérifié. -->
    <template v-else-if="name === 'check'">
      <path d="M20 6 9 17l-5-5" />
    </template>
    <template v-else-if="name === 'check-circle'">
      <circle cx="12" cy="12" r="9" />
      <path d="m8.5 12.5 2.5 2.5 4.5-5" />
    </template>
    <template v-else-if="name === 'shield-check'">
      <path d="M12 3 5 6v5c0 4.4 2.8 7.8 7 10 4.2-2.2 7-5.6 7-10V6l-7-3Z" />
      <path d="m9 12 2 2 4-4" />
    </template>
    <template v-else-if="name === 'smartphone-check'">
      <rect x="7" y="2.5" width="10" height="19" rx="2.6" />
      <path d="M10.5 5.2h3" />
      <path d="m9.5 13 1.8 1.8 3.4-3.4" />
    </template>
    <template v-else-if="name === 'smartphone'">
      <rect x="7" y="2.5" width="10" height="19" rx="2.6" />
      <path d="M10.5 5.2h3" />
    </template>

    <!-- Saisie et gestion : enregistrer, planifier, montants. -->
    <template v-else-if="name === 'save'">
      <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z" />
      <path d="M17 21v-8H7v8" />
      <path d="M7 3v5h8" />
    </template>
    <template v-else-if="name === 'calendar-plus'">
      <rect x="3" y="4.5" width="18" height="16" rx="2" />
      <path d="M16 2.5v4M8 2.5v4M3 9.5h18M12 13v5M9.5 15.5h5" />
    </template>
    <template v-else-if="name === 'calendar'">
      <rect x="3" y="4.5" width="18" height="16" rx="2" />
      <path d="M16 2.5v4M8 2.5v4M3 9.5h18" />
    </template>
    <template v-else-if="name === 'banknote-plus'">
      <rect x="2.5" y="7" width="14" height="11" rx="2" />
      <circle cx="8" cy="12.5" r="2" />
      <path d="M19 8v7M15.5 11.5h7" />
    </template>
    <template v-else-if="name === 'banknote'">
      <rect x="2.5" y="6" width="19" height="12" rx="2" />
      <circle cx="12" cy="12" r="2.5" />
      <path d="M6 12h.01M18 12h.01" />
    </template>

    <!-- Personnes et établissements. -->
    <template v-else-if="name === 'user-plus'">
      <circle cx="9" cy="8" r="3.5" />
      <path d="M2.5 20c.5-3.6 3-5.6 6.5-5.6s6 2 6.5 5.6" />
      <path d="M19 8v6M16 11h6" />
    </template>
    <template v-else-if="name === 'user'">
      <circle cx="12" cy="8" r="3.5" />
      <path d="M5 20c.5-3.5 3-5.5 7-5.5s6.5 2 7 5.5" />
    </template>
    <template v-else-if="name === 'school'">
      <path d="M3 21h18" />
      <path d="M5 21V8l7-5 7 5v13" />
      <path d="M9.5 21v-6h5v6" />
      <path d="M9 11h.01M15 11h.01" />
    </template>
    <template v-else-if="name === 'users'">
      <circle cx="9" cy="8" r="3" />
      <path d="M2.5 20c.5-3.4 2.7-5.2 6.5-5.2s6 1.8 6.5 5.2" />
      <path d="M16 5a3 3 0 0 1 0 6" />
      <path d="M17.5 14.5c2 .5 3.2 2.2 3.5 5.5" />
    </template>
    <template v-else-if="name === 'graduation-cap'">
      <path d="M2.75 9.25 12 4.5l9.25 4.75L12 14 2.75 9.25Z" />
      <path d="M6.75 11.3v4.2c0 1.7 2.35 3.1 5.25 3.1s5.25-1.4 5.25-3.1v-4.2" />
      <path d="M21.25 9.25v5.5" />
    </template>

    <!-- Documents, reçus et exports. -->
    <template v-else-if="name === 'receipt'">
      <path d="M6 3h12a1 1 0 0 1 1 1v17l-3-2-2 2-2-2-2 2-2-2-3 2V4a1 1 0 0 1 1-1Z" />
      <path d="M9 8h6M9 12h6M9 16h4" />
    </template>
    <template v-else-if="name === 'printer'">
      <path d="M6 9V3h12v6" />
      <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" />
      <rect x="6" y="14" width="12" height="7" />
    </template>
    <template v-else-if="name === 'copy'">
      <rect x="9" y="9" width="11" height="11" rx="2" />
      <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
    </template>
    <template v-else-if="name === 'download'">
      <path d="M12 3v12" />
      <path d="m7 10 5 5 5-5" />
      <path d="M5 21h14" />
    </template>
    <template v-else-if="name === 'file-plus'">
      <path d="M6 3h8l5 5v13H6Z" />
      <path d="M14 3v5h5" />
      <path d="M12 12v6M9 15h6" />
    </template>
    <template v-else-if="name === 'file-text'">
      <path d="M6 3h8l5 5v13H6Z" />
      <path d="M14 3v5h5" />
      <path d="M9 11h6M9 14.5h6M9 18h4" />
    </template>

    <!-- Communication et paiement. -->
    <template v-else-if="name === 'megaphone'">
      <path d="M3 11v2a1 1 0 0 0 1 1h2l4 3V7L6 10H4a1 1 0 0 0-1 1Z" />
      <path d="M14 8.5a4 4 0 0 1 0 7" />
      <path d="M17.5 5.5a8 8 0 0 1 0 13" />
    </template>
    <template v-else-if="name === 'send'">
      <path d="M20.5 3.5 3.5 10.5l6.7 2.4 2.4 6.7 7.9-16.1Z" />
      <path d="m10.2 12.9 4.3-4.3" />
    </template>
    <template v-else-if="name === 'key'">
      <circle cx="8" cy="15" r="4" />
      <path d="M10.8 12.2 21 2" />
      <path d="m17 6 3 3M14 9l3 3" />
    </template>
    <template v-else-if="name === 'mail'">
      <rect x="2.5" y="5" width="19" height="14" rx="2" />
      <path d="m3 6 9 7 9-7" />
    </template>
    <template v-else-if="name === 'log-in'">
      <path d="M10 17l5-5-5-5" />
      <path d="M15 12H3" />
      <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
    </template>
    <template v-else-if="name === 'credit-card'">
      <rect x="2.5" y="5" width="19" height="14" rx="2" />
      <path d="M2.5 10h19" />
      <path d="M6 15h4" />
    </template>

    <!-- Contrôles de liste : actualiser, réinitialiser, filtrer, voir, ouvrir. -->
    <template v-else-if="name === 'refresh'">
      <path d="M21 12a9 9 0 1 1-3-6.7" />
      <path d="M21 4v5h-5" />
    </template>
    <template v-else-if="name === 'rotate-ccw'">
      <path d="M3 12a9 9 0 1 0 3-6.7" />
      <path d="M3 4v5h5" />
    </template>
    <template v-else-if="name === 'filter'">
      <path d="M3 5h18l-7 8v6l-4 2v-8L3 5Z" />
    </template>
    <template v-else-if="name === 'eye'">
      <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" />
      <circle cx="12" cy="12" r="2.8" />
    </template>
    <template v-else-if="name === 'external-link'">
      <path d="M14 3h7v7" />
      <path d="M10 14 21 3" />
      <path d="M21 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5" />
    </template>

    <!-- Navigation et tableau de bord. -->
    <template v-else-if="name === 'arrow-left'">
      <path d="M19 12H5" />
      <path d="m12 19-7-7 7-7" />
    </template>
    <template v-else-if="name === 'arrow-right'">
      <path d="M5 12h14" />
      <path d="m12 5 7 7-7 7" />
    </template>
    <template v-else-if="name === 'power'">
      <path d="M12 2v10" />
      <path d="M18.4 6.6a9 9 0 1 1-12.8 0" />
    </template>
    <template v-else-if="name === 'home'">
      <path d="M3 11.5 12 4l9 7.5" />
      <path d="M5.5 10v10h13V10" />
      <path d="M9.5 20v-5h5v5" />
    </template>
    <template v-else-if="name === 'bar-chart'">
      <path d="M4 20h16" />
      <path d="M7 20v-6M12 20V8M17 20v-9" />
    </template>
    <template v-else-if="name === 'clipboard-list'">
      <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" />
      <rect x="9" y="3" width="6" height="4" rx="1" />
      <path d="M9 12h6M9 16h4" />
    </template>
    <template v-else-if="name === 'clock'">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" />
    </template>
    <template v-else-if="name === 'inbox'">
      <path d="M22 12h-6l-2 3h-4l-2-3H2" />
      <path d="M5.5 5h13l3.5 7v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6L5.5 5Z" />
    </template>

    <template v-else-if="name === 'settings'">
  <circle cx="12" cy="12" r="3" />
  <path d="M19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.7 1.7 0 0 0-1.87-.34 1.7 1.7 0 0 0-1 1.55V21a2 2 0 1 1-4 0v-.09a1.7 1.7 0 0 0-1.1-1.55 1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.55-1H3a2 2 0 1 1 0-4h.09A1.7 1.7 0 0 0 4.6 8.9a1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.55V3a2 2 0 1 1 4 0v.09a1.7 1.7 0 0 0 1 1.55 1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.7 1.7 0 0 0 19.4 9c.1.35.4.65.75.8H21a2 2 0 1 1 0 4h-.09a1.7 1.7 0 0 0-1.51 1.2Z" />
</template>

<!-- Indicateur de chargement : arc ouvert, animé en CSS par le parent. -->
    <template v-else-if="name === 'loader'">
      <path d="M12 3a9 9 0 1 0 9 9" />
    </template>

    <!-- Repli : un simple cercle, pour qu'un nom inconnu reste visible. -->
    <template v-else>
      <circle cx="12" cy="12" r="3" />
    </template>
  </svg>
</template>

<script setup>
/**
 * Icône SVG nommée.
 *
 * Le composant est enregistré globalement dans `app.js` : les vues l'utilisent
 * via `<AppIcon name="…" />` sans import.
 *
 * Toutes les icônes partagent la même grille et la même épaisseur de trait,
 * ce qui garantit un alignement optique cohérent dans les boutons et les
 * listes.
 */
defineProps({
  /**
   * Nom de l'icône. Une valeur inconnue affiche le cercle de repli.
   */
  name: {
    type: String,
    default: 'circle',
  },
})
</script>
