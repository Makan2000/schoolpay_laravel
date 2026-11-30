<template>
  <!--
    Tableau de bord super administrateur.

    Point d'entrée de l'espace admin : synthèse des statistiques (écoles,
    classes, élèves, paiements), accès rapides aux modules et panneau de
    gestion des utilisateurs. Les données sont chargées côté serveur.
  -->
  <div class="dashboard-shell">
    <!-- Fond décoratif : grille estompée, sans interaction. -->
    <div class="dashboard-backdrop"></div>

    <!-- Barre de navigation commune. -->
    <DashboardAppBar
      :user="user"
      status="Administrateur connecté"
      home-path="/superadmin"
      @logout="logout"
      @edit-profile="openProfileFromAppbar"
    />

    <header class="hero-card">
      <div class="hero-main">
        <p class="eyebrow">DASHBOARD ADMINISTRATEUR</p>
        <h1>DASHBOARD</h1>
        <p class="hero-copy">
          Gérez les écoles, les classes, les élèves, les utilisateurs, les années scolaires, les
          factures et les paiements depuis l'interface administrateur.
        </p>
      </div>

      <nav class="hero-actions" aria-label="Accès rapides du dashboard">
        <button
          type="button"
          class="hero-action is-primary"
          data-tooltip="Gérer les élèves"
          aria-label="Gérer les élèves"
          @click="router.push('/superadmin/eleves')"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M2.75 9.25 12 4.5l9.25 4.75L12 14 2.75 9.25Z" />
            <path d="M6.75 11.3v4.2c0 1.7 2.35 3.1 5.25 3.1s5.25-1.4 5.25-3.1v-4.2" />
            <path d="M21.25 9.25v5.5" />
          </svg>
        </button>

        <button
          type="button"
          class="hero-action"
          data-tooltip="Années & frais"
          aria-label="Années et frais"
          @click="router.push('/superadmin/frais')"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <rect x="3.5" y="5" width="17" height="15.5" rx="2.5" />
            <path d="M8 3v4M16 3v4M3.5 10h17M8 14h3M8 17h2" />
          </svg>
        </button>

        <button
          type="button"
          class="hero-action"
          data-tooltip="Factures & soldes"
          aria-label="Factures et soldes"
          @click="router.push('/superadmin/factures')"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M6 3.5h8.5L18.5 7v13.5H6Z" />
            <path d="M14.5 3.5V7h4M9 11h6M9 14.5h6M9 18h3.5" />
          </svg>
        </button>

        <button
          type="button"
          class="hero-action"
          data-tooltip="Reçus & archives"
          aria-label="Reçus et archives"
          @click="router.push('/superadmin/recus')"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M6 3h12a1 1 0 0 1 1 1v17l-3-2-2 2-2-2-2 2-2-2-3 2V4a1 1 0 0 1 1-1Z" />
            <path d="m9 10 2 2 4-4" />
          </svg>
        </button>

        <button
          type="button"
          class="hero-action"
          data-tooltip="Relances d’échéances"
          aria-label="Relances d’échéances"
          @click="router.push('/superadmin/relances')"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M18 15.5H6c.95-1.05 1.5-2.5 1.5-4.2V9a4.5 4.5 0 0 1 9 0v2.3c0 1.7.55 3.15 1.5 4.2Z" />
            <path d="M10 18.5a2 2 0 0 0 4 0" />
          </svg>
        </button>

        <button
          type="button"
          class="hero-action"
          data-tooltip="Rapports de paiement"
          aria-label="Rapports de paiement"
          @click="router.push('/superadmin/rapports')"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M4 20h16" />
            <path d="M7 20v-6M12 20V8M17 20v-9" />
          </svg>
        </button>

        <button
          type="button"
          class="hero-action"
          data-tooltip="Journal d’audit"
          aria-label="Journal d’audit"
          @click="router.push('/superadmin/journal')"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" />
            <rect x="9" y="3" width="6" height="4" rx="1" />
            <path d="m9.5 13 1.8 1.8 3.7-3.7" />
          </svg>
        </button>
      </nav>
    </header>

    <section v-if="!emailVerified" class="verification-banner" role="status">
      <div class="verification-copy">
        <span class="verification-icon" aria-hidden="true">!</span>
        <div>
          <strong>Vérifiez votre adresse email</strong>
          <p>
            Un email de confirmation a été envoyé à {{ user?.email || 'votre adresse' }}. Cliquez
            sur le lien reçu pour confirmer votre adresse. Tant qu’elle n’est pas vérifiée, la
            réinitialisation du mot de passe reste à risque.
          </p>
        </div>
      </div>
      <button
        type="button"
        class="ghost-button icon-button"
        :disabled="resendingVerification"
        title="Renvoyer l’email de vérification"
        aria-label="Renvoyer l’email de vérification"
        @click="resendVerification"
      >
        <AppIcon v-if="resendingVerification" name="loader" class="is-spinning" />
        <AppIcon v-else name="mail" />
        <span class="btn-label">{{ resendingVerification ? 'Envoi...' : 'Renvoyer l’email' }}</span>
      </button>
    </section>

    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]">{{ feedback.message }}</p>

    <section class="stats-grid">
      <template v-if="loading">
        <article class="stat-card skeleton" v-for="n in 7" :key="n"></article>
      </template>
      <template v-else>
      <article class="stat-card teal">
        <span class="stat-label">Ecoles</span>
        <strong>{{ stats.total_ecoles || 0 }}</strong>
        <p>Nombre total des écoles</p>
      </article>

      <article class="stat-card blue">
        <span class="stat-label">Classes</span>
        <strong>{{ stats.total_classes || 0 }}</strong>
        <p>Nombre total des classes</p>
      </article>

      <article class="stat-card violet">
        <span class="stat-label">Élèves</span>
        <strong>{{ stats.total_eleves || 0 }}</strong>
        <p>Nombre total d'élèves</p>
      </article>

      <article class="stat-card gold">
        <span class="stat-label">Parents</span>
        <strong>{{ stats.total_parents || 0 }}</strong>
        <p>Nombre de comptes parents</p>
      </article>

      <article class="stat-card violet">
        <span class="stat-label">Année scolaire</span>
        <strong>{{ stats.annee_scolaire_active?.nom || 'Non définie' }}</strong>
        <p>{{ activeYearPeriod }} · {{ stats.total_frais_scolaires || 0 }} barème(s)</p>
      </article>

      <article class="stat-card blue">
        <span class="stat-label">Factures</span>
        <strong>{{ stats.total_factures || 0 }}</strong>
        <p>Factures émises, toutes années confondues</p>
      </article>

      <article class="stat-card dark">
        <span class="stat-label">Montant collecte</span>
        <strong>{{ formatCurrency(stats.montant_total || 0) }}</strong>
        <p>Montant total de paiements réalisé</p>
      </article>
      </template>
    </section>

    <section class="content-grid">
      <article class="panel panel-form">
        <div class="panel-head">
          <div>
            <p class="mini-label">LISTE DES ECOLES</p>
            <h2>Ecoles</h2>
          </div>
          <button type="button" class="primary-button icon-button" @click="toggleEcoleForm" title="Ajouter une ecole" aria-label="Ajouter une ecole">
            <AppIcon v-if="showEcoleForm" name="x" />
            <AppIcon v-else-if="editing.ecoleId" name="pencil" />
            <AppIcon v-else name="school" />
            <span class="btn-label">{{ showEcoleForm ? 'Fermer le formulaire' : editing.ecoleId ? 'Modifier une ecole' : 'Ajouter une ecole' }}</span>
          </button>
        </div>

        <transition name="fade-slide">
          <form v-if="showEcoleForm" class="stack-form" @submit.prevent="saveEcole">
            <input v-model.trim="ecoleForm.nom" type="text" placeholder="Nom de l'ecole" required />
            <input v-model.trim="ecoleForm.email" type="email" placeholder="Email" required />
            <input v-model.trim="ecoleForm.telephone" type="text" placeholder="Telephone" />
            <textarea v-model.trim="ecoleForm.adresse" rows="3" placeholder="Adresse"></textarea>

            <div class="form-actions">
              <button type="submit" class="primary-button icon-button" :disabled="saving.ecole" title="Ajouter" aria-label="Ajouter">
                <AppIcon v-if="saving.ecole" name="loader" class="is-spinning" />
                <AppIcon v-else-if="editing.ecoleId" name="save" />
                <AppIcon v-else name="school" />
                <span class="btn-label">{{ saving.ecole ? 'Traitement...' : editing.ecoleId ? 'Mettre a jour' : 'Ajouter' }}</span>
              </button>
              <button type="button" class="ghost-button icon-button" @click="closeEcoleForm" title="Annuler" aria-label="Annuler">
                <AppIcon name="x" />
                <span class="btn-label">Annuler</span>
              </button>
            </div>
          </form>
        </transition>

        <p v-if="!showEcoleForm" class="inline-hint">
          Cliquez sur <strong>Ajouter une ecole</strong> pour afficher le formulaire.
        </p>

        <p class="inline-hint">
          Le code d’invitation est généré automatiquement. Transmettez-le aux parents : il est requis pour inscrire un élève.
        </p>

        <form class="list-toolbar" @submit.prevent="loadEcolesPage(1)">
          <input
            v-model.trim="listFilters.ecoles.search"
            type="search"
            placeholder="Rechercher une école, un email, un code..."
            aria-label="Rechercher une école"
          />
          <select
            v-model.number="listFilters.ecoles.per_page"
            aria-label="Nombre d'écoles par page"
            @change="loadEcolesPage(1)"
          >
            <option :value="10">10 par page</option>
            <option :value="25">25 par page</option>
            <option :value="50">50 par page</option>
            <option :value="100">100 par page</option>
          </select>
          <button type="submit" class="ghost-button icon-button" title="Filtrer" aria-label="Filtrer">
            <AppIcon name="filter" />
            <span class="btn-label">Filtrer</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="resetEcolesFilters" title="Réinitialiser" aria-label="Réinitialiser">
            <AppIcon name="rotate-ccw" />
            <span class="btn-label">Réinitialiser</span>
          </button>
          <span class="chip">{{ listPagination.ecoles.total }} école(s)</span>
        </form>

        <div v-if="ecolesPage.length" class="records-list">
          <div v-for="ecole in ecolesPage" :key="ecole.id" class="record-card">
            <div>
              <strong>{{ ecole.nom }}</strong>
              <p>{{ ecole.email }} · {{ ecole.telephone || 'Sans telephone' }}</p>
            </div>
            <div class="school-code-row">
              <span class="school-code-label">Code d’invitation</span>
              <code class="school-code">{{ ecole.code_invitation || 'Non généré' }}</code>
              <button
                type="button"
                class="ghost-button compact-button icon-button"
                :disabled="regeneratingCodeId === ecole.id"
                @click="regenerateEcoleCode(ecole)"
                title="Régénérer" aria-label="Régénérer">
                <AppIcon v-if="regeneratingCodeId === ecole.id" name="loader" class="is-spinning" />
                <AppIcon v-else name="refresh" />
                <span class="btn-label">{{ regeneratingCodeId === ecole.id ? 'Régénération...' : 'Régénérer' }}</span>
              </button>
            </div>
            <div class="record-actions">
              <button type="button" class="ghost-button icon-button" @click="editEcole(ecole)" title="Modifier" aria-label="Modifier">
                <AppIcon name="pencil" />
                <span class="btn-label">Modifier</span>
              </button>
              <button type="button" class="danger-button icon-button" @click="deleteEcole(ecole.id)" title="Supprimer" aria-label="Supprimer">
                <AppIcon name="trash" />
                <span class="btn-label">Supprimer</span>
              </button>
            </div>
          </div>
        </div>

        <p v-else class="empty-state">Aucune école ne correspond aux filtres sélectionnés.</p>

        <div v-if="listPagination.ecoles.total > 0" class="list-pagination">
          <span>
            Page {{ listPagination.ecoles.current_page }} sur {{ listPagination.ecoles.last_page }} ·
            {{ listPagination.ecoles.total }} école(s)
          </span>
          <div class="list-pagination-actions">
            <button
              type="button"
              class="ghost-button icon-button"
              :disabled="listPagination.ecoles.current_page <= 1"
              @click="loadEcolesPage(listPagination.ecoles.current_page - 1)"
              title="Précédent" aria-label="Précédent">
              <AppIcon name="arrow-left" />
              <span class="btn-label">Précédent</span>
            </button>
            <button
              type="button"
              class="ghost-button icon-button"
              :disabled="listPagination.ecoles.current_page >= listPagination.ecoles.last_page"
              @click="loadEcolesPage(listPagination.ecoles.current_page + 1)"
              title="Suivant" aria-label="Suivant">
              <AppIcon name="arrow-right" />
              <span class="btn-label">Suivant</span>
            </button>
          </div>
        </div>
      </article>

      <article class="panel panel-form">
        <div class="panel-head">
          <div>
            <p class="mini-label">LISTE DES CLASSES</p>
            <h2>Classes</h2>
          </div>
          <button type="button" class="primary-button icon-button" @click="toggleClasseForm" title="Ajouter une classe" aria-label="Ajouter une classe">
            <AppIcon v-if="showClasseForm" name="x" />
            <AppIcon v-else-if="editing.classeId" name="pencil" />
            <AppIcon v-else name="graduation-cap" />
            <span class="btn-label">{{ showClasseForm ? 'Fermer le formulaire' : editing.classeId ? 'Modifier une classe' : 'Ajouter une classe' }}</span>
          </button>
        </div>

        <transition name="fade-slide">
          <form v-if="showClasseForm" class="stack-form" @submit.prevent="saveClasse">
            <input v-model.trim="classeForm.nom" type="text" placeholder="Nom de la classe" required />
            <select v-model="classeForm.ecole_id" required>
              <option value="">Choisir une ecole</option>
              <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
                {{ ecole.nom }}
              </option>
            </select>

            <div class="form-actions">
              <button type="submit" class="primary-button icon-button" :disabled="saving.classe" title="Ajouter" aria-label="Ajouter">
                <AppIcon v-if="saving.classe" name="loader" class="is-spinning" />
                <AppIcon v-else-if="editing.classeId" name="save" />
                <AppIcon v-else name="graduation-cap" />
                <span class="btn-label">{{ saving.classe ? 'Traitement...' : editing.classeId ? 'Mettre a jour' : 'Ajouter' }}</span>
              </button>
              <button type="button" class="ghost-button icon-button" @click="closeClasseForm" title="Annuler" aria-label="Annuler">
                <AppIcon name="x" />
                <span class="btn-label">Annuler</span>
              </button>
            </div>
          </form>
        </transition>

        <p v-if="!showClasseForm" class="inline-hint">
          Cliquez sur <strong>Ajouter une classe</strong> pour afficher le formulaire.
        </p>

        <form class="list-toolbar" @submit.prevent="loadClassesPage(1)">
          <input
            v-model.trim="listFilters.classes.search"
            type="search"
            placeholder="Rechercher une classe ou une école..."
            aria-label="Rechercher une classe"
          />
          <select
            v-model="listFilters.classes.ecole_id"
            aria-label="Filtrer les classes par école"
            @change="loadClassesPage(1)"
          >
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
          <select
            v-model.number="listFilters.classes.per_page"
            aria-label="Nombre de classes par page"
            @change="loadClassesPage(1)"
          >
            <option :value="10">10 par page</option>
            <option :value="25">25 par page</option>
            <option :value="50">50 par page</option>
            <option :value="100">100 par page</option>
          </select>
          <button type="submit" class="ghost-button icon-button" title="Filtrer" aria-label="Filtrer">
            <AppIcon name="filter" />
            <span class="btn-label">Filtrer</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="resetClassesFilters" title="Réinitialiser" aria-label="Réinitialiser">
            <AppIcon name="rotate-ccw" />
            <span class="btn-label">Réinitialiser</span>
          </button>
          <span class="chip">{{ listPagination.classes.total }} classe(s)</span>
        </form>

        <div v-if="classesPage.length" class="records-list">
          <div v-for="classe in classesPage" :key="classe.id" class="record-card">
            <div>
              <strong>{{ classe.nom }}</strong>
              <p>{{ classe.ecole?.nom || 'Ecole inconnue' }}</p>
            </div>
            <div class="record-actions">
              <button type="button" class="ghost-button icon-button" @click="editClasse(classe)" title="Modifier" aria-label="Modifier">
                <AppIcon name="pencil" />
                <span class="btn-label">Modifier</span>
              </button>
              <button type="button" class="danger-button icon-button" @click="deleteClasse(classe.id)" title="Supprimer" aria-label="Supprimer">
                <AppIcon name="trash" />
                <span class="btn-label">Supprimer</span>
              </button>
            </div>
          </div>
        </div>

        <p v-else class="empty-state">Aucune classe ne correspond aux filtres sélectionnés.</p>

        <div v-if="listPagination.classes.total > 0" class="list-pagination">
          <span>
            Page {{ listPagination.classes.current_page }} sur {{ listPagination.classes.last_page }} ·
            {{ listPagination.classes.total }} classe(s)
          </span>
          <div class="list-pagination-actions">
            <button
              type="button"
              class="ghost-button icon-button"
              :disabled="listPagination.classes.current_page <= 1"
              @click="loadClassesPage(listPagination.classes.current_page - 1)"
              title="Précédent" aria-label="Précédent">
              <AppIcon name="arrow-left" />
              <span class="btn-label">Précédent</span>
            </button>
            <button
              type="button"
              class="ghost-button icon-button"
              :disabled="listPagination.classes.current_page >= listPagination.classes.last_page"
              @click="loadClassesPage(listPagination.classes.current_page + 1)"
              title="Suivant" aria-label="Suivant">
              <AppIcon name="arrow-right" />
              <span class="btn-label">Suivant</span>
            </button>
          </div>
        </div>
      </article>
    </section>

    <section class="panel students-panel">
      <div class="panel-head">
        <div>
          <p class="mini-label">SCOLARITÉ</p>
          <h2>Gestion des élèves</h2>
        </div>
        <button type="button" class="primary-button icon-button" @click="toggleEleveForm" title="Ajouter un élève" aria-label="Ajouter un élève">
          <AppIcon v-if="showEleveForm" name="x" />
          <AppIcon v-else-if="editing.eleveId" name="pencil" />
          <AppIcon v-else name="user-plus" />
          <span class="btn-label">{{ showEleveForm ? 'Fermer le formulaire' : editing.eleveId ? 'Modifier un élève' : 'Ajouter un élève' }}</span>
        </button>
      </div>

      <transition name="fade-slide">
        <form v-if="showEleveForm" class="inline-form student-form" @submit.prevent="saveEleve">
          <input v-model.trim="eleveForm.nom" type="text" placeholder="Nom de l'élève" required />
          <input v-model.trim="eleveForm.prenom" type="text" placeholder="Prénom" />
          <input v-model="eleveForm.date_naissance" type="date" aria-label="Date de naissance" />

          <select v-model="eleveForm.parent_id" required>
            <option value="">Choisir un parent</option>
            <option v-for="parent in parents" :key="parent.id" :value="String(parent.id)">
              {{ parent.nom }} — {{ parent.email }}
            </option>
          </select>

          <select v-model="eleveForm.ecole_id" required @change="onEleveEcoleChange">
            <option value="">Choisir une école</option>
            <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>

          <select v-model="eleveForm.classe_id" required :disabled="!eleveForm.ecole_id">
            <option value="">Choisir une classe</option>
            <option v-for="classe in eleveFormClasses" :key="classe.id" :value="String(classe.id)">
              {{ classe.nom }}
            </option>
          </select>

          <small class="field-hint full-span">
            Le super administrateur peut rattacher l'élève à n'importe quel parent. La classe doit appartenir à
            l'école sélectionnée.
          </small>

          <div class="form-actions full-span">
            <button type="submit" class="primary-button icon-button" :disabled="saving.eleve" title="Ajouter" aria-label="Ajouter">
              <AppIcon v-if="saving.eleve" name="loader" class="is-spinning" />
              <AppIcon v-else-if="editing.eleveId" name="save" />
              <AppIcon v-else name="user-plus" />
              <span class="btn-label">{{ saving.eleve ? 'Traitement...' : editing.eleveId ? 'Mettre à jour' : 'Ajouter' }}</span>
            </button>
            <button type="button" class="ghost-button icon-button" @click="closeEleveForm" title="Annuler" aria-label="Annuler">
              <AppIcon name="x" />
              <span class="btn-label">Annuler</span>
            </button>
          </div>
        </form>
      </transition>

      <p v-if="!showEleveForm" class="inline-hint">
        Cliquez sur <strong>Ajouter un élève</strong> pour créer une fiche, ou sur <strong>Modifier</strong> dans le
        tableau pour la mettre à jour.
      </p>

      <div class="student-toolbar">
        <input
          v-model.trim="eleveFilters.search"
          type="search"
          placeholder="Rechercher un élève, un parent, un email..."
          aria-label="Rechercher un élève"
        />

        <select v-model="eleveFilters.ecole_id" aria-label="Filtrer par école" @change="eleveFilters.classe_id = ''">
          <option value="">Toutes les écoles</option>
          <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
            {{ ecole.nom }}
          </option>
        </select>

        <select v-model="eleveFilters.classe_id" aria-label="Filtrer par classe">
          <option value="">Toutes les classes</option>
          <option v-for="classe in filterClasses" :key="classe.id" :value="String(classe.id)">
            {{ classe.nom }}
          </option>
        </select>

        <span class="chip">{{ filteredEleves.length }} / {{ eleves.length }}</span>
      </div>

      <div v-if="filteredEleves.length" class="table-shell">
        <table>
          <thead>
            <tr>
              <th>Élève</th>
              <th>Parent</th>
              <th>École</th>
              <th>Classe</th>
              <th>Paiements</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="eleve in filteredEleves" :key="eleve.id">
              <td>
                <strong>{{ eleve.nom }} {{ eleve.prenom || '' }}</strong>
                <small class="table-subtext">
                  {{ eleve.date_naissance ? formatDateOnly(eleve.date_naissance) : 'Date non renseignée' }}
                </small>
              </td>
              <td>
                {{ eleve.parent?.nom || 'Parent inconnu' }}
                <small class="table-subtext">{{ eleve.parent?.email || 'Email non renseigné' }}</small>
              </td>
              <td>{{ eleve.ecole?.nom || 'École inconnue' }}</td>
              <td>{{ eleve.classe?.nom || 'Classe inconnue' }}</td>
              <td>
                <span class="badge badge-soft">{{ eleve.paiements_count || 0 }}</span>
                <small v-if="Number(eleve.factures_count || 0) > 0" class="table-subtext">
                  {{ eleve.factures_count }} facture(s)
                </small>
              </td>
              <td>
                <div class="record-actions">
                  <button type="button" class="ghost-button compact-button icon-button" @click="editEleve(eleve)" title="Modifier" aria-label="Modifier">
                    <AppIcon name="pencil" />
                    <span class="btn-label">Modifier</span>
                  </button>
                  <button
                    type="button"
                    class="danger-button compact-button icon-button"
                    :disabled="Number(eleve.paiements_count || 0) > 0 || Number(eleve.factures_count || 0) > 0 || deletingEleveId === eleve.id"
                    :title="
                      Number(eleve.paiements_count || 0) > 0 || Number(eleve.factures_count || 0) > 0
                        ? 'Suppression impossible : un historique de paiements ou une facture est associé à cet élève.'
                        : 'Supprimer cet élève'
                    "
                    @click="deleteEleve(eleve)"
                    aria-label="Supprimer">
                    <AppIcon v-if="deletingEleveId === eleve.id" name="loader" class="is-spinning" />
                    <AppIcon v-else name="trash" />
                    <span class="btn-label">{{ deletingEleveId === eleve.id ? 'Suppression...' : 'Supprimer' }}</span>
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="empty-state">
        {{ eleves.length ? 'Aucun élève ne correspond aux filtres sélectionnés.' : 'Aucun élève enregistré pour le moment.' }}
      </p>

      <p class="inline-hint">
        Cette vue affiche jusqu’à 100 élèves. Pour la recherche, les filtres et la pagination
        complets, ouvrez <strong>Gérer les élèves</strong>.
      </p>
    </section>

    <section class="content-grid large-bottom">
      <article ref="usersPanel" class="panel wide-panel">
        <div class="panel-head">
          <div>
            <p class="mini-label">LISTE DES UTILISATEURS</p>
            <h2>Utilisateurs</h2>
          </div>
          <button type="button" class="primary-button icon-button" @click="toggleUserForm" title="Ajouter un utilisateur" aria-label="Ajouter un utilisateur">
            <AppIcon v-if="showUserForm" name="x" />
            <AppIcon v-else-if="editing.userId" name="pencil" />
            <AppIcon v-else name="user-plus" />
            <span class="btn-label">{{ showUserForm ? 'Fermer le formulaire' : editing.userId ? 'Modifier un utilisateur' : 'Ajouter un utilisateur' }}</span>
          </button>
        </div>

        <transition name="fade-slide">
          <form v-if="showUserForm" class="inline-form" @submit.prevent="saveUser">
            <input v-model.trim="userForm.nom" type="text" placeholder="Nom" required />
            <input ref="userEmailInput" v-model.trim="userForm.email" type="email" placeholder="Email" required />
            <input v-model.trim="userForm.telephone" type="text" placeholder="Telephone" />
            <input
              v-model="userForm.password"
              type="password"
              autocomplete="new-password"
              :placeholder="editing.userId ? 'Nouveau mot de passe (optionnel)' : 'Mot de passe'"
              :required="!editing.userId"
            />
            <small class="field-hint full-span">
              Mot de passe : 12 caractères minimum, avec majuscule, minuscule, chiffre et symbole.
            </small>
            <small class="field-hint full-span">
              Toute modification de l’email envoie un lien de vérification à la nouvelle adresse.
            </small>
            <select v-model="userForm.role" required :disabled="isEditingSelf">
              <option value="parent">Parent</option>
              <option value="superadmin">Administrateur</option>
            </select>
            <small v-if="isEditingSelf" class="field-hint full-span">
              Vous ne pouvez pas modifier votre propre rôle.
            </small>

            <div class="form-actions full-span">
              <button type="submit" class="primary-button icon-button" :disabled="saving.user" title="Ajouter" aria-label="Ajouter">
                <AppIcon v-if="saving.user" name="loader" class="is-spinning" />
                <AppIcon v-else-if="editing.userId" name="save" />
                <AppIcon v-else name="user-plus" />
                <span class="btn-label">{{ saving.user ? 'Traitement...' : editing.userId ? 'Mettre a jour' : 'Ajouter' }}</span>
              </button>
              <button type="button" class="ghost-button icon-button" @click="closeUserForm" title="Annuler" aria-label="Annuler">
                <AppIcon name="x" />
                <span class="btn-label">Annuler</span>
              </button>
            </div>
          </form>
        </transition>

        <p v-if="!showUserForm" class="inline-hint">
          Cliquez sur <strong>Ajouter un utilisateur</strong> pour afficher le formulaire.
        </p>

        <form class="list-toolbar" @submit.prevent="loadUsersPage(1)">
          <input
            v-model.trim="listFilters.users.search"
            type="search"
            placeholder="Rechercher un nom, un email, un téléphone..."
            aria-label="Rechercher un utilisateur"
          />
          <select
            v-model="listFilters.users.role"
            aria-label="Filtrer les utilisateurs par rôle"
            @change="loadUsersPage(1)"
          >
            <option value="">Tous les rôles</option>
            <option value="parent">Parents</option>
            <option value="superadmin">Administrateurs</option>
          </select>
          <select
            v-model.number="listFilters.users.per_page"
            aria-label="Nombre d'utilisateurs par page"
            @change="loadUsersPage(1)"
          >
            <option :value="10">10 par page</option>
            <option :value="25">25 par page</option>
            <option :value="50">50 par page</option>
            <option :value="100">100 par page</option>
          </select>
          <button type="submit" class="ghost-button icon-button" title="Filtrer" aria-label="Filtrer">
            <AppIcon name="filter" />
            <span class="btn-label">Filtrer</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="resetUsersFilters" title="Réinitialiser" aria-label="Réinitialiser">
            <AppIcon name="rotate-ccw" />
            <span class="btn-label">Réinitialiser</span>
          </button>
          <span class="chip">{{ listPagination.users.total }} utilisateur(s)</span>
        </form>

        <div v-if="users.length" class="table-shell">
          <table>
            <thead>
              <tr>
                <th>Nom</th>
                <th>Email</th>
                <th>Role</th>
                <th>Telephone</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in users" :key="item.id">
                <td>{{ item.nom }}</td>
                <td>{{ item.email }}</td>
                <td>
                  <span class="badge" :class="item.role === 'superadmin' ? 'badge-dark' : 'badge-soft'">
                    {{ formatRole(item.role) }}
                  </span>
                </td>
                <td>{{ item.telephone || '-' }}</td>
                <td>
                  <div class="record-actions">
                    <button type="button" class="ghost-button icon-button" @click="editUser(item)" title="Modifier" aria-label="Modifier">
                      <AppIcon name="pencil" />
                      <span class="btn-label">Modifier</span>
                    </button>
                    <button
                      type="button"
                      class="danger-button icon-button"
                      @click="deleteUser(item)"
                      :disabled="item.role === 'superadmin'"
                      title="Supprimer" aria-label="Supprimer">
                      <AppIcon name="trash" />
                      <span class="btn-label">Supprimer</span>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <p v-else class="empty-state">Aucun utilisateur ne correspond aux filtres sélectionnés.</p>

        <div v-if="listPagination.users.total > 0" class="list-pagination">
          <span>
            Page {{ listPagination.users.current_page }} sur {{ listPagination.users.last_page }} ·
            {{ listPagination.users.total }} utilisateur(s)
          </span>
          <div class="list-pagination-actions">
            <button
              type="button"
              class="ghost-button icon-button"
              :disabled="listPagination.users.current_page <= 1"
              @click="loadUsersPage(listPagination.users.current_page - 1)"
              title="Précédent" aria-label="Précédent">
              <AppIcon name="arrow-left" />
              <span class="btn-label">Précédent</span>
            </button>
            <button
              type="button"
              class="ghost-button icon-button"
              :disabled="listPagination.users.current_page >= listPagination.users.last_page"
              @click="loadUsersPage(listPagination.users.current_page + 1)"
              title="Suivant" aria-label="Suivant">
              <AppIcon name="arrow-right" />
              <span class="btn-label">Suivant</span>
            </button>
          </div>
        </div>
      </article>

      <article class="panel payments-panel">
        <div class="panel-head">
          <div>
            <p class="mini-label">LISTE DES PAIEMENTS</p>
            <h2>Paiements recents</h2>
          </div>
          <span class="chip">{{ listPagination.paiements.total }}</span>
          <span v-if="paiementsEnAttente > 0" class="chip payment-pending-badge">
            {{ paiementsEnAttente }} en attente
          </span>
        </div>

        <form class="list-toolbar" @submit.prevent="loadPaiementsPage(1)">
          <input
            v-model.trim="listFilters.paiements.search"
            type="search"
            placeholder="Référence, parent, élève, école..."
            aria-label="Rechercher un paiement"
          />
          <select
            v-model="listFilters.paiements.statut"
            aria-label="Filtrer les paiements par statut"
            @change="loadPaiementsPage(1)"
          >
            <option value="">Tous les statuts</option>
            <option value="en_attente">En attente</option>
            <option value="valide">Validé</option>
            <option value="echoue">Échoué</option>
          </select>
          <select
            v-model="listFilters.paiements.ecole_id"
            aria-label="Filtrer les paiements par école"
            @change="loadPaiementsPage(1)"
          >
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
          <select
            v-model.number="listFilters.paiements.per_page"
            aria-label="Nombre de paiements par page"
            @change="loadPaiementsPage(1)"
          >
            <option :value="10">10 par page</option>
            <option :value="25">25 par page</option>
            <option :value="50">50 par page</option>
            <option :value="100">100 par page</option>
          </select>
          <button type="submit" class="ghost-button icon-button" title="Filtrer" aria-label="Filtrer">
            <AppIcon name="filter" />
            <span class="btn-label">Filtrer</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="resetPaiementsFilters" title="Réinitialiser" aria-label="Réinitialiser">
            <AppIcon name="rotate-ccw" />
            <span class="btn-label">Réinitialiser</span>
          </button>
        </form>

        <div v-if="paiements.length" class="payments-list">
          <div v-for="paiement in paiements" :key="paiement.id" class="payment-row">
            <div>
              <strong>{{ formatCurrency(paiement.montant) }}</strong>
              <p>
                {{ paiement.parent?.nom || 'Parent' }} · {{ paiement.eleve?.nom || 'Eleve' }} ·
                {{ paiement.ecole?.nom || 'Ecole' }}
              </p>
              <p v-if="paiement.reference_transaction" class="payment-reference">
                {{ paiement.reference_transaction }}
                <template v-if="paiement.prestataire"> · {{ paiement.prestataire }}</template>
              </p>
            </div>
            <div class="payment-controls">
              <select
                v-if="!paiement.prestataire"
                v-model="paiement.statut"
                @change="updatePaiementStatut(paiement)"
              >
                <option value="en_attente">En attente</option>
                <option value="valide">Validé</option>
                <option value="echoue">Échoué</option>
              </select>
              <span v-else class="status-chip" :class="paiement.statut">
                {{ paiementStatusLabel(paiement.statut) }}
              </span>
              <button
                type="button"
                class="ghost-button compact-button icon-button"
                :disabled="generatingReceiptId === paiement.id"
                @click="openRecu(paiement)"
                title="Reçu" aria-label="Reçu">
                <AppIcon v-if="generatingReceiptId === paiement.id" name="loader" class="is-spinning" />
                <AppIcon v-else name="receipt" />
                <span class="btn-label">{{ generatingReceiptId === paiement.id ? 'Ouverture...' : 'Reçu' }}</span>
              </button>
            </div>
          </div>
        </div>

        <p v-else class="empty-state">Aucun paiement ne correspond aux filtres sélectionnés.</p>

        <div v-if="listPagination.paiements.total > 0" class="list-pagination">
          <span>
            Page {{ listPagination.paiements.current_page }} sur {{ listPagination.paiements.last_page }} ·
            {{ listPagination.paiements.total }} paiement(s)
          </span>
          <div class="list-pagination-actions">
            <button
              type="button"
              class="ghost-button icon-button"
              :disabled="listPagination.paiements.current_page <= 1"
              @click="loadPaiementsPage(listPagination.paiements.current_page - 1)"
              title="Précédent" aria-label="Précédent">
              <AppIcon name="arrow-left" />
              <span class="btn-label">Précédent</span>
            </button>
            <button
              type="button"
              class="ghost-button icon-button"
              :disabled="listPagination.paiements.current_page >= listPagination.paiements.last_page"
              @click="loadPaiementsPage(listPagination.paiements.current_page + 1)"
              title="Suivant" aria-label="Suivant">
              <AppIcon name="arrow-right" />
              <span class="btn-label">Suivant</span>
            </button>
          </div>
        </div>
      </article>
    </section>
  </div>
