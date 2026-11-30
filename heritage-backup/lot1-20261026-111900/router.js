import { createRouter, createWebHistory } from 'vue-router'
import { getToken, getUserRole } from './api'
import Login from './views/Login.vue'
import Register from './views/Register.vue'
import ForgotPassword from './views/ForgotPassword.vue'
import ResetPassword from './views/ResetPassword.vue'
import EmailVerified from './views/EmailVerified.vue'
import ParentDashboard from './views/ParentDashboard.vue'
import SuperAdminDashboard from './views/SuperAdminDashboard.vue'
import SuperAdminStudents from './views/SuperAdminStudents.vue'
import SuperAdminFrais from './views/SuperAdminFrais.vue'
import SuperAdminFactures from './views/SuperAdminFactures.vue'
import SuperAdminRelances from './views/SuperAdminRelances.vue'
import SuperAdminReports from './views/SuperAdminReports.vue'
import SuperAdminJournal from './views/SuperAdminJournal.vue'
import ReceiptVerification from './views/ReceiptVerification.vue'
import ReceiptPublic from './views/ReceiptPublic.vue'
import ReceiptDirectory from './views/ReceiptDirectory.vue'
import ReceiptHeritage from './views/ReceiptHeritage.vue'

const routes = [
  { path: '/', redirect: '/login' },
  { path: '/login', name: 'login', component: Login, meta: { guest: true } },
  { path: '/register', name: 'register', component: Register, meta: { guest: true } },
  {
    path: '/forgot-password',
    name: 'forgot-password',
    component: ForgotPassword,
    meta: { guest: true },
  },
  { path: '/reset-password', name: 'reset-password', component: ResetPassword },
  { path: '/email-verified', name: 'email-verified', component: EmailVerified },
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
  {
    path: '/parent',
    name: 'parent',
    component: ParentDashboard,
    meta: { requiresAuth: true, role: 'parent' },
  },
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
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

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
