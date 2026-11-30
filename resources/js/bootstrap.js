import axios from 'axios';

/**
 * Amorçage commun du frontend.
 *
 * Expose Axios sur `window` pour le code historique qui n'importe pas le
 * module, et fixe l'en-tête `X-Requested-With` par défaut. Cet en-tête est
 * attendu par Laravel pour identifier une requête AJAX et renvoyer du JSON
 * (notamment sur les erreurs 419/401) plutôt qu'une redirection HTML.
 *
 * Le client applicatif utilisé par les vues reste celui de `api.js`, qui
 * ajoute le token et gère la session.
 */

window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