</template>

<script setup>
/**
 * Tableau de bord super administrateur.
 *
 * Centralise la synthèse et les accès rapides. Les appels de gestion
 * (utilisateurs, écoles, classes) sont délégués aux modules dédiés via le
 * routeur ; cette vue ne fait qu'agréger et afficher.
 */
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, clearAuthSession, getStoredUser, setAuthSession } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'
import { confirm } from '../composables/useConfirm'

const router = useRouter()
const user = ref(getStoredUser())
const stats = ref({})
const loading = ref(true)
const ecoles = ref([])
const classes = ref([])
const ecolesPage = ref([])
const classesPage = ref([])
const parents = ref([])
const users = ref([])
const eleves = ref([])
const paiements = ref([])
const feedback = reactive({
  message: '',
  type: 'success',
})
const editing = reactive({
  ecoleId: null,
  classeId: null,
  userId: null,
  eleveId: null,
})
const saving = reactive({
  ecole: false,
  classe: false,
  user: false,
  eleve: false,
})
const showEcoleForm = ref(false)
const showClasseForm = ref(false)
const showUserForm = ref(false)
const showEleveForm = ref(false)
const usersPanel = ref(null)
const userEmailInput = ref(null)
const regeneratingCodeId = ref(null)
const deletingEleveId = ref(null)
const generatingReceiptId = ref(null)

