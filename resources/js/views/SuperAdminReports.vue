<template>
  <!--
    Rapports de paiement (super administrateur).

    Page en lecture seule : elle agrège les paiements selon les filtres et
    propose un export CSV qui reprend exactement le même périmètre. Aucune
    donnée n'est modifiable ici.

    Trois blocs : le résumé chiffré, le détail paginé des transactions, puis
    deux répartitions (par école et par classe) calculées côté serveur.
  -->
  <div class="reports-shell">
    <!-- Fond décoratif : grille estompée, sans interaction. -->
    <div class="reports-backdrop"></div>

    <!-- Barre de navigation de l'espace administrateur. -->
    <DashboardAppBar
      :user="user"
      status="Administrateur connecté"
      home-path="/superadmin"
      @logout="logout"
    />

    <!-- En-tête : retour au tableau de bord et export CSV. -->
    <header class="hero-card">
      <div>
        <p class="eyebrow">RAPPORTS ADMINISTRATEUR</p>
        <h1>Rapports de paiement</h1>
        <p class="hero-copy">
          Analysez les encaissements par école, classe, statut et période. Les données restent en
          lecture seule et l'export CSV reprend exactement les filtres appliqués.
        </p>
      </div>

      <div class="hero-actions">
        <button type="button" class="secondary-button icon-button" @click="router.push('/superadmin')" title="Retour au dashboard" aria-label="Retour au dashboard">
          <AppIcon name="arrow-left" />
          <span class="btn-label">Retour au dashboard</span>
        </button>
        <button type="button" class="primary-button icon-button" :disabled="exporting" @click="exportReport" title="Exporter en CSV" aria-label="Exporter en CSV">
          <AppIcon v-if="exporting" name="loader" class="is-spinning" />
          <AppIcon v-else name="download" />
          <span class="btn-label">{{ exporting ? 'Préparation de l’export...' : 'Exporter en CSV' }}</span>
        </button>
      </div>
    </header>

    <!-- Bandeau de retour (succès ou erreur). -->
    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]">
      {{ feedback.message }}
    </p>

    <!--
      Filtres du rapport. Le changement d'école réinitialise la classe si elle
      n'appartient pas à la nouvelle école (`onEcoleChange`).
    -->
    <section class="panel filter-panel" aria-labelledby="report-filters-title">
      <div class="panel-head">
        <div>
          <p class="mini-label">FILTRES</p>
          <h2 id="report-filters-title">Périmètre du rapport</h2>
        </div>
        <span class="chip">{{ resume.nombre_paiements }} paiement(s)</span>
      </div>

      <form class="filters-grid" @submit.prevent="loadReport(1)">
        <label class="field-group">
          <span>École</span>
          <select v-model="filters.ecole_id" @change="onEcoleChange">
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
        </label>

        <!-- Le select de classe est restreint aux classes de l'école choisie. -->
        <label class="field-group">
          <span>Classe</span>
          <select v-model="filters.classe_id">
            <option value="">Toutes les classes</option>
            <option v-for="classe in availableClasses" :key="classe.id" :value="String(classe.id)">
              {{ classeLabel(classe) }}
            </option>
          </select>
        </label>

        <label class="field-group">
          <span>Statut</span>
          <select v-model="filters.statut">
            <option value="">Tous les statuts</option>
            <option value="valide">Validé</option>
            <option value="en_attente">En attente</option>
            <option value="echoue">Échoué</option>
          </select>
        </label>

        <label class="field-group">
          <span>Date de début</span>
          <input v-model="filters.date_debut" type="date" />
        </label>

        <label class="field-group">
          <span>Date de fin</span>
          <input v-model="filters.date_fin" type="date" />
        </label>

        <div class="filter-actions">
          <button type="submit" class="primary-button icon-button" :disabled="loading" title="Actualiser" aria-label="Actualiser">
            <AppIcon v-if="loading" name="loader" class="is-spinning" />
            <AppIcon v-else name="refresh" />
            <span class="btn-label">{{ loading ? 'Chargement...' : 'Actualiser' }}</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="resetFilters" title="Réinitialiser" aria-label="Réinitialiser">
            <AppIcon name="rotate-ccw" />
            <span class="btn-label">Réinitialiser</span>
          </button>
        </div>
      </form>

      <p class="inline-hint">
        Les dates correspondent à la date de paiement. Pour un paiement sans date de paiement,
        la date d'enregistrement est utilisée.
      </p>
    </section>

    <!-- Résumé global du périmètre filtré, tous statuts confondus. -->
    <section class="stats-grid" aria-label="Résumé des paiements filtrés">
      <article class="stat-card teal">
        <span class="stat-label">Paiements</span>
        <strong>{{ resume.nombre_paiements }}</strong>
        <p>Transactions correspondant aux filtres</p>
      </article>

      <article class="stat-card blue">
        <span class="stat-label">Montant total</span>
        <strong>{{ formatCurrency(resume.montant_total) }}</strong>
        <p>Tous les statuts</p>
      </article>

      <article class="stat-card gold">
        <span class="stat-label">Montant validé</span>
        <strong>{{ formatCurrency(resume.montant_valide) }}</strong>
        <p>Paiements confirmés</p>
      </article>

      <article class="stat-card dark">
        <span class="stat-label">En attente</span>
        <strong>{{ formatCurrency(resume.montant_en_attente) }}</strong>
        <p>Paiements à confirmer</p>
      </article>
    </section>

    <!--
      Corps du rapport : détail paginé à gauche, répartitions empilées à
      droite. La grille passe à une colonne sous 1180 px.
    -->
    <section class="reports-grid">
      <!-- Détail des transactions, avec pagination serveur. -->
      <article class="panel details-panel" aria-labelledby="report-details-title">
        <div class="panel-head">
          <div>
            <p class="mini-label">DÉTAIL</p>
            <h2 id="report-details-title">Paiements filtrés</h2>
          </div>
          <span class="chip">{{ report?.paiements?.total ?? 0 }}</span>
        </div>

        <!-- Le premier chargement n'a pas encore de rapport : message dédié. -->
        <p v-if="loading && !report" class="empty-state">Chargement du rapport...</p>

        <div v-else-if="paiements.length" class="table-shell">
          <table>
            <caption class="visually-hidden">
              Liste détaillée des paiements correspondant aux filtres du rapport
            </caption>
            <thead>
              <tr>
                <th>Date</th>
                <th>Référence</th>
                <th>Élève</th>
                <th>École</th>
                <th>Classe</th>
                <th>Statut</th>
                <th>Montant</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="paiement in paiements" :key="paiement.id">
                <td>{{ formatDate(paiement.date_paiement || paiement.created_at) }}</td>
                <!-- Référence technique : monospace pour rester lisible. -->
                <td class="reference-cell">{{ paiement.reference_transaction }}</td>
                <td>{{ formatEleve(paiement.eleve) }}</td>
                <td>{{ paiement.ecole?.nom || '—' }}</td>
                <td>{{ paiement.classe?.nom || '—' }}</td>
                <td>
                  <span :class="['status-chip', paiement.statut]">
                    {{ statusLabel(paiement.statut) }}
                  </span>
                </td>
                <td class="amount-cell">{{ formatCurrency(paiement.montant) }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <p v-else class="empty-state">Aucun paiement ne correspond à ces filtres.</p>

        <!-- Pagination du détail uniquement : les répartitions sont globales. -->
        <div
          v-if="report?.paiements && report.paiements.last_page > 1"
          class="pagination"
          aria-label="Pagination des paiements"
        >
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loading || report.paiements.current_page <= 1"
            @click="loadReport(report.paiements.current_page - 1)"
            title="Précédent" aria-label="Précédent">
            <AppIcon name="arrow-left" />
            <span class="btn-label">Précédent</span>
          </button>
          <span>
            Page {{ report.paiements.current_page }} sur {{ report.paiements.last_page }}
          </span>
          <button
            type="button"
            class="ghost-button icon-button"
            :disabled="loading || report.paiements.current_page >= report.paiements.last_page"
            @click="loadReport(report.paiements.current_page + 1)"
            title="Suivant" aria-label="Suivant">
            <AppIcon name="arrow-right" />
            <span class="btn-label">Suivant</span>
          </button>
        </div>
      </article>

      <!-- Colonne latérale : deux répartitions indépendantes. -->
      <div class="side-stack">
        <!-- Répartition par école : montant et nombre de paiements. -->
        <article class="panel" aria-labelledby="report-schools-title">
          <div class="panel-head">
            <div>
              <p class="mini-label">RÉPARTITION</p>
              <h2 id="report-schools-title">Par école</h2>
            </div>
          </div>

          <div v-if="parEcole.length" class="breakdown-list">
            <div v-for="item in parEcole" :key="item.ecole_id" class="breakdown-row">
              <div>
                <strong>{{ item.ecole }}</strong>
                <p>{{ item.nombre_paiements }} paiement(s)</p>
              </div>
              <span>{{ formatCurrency(item.montant_total) }}</span>
            </div>
          </div>

          <p v-else class="empty-state">Aucune école à afficher.</p>
        </article>

        <!-- Répartition par classe : le nom de l'école lève l'ambiguïté. -->
        <article class="panel" aria-labelledby="report-classes-title">
          <div class="panel-head">
            <div>
              <p class="mini-label">RÉPARTITION</p>
              <h2 id="report-classes-title">Par classe</h2>
            </div>
          </div>

          <div v-if="parClasse.length" class="breakdown-list">
            <div v-for="item in parClasse" :key="item.classe_id" class="breakdown-row">
              <div>
                <strong>{{ item.classe }}</strong>
                <p>{{ item.ecole }} · {{ item.nombre_paiements }} paiement(s)</p>
              </div>
              <span>{{ formatCurrency(item.montant_total) }}</span>
            </div>
          </div>

          <p v-else class="empty-state">Aucune classe à afficher.</p>
        </article>
      </div>
    </section>
  </div>
</template>

<script setup>
/**
 * Rapports de paiement (super administrateur).
 *
 * Toute l'agrégation est faite par l'API : la vue stocke la réponse brute dans
 * `report` et en dérive des computeds. Un changement de filtre déclenche un
 * rechargement complet, ce qui garantit que le tableau, le résumé et les
 * répartitions restent cohérents entre eux.
 *
 * L'export CSV est un téléchargement de blob : la requête réutilise les mêmes
 * paramètres que l'affichage, et le nom de fichier est daté du jour.
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, clearAuthSession, getStoredUser } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'

const router = useRouter()
// Utilisateur stocké localement, pour la barre de navigation.
const user = ref(getStoredUser())
// Référentiels pour les selects.
const ecoles = ref([])
const classes = ref([])
// Réponse complète du rapport : resume, paiements paginés, répartitions.
const report = ref(null)
const loading = ref(false)
const exporting = ref(false)
// Bandeau de retour : succès ou erreur.
const feedback = reactive({
  message: '',
  type: 'success',
})

// Filtres du rapport ; une valeur vide signifie « pas de filtre ».
const filters = reactive({
  ecole_id: '',
  classe_id: '',
  statut: '',
  date_debut: '',
  date_fin: '',
})

// Résumé avec repli à zéro tant qu'aucun rapport n'est chargé.
const resume = computed(() => report.value?.resume || {
  nombre_paiements: 0,
  montant_total: 0,
  montant_valide: 0,
  montant_en_attente: 0,
  montant_echoue: 0,
})

// Vues dérivées de la réponse, avec tableaux vides par défaut.
const paiements = computed(() => report.value?.paiements?.data || [])
const parEcole = computed(() => report.value?.par_ecole || [])
const parClasse = computed(() => report.value?.par_classe || [])

/*
 * Classes proposées dans le select : toutes si aucune école n'est choisie,
 * sinon uniquement celles de l'école (comparaison en chaîne, les ids pouvant
 * être des nombres ou des chaînes selon la source).
 */
const availableClasses = computed(() => {
  if (!filters.ecole_id) {
    return classes.value
  }

  return classes.value.filter(
    (classe) => String(classe.ecole_id) === String(filters.ecole_id),
  )
})

/**
 * Met à jour le bandeau de retour.
 *
 * @param {string} message
 * @param {'success'|'error'} [type]
 */
function setFeedback(message, type = 'success') {
  feedback.message = message
  feedback.type = type
}

/**
 * Extrait un message d'erreur lisible d'une réponse JSON.
 *
 * Contrairement à `getApiErrorMessage`, toutes les erreurs de validation sont
 * concaténées : sur un rapport, plusieurs filtres peuvent être invalides en
 * même temps et l'utilisateur doit toutes les connaître.
 *
 * @param {unknown} err
 * @param {string} fallback
 * @returns {string}
 */
function extractError(err, fallback) {
  const validationErrors = err.response?.data?.errors
  return validationErrors
    ? Object.values(validationErrors).flat().join(' ')
    : err.response?.data?.message || fallback
}

/**
 * Extrait un message d'erreur d'un export dont la réponse est un blob.
 *
 * Avec `responseType: 'blob'`, Axios ne désérialise pas le JSON d'erreur : il
 * faut relire le contenu du blob pour récupérer `message` ou `errors`.
 *
 * @param {unknown} err
 * @param {string} fallback
 * @returns {Promise<string>}
 */
async function extractExportError(err, fallback) {
  const data = err.response?.data

  if (data instanceof Blob) {
    try {
      const parsed = JSON.parse(await data.text())
      const validationErrors = parsed.errors

      if (validationErrors) {
        return Object.values(validationErrors).flat().join(' ')
      }

      if (parsed.message) {
        return parsed.message
      }
    } catch {
      // Le serveur n'a pas renvoyé un JSON exploitable.
    }
  }

  return extractError(err, fallback)
}

/**
 * Réinitialise la classe si elle n'appartient pas à l'école sélectionnée.
 *
 * Évite un filtre incohérent (école A + classe de l'école B) qui renverrait
 * systématiquement un résultat vide.
 */
function onEcoleChange() {
  if (!filters.ecole_id || !filters.classe_id) {
    return
  }

  const classe = classes.value.find(
    (item) => String(item.id) === String(filters.classe_id),
  )

  if (!classe || String(classe.ecole_id) !== String(filters.ecole_id)) {
    filters.classe_id = ''
  }
}

/**
 * Libellé d'une classe dans le select.
 *
 * Le nom de l'école n'est ajouté que lorsque toutes les écoles sont affichées :
 * sinon il serait redondant et alourdirait la liste.
 *
 * @param {object} classe
 * @returns {string}
 */
function classeLabel(classe) {
  if (filters.ecole_id) {
    return classe.nom
  }

  return `${classe.nom} · ${classe.ecole?.nom || 'École inconnue'}`
}

/**
 * Convertit les filtres en paramètres de requête.
 *
 * Les valeurs vides deviennent `undefined` : Axios les omet de l'URL, ce qui
 * évite d'envoyer `?statut=` et de déclencher une validation inutile.
 *
 * @returns {object}
 */
function buildFilterParams() {
  return {
    ecole_id: filters.ecole_id || undefined,
    classe_id: filters.classe_id || undefined,
    statut: filters.statut || undefined,
    date_debut: filters.date_debut || undefined,
    date_fin: filters.date_fin || undefined,
  }
}

/**
 * Charge les écoles et les classes en parallèle.
 *
 * Les deux appels sont indépendants : `Promise.all` réduit la latence totale
 * au plus lent des deux.
 */
async function loadReferenceData() {
  const [ecolesResponse, classesResponse] = await Promise.all([
    api.get('/superadmin/ecoles'),
    api.get('/superadmin/classes'),
  ])

  ecoles.value = ecolesResponse.data
  classes.value = classesResponse.data
}

/**
 * Charge une page du rapport.
 *
 * En cas d'erreur, le rapport précédent est conservé : l'utilisateur garde un
 * contexte à l'écran et peut corriger son filtre sans repartir de zéro.
 *
 * @param {number} [page=1]
 */
async function loadReport(page = 1) {
  loading.value = true
  setFeedback('')

  try {
    const { data } = await api.get('/superadmin/rapports/paiements', {
      params: {
        ...buildFilterParams(),
        page,
        per_page: 25,
      },
    })

    report.value = data
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de charger le rapport.'), 'error')
  } finally {
    loading.value = false
  }
}

/**
 * Télécharge l'export CSV du périmètre courant.
 *
 * Le fichier est reçu en blob, converti en URL temporaire, puis téléchargé via
 * un lien synthétique. L'URL est révoquée après un court délai pour laisser au
 * navigateur le temps de démarrer le téléchargement.
 */
async function exportReport() {
  exporting.value = true
  setFeedback('')

  try {
    const response = await api.get('/superadmin/rapports/paiements/export', {
      params: buildFilterParams(),
      responseType: 'blob',
    })

    const blob = response.data instanceof Blob ? response.data : new Blob([response.data])
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')

    link.href = url
    link.download = `rapport-paiements-${new Date().toISOString().slice(0, 10)}.csv`
    document.body.appendChild(link)
    link.click()
    link.remove()
    window.setTimeout(() => URL.revokeObjectURL(url), 1000)

    setFeedback('Export CSV généré avec succès.')
  } catch (err) {
    setFeedback(
      await extractExportError(err, "Impossible d'exporter le rapport."),
      'error',
    )
  } finally {
    exporting.value = false
  }
}

/**
 * Réinitialise les filtres et recharge la première page.
 */
function resetFilters() {
  filters.ecole_id = ''
  filters.classe_id = ''
  filters.statut = ''
  filters.date_debut = ''
  filters.date_fin = ''
  loadReport(1)
}

/**
 * Formate une date ISO en date et heure courtes françaises.
 *
 * @param {string|null} value
 * @returns {string} Tiret si la date est absente ou invalide.
 */
function formatDate(value) {
  if (!value) {
    return '—'
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) {
    return '—'
  }

  return date.toLocaleString('fr-FR', {
    dateStyle: 'short',
    timeStyle: 'short',
  })
}

/**
 * Compose le nom complet d'un élève à partir de ses relations.
 *
 * @param {object|null} eleve
 * @returns {string}
 */
function formatEleve(eleve) {
  if (!eleve) {
    return '—'
  }

  return [eleve.nom, eleve.prenom].filter(Boolean).join(' ') || '—'
}

/**
 * Traduit un statut de paiement en libellé français.
 *
 * @param {string} statut
 * @returns {string} Le statut brut s'il est inconnu.
 */
function statusLabel(statut) {
  return {
    valide: 'Validé',
    en_attente: 'En attente',
    echoue: 'Échoué',
  }[statut] || statut
}

/**
 * Formate un montant en francs CFA, sans décimales.
 *
 * @param {number|string} value
 * @returns {string}
 */
function formatCurrency(value) {
  return new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: 'XOF',
    maximumFractionDigits: 0,
  }).format(Number(value || 0))
}

