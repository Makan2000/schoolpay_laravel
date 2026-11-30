<template>
  <!--
    Racine de l'application : la vue active du routeur, plus la boîte de
    dialogue de confirmation montée une seule fois.

    `ConfirmDialog` vit hors du `router-view` pour survivre aux changements de
    page : une confirmation en cours n'est pas détruite par une navigation.
  -->
  <router-view />
  <ConfirmDialog />
</template>

<script setup>
// Boîte de confirmation globale, pilotée par le composable `useConfirm`.
import ConfirmDialog from './components/ConfirmDialog.vue'
</script>
