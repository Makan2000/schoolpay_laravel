import { createRouter, createWebHistory } from 'vue-router'
import { getToken, getUserRole } from './api'

/*
 * Table de routage de l'application monopage.
 *
 * Le routeur est en mode « history » (URL propres, sans `#`). Chaque route
 * déclare ses métadonnées d'accès :
 *  - `guest: true` : réservée aux visiteurs, redirigée si déjà connecté ;
 *  - `requiresAuth: true` : exige un token Sanctum ;
 *  - `role` : rôle attendu (`parent` ou `superadmin`).
 *
 * Le contrôle réel reste côté serveur : ces métadonnées ne font qu'éviter
 * d'afficher un écran vide ou de charger une vue inaccessible. Un parent qui
 * forcerait l'URL verrait les appels API échouer en 403.
 */

/*
 * Chargement différé des pages.
 *
 * Seule la page demandée est téléchargée : auparavant, toutes les vues
 * (parents, superadmin, reçus) étaient incluses dans le bundle initial, ce qui
 * imposait de télécharger et d'analyser tout le code avant le premier écran.
 */
const Login = () => import('./views/Login.vue')
const Register = () => import('./views/Register.vue')
const ForgotPassword = () => import('./views/ForgotPassword.vue')
const ResetPassword = () => import('./views/ResetPassword.vue')
const EmailVerified = () => import('./views/EmailVerified.vue')
const ParentDashboard = () => import('./views/ParentDashboard.vue')
const SuperAdminDashboard = () => import('./views/SuperAdminDashboard.vue')
const SuperAdminStudents = () => import('./views/SuperAdminStudents.vue')
const SuperAdminFrais = () => import('./views/SuperAdminFrais.vue')
const SuperAdminFactures = () => import('./views/SuperAdminFactures.vue')
const SuperAdminRelances = () => import('./views/SuperAdminRelances.vue')
const SuperAdminReports = () => import('./views/SuperAdminReports.vue')
const SuperAdminJournal = () => import('./views/SuperAdminJournal.vue')
const ReceiptVerification = () => import('./views/ReceiptVerification.vue')
const ReceiptPublic = () => import('./views/ReceiptPublic.vue')
const ReceiptDirectory = () => import('./views/ReceiptDirectory.vue')
const ReceiptHeritage = () => import('./views/ReceiptHeritage.vue')
const AccountSettings = () => import('./views/AccountSettings.vue')

const routes = [
  // Racine : redirection vers la connexion, le garde décide ensuite.
  { path: '/', redirect: '/login' },

  // Pages d'authentification, réservées aux visiteurs non connectés.
  { path: '/login', name: 'login', component: Login, meta: { guest: true } },
  { path: '/register', name: 'register', component: Register, meta: { guest: true } },
  {
    path: '/forgot-password',
    name: 'forgot-password',
    component: ForgotPassword,
    meta: { guest: true },
  },

  // Le jeton de réinitialisation arrive en query string : la page n'est donc
  // pas marquée `guest`, un utilisateur connecté peut aussi y accéder.
  { path: '/reset-password', name: 'reset-password', component: ResetPassword },
  { path: '/email-verified', name: 'email-verified', component: EmailVerified },

  // Vérification publique d'un reçu : accessible sans authentification.
  {
    path: '/recus',
    name: 'receipt-verify',
    component: ReceiptVerification,
  },
  {
    path: '/recus/:code',
    name: 'receipt-public',
    component: ReceiptPublic,
  },

  // Espace parent.
  {
    path: '/parent',
    name: 'parent',
    component: ParentDashboard,
    meta: { requiresAuth: true, role: 'parent' },
  },
  // L'annuaire et la fiche de reçu sont partagés entre les deux rôles : la
  // prop `mode` adapte le périmètre des appels et l'affichage.
  {
    path: '/parent/recus',
    name: 'parent-receipts',
    component: ReceiptDirectory,
    props: { mode: 'parent' },
    meta: { requiresAuth: true, role: 'parent' },
  },
  {
    path: '/parent/recus/:code',
    name: 'parent-receipt',
    component: ReceiptHeritage,
    props: { mode: 'parent' },
    meta: { requiresAuth: true, role: 'parent' },
  },

  // Paramètres du compte (parent).
  {
    path: '/parent/parametres',
    name: 'parent-settings',
    component: AccountSettings,
    props: { mode: 'parent' },
    meta: { requiresAuth: true, role: 'parent' },
  },

  // Espace super administrateur.
  {
    path: '/superadmin',
    name: 'superadmin',
    component: SuperAdminDashboard,
    meta: { requiresAuth: true, role: 'superadmin' },
  },
  {
    path: '/superadmin/recus',
    name: 'superadmin-receipts',
    component: ReceiptDirectory,
    props: { mode: 'superadmin' },
    meta: { requiresAuth: true, role: 'superadmin' },
  },
  {
    path: '/superadmin/recus/:code',
    name: 'superadmin-receipt',
    component: ReceiptHeritage,
    props: { mode: 'superadmin' },
    meta: { requiresAuth: true, role: 'superadmin' },
  },
  {
    path: '/superadmin/eleves',
    name: 'superadmin-students',
    component: SuperAdminStudents,
    meta: { requiresAuth: true, role: 'superadmin' },
  },
  {
    path: '/superadmin/frais',
    name: 'superadmin-fees',
    component: SuperAdminFrais,
    meta: { requiresAuth: true, role: 'superadmin' },
  },
  {
    path: '/superadmin/factures',
    name: 'superadmin-invoices',
    component: SuperAdminFactures,
    meta: { requiresAuth: true, role: 'superadmin' },
  },
  {
    path: '/superadmin/relances',
    name: 'superadmin-reminders',
    component: SuperAdminRelances,
    meta: { requiresAuth: true, role: 'superadmin' },
  },
  {
    path: '/superadmin/rapports',
    name: 'superadmin-reports',
    component: SuperAdminReports,
    meta: { requiresAuth: true, role: 'superadmin' },
  },
  {
    path: '/superadmin/journal',
    name: 'superadmin-journal',
    component: SuperAdminJournal,
    meta: { requiresAuth: true, role: 'superadmin' },
  },
  // Paramètres du compte (super administrateur).
  {
    path: '/superadmin/parametres',
    name: 'superadmin-settings',
    component: AccountSettings,
    props: { mode: 'superadmin' },
    meta: { requiresAuth: true, role: 'superadmin' },
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

/*
 * Garde de navigation global.
 *
 * Trois règles, dans cet ordre :
 *  1. route protégée sans token → redirection vers /login ;
 *  2. route protégée avec un rôle différent → renvoi vers l'accueil du rôle
 *     réellement connecté (évite une boucle de redirection) ;
 *  3. route « invité » alors qu'un token existe → renvoi vers l'accueil du
 *     rôle, pour ne pas réafficher un formulaire de connexion inutile.
 *
 * Le rôle provient du stockage local, alimenté à la connexion. Il est
 * indicatif : l'autorisation définitive est prononcée par l'API.
 */
router.beforeEach((to, from, next) => {
  const token = getToken()
  const role = getUserRole()

  if (to.meta.requiresAuth && !token) {
    next('/login')
    return
  }

  if (to.meta.requiresAuth && to.meta.role && to.meta.role !== role) {
    next(role === 'superadmin' ? '/superadmin' : '/parent')
    return
  }

  if (to.meta.guest && token) {
    next(role === 'superadmin' ? '/superadmin' : '/parent')
    return
  }

  next()
})

export default router