/**
 * Déconnecte l'utilisateur et purge la session locale.
 */
async function logout() {
  try {
    await api.post('/logout')
  } catch {
    // Session déjà expirée.
  } finally {
    clearAuthSession()
    router.push('/login')
  }
}

/*
 * Chargement initial.
 *
 * Les référentiels sont chargés d'abord ; si l'un échoue, le rapport est
 * quand même demandé (il ne dépend pas des selects), puis l'erreur de
 * référentiel est affichée si aucun message plus spécifique n'a été posé.
 * Un 401 est laissé à l'intercepteur global : inutile d'enchaîner les appels.
 */
onMounted(async () => {
  let referenceError = ''

  try {
    await loadReferenceData()
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    referenceError = extractError(
      err,
      'Impossible de charger les écoles et les classes.',
    )
  }

  await loadReport(1)

  if (referenceError && !feedback.message) {
    setFeedback(referenceError, 'error')
  }
})
</script>

<style scoped>
/*
 * Page de rapports : fond ivoire dégradé et espace supérieur pour la barre
 * flottante. Les marges latérales suivent la largeur du viewport.
 */
.reports-shell {
  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

/* Grille de fond estompée, non interactive. */
.reports-backdrop {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.reports-shell > :not(.reports-backdrop):not(.floating-appbar) {
  position: relative;
  z-index: 1;
}

/*
 * Surfaces communes : papier translucide, bordure et ombre. Le flou d'arrière-
 * plan est neutralisé plus bas par le thème Héritage.
 */
.hero-card,
.panel,
.stat-card,
.table-shell,
.breakdown-row {
  background: rgba(255, 253, 248, 0.9);
  border: 1px solid rgba(16, 35, 63, 0.16);
  box-shadow: 0 22px 60px rgba(16, 35, 63, 0.08);
  backdrop-filter: blur(16px);
}

/* En-tête : texte à gauche, actions empilées à droite. */
.hero-card {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 24px;
  padding: clamp(24px, 3vw, 34px);
  border-radius: 24px;
}

/* Sur-titres : capitales espacées, couleur dorée pour les libellés. */
.eyebrow,
.mini-label,
.stat-label {
  margin: 0 0 10px;
  text-transform: uppercase;
  letter-spacing: 0.14em;
  font-size: 0.76rem;
  font-weight: 700;
}

.eyebrow,
.mini-label {
  color: var(--sp-gold-dark);
}

.hero-card h1,
.panel h2 {
  margin: 0;
  color: var(--sp-ink);
}

.hero-card h1 {
  font-size: clamp(2rem, 3vw, 3rem);
}

.hero-copy {
  max-width: 680px;
  margin: 12px 0 0;
  color: var(--sp-muted);
  line-height: 1.6;
}

.hero-actions {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 12px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border-radius: 999px;
  padding: 10px 14px;
  background: #f1e7d3;
  color: var(--sp-gold-dark);
  font-weight: 700;
  white-space: nowrap;
}

/* Bandeau de retour : couleur selon le type de message. */
.feedback-banner {
  margin: 20px 0 0;
  border-radius: 14px;
  padding: 14px 18px;
  font-weight: 700;
}

.feedback-banner.success {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.feedback-banner.error {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.filter-panel {
  margin-top: 24px;
}

.panel {
  min-width: 0;
  padding: clamp(18px, 2.2vw, 24px);
  border-radius: 20px;
}

.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  margin-bottom: 18px;
}

/*
 * Filtres : cinq champs égaux (école, classe, statut, deux dates) puis les
 * actions sur la même ligne.
 */
.filters-grid {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr)) auto;
  gap: 14px;
  align-items: end;
}

.field-group {
  display: grid;
  gap: 8px;
  min-width: 0;
  color: var(--sp-muted);
  font-size: 0.86rem;
  font-weight: 700;
}

.field-group span {
  padding-left: 2px;
}

.filter-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.inline-hint {
  margin: 14px 0 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
  line-height: 1.45;
}

/* Résumé : quatre cartes de largeur minimale 220 px. */
.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
  gap: 24px;
  margin-top: 24px;
}

