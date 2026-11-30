import './bootstrap';
import { createApp } from 'vue'
import App from './App.vue'
import AppIcon from './components/AppIcon.vue'
import { initTooltips } from './tooltip'
import router from './router'
import { api, clearAuthSession } from './api'

/**
 * Point d'entrée du frontend Vue.
 *
 * Séquence de démarrage :
 *  1. `./bootstrap` expose Axios globalement (compatibilité avec le code
 *     historique) ;
 *  2. un intercepteur de réponse traite la perte de session ;
 *  3. l'application est montée avec le routeur, puis les infobulles sont
 *     initialisées.
 *
 * L'ordre importe : l'intercepteur doit être posé avant tout appel API, et
 * `initTooltips()` après le montage pour que le `MutationObserver` couvre les
 * nœuds créés par Vue.
 */

/*
 * Gestion centralisée de l'expiration de session.
 *
 * Toute réponse 401 vide le stockage local (token, utilisateur, rôle) puis
 * renvoie vers la connexion. Le test sur `currentRoute` évite une navigation
 * redondante — et une boucle — si l'utilisateur est déjà sur /login (par
 * exemple lorsqu'il soumet des identifiants erronés).
 *
 * L'erreur est propagée : les vues peuvent afficher leur propre message.
 */
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      clearAuthSession()

      if (router.currentRoute.value.path !== '/login') {
        router.push('/login')
      }
    }

    return Promise.reject(error)
  },
)

// `AppIcon` est enregistré globalement : les vues l'utilisent sans import.
createApp(App).component('AppIcon', AppIcon).use(router).mount('#app')
initTooltips()