const isEditingSelf = computed(
  () => editing.userId !== null && user.value?.id !== undefined && editing.userId === user.value.id
)
const emailVerified = computed(() => Boolean(user.value?.email_verified_at))
const resendingVerification = ref(false)

const eleveFilters = reactive({
  search: '',
  ecole_id: '',
  classe_id: '',
})

const listFilters = reactive({
  ecoles: {
    search: '',
    per_page: 25,
  },
  classes: {
    search: '',
    ecole_id: '',
    per_page: 25,
  },
  users: {
    search: '',
    role: '',
    per_page: 25,
  },
  paiements: {
    search: '',
    statut: '',
    ecole_id: '',
    per_page: 25,
  },
})

const listPagination = reactive({
  ecoles: {
    current_page: 1,
    last_page: 1,
    total: 0,
  },
  classes: {
    current_page: 1,
    last_page: 1,
    total: 0,
  },
  users: {
    current_page: 1,
    last_page: 1,
    total: 0,
  },
  paiements: {
    current_page: 1,
    last_page: 1,
    total: 0,
  },
})

const activeYearPeriod = computed(() => {
  const year = stats.value.annee_scolaire_active

  if (!year) {
    return 'Aucune période active'
  }

  return `Du ${formatDateOnly(year.date_debut)} au ${formatDateOnly(year.date_fin)}`
})