.stat-card {
  padding: 22px;
  border-radius: 20px;
}

.stat-card strong {
  display: block;
  margin-top: 8px;
  font-size: 1.8rem;
  color: var(--sp-ink);
}

.stat-card p {
  margin: 10px 0 0;
  color: var(--sp-muted);
}

.stat-card.teal {
  background: linear-gradient(180deg, rgba(247, 242, 232, 0.98), rgba(255, 253, 248, 0.92));
}

.stat-card.blue {
  background: linear-gradient(180deg, rgba(251, 248, 241, 0.98), rgba(255, 253, 248, 0.92));
}

.stat-card.gold {
  background: linear-gradient(180deg, rgba(251, 248, 241, 0.98), rgba(255, 253, 248, 0.92));
}

.stat-card.dark {
  background: linear-gradient(135deg, var(--sp-ink), var(--sp-navy-soft));
}

.stat-card.dark,
.stat-card.dark strong,
.stat-card.dark p,
.stat-card.dark .stat-label {
  color: var(--sp-ivory-soft);
}

/* Corps : détail large à gauche, répartitions étroites à droite. */
.reports-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.7fr) minmax(300px, 0.8fr);
  gap: 24px;
  margin-top: 24px;
  align-items: start;
}

.details-panel {
  min-width: 0;
}

