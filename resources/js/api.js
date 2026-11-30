import axios from 'axios'

/**
 * Client HTTP de l'application et gestion de la session locale.
 *
 * Authentification par token Sanctum : le token est conservé dans
 * `localStorage`, jamais dans un cookie, et renvoyé dans l'en-tête
 * `Authorization: Bearer …` par un intercepteur de requête.
 *
 * Trois clés de stockage :
 *  - `token` : le jeton opaque ;
 *  - `user` : l'utilisateur sérialisé en JSON (nom, email, photo…) ;
 *  - `userRole` : le rôle, dupliqué hors du JSON pour un accès immédiat par
 *    le garde de navigation.
 *
 * Ce stockage est lisible par JavaScript : il ne doit contenir aucune donnée
 * sensible au-delà du token, dont la portée est limitée par son expiration
 * côté serveur.
 */

const tokenKey = 'token'
const userKey = 'user'
const roleKey = 'userRole'

// `baseURL: '/api'` : le frontend et l'API partagent la même origine, ce qui
// évite toute configuration CORS en développement comme en production.
export const api = axios.create({
  baseURL: '/api',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
})

/**
 * Retourne le token courant, ou `null` si l'utilisateur est déconnecté.
 */
export function getToken() {
  return localStorage.getItem(tokenKey)
}

/**
 * Retourne le rôle stocké (`parent` ou `superadmin`), ou `null`.
 */
export function getUserRole() {
  return localStorage.getItem(roleKey)
}

/**
 * Retourne l'utilisateur sérialisé, ou `null`.
 *
 * Le JSON est désérialisé à chaque appel : aucune référence partagée n'est
 * exposée, ce qui évite les mutations accidentelles du cache local.
 */
export function getStoredUser() {
  const raw = localStorage.getItem(userKey)
  return raw ? JSON.parse(raw) : null
}

/**
 * Enregistre une session complète après connexion ou inscription.
 *
 * Les trois clés sont écrites ensemble pour rester cohérentes : un token sans
 * rôle ferait échouer le garde de navigation.
 */
export function setAuthSession({ token, user, role }) {
  localStorage.setItem(tokenKey, token)
  localStorage.setItem(userKey, JSON.stringify(user))
  localStorage.setItem(roleKey, role)
}

/**
 * Efface la session locale (déconnexion, 401, expiration).
 */
export function clearAuthSession() {
  localStorage.removeItem(tokenKey)
  localStorage.removeItem(userKey)
  localStorage.removeItem(roleKey)
}

/**
 * Extrait un message d'erreur exploitable pour l'utilisateur.
 *
 * Ordre de priorité :
 *  1. 429 → message dédié à la limitation de débit (le corps de la réponse
 *     Laravel n'est pas toujours traduit) ;
 *  2. première erreur de validation Laravel (`errors.champ[0]`), la plus
 *     précise pour l'utilisateur ;
 *  3. message générique renvoyé par l'API ;
 *  4. libellé de repli fourni par l'appelant.
 *
 * @param {unknown} error Erreur Axios.
 * @param {string} fallback Message par défaut.
 * @returns {string}
 */
export function getApiErrorMessage(error, fallback = 'Une erreur est survenue.') {
  if (error?.response?.status === 429) {
    return 'Trop de tentatives. Veuillez patienter avant de réessayer.'
  }

  const data = error?.response?.data
  // `Object.values(...).flat()` aplatit le tableau de tableaux renvoyé par
  // Laravel (`{ email: ['…'], password: ['…'] }`).
  const firstValidationError = data?.errors ? Object.values(data.errors).flat()[0] : null

  return firstValidationError || data?.message || fallback
}

/*
 * Intercepteur de requête : ajoute le token et corrige le Content-Type des
 * envois de fichiers.
 */
api.interceptors.request.use((config) => {
  const token = getToken()

  if (token) {
    config.headers.Authorization = `Bearer ${token}`
  }

  // Laisser le navigateur définir le bon Content-Type (avec boundary) pour les fichiers.
  // Sinon, l'en-tête JSON par défaut empêcherait l'analyse du multipart.
  if (typeof FormData !== 'undefined' && config.data instanceof FormData) {
    // Selon la version d'Axios, `headers` est un objet simple ou une instance
    // d'`AxiosHeaders` : on couvre les deux API de suppression.
    if (typeof config.headers.delete === 'function') {
      config.headers.delete('Content-Type')
    } else {
      delete config.headers['Content-Type']
    }
  }

  return config
})

/*
 * Intercepteur de réponse (variante de sécurité).
 *
 * Doublon volontaire avec celui de `app.js` : ce module peut être importé
 * seul (tests, scripts) sans passer par le montage Vue. Le comportement est
 * identique, à ceci près que la redirection utilise ici `window.location`,
 * ce qui force un rechargement complet et purge l'état mémoire résiduel.
 *
 * Les pages d'authentification sont épargnées pour ne pas interrompre un
 * formulaire de connexion ou d'inscription en cours.
 */
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      clearAuthSession()

      if (!['/login', '/register'].includes(window.location.pathname)) {
        window.location.assign('/login')
      }
    }

    return Promise.reject(error)
  }
)