const filterClasses = computed(() => {
  if (!eleveFilters.ecole_id) {
    return classes.value
  }

  return classes.value.filter((classe) => String(classe.ecole_id) === String(eleveFilters.ecole_id))
})

const filteredEleves = computed(() => {
  const search = eleveFilters.search.toLowerCase()

  return eleves.value.filter((eleve) => {
    if (eleveFilters.ecole_id && String(eleve.ecole_id) !== String(eleveFilters.ecole_id)) {
      return false
    }

    if (eleveFilters.classe_id && String(eleve.classe_id) !== String(eleveFilters.classe_id)) {
      return false
    }

    if (!search) {
      return true
    }

    return [
      eleve.nom,
      eleve.prenom,
      eleve.parent?.nom,
      eleve.parent?.email,
      eleve.ecole?.nom,
      eleve.classe?.nom,
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase()
      .includes(search)
  })
})

const paiementsEnAttente = computed(() =>
  (paiements.value || []).filter((p) => p.statut === 'en_attente').length
)

const ecoleForm = reactive({
  nom: '',
  email: '',
  telephone: '',
  adresse: '',
})

const classeForm = reactive({
  nom: '',
  ecole_id: '',
})

const userForm = reactive({
  nom: '',
  email: '',
  telephone: '',
  password: '',
  role: 'parent',
})

const eleveForm = reactive({
  nom: '',
  prenom: '',
  date_naissance: '',
  parent_id: '',
  ecole_id: '',
  classe_id: '',
})

const eleveFormClasses = computed(() => {
  if (!eleveForm.ecole_id) {
    return []
  }

  return classes.value.filter((classe) => String(classe.ecole_id) === String(eleveForm.ecole_id))
})

function setFeedback(message, type = 'success') {
  feedback.message = message
  feedback.type = type
}

function resetEcoleForm() {
  editing.ecoleId = null
  ecoleForm.nom = ''
  ecoleForm.email = ''
  ecoleForm.telephone = ''
  ecoleForm.adresse = ''
}

function resetClasseForm() {
  editing.classeId = null
  classeForm.nom = ''
  classeForm.ecole_id = ''
}

function resetUserForm() {
  editing.userId = null
  userForm.nom = ''
  userForm.email = ''
  userForm.telephone = ''
  userForm.password = ''
  userForm.role = 'parent'
}

function resetEleveForm() {
  editing.eleveId = null
  eleveForm.nom = ''
  eleveForm.prenom = ''
  eleveForm.date_naissance = ''
  eleveForm.parent_id = ''
  eleveForm.ecole_id = ''
  eleveForm.classe_id = ''
}

function toggleEcoleForm() {
  showEcoleForm.value = !showEcoleForm.value
}

function closeEcoleForm() {
  showEcoleForm.value = false
  resetEcoleForm()
}

function toggleClasseForm() {
  showClasseForm.value = !showClasseForm.value
}

function closeClasseForm() {
  showClasseForm.value = false
  resetClasseForm()
}

function toggleUserForm() {
  showUserForm.value = !showUserForm.value
}

function closeUserForm() {
  showUserForm.value = false
  resetUserForm()
}

function toggleEleveForm() {
  if (showEleveForm.value) {
    closeEleveForm()
    return
  }

  resetEleveForm()
  showEleveForm.value = true
}

function closeEleveForm() {
  showEleveForm.value = false
  resetEleveForm()
}

function onEleveEcoleChange() {
  eleveForm.classe_id = ''
}

function buildQuery(params) {
  const query = new URLSearchParams()

  Object.entries(params).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) {
      query.set(key, String(value))
    }
  })

  return query.toString()
}