/* Tableau du détail : défilement horizontal si nécessaire. */
.table-shell {
  overflow: auto;
  border-radius: 18px;
}

.table-shell table {
  width: 100%;
  border-collapse: collapse;
}

.table-shell th,
.table-shell td {
  padding: 16px 18px;
  text-align: left;
  border-bottom: 1px solid var(--sp-neutral-soft);
  vertical-align: middle;
}

/* En-têtes de colonnes : gris, capitales, sans retour à la ligne. */
.table-shell th {
  color: var(--sp-muted);
  font-size: 0.86rem;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  white-space: nowrap;
}

.table-shell tbody tr:last-child td {
  border-bottom: 0;
}

.table-shell th:last-child,
.table-shell td:last-child {
  text-align: right;
}

/* Référence de transaction en monospace, césure autorisée. */
.reference-cell {
  font-family: ui-monospace, SFMono-Regular, Consolas, 'Liberation Mono', monospace;
  font-size: 0.78rem;
  color: var(--sp-muted);
  overflow-wrap: anywhere;
}

.amount-cell {
  font-weight: 800;
  white-space: nowrap;
}

/* Pastilles de statut, une couleur par état. */
.status-chip {
  display: inline-flex;
  align-items: center;
  border-radius: 999px;
  padding: 6px 10px;
  font-size: 0.78rem;
  font-weight: 800;
  white-space: nowrap;
}