function syncListPagination(key, payload, page) {
  if (Array.isArray(payload)) {
    listPagination[key].current_page = 1
    listPagination[key].last_page = 1
    listPagination[key].total = payload.length
    return
  }

  listPagination[key].current_page = Number(payload.current_page || page)
  listPagination[key].last_page = Number(payload.last_page || 1)
  listPagination[key].total = Number(payload.total || 0)
}

async function loadEcolesPage(page = 1) {
  const { data } = await api.get(
    `/superadmin/ecoles?${buildQuery({ ...listFilters.ecoles, page })}`,
  )
  const rows = Array.isArray(data) ? data : data.data || []

  if (!Array.isArray(data) && rows.length === 0 && page > 1) {
    return loadEcolesPage(page - 1)
  }

  ecolesPage.value = rows
  syncListPagination('ecoles', data, page)
}

async function loadClassesPage(page = 1) {
  const { data } = await api.get(
    `/superadmin/classes?${buildQuery({ ...listFilters.classes, page })}`,
  )
  const rows = Array.isArray(data) ? data : data.data || []

  if (!Array.isArray(data) && rows.length === 0 && page > 1) {
    return loadClassesPage(page - 1)
  }

  classesPage.value = rows
  syncListPagination('classes', data, page)
}

async function loadUsersPage(page = 1) {
  const { data } = await api.get(
    `/superadmin/users?${buildQuery({ ...listFilters.users, page })}`,
  )
  const rows = Array.isArray(data) ? data : data.data || []

  if (!Array.isArray(data) && rows.length === 0 && page > 1) {
    return loadUsersPage(page - 1)
  }

  users.value = rows
  syncListPagination('users', data, page)
}

async function loadPaiementsPage(page = 1) {
  const { data } = await api.get(
    `/superadmin/paiements?${buildQuery({ ...listFilters.paiements, page })}`,
  )
  const rows = Array.isArray(data) ? data : data.data || []

  if (!Array.isArray(data) && rows.length === 0 && page > 1) {
    return loadPaiementsPage(page - 1)
  }

  paiements.value = rows
  syncListPagination('paiements', data, page)
}

async function loadBootstrap() {
  const { data } = await api.get('/superadmin/bootstrap')

  stats.value = data.dashboard
  eleves.value = data.eleves.data || data.eleves || []

  ecolesPage.value = data.ecoles.data || data.ecoles || []
  syncListPagination('ecoles', data.ecoles, data.ecoles.current_page || 1)

  classesPage.value = data.classes.data || data.classes || []
  syncListPagination('classes', data.classes, data.classes.current_page || 1)

  users.value = data.users.data || data.users || []
  syncListPagination('users', data.users, data.users.current_page || 1)

  paiements.value = data.paiements.data || data.paiements || []
  syncListPagination('paiements', data.paiements, data.paiements.current_page || 1)

  ecoles.value = data.options.ecoles || []
  classes.value = data.options.classes || []
  parents.value = data.options.parents || []
}

async function refreshOptions() {
  // Les trois référentiels (écoles, classes, parents) arrivent en une seule
  // réponse : trois allers-retours HTTP en moins à chaque rafraîchissement.
  const { data } = await api.get('/superadmin/options')

  ecoles.value = data.ecoles || []
  classes.value = data.classes || []
  parents.value = data.parents || []
}

async function refreshDashboard() {
  const [{ data: dashboardData }, { data: elevesData }] = await Promise.all([
    api.get('/superadmin/dashboard'),
    api.get('/superadmin/eleves?per_page=100'),
  ])

  stats.value = dashboardData
  eleves.value = elevesData.data || []

  await Promise.all([
    refreshOptions(),
    loadEcolesPage(listPagination.ecoles.current_page),
    loadClassesPage(listPagination.classes.current_page),
    loadUsersPage(listPagination.users.current_page),
    loadPaiementsPage(listPagination.paiements.current_page),
  ])
}

/*
 * Rafraîchissements ciblés après une action.
 *
 * `refreshDashboard()` recharge tout (7 requêtes). Après une action, seules
 * les données réellement touchées changent : on ne recharge que celles-là.
 * Cela divise par 3 à 4 le temps d'attente perçu après une création ou une
 * modification.
 */
async function refreshStatsAndEleves() {
  const [{ data: dashboardData }, { data: elevesData }] = await Promise.all([
    api.get('/superadmin/dashboard'),
    api.get('/superadmin/eleves?per_page=100'),
  ])
  stats.value = dashboardData
  eleves.value = elevesData.data || []
}

async function refreshAfterEcoleChange() {
  await Promise.all([
    refreshStatsAndEleves(),
    refreshOptions(),
    loadEcolesPage(listPagination.ecoles.current_page),
    loadClassesPage(listPagination.classes.current_page),
  ])
}

async function refreshAfterClasseChange() {
  await Promise.all([
    refreshStatsAndEleves(),
    refreshOptions(),
    loadClassesPage(listPagination.classes.current_page),
    loadEcolesPage(listPagination.ecoles.current_page),
  ])
}

async function refreshAfterUserChange() {
  await Promise.all([
    refreshStatsAndEleves(),
    refreshOptions(),
    loadUsersPage(listPagination.users.current_page),
  ])
}

async function refreshAfterEleveChange() {
  await refreshStatsAndEleves()
}

async function refreshAfterPaiementChange() {
  await Promise.all([
    refreshStatsAndEleves(),
    loadPaiementsPage(listPagination.paiements.current_page),
  ])
}

async function resetEcolesFilters() {
  listFilters.ecoles.search = ''
  listFilters.ecoles.per_page = 25
  await loadEcolesPage(1)
}

async function resetClassesFilters() {
  listFilters.classes.search = ''
  listFilters.classes.ecole_id = ''
  listFilters.classes.per_page = 25
  await loadClassesPage(1)
}

async function resetUsersFilters() {
  listFilters.users.search = ''
  listFilters.users.role = ''
  listFilters.users.per_page = 25
  await loadUsersPage(1)
}

async function resetPaiementsFilters() {
  listFilters.paiements.search = ''
  listFilters.paiements.statut = ''
  listFilters.paiements.ecole_id = ''
  listFilters.paiements.per_page = 25
  await loadPaiementsPage(1)
}

async function saveEcole() {
  saving.ecole = true
  setFeedback('')

  try {
    const payload = { ...ecoleForm }

    if (editing.ecoleId) {
      await api.put(`/superadmin/ecoles/${editing.ecoleId}`, payload)
      setFeedback('Ecole mise a jour avec succes.')
    } else {
      await api.post('/superadmin/ecoles', payload)
      setFeedback('Ecole ajoutee avec succes.')
    }

    await refreshAfterEcoleChange()
    closeEcoleForm()
  } catch (err) {
    setFeedback(extractError(err, "Impossible d'enregistrer l'ecole."), 'error')
  } finally {
    saving.ecole = false
  }
}

function editEcole(ecole) {
  editing.ecoleId = ecole.id
  ecoleForm.nom = ecole.nom
  ecoleForm.email = ecole.email
  ecoleForm.telephone = ecole.telephone || ''
  ecoleForm.adresse = ecole.adresse || ''
  showEcoleForm.value = true
}

async function deleteEcole(id) {
  const confirmed = await confirm({
    title: 'Supprimer une école',
    message:
      'L’école sera supprimée définitivement. L’opération est refusée si des classes, des élèves ou des paiements y sont associés.',
    confirmLabel: 'Supprimer l’école',
    cancelLabel: 'Annuler',
    tone: 'danger',
  })

  if (!confirmed) {
    return
  }

  try {
    await api.delete(`/superadmin/ecoles/${id}`)
    await refreshAfterEcoleChange()
    if (editing.ecoleId === id) {
      closeEcoleForm()
    }
    setFeedback('Ecole supprimee avec succes.')
  } catch (err) {
    setFeedback(extractError(err, "Impossible de supprimer l'ecole."), 'error')
  }
}

async function regenerateEcoleCode(ecole) {
  const confirmed = await confirm({
    title: 'Régénérer le code d’invitation',
    message: `L’ancien code de ${ecole.nom} ne fonctionnera plus. Les parents devront utiliser le nouveau code pour rejoindre l’école.`,
    confirmLabel: 'Régénérer le code',
    cancelLabel: 'Annuler',
    tone: 'primary',
  })

  if (!confirmed) {
    return
  }

  regeneratingCodeId.value = ecole.id
  setFeedback('')

  try {
    const { data } = await api.post(`/superadmin/ecoles/${ecole.id}/regenerate-code`)
    await refreshAfterEcoleChange()
    setFeedback(data.message || 'Code d’invitation régénéré avec succès.')
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de régénérer le code d’invitation.'), 'error')
  } finally {
    regeneratingCodeId.value = null
  }
}

async function saveClasse() {
  saving.classe = true
  setFeedback('')

  try {
    const payload = {
      nom: classeForm.nom,
      ecole_id: Number(classeForm.ecole_id),
    }

    if (editing.classeId) {
      await api.put(`/superadmin/classes/${editing.classeId}`, payload)
      setFeedback('Classe mise a jour avec succes.')
    } else {
      await api.post('/superadmin/classes', payload)
      setFeedback('Classe ajoutee avec succes.')
    }

    await refreshAfterClasseChange()
    closeClasseForm()
  } catch (err) {
    setFeedback(extractError(err, "Impossible d'enregistrer la classe."), 'error')
  } finally {
    saving.classe = false
  }
}

function editClasse(classe) {
  editing.classeId = classe.id
  classeForm.nom = classe.nom
  classeForm.ecole_id = String(classe.ecole_id)
  showClasseForm.value = true
}

async function deleteClasse(id) {
  const confirmed = await confirm({
    title: 'Supprimer une classe',
    message:
      'La classe sera supprimée définitivement. L’opération est refusée si des élèves ou des paiements y sont associés.',
    confirmLabel: 'Supprimer la classe',
    cancelLabel: 'Annuler',
    tone: 'danger',
  })

  if (!confirmed) {
    return
  }

  try {
    await api.delete(`/superadmin/classes/${id}`)
    await refreshAfterClasseChange()
    if (editing.classeId === id) {
      closeClasseForm()
    }
    setFeedback('Classe supprimee avec succes.')
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de supprimer la classe.'), 'error')
  }
}