.status-chip.valide {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.status-chip.en_attente {
  background: #f7ecd5;
  color: var(--sp-gold-dark);
}

.status-chip.echoue {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

/* Colonne latérale : les deux répartitions sont empilées avec le même écart. */
.side-stack {
  display: grid;
  gap: 24px;
}

.breakdown-list {
  display: grid;
  gap: 10px;
}

/* Ligne de répartition : libellé à gauche, montant aligné à droite. */
.breakdown-row {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 14px;
  padding: 14px 16px;
  border-radius: 14px;
  background: rgba(251, 248, 241, 0.86);
}

.breakdown-row > div {
  min-width: 0;
}

.breakdown-row strong {
  overflow-wrap: anywhere;
}

.breakdown-row p {
  margin: 6px 0 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
}

.breakdown-row > span {
  flex: 0 0 auto;
  color: var(--sp-gold-dark);
  font-size: 0.9rem;
  font-weight: 800;
  white-space: nowrap;
}

/* Pagination du détail. */
.pagination {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-top: 18px;
  color: var(--sp-muted);
  font-size: 0.9rem;
}

/* État vide ou message de chargement. */
.empty-state {
  margin: 18px 0 0;
  padding: 18px;
  border-radius: 14px;
  background: var(--sp-ivory-soft);
  color: var(--sp-muted);
  text-align: center;
}

/* Masquage accessible (légendes de tableau). */
.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

/* Contrôles de formulaire et boutons de base. */
input,
select,
button {
  font: inherit;
}

input,
select {
  width: 100%;
  border: 1px solid #ded5c5;
  border-radius: 12px;
  padding: 14px 16px;
  background: rgba(255, 253, 248, 0.96);
  color: var(--sp-ink);
}

input:focus,
select:focus {
  outline: 2px solid rgba(198, 161, 91, 0.2);
  border-color: var(--sp-gold);
}

button {
  border: none;
  border-radius: 12px;
  padding: 12px 16px;
  font-weight: 700;
  cursor: pointer;
}

.primary-button {
  background: linear-gradient(135deg, var(--sp-gold-dark), var(--sp-navy));
  color: white;
}

.secondary-button {
  background: linear-gradient(135deg, var(--sp-ink), var(--sp-muted));
  color: white;
}

.ghost-button {
  background: var(--sp-neutral-soft);
  color: var(--sp-ink);
}

button:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

button:focus-visible,
input:focus-visible,
select:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.3);
  outline-offset: 2px;
}

/*
 * Tablette : filtres sur trois colonnes, actions en dessous, et passage du
 * corps à une seule colonne (les répartitions passent sous le détail).
 */
@media (max-width: 1180px) {
  .filters-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .filter-actions {
    grid-column: span 3;
  }

  .reports-grid {
    grid-template-columns: 1fr;
  }
}

/* Mobile : une colonne partout, en-têtes empilés. */
@media (max-width: 760px) {
  .reports-shell {
    padding: 132px 14px 28px;
  }

  .hero-card,
  .panel-head,
  .pagination {
    flex-direction: column;
    align-items: flex-start;
  }

  .hero-actions {
    width: 100%;
    align-items: flex-start;
  }

  .filters-grid {
    grid-template-columns: 1fr;
  }

  .filter-actions {
    grid-column: auto;
  }

  .stats-grid,
  .reports-grid {
    grid-template-columns: 1fr;
  }

  .pagination {
    gap: 10px;
  }
}
/*
 * ===== Thème Héritage académique =====
 *
 * Bloc de surcharge appliqué en fin de feuille : il aligne cette page sur la
 * charte commune (police d'affichage, fonds papier, boutons marine/doré).
 *
 * Il reprend aussi des sélecteurs partagés par d'autres écrans
 * (`.student-card`, `.year-card`, `.fees-toolbar`, etc.) : sans effet ici, ils
 * sont conservés pour que la feuille reste identique d'une vue à l'autre et
 * qu'un futur composant hérite directement du thème.
 */