async function saveUser() {
  saving.user = true
  setFeedback('')

  try {
    const isSelf = isEditingSelf.value
    const passwordChanged = Boolean(userForm.password)
    const payload = {
      nom: userForm.nom,
      email: userForm.email,
      telephone: userForm.telephone,
      role: userForm.role,
    }

    if (passwordChanged) {
      payload.password = userForm.password
    }

    if (editing.userId) {
      await api.put(`/superadmin/users/${editing.userId}`, payload)

      if (isSelf) {
        await refreshUser()
        setFeedback(
          passwordChanged
            ? 'Profil mis à jour. Votre mot de passe a été modifié.'
            : 'Profil mis à jour avec succès.'
        )
      } else {
        setFeedback('Utilisateur mis a jour avec succes.')
      }
    } else {
      await api.post('/superadmin/users', payload)
      setFeedback('Utilisateur ajoute avec succes.')
    }

    await refreshAfterUserChange()
    closeUserForm()
  } catch (err) {
    setFeedback(extractError(err, "Impossible d'enregistrer l'utilisateur."), 'error')
  } finally {
    saving.user = false
  }
}

function editUser(item) {
  editing.userId = item.id
  userForm.nom = item.nom
  userForm.email = item.email
  userForm.telephone = item.telephone || ''
  userForm.password = ''
  userForm.role = item.role
  showUserForm.value = true
}

async function openProfileFromAppbar() {
  if (!user.value) {
    return
  }

  editUser(user.value)
  await nextTick()
  usersPanel.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  userEmailInput.value?.focus({ preventScroll: true })
}

async function deleteUser(item) {
  if (item.role === 'superadmin') {
    setFeedback('Impossible de supprimer un administrateur.', 'error')
    return
  }

  const confirmed = await confirm({
    title: 'Supprimer un utilisateur',
    message: `Le compte de ${item.nom} sera définitivement supprimé.`,
    confirmLabel: 'Supprimer',
    cancelLabel: 'Annuler',
    tone: 'danger',
  })
  if (!confirmed) {
    return
  }

  try {
    await api.delete(`/superadmin/users/${item.id}`)
    await refreshAfterUserChange()
    if (editing.userId === item.id) {
      closeUserForm()
    }
    setFeedback('Utilisateur supprime avec succes.')
  } catch (err) {
    setFeedback(extractError(err, "Impossible de supprimer l'utilisateur."), 'error')
  }
}

async function saveEleve() {
  saving.eleve = true
  setFeedback('')

  const isEditing = Boolean(editing.eleveId)
  const payload = {
    nom: eleveForm.nom,
    prenom: eleveForm.prenom || null,
    date_naissance: eleveForm.date_naissance || null,
    parent_id: Number(eleveForm.parent_id),
    ecole_id: Number(eleveForm.ecole_id),
    classe_id: Number(eleveForm.classe_id),
  }

  try {
    if (isEditing) {
      await api.put(`/superadmin/eleves/${editing.eleveId}`, payload)
      setFeedback('Élève mis à jour avec succès.')
    } else {
      await api.post('/superadmin/eleves', payload)
      setFeedback('Élève ajouté avec succès.')
    }

    await refreshAfterEleveChange()
    closeEleveForm()
  } catch (err) {
    setFeedback(
      extractError(err, isEditing ? "Impossible de modifier l'élève." : "Impossible d'ajouter l'élève."),
      'error',
    )
  } finally {
    saving.eleve = false
  }
}

function editEleve(eleve) {
  setFeedback('')
  editing.eleveId = eleve.id
  eleveForm.nom = eleve.nom || ''
  eleveForm.prenom = eleve.prenom || ''
  eleveForm.date_naissance = eleve.date_naissance ? String(eleve.date_naissance).slice(0, 10) : ''
  eleveForm.parent_id = String(eleve.parent_id)
  eleveForm.ecole_id = String(eleve.ecole_id)
  eleveForm.classe_id = String(eleve.classe_id)
  showEleveForm.value = true
}

async function deleteEleve(eleve) {
  if (Number(eleve.paiements_count || 0) > 0 || Number(eleve.factures_count || 0) > 0) {
    setFeedback(
      'Impossible de supprimer cet élève : un historique de paiements ou une facture y est associé.',
      'error',
    )
    return
  }

  const label = `${eleve.nom} ${eleve.prenom || ''}`.trim()
  const confirmed = await confirm({
    title: 'Supprimer un élève',
    message: `${label} sera définitivement supprimé.`,
    confirmLabel: 'Supprimer',
    cancelLabel: 'Annuler',
    tone: 'danger',
  })

  if (!confirmed) {
    return
  }

  deletingEleveId.value = eleve.id
  setFeedback('')

  try {
    await api.delete(`/superadmin/eleves/${eleve.id}`)

    if (editing.eleveId === eleve.id) {
      closeEleveForm()
    }

    await refreshAfterEleveChange()
    setFeedback('Élève supprimé avec succès.')
  } catch (err) {
    setFeedback(extractError(err, "Impossible de supprimer l'élève."), 'error')
  } finally {
    deletingEleveId.value = null
  }
}

async function updatePaiementStatut(paiement) {
  try {
    await api.put(`/superadmin/paiements/${paiement.id}/statut`, {
      statut: paiement.statut,
    })
    await refreshAfterPaiementChange()
    setFeedback('Statut du paiement mis a jour.')
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de mettre a jour le paiement.'), 'error')
    try {
      await refreshAfterPaiementChange()
    } catch {
      // Le rechargement ne doit pas masquer le message d'erreur du serveur.
    }
  }
}

async function openRecu(paiement) {
  generatingReceiptId.value = paiement.id
  setFeedback('')

  try {
    const { data } = await api.post(`/superadmin/paiements/${paiement.id}/recu`)
    const code = data.recu?.code

    if (!code) {
      throw new Error('Code de reçu manquant.')
    }

    await router.push({ name: 'superadmin-receipt', params: { code } })
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de générer le reçu.'), 'error')
  } finally {
    generatingReceiptId.value = null
  }
}

function extractError(err, fallback) {
  const validationErrors = err.response?.data?.errors
  return validationErrors
    ? Object.values(validationErrors).flat().join(' ')
    : err.response?.data?.message || fallback
}

function paiementStatusLabel(statut) {
  return (
    {
      en_attente: 'En attente',
      valide: 'Validé',
      echoue: 'Échoué',
    }[statut] || statut
  )
}

function formatRole(role) {
  return role === 'superadmin' ? 'Administrateur' : 'Parent'
}

function formatCurrency(value) {
  return new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: 'XOF',
    maximumFractionDigits: 0,
  }).format(Number(value || 0))
}

function formatDateOnly(value) {
  if (!value) {
    return '-'
  }

  const date = new Date(String(value).slice(0, 10))

  if (Number.isNaN(date.getTime())) {
    return '-'
  }

  return new Intl.DateTimeFormat('fr-FR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(date)
}

async function refreshUser() {
  const { data } = await api.get('/me')
  user.value = data

  const token = localStorage.getItem('token')
  if (token) {
    setAuthSession({
      token,
      user: data,
      role: data.role,
    })
  }
}

async function resendVerification() {
  resendingVerification.value = true
  setFeedback('')

  try {
    const { data } = await api.post('/email/verification-notification')
    await refreshUser()
    setFeedback(data.message || 'Un nouvel email de vérification a été envoyé.')
  } catch (err) {
    setFeedback(extractError(err, "Impossible d'envoyer l'email de vérification."), 'error')
  } finally {
    resendingVerification.value = false
  }
}

async function logout() {
  try {
    await api.post('/logout')
  } catch {
    // Session deja expiree.
  } finally {
    clearAuthSession()
    router.push('/login')
  }
}

onMounted(async () => {
  try {
    await Promise.all([refreshUser(), loadBootstrap()])
  } catch {
    clearAuthSession()
    router.push('/login')
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
/*
 * Tableau de bord admin : fond ivoire dégradé et espace supérieur pour la
 * barre flottante.
 */
.dashboard-shell {
  --card-border: rgba(16, 35, 63, 0.18);
  --card-bg: linear-gradient(145deg, rgba(255, 253, 248, 0.98), rgba(251, 248, 241, 0.94));
  --card-shadow: 0 1px 0 rgba(255, 253, 248, 0.92) inset, 0 20px 44px rgba(16, 35, 63, 0.07);
  --card-shadow-hover: 0 1px 0 rgba(255, 253, 248, 0.96) inset, 0 28px 60px rgba(16, 35, 63, 0.13);

  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.18), transparent 28%),
    radial-gradient(circle at top right, rgba(138, 106, 47, 0.14), transparent 24%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 48%, var(--sp-ivory) 100%);
}

.dashboard-backdrop {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 36px 36px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.38), transparent 80%);
  pointer-events: none;
}

.dashboard-shell > :not(.dashboard-backdrop):not(.floating-appbar) {
  position: relative;
  z-index: 1;
}

.hero-card,
.panel,
.stat-card {
  background: var(--card-bg);
  border: 1px solid var(--card-border);
  box-shadow: var(--card-shadow);
  backdrop-filter: blur(16px);
  transition:
    transform 280ms cubic-bezier(0.22, 1, 0.36, 1),
    box-shadow 280ms ease,
    border-color 280ms ease;
}

.record-card,
.payment-row,
.table-shell {
  background: linear-gradient(145deg, rgba(255, 253, 248, 0.97), rgba(251, 248, 241, 0.92));
  border: 1px solid rgba(16, 35, 63, 0.14);
  box-shadow: 0 1px 0 rgba(255, 253, 248, 0.9) inset, 0 8px 24px rgba(16, 35, 63, 0.045);
  transition:
    transform 240ms ease,
    box-shadow 240ms ease,
    border-color 240ms ease,
    background-color 240ms ease;
}

.hero-card {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 22px;
  overflow: hidden;
  padding: clamp(24px, 3vw, 34px);
  border-radius: 24px;
  background:
    radial-gradient(circle at 92% 10%, rgba(198, 161, 91, 0.15), transparent 32%),
    radial-gradient(circle at 2% 100%, rgba(138, 106, 47, 0.12), transparent 30%),
    linear-gradient(135deg, rgba(255, 253, 248, 0.99), rgba(251, 248, 241, 0.94));
}