.hero-card h1,
.panel h2,
.stat-card strong,
.fees-total strong,
.year-title strong {
  font-family: var(--sp-font-display);
  font-weight: 600;
  letter-spacing: -0.015em;
}

.hero-card h1 {
  font-size: clamp(2.1rem, 3vw, 3rem);
  line-height: 1.08;
}

.panel h2 {
  font-size: clamp(1.3rem, 1.6vw, 1.55rem);
  line-height: 1.2;
}

.eyebrow,
.mini-label,
.stat-label {
  color: var(--sp-gold-dark);
  letter-spacing: 0.18em;
}

.hero-card,
.panel,
.stat-card {
  backdrop-filter: none;
  -webkit-backdrop-filter: none;
}

.hero-card {
  background:
    radial-gradient(circle at 92% 8%, rgba(198, 161, 91, 0.16), transparent 34%),
    linear-gradient(135deg, var(--sp-paper) 0%, #fbf6ec 70%, #f7f0e4 100%);
}

.panel {
  background: linear-gradient(180deg, var(--sp-paper) 0%, var(--sp-ivory-soft) 100%);
}

.stat-card.teal,
.stat-card.violet {
  background:
    radial-gradient(circle at 92% 10%, rgba(198, 161, 91, 0.14), transparent 40%),
    linear-gradient(160deg, var(--sp-paper) 0%, var(--sp-ivory-soft) 100%);
}

.stat-card.blue {
  background:
    radial-gradient(circle at 92% 10%, rgba(16, 35, 63, 0.09), transparent 40%),
    linear-gradient(160deg, var(--sp-paper) 0%, #f6f1e7 100%);
}

.stat-card.gold {
  background:
    radial-gradient(circle at 92% 10%, rgba(198, 161, 91, 0.2), transparent 40%),
    linear-gradient(160deg, var(--sp-paper) 0%, #faf3e4 100%);
}

.stat-card.dark {
  background:
    radial-gradient(circle at 92% 12%, rgba(198, 161, 91, 0.2), transparent 40%),
    linear-gradient(135deg, var(--sp-navy), var(--sp-navy-soft));
}

.identity-chip,
.chip,
.badge-soft {
  border: 1px solid rgba(198, 161, 91, 0.26);
  background: #f6efdf;
  color: #6d5426;
}

.badge-dark {
  border: 1px solid rgba(198, 161, 91, 0.45);
  background: var(--sp-navy);
  color: #f2e4c4;
}

.record-card,
.payment-row,
.student-card,
.fee-child-card,
.fee-line,
.breakdown-row,
.year-card,
.table-shell {
  border-color: rgba(16, 35, 63, 0.12);
  background: var(--sp-paper);
}

.student-toolbar,
.list-toolbar,
.list-pagination,
.fees-toolbar {
  border-color: rgba(198, 161, 91, 0.24);
  background: linear-gradient(145deg, var(--sp-ivory-soft), var(--sp-ivory));
}

.profile-security,
.filter-panel {
  border-color: rgba(198, 161, 91, 0.2);
  background: var(--sp-ivory-soft);
}

.table-shell th {
  border-bottom: 1px solid rgba(198, 161, 91, 0.3);
  background: rgba(247, 242, 232, 0.85);
  color: var(--sp-gold-dark);
}

.table-shell tbody tr:hover {
  background: rgba(198, 161, 91, 0.08);
}

.school-code {
  border-color: rgba(16, 35, 63, 0.12);
  background: var(--sp-ivory-warm);
  color: var(--sp-navy);
}

.empty-state {
  background: var(--sp-ivory-soft);
  color: var(--sp-muted);
}

.inline-hint,
.field-hint,
.table-subtext,
.record-card p,
.payment-row p,
.fee-child-head p,
.fee-line small,
.year-card p,
.year-card small,
.breakdown-row p {
  color: var(--sp-muted);
}

input,
select,
textarea {
  border-color: var(--sp-line);
  background: var(--sp-paper);
  color: var(--sp-ink);
}

input:focus,
select:focus,
textarea:focus {
  border-color: var(--sp-gold);
  outline: 3px solid rgba(198, 161, 91, 0.2);
}

.primary-button {
  border: 1px solid rgba(198, 161, 91, 0.75);
  background: var(--sp-navy);
  box-shadow: 0 10px 24px rgba(16, 35, 63, 0.18);
  color: var(--sp-paper);
}

.primary-button:hover:not(:disabled) {
  background: var(--sp-navy-soft);
  box-shadow: 0 14px 30px rgba(16, 35, 63, 0.24);
}

.secondary-button {
  border: 1px solid rgba(16, 35, 63, 0.22);
  background: var(--sp-paper);
  box-shadow: 0 6px 16px rgba(16, 35, 63, 0.07);
  color: var(--sp-navy);
}

.secondary-button:hover:not(:disabled) {
  border-color: rgba(198, 161, 91, 0.6);
  background: var(--sp-ivory);
}

.ghost-button {
  border: 1px solid rgba(16, 35, 63, 0.14);
  background: var(--sp-ivory-warm);
  color: var(--sp-navy);
}

.ghost-button:hover:not(:disabled) {
  background: #ece4d5;
}

.danger-button {
  border: 1px solid rgba(179, 58, 43, 0.18);
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.danger-button:hover:not(:disabled) {
  background: #f6d3ce;
}

.status-chip.valide,
.status-chip.payee,
.status-chip.soldee {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.status-chip.en_attente,
.status-chip.partielle,
.status-chip.proche {
  background: #f7ecd5;
  color: var(--sp-gold-dark);
}

.status-chip.echoue,
.status-chip.impayee,
.status-chip.en_retard {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.status-chip.neutral,
.status-chip.non_facturee,
.status-chip.sans_echeance {
  background: var(--sp-neutral-soft);
  color: var(--sp-muted);
}

.status-chip.a_venir {
  background: var(--sp-ivory-warm);
  color: var(--sp-gold-dark);
}

</style>