.hero-card::after {
  position: absolute;
  top: -96px;
  right: -64px;
  width: 260px;
  height: 260px;
  border: 1px solid rgba(198, 161, 91, 0.14);
  border-radius: 50%;
  box-shadow:
    0 0 0 28px rgba(198, 161, 91, 0.045),
    0 0 0 58px rgba(138, 106, 47, 0.03);
  content: '';
  pointer-events: none;
  transition: transform 420ms ease, opacity 420ms ease;
}

.hero-card > * {
  position: relative;
  z-index: 1;
}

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
  max-width: 640px;
  margin: 12px 0 0;
  color: var(--sp-muted);
  line-height: 1.6;
}

.hero-main {
  max-width: 760px;
}

.hero-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding-top: 20px;
  border-top: 1px solid rgba(198, 161, 91, 0.22);
}

.hero-action {
  position: relative;
  display: inline-grid;
  flex: 0 0 auto;
  width: 46px;
  height: 46px;
  padding: 0;
  place-items: center;
  border: 1px solid rgba(16, 35, 63, 0.14);
  border-radius: 14px;
  background: var(--sp-paper);
  box-shadow: 0 6px 16px rgba(16, 35, 63, 0.06);
  color: var(--sp-navy);
  cursor: pointer;
  transition:
    transform 180ms ease,
    border-color 180ms ease,
    background-color 180ms ease,
    color 180ms ease,
    box-shadow 180ms ease;
}

.hero-action svg {
  width: 20px;
  height: 20px;
  fill: none;
  stroke: currentColor;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-width: 1.65;
}

.hero-action.is-primary {
  border-color: rgba(198, 161, 91, 0.6);
  background: linear-gradient(145deg, var(--sp-navy), var(--sp-navy-soft));
  box-shadow: 0 10px 22px rgba(16, 35, 63, 0.18);
  color: #f2e4c4;
}

.hero-action:hover,
.hero-action:focus-visible {
  border-color: rgba(198, 161, 91, 0.72);
  background: var(--sp-navy);
  box-shadow: 0 12px 26px rgba(16, 35, 63, 0.2);
  color: #f2e4c4;
  transform: translateY(-2px);
}

.hero-action.is-primary:hover,
.hero-action.is-primary:focus-visible {
  background: linear-gradient(145deg, var(--sp-navy-soft), var(--sp-navy));
}

.hero-action:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.32);
  outline-offset: 3px;
}

.hero-action::after {
  position: absolute;
  z-index: 5;
  bottom: calc(100% + 12px);
  left: 50%;
  padding: 7px 11px;
  border: 1px solid rgba(198, 161, 91, 0.4);
  border-radius: 9px;
  background: var(--sp-navy);
  box-shadow: 0 12px 26px rgba(16, 35, 63, 0.24);
  color: var(--sp-ivory-soft);
  content: attr(data-tooltip);
  font-size: 0.74rem;
  font-weight: 700;
  letter-spacing: 0.01em;
  white-space: nowrap;
  opacity: 0;
  pointer-events: none;
  transform: translate(-50%, 4px);
  transition: opacity 160ms ease, transform 160ms ease;
}

.hero-action::before {
  position: absolute;
  z-index: 5;
  bottom: calc(100% + 7px);
  left: 50%;
  width: 8px;
  height: 8px;
  border-right: 1px solid rgba(198, 161, 91, 0.4);
  border-bottom: 1px solid rgba(198, 161, 91, 0.4);
  background: var(--sp-navy);
  content: '';
  opacity: 0;
  pointer-events: none;
  transform: translate(-50%, 4px) rotate(45deg);
  transition: opacity 160ms ease, transform 160ms ease;
}

.hero-action:hover::after,
.hero-action:focus-visible::after {
  opacity: 1;
  transform: translate(-50%, 0);
}

.hero-action:hover::before,
.hero-action:focus-visible::before {
  opacity: 1;
  transform: translate(-50%, 0) rotate(45deg);
}

.hero-action:first-child::after {
  left: 0;
  transform: translate(0, 4px);
}

.hero-action:first-child:hover::after,
.hero-action:first-child:focus-visible::after {
  transform: translate(0, 0);
}

.hero-action:first-child::before {
  left: 19px;
  transform: translate(0, 4px) rotate(45deg);
}

.hero-action:first-child:hover::before,
.hero-action:first-child:focus-visible::before {
  transform: translate(0, 0) rotate(45deg);
}

.identity-chip,
.chip,
.badge {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border-radius: 999px;
  padding: 10px 14px;
  font-weight: 700;
}

.identity-chip,
.chip,
.badge-soft {
  background: #f1e7d3;
  color: var(--sp-gold-dark);
}

.badge-dark {
  background: #f1e7d3;
  color: var(--sp-navy);
}

.identity-dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--sp-gold);
}

.feedback-banner {
  margin: 20px 0 0;
  border-radius: 14px;
  padding: 14px 18px;
  font-weight: 700;
}

.verification-banner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  margin: 20px 0 0;
  border: 1px solid rgba(198, 161, 91, 0.35);
  border-left: 4px solid var(--sp-gold);
  border-radius: 14px;
  padding: 18px 20px;
  background: linear-gradient(135deg, #fbf3e3, #f8efe0);
  box-shadow: 0 14px 34px rgba(16, 35, 63, 0.08);
  color: var(--sp-gold-dark);
}

.verification-copy {
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.verification-icon {
  display: grid;
  flex: 0 0 auto;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  background: var(--sp-gold);
  color: var(--sp-paper);
  font-weight: 800;
}

.verification-banner strong {
  display: block;
  color: #6d5426;
}

.verification-banner p {
  margin: 4px 0 0;
  font-size: 0.92rem;
  line-height: 1.5;
}

@media (max-width: 640px) {
  .verification-banner {
    flex-direction: column;
    align-items: flex-start;
  }
}

.feedback-banner.success {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.feedback-banner.error {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.stats-grid,
.content-grid {
  display: grid;
  gap: 24px;
  margin-top: 24px;
}

.stats-grid {
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

.content-grid {
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-items: stretch;
}

.stats-grid > *,
.content-grid > * {
  min-width: 0;
}

.large-bottom {
  grid-template-columns: minmax(0, 1.55fr) minmax(280px, 0.85fr);
  align-items: stretch;
}

.stat-card {
  position: relative;
  display: flex;
  flex-direction: column;
  min-height: 150px;
  overflow: hidden;
  padding: 24px;
  border-radius: 20px;
}

.stat-card::after {
  position: absolute;
  right: -40px;
  bottom: -58px;
  width: 170px;
  height: 170px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(198, 161, 91, 0.16), transparent 68%);
  content: '';
  pointer-events: none;
  transition: transform 360ms ease, opacity 360ms ease;
}

.stat-card > * {
  position: relative;
  z-index: 1;
}

.stat-card strong {
  display: block;
  margin-top: 8px;
  overflow-wrap: anywhere;
  color: var(--sp-ink);
  font-size: clamp(1.6rem, 2.35vw, 2rem);
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.025em;
  line-height: 1.08;
}

.stat-card p {
  max-width: 34ch;
  margin: auto 0 0;
  padding-top: 12px;
  color: var(--sp-muted);
  line-height: 1.45;
}

.stat-card.teal {
  background:
    radial-gradient(circle at 92% 12%, rgba(198, 161, 91, 0.14), transparent 38%),
    linear-gradient(160deg, rgba(247, 242, 232, 0.99), rgba(255, 253, 248, 0.94));
}

.stat-card.blue {
  background:
    radial-gradient(circle at 92% 12%, rgba(198, 161, 91, 0.14), transparent 38%),
    linear-gradient(160deg, rgba(251, 248, 241, 0.99), rgba(255, 253, 248, 0.94));
}

.stat-card.gold {
  background:
    radial-gradient(circle at 92% 12%, rgba(198, 161, 91, 0.17), transparent 38%),
    linear-gradient(160deg, rgba(251, 248, 241, 0.99), rgba(255, 253, 248, 0.94));
}

.stat-card.violet {
  background:
    radial-gradient(circle at 92% 12%, rgba(198, 161, 91, 0.16), transparent 38%),
    linear-gradient(160deg, rgba(251, 248, 241, 0.99), rgba(255, 253, 248, 0.94));
}

.stat-card.dark {
  background:
    radial-gradient(circle at 92% 12%, rgba(198, 161, 91, 0.2), transparent 38%),
    linear-gradient(135deg, var(--sp-ink), var(--sp-navy-soft));
}

.stat-card.dark,
.stat-card.dark strong,
.stat-card.dark p,
.stat-card.dark .stat-label {
  color: var(--sp-ivory-soft);
}

.panel {
  position: relative;
  min-width: 0;
  height: 420px;
  overflow-y: auto;
  padding: clamp(20px, 2.2vw, 26px);
  border-radius: 22px;
}

.panel::before {
  position: absolute;
  top: 0;
  right: clamp(20px, 2.2vw, 26px);
  left: clamp(20px, 2.2vw, 26px);
  height: 1px;
  background: linear-gradient(90deg, transparent, rgba(198, 161, 91, 0.32), rgba(198, 161, 91, 0.2), transparent);
  content: '';
  pointer-events: none;
}

.panel-head {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 14px 16px;
  margin-bottom: 18px;
}

.panel-head > div {
  min-width: 0;
}

.panel-head .chip,
.panel-head .primary-button,
.panel-head .secondary-button {
  flex: 0 0 auto;
}

.stack-form,
.inline-form,
.records-list,
.payments-list {
  display: grid;
  gap: 14px;
}

.inline-form {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
}

.records-list,
.table-shell,
.payments-list {
  margin-top: 22px;
}

.record-card,
.payment-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 14px 18px;
  padding: 16px 18px;
  border-radius: 14px;
}

.record-card > div:first-child,
.payment-row > div:first-child {
  min-width: 0;
}

.payment-controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
}

.payment-reference {
  font-size: 0.78rem;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: #8a7f6d;
}

.record-card > .school-code-row {
  grid-column: 1 / -1;
}

.record-card > .record-actions {
  grid-area: actions;
  justify-self: end;
}

.record-card {
  grid-template-areas:
    'main actions';
}

.record-card > div:first-child {
  grid-area: main;
}

.record-card p,
.payment-row p {
  overflow-wrap: anywhere;
  line-height: 1.45;
}

.record-card p,
.payment-row p,
.inline-hint {
  margin: 6px 0 0;
  color: var(--sp-muted);
}

.inline-hint {
  padding-top: 6px;
}

.students-panel {
  margin-top: 24px;
}

.student-form {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr));
}

.student-toolbar {
  display: grid;
  grid-template-columns: minmax(220px, 1.6fr) minmax(160px, 1fr) minmax(160px, 1fr) auto;
  align-items: center;
  gap: 12px;
  padding: 14px 16px;
  border: 1px solid rgba(16, 35, 63, 0.18);
  border-radius: 14px;
  background: linear-gradient(145deg, rgba(255, 253, 248, 0.96), rgba(251, 248, 241, 0.9));
  box-shadow: 0 1px 0 rgba(255, 253, 248, 0.9) inset, 0 8px 24px rgba(16, 35, 63, 0.045);
  margin-top: 22px;
}

.student-toolbar .chip {
  justify-self: end;
  white-space: nowrap;
}

.list-toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid rgba(16, 35, 63, 0.18);
  border-radius: 14px;
  background: linear-gradient(145deg, rgba(255, 253, 248, 0.96), rgba(251, 248, 241, 0.9));
  box-shadow: 0 1px 0 rgba(255, 253, 248, 0.9) inset, 0 8px 24px rgba(16, 35, 63, 0.045);
  margin-top: 18px;
}

.list-toolbar input[type='search'] {
  flex: 1 1 240px;
  min-width: 180px;
  border-radius: 13px;
}

.list-toolbar select {
  flex: 0 1 180px;
  width: auto;
  border-radius: 13px;
}

.list-toolbar .chip {
  margin-left: auto;
  white-space: nowrap;
}

.list-pagination {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 12px 16px;
  border: 1px solid rgba(16, 35, 63, 0.16);
  border-radius: 14px;
  background: linear-gradient(145deg, rgba(255, 253, 248, 0.92), rgba(251, 248, 241, 0.86));
  color: var(--sp-muted);
  font-weight: 650;
}

.list-pagination-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.students-panel .table-shell {
  margin-top: 16px;
}

.table-subtext {
  display: block;
  margin-top: 4px;
  color: var(--sp-muted);
  font-size: 0.78rem;
}

.empty-state {
  padding: 28px 10px;
  color: var(--sp-muted);
  text-align: center;
}

.field-hint {
  color: var(--sp-muted);
  font-size: 0.8rem;
  line-height: 1.4;
}

.school-code-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  padding-top: 12px;
  border-top: 1px solid rgba(16, 35, 63, 0.12);
}

.school-code-label {
  color: var(--sp-muted);
  font-size: 0.76rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.school-code {
  padding: 6px 10px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 10px;
  background: var(--sp-ivory-warm);
  color: var(--sp-ink);
  font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: 0.9rem;
  font-weight: 800;
  letter-spacing: 0.12em;
}

.compact-button {
  padding: 8px 12px;
  border-radius: 12px;
  font-size: 0.8rem;
}

.wide-panel {
  min-width: 0;
}

.table-shell {
  max-width: 100%;
  overflow: auto;
  border-radius: 14px;
  scrollbar-gutter: stable;
}

.table-shell table {
  width: 100%;
  min-width: 720px;
  border-collapse: collapse;
}

.table-shell th,
.table-shell td {
  padding: 15px 18px;
  text-align: left;
  border-bottom: 1px solid #e8e0d3;
}

.table-shell th {
  background: rgba(251, 248, 241, 0.92);
  color: var(--sp-muted);
  font-size: 0.8rem;
  text-transform: uppercase;
  letter-spacing: 0.08em;
}

.table-shell td {
  overflow-wrap: anywhere;
  color: var(--sp-muted);
  font-size: 0.9rem;
  line-height: 1.45;
}

.table-shell tbody tr {
  transition: background-color 180ms ease;
}

.table-shell tbody tr:hover {
  background: rgba(247, 242, 232, 0.7);
}

.table-shell tbody tr:last-child td {
  border-bottom: 0;
}

.record-actions,
.form-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.full-span {
  grid-column: 1 / -1;
}

input,
select,
textarea,
button {
  font: inherit;
}

input,
select,
textarea {
  width: 100%;
  border: 1px solid #ded5c5;
  border-radius: 12px;
  padding: 14px 16px;
  background: rgba(255, 253, 248, 0.96);
  color: var(--sp-ink);
}

input:focus,
select:focus,
textarea:focus {
  outline: 2px solid rgba(198, 161, 91, 0.2);
  border-color: var(--sp-gold);
}

button {
  border: none;
  border-radius: 12px;
  padding: 12px 16px;
  font-weight: 700;
  cursor: pointer;
  transition:
    transform 180ms ease,
    box-shadow 180ms ease,
    background-color 180ms ease,
    opacity 180ms ease;
}

.primary-button {
  background: linear-gradient(135deg, var(--sp-gold-dark), var(--sp-navy));
  box-shadow: 0 9px 20px rgba(138, 106, 47, 0.16);
  color: white;
}

.secondary-button {
  background: linear-gradient(135deg, var(--sp-ink), var(--sp-muted));
  box-shadow: 0 9px 20px rgba(16, 35, 63, 0.14);
  color: white;
}

.ghost-button {
  background: var(--sp-neutral-soft);
  color: var(--sp-ink);
}

.danger-button {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.primary-button:hover:not(:disabled),
.secondary-button:hover:not(:disabled) {
  box-shadow: 0 13px 26px rgba(138, 106, 47, 0.24);
  transform: translateY(-1px);
}

.ghost-button:hover:not(:disabled) {
  background: #e5ddcf;
}

.danger-button:hover:not(:disabled) {
  background: #f6d3ce;
}

button:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.payments-panel select {
  width: auto;
  min-width: 138px;
}

.fade-slide-enter-active,
.fade-slide-leave-active {
  transition: all 0.25s ease;
}

.fade-slide-enter-from,
.fade-slide-leave-to {
  opacity: 0;
  transform: translateY(-10px);
}

@media (hover: hover) and (pointer: fine) {
  .hero-card:hover,
  .panel:hover,
  .stat-card:hover {
    border-color: rgba(198, 161, 91, 0.3);
    box-shadow: var(--card-shadow-hover);
    transform: translateY(-4px);
  }

  .record-card:hover,
  .payment-row:hover,
  .table-shell:hover {
    border-color: rgba(198, 161, 91, 0.24);
    box-shadow: 0 1px 0 rgba(255, 253, 248, 0.95) inset, 0 16px 34px rgba(16, 35, 63, 0.09);
    transform: translateY(-2px);
  }

  .hero-card:hover::after {
    opacity: 0.92;
    transform: translate(-4px, 4px) scale(1.04);
  }

  .stat-card:hover::after {
    opacity: 1;
    transform: scale(1.14);
  }
}

@media (prefers-reduced-motion: reduce) {
  .hero-card,
  .panel,
  .stat-card,
  .record-card,
  .payment-row,
  .table-shell,
  .hero-card::after,
  .stat-card::after,
  button,
  .table-shell tbody tr {
    transition: none;
  }

  .hero-card:hover,
  .panel:hover,
  .stat-card:hover,
  .record-card:hover,
  .payment-row:hover,
  .table-shell:hover {
    transform: none;
  }
}

@media (max-width: 1100px) {
  .content-grid {
    grid-template-columns: 1fr;
  }

  .stats-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 760px) {
  .dashboard-shell {
    padding: 132px 14px 28px;
  }

  .hero-card,
  .panel-head {
    flex-direction: column;
    align-items: flex-start;
  }

  .hero-actions {
    width: 100%;
    align-items: flex-start;
  }

  .stats-grid,
  .content-grid {
    grid-template-columns: 1fr;
  }

  .student-toolbar {
    grid-template-columns: 1fr;
  }

  .student-toolbar .chip {
    justify-self: start;
  }

  .record-card,
  .payment-row {
    grid-template-columns: 1fr;
    align-items: start;
  }

  .payment-controls {
    justify-content: flex-start;
    width: 100%;
  }

  .record-card {
    grid-template-areas:
      'main'
      'actions';
  }

  .record-card:has(.school-code-row) {
    grid-template-areas:
      'main'
      'code'
      'actions';
  }

  .record-card > .record-actions {
    justify-self: start;
    width: 100%;
  }

  .record-card > .school-code-row {
    gap: 10px;
  }

  .list-toolbar input[type='search'],
  .list-toolbar select {
    flex: 1 1 100%;
    width: 100%;
  }

  .list-toolbar .chip {
    margin-left: 0;
  }

  .list-pagination-actions button {
    flex: 1 1 0;
  }

  .table-shell th,
  .table-shell td {
    padding: 12px;
    white-space: nowrap;
  }
}

@media (max-width: 480px) {
  .dashboard-shell {
    padding-inline: 10px;
  }

  .hero-card,
  .panel,
  .stat-card {
    border-radius: 16px;
  }

  .hero-card h1 {
    font-size: 1.75rem;
  }

  .hero-card {
    padding: 20px;
  }

  .hero-actions {
    gap: 6px;
    padding-top: 16px;
  }

  .hero-action {
    width: 40px;
    height: 40px;
    border-radius: 12px;
  }

  .hero-action svg {
    width: 18px;
    height: 18px;
  }

  .panel-head .primary-button,
  .form-actions button,
  .record-card > .record-actions,
  .record-card > .record-actions button {
    width: 100%;
  }

  .record-card,
  .payment-row {
    align-items: flex-start;
    padding: 14px;
  }

  .payments-panel select {
    width: 100%;
  }
}
/* ===== Thème Héritage académique ===== */
.hero-card h1,
.panel h2,
.stat-card strong,
.fees-total strong,
.year-title strong {
  font-family: var(--sp-font-display);
  font-weight: 600;
  letter-spacing: -0.015em;
}

.stat-card strong {
  overflow-wrap: normal;
  font-size: clamp(1.45rem, 1.9vw, 1.65rem);
  word-break: keep-all;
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

.stat-card.skeleton {
  background: linear-gradient(90deg, #ece8df 25%, #f5f1e8 50%, #ece8df 75%);
  background-size: 200% 100%;
  animation: skeleton-shimmer 1.4s ease-in-out infinite;
  border: none;
  box-shadow: none;
  min-height: 118px;
}

@keyframes skeleton-shimmer {
  0% { background-position: 200% 0; }
  100% { background-position: -200% 0; }
}

</style>
