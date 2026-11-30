<template>
  <!--
    Tableau de bord parent.

    Vue d'ensemble de la scolarité des enfants liés au compte : frais à
    régler, soldes, historique des paiements et accès aux reçus. Les données
    sont chargées côté serveur et les paiements validés mettent les soldes à
    jour automatiquement.
  -->
  <div class="parent-shell">
    <!-- Fond décoratif : grille estompée, sans interaction. -->
    <div class="parent-backdrop"></div>

    <!-- Barre de navigation commune. -->
    <DashboardAppBar
      :user="user"
      status="Compte actif"
      home-path="/parent"
      @logout="logout"
      @edit-profile="openProfileFromAppbar"
    />

    <header class="hero-card">
      <div class="hero-main">
        <p class="eyebrow">Espace Parent</p>
        <h1>Bonjour {{ user?.nom || 'Parent' }}</h1>
        <p class="hero-copy">
          Suivez vos enfants, reglez les frais de scolarite et gardez une vue claire sur les paiements deja effectues.
        </p>
      </div>

      <div class="hero-actions" role="group" aria-label="Actions rapides du compte parent">
        <button
          type="button"
          class="hero-action is-primary"
          data-tooltip="Mes reçus"
          aria-label="Mes reçus"
          @click="router.push('/parent/recus')"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M6 3h12a1 1 0 0 1 1 1v17l-3-2-2 2-2-2-2 2-2-2-3 2V4a1 1 0 0 1 1-1Z" />
            <path d="M9 8h6M9 12h6M9 16h4" />
          </svg>
        </button>

        <button
          type="button"
          class="hero-action"
          data-tooltip="Vérifier un reçu"
          aria-label="Vérifier un reçu"
          @click="router.push('/recus')"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M12 3.5 19 6.5v5.1c0 4.1-2.8 7.4-7 9.9-4.2-2.5-7-5.8-7-9.9V6.5l7-3Z" />
            <path d="m9 12 2.2 2.2L15.5 10" />
          </svg>
        </button>

        <button
          v-if="!emailVerified"
          type="button"
          class="hero-action"
          :class="{ 'is-loading': resendingVerification }"
          :data-tooltip="resendingVerification ? 'Envoi en cours…' : 'Renvoyer l’email'"
          :aria-label="
            resendingVerification
              ? 'Envoi de l’email de vérification en cours'
              : 'Renvoyer l’email de vérification'
          "
          :disabled="resendingVerification"
          @click="resendVerification"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M20.5 3.5 3.5 10.5l6.7 2.4 2.4 6.7 7.9-16.1Z" />
            <path d="m10.2 12.9 4.3-4.3" />
          </svg>
        </button>

        <button
          v-if="!telephoneVerified"
          type="button"
          class="hero-action"
          data-tooltip="Vérifier mon numéro"
          aria-label="Vérifier mon numéro de téléphone"
          @click="openPhonePanel"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <rect x="7" y="2.5" width="10" height="19" rx="2.6" />
            <path d="M10.5 5.2h3" />
            <path d="m9.5 13 1.8 1.8 3.4-3.4" />
          </svg>
        </button>
      </div>
    </header>

    <section v-if="!emailVerified" class="verification-banner" role="status">
      <div class="verification-copy">
        <span class="verification-icon" aria-hidden="true">!</span>
        <div>
          <strong>Vérifiez votre adresse email</strong>
          <p>
            Un email de confirmation a été envoyé à {{ user?.email || 'votre adresse' }}. La
            vérification est nécessaire pour ajouter, modifier ou supprimer un élève et pour
            effectuer un paiement. Après avoir cliqué sur le lien, rechargez cette page si
            nécessaire.
          </p>
        </div>
      </div>
    </section>

    <section
      v-if="!telephoneVerified && !showPhonePanel"
      class="verification-banner phone-verification-banner"
      role="status"
    >
      <div class="verification-copy">
        <span class="verification-icon" aria-hidden="true">SMS</span>
        <div>
          <strong>Vérifiez votre numéro de téléphone</strong>
          <p>
            Un code par SMS confirme votre numéro {{ telephoneAffiche }}. Cette étape renforce
            la sécurité de votre compte avant les paiements.
          </p>
        </div>
      </div>
    </section>

    <section
      v-if="soldeGeneral > 0"
      class="verification-banner payment-alert-banner"
      role="status"
    >
      <div class="verification-copy">
        <span class="verification-icon" aria-hidden="true">€</span>
        <div>
          <strong>Solde impayé : {{ formatCurrency(soldeGeneral) }}</strong>
          <p>
            Des frais restent à régler sur les factures de vos enfants. Cliquez ci-dessous pour
            procéder au paiement.
          </p>
        </div>
      </div>
      <button
        type="button"
        class="primary-button icon-button"
        title="Régler maintenant"
        aria-label="Régler maintenant"
        @click="scrollToPaymentPanel"
      >
        <AppIcon name="credit-card" />
        <span class="btn-label">Régler maintenant</span>
      </button>
    </section>

    <p v-if="feedback.message" :class="['feedback-banner', feedback.type]">{{ feedback.message }}</p>

    <p v-if="paiementConfig.chargee && paiementConfig.simulation" class="simulation-banner">
      <strong>Mode démonstration local.</strong>
      Le guichet simulé remplace CinetPay : aucun montant réel n’est débité. Le parcours complet
      (confirmation, statut et reçu) peut être testé sans clé marchand.
    </p>

    <p
      v-else-if="paiementConfig.chargee && !paiementConfig.disponible"
      class="feedback-banner error"
    >
      Le paiement en ligne est momentanément indisponible.
      <template v-if="paiementConfig.message"> {{ paiementConfig.message }}</template>
    </p>

    <section v-if="showProfileForm" ref="profilePanel" class="panel profile-panel">
      <div class="panel-head compact-head">
        <div>
          <p class="mini-label">Compte</p>
          <h2>Mon profil</h2>
        </div>
        <span class="chip">Parent</span>
      </div>

      <form class="stack-form" @submit.prevent="saveProfile">
        <div class="split-fields">
          <label class="field-group">
            <span>Nom complet</span>
            <input v-model.trim="profileForm.nom" type="text" placeholder="Nom complet" required />
          </label>

          <label class="field-group">
            <span>Email</span>
            <input :value="user?.email || ''" type="email" disabled />
            <small class="field-hint">L'email est en lecture seule. Contactez l'administrateur pour le modifier.</small>
          </label>
        </div>

        <label class="field-group">
          <span>Téléphone</span>
          <input v-model.trim="profileForm.telephone" type="tel" placeholder="+223 ..." required />
          <small class="field-hint" :class="{ 'check-hint': profileTelephoneVerified }">
            {{
              profileTelephoneVerified
                ? 'Numéro vérifié par SMS.'
                : 'Numéro non vérifié. Toute modification du numéro réinitialise la vérification.'
            }}
          </small>
        </label>

        <div class="profile-security">
          <div>
            <p class="mini-label">Securite</p>
            <p class="field-hint">
              Laissez les champs vides pour conserver votre mot de passe. Le nouveau mot de passe doit contenir au moins
              8 caracteres, avec des lettres et des chiffres.
            </p>
          </div>

          <div class="split-fields password-fields">
            <input
              v-model="profileForm.current_password"
              type="password"
              autocomplete="current-password"
              placeholder="Mot de passe actuel"
            />
            <input
              v-model="profileForm.password"
              type="password"
              minlength="8"
              autocomplete="new-password"
              placeholder="Nouveau mot de passe"
            />
            <input
              v-model="profileForm.password_confirmation"
              type="password"
              autocomplete="new-password"
              placeholder="Confirmer le mot de passe"
            />
          </div>
        </div>

        <div class="form-actions">
          <button type="submit" class="primary-button icon-button" :disabled="savingProfile" title="Enregistrer le profil" aria-label="Enregistrer le profil">
            <AppIcon v-if="savingProfile" name="loader" class="is-spinning" />
            <AppIcon v-else name="save" />
            <span class="btn-label">{{ savingProfile ? 'Enregistrement...' : 'Enregistrer le profil' }}</span>
          </button>
          <button type="button" class="ghost-button icon-button" @click="closeProfileForm" title="Annuler" aria-label="Annuler">
            <AppIcon name="x" />
            <span class="btn-label">Annuler</span>
          </button>
        </div>
      </form>
    </section>

    <section v-if="showPhonePanel" ref="phonePanel" class="panel phone-panel">
      <div class="panel-head compact-head">
        <div>
          <p class="mini-label">Sécurité</p>
          <h2>Vérification du téléphone</h2>
        </div>
        <span class="status-chip" :class="telephoneVerified ? 'valide' : 'en_attente'">
          {{ telephoneVerified ? 'Vérifié' : 'À vérifier' }}
        </span>
      </div>

      <div v-if="telephoneVerified" class="phone-verified-block">
        <p>
          Votre numéro <strong>{{ user?.telephone || '—' }}</strong> est vérifié
          <template v-if="user?.telephone_verified_at">
            le {{ formatDate(user.telephone_verified_at) }}
          </template>
          .
        </p>
      </div>

      <template v-else>
        <p class="phone-intro">
          Recevez un code par SMS, puis saisissez-le ci-dessous. Le code est valable
          {{ telephoneStatus.validite_minutes }} minutes et limité à
          {{ telephoneStatus.tentatives_max }} tentatives.
        </p>

        <form class="phone-form" @submit.prevent="envoyerCodeOtp">
          <label class="field-group">
            <span>Numéro de téléphone</span>
            <input
              v-model.trim="otpTelephone"
              type="tel"
              :placeholder="`${telephoneStatus.indicatif} ...`"
              autocomplete="tel"
              required
              @input="onOtpTelephoneChange"
            />
            <small class="field-hint">
              Format local ({{ telephoneStatus.longueur_min }} à
              {{ telephoneStatus.longueur_max }} chiffres) ou international
              ({{ telephoneStatus.indicatif }}...).
            </small>
          </label>
          <button
            type="submit"
            class="primary-button icon-button"
            :disabled="sendingOtp || otpCooldown > 0"
            title="Recevoir un code" aria-label="Recevoir un code">
            <AppIcon v-if="sendingOtp" name="loader" class="is-spinning" />
            <AppIcon v-else-if="otpCooldown > 0" name="clock" />
            <AppIcon v-else-if="otpSent" name="refresh" />
            <AppIcon v-else name="smartphone" />
            <span class="btn-label">{{
              sendingOtp
                ? 'Envoi...'
                : otpCooldown > 0
                  ? `Renvoyer dans ${otpCooldown} s`
                  : otpSent
                    ? 'Renvoyer le code'
                    : 'Recevoir un code'
            }}</span>
          </button>
        </form>

        <form v-if="otpSent" class="otp-code-form" @submit.prevent="verifierCodeOtp">
          <label class="field-group">
            <span>Code reçu par SMS</span>
            <input
              v-model.trim="otpCode"
              type="text"
              inputmode="numeric"
              autocomplete="one-time-code"
              :maxlength="telephoneStatus.code_length"
              :placeholder="codePlaceholder"
              required
            />
          </label>
          <button type="submit" class="primary-button icon-button" :disabled="verifyingOtp" title="Vérifier le numéro" aria-label="Vérifier le numéro">
            <AppIcon v-if="verifyingOtp" name="loader" class="is-spinning" />
            <AppIcon v-else name="smartphone-check" />
            <span class="btn-label">{{ verifyingOtp ? 'Vérification...' : 'Vérifier le numéro' }}</span>
          </button>
        </form>

        <p v-if="telephoneStatus.mode_sms === 'log'" class="inline-hint local-mode-hint">
          Mode local : le code est écrit dans les logs Laravel et affiché après l’envoi.
        </p>
        <p v-if="otpDebugCode" class="inline-hint local-code-hint" role="status">
          Code de test local : <strong>{{ otpDebugCode }}</strong>
        </p>
        <p v-if="otpCooldown > 0" class="field-hint cooldown-hint">
          Nouveau code disponible dans {{ otpCooldown }} seconde(s).
        </p>
      </template>

      <div class="form-actions phone-panel-actions">
        <button type="button" class="ghost-button icon-button" @click="closePhonePanel" title="Plus tard" aria-label="Plus tard">
          <AppIcon v-if="telephoneVerified" name="x" />
          <AppIcon v-else name="clock" />
          <span class="btn-label">{{ telephoneVerified ? 'Fermer' : 'Plus tard' }}</span>
        </button>
      </div>
    </section>

    <section class="stats-grid">
      <template v-if="loading">
        <article class="stat-card skeleton" v-for="n in 4" :key="n"></article>
      </template>
      <template v-else>
      <article class="stat-card teal">
        <span class="stat-label">Mes eleves</span>
        <strong>{{ eleves.length }}</strong>
        <p>Nombre d'eleves rattaches a ce compte</p>
      </article>

      <article class="stat-card blue">
        <span class="stat-label">Paiements</span>
        <strong>{{ paiements.length }}</strong>
        <p>Nombre de paiement effectuer</p>
      </article>

      <article class="stat-card gold">
        <span class="stat-label">Montant verse</span>
        <strong>{{ formatCurrency(totalPaid) }}</strong>
        <p>Somme total de vos paiements valides</p>
      </article>

      <article class="stat-card dark">
        <span class="stat-label">Solde restant</span>
        <strong>{{ formatCurrency(soldeGeneral) }}</strong>
        <p>Reste à payer sur les factures de l’année</p>
      </article>
      </template>
    </section>

    <section class="panel fees-panel" aria-labelledby="parent-fees-title">
      <div class="panel-head compact-head">
        <div>
          <p class="mini-label">Scolarité</p>
          <h2 id="parent-fees-title">Frais, factures & soldes</h2>
        </div>
        <div class="fees-summary">
          <div class="fees-total">
            <span>Total facturé</span>
            <strong>{{ formatCurrency(totalFactureFiltre) }}</strong>
          </div>
          <div class="fees-total">
            <span>Total payé</span>
            <strong>{{ formatCurrency(totalPayeFiltre) }}</strong>
          </div>
          <div class="fees-total highlight">
            <span>Solde restant</span>
            <strong>{{ formatCurrency(soldeFiltre) }}</strong>
          </div>
        </div>
      </div>

      <div v-if="anneesScolaires.length" class="fees-toolbar">
        <label class="field-group">
          <span>Année scolaire</span>
          <select v-model="anneeSelectionnee" :disabled="loadingFrais" @change="loadFraisScolaires()">
            <option v-for="annee in anneesScolaires" :key="annee.id" :value="String(annee.id)">
              {{ annee.nom }}{{ annee.active ? ' (active)' : '' }}
            </option>
          </select>
        </label>
        <label v-if="ecolesParent.length > 1" class="field-group">
          <span>École</span>
          <select v-model="ecoleSelectionnee">
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecolesParent" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
        </label>
        <p class="field-hint">
          Les montants facturés sont figés à l’émission. Les paiements validés de l’année sont
          déduits pour calculer le solde de chaque enfant.
        </p>
      </div>

      <p v-if="loadingFrais" class="empty-state" role="status">Chargement des frais scolaires...</p>

      <p v-else-if="!anneesScolaires.length" class="empty-state">
        Aucune année scolaire n’est encore publiée.
      </p>

      <div v-else-if="enfantsFraisFiltres.length" class="fee-children-grid">
        <article v-for="enfant in enfantsFraisFiltres" :key="enfant.eleve.id" class="fee-child-card">
          <header class="fee-child-head">
            <div>
              <strong>{{ enfant.eleve.nom }} {{ enfant.eleve.prenom || '' }}</strong>
              <p>
                {{ enfant.eleve.ecole?.nom || 'École non définie' }}
                · {{ enfant.eleve.classe?.nom || 'Classe non définie' }}
              </p>
              <small v-if="enfant.facture" class="invoice-reference">
                Facture {{ enfant.facture.reference }} · émise le
                {{ formatDateOnly(enfant.facture.date_emission) }}
              </small>
              <small v-else class="invoice-reference muted">Facture non encore émise</small>
            </div>
            <span class="fee-child-total">
              {{ formatCurrency(enfant.facture?.total ?? enfant.total) }}
            </span>
          </header>

          <div v-if="enfant.facture" class="invoice-summary">
            <div>
              <span>Payé</span>
              <strong>{{ formatCurrency(enfant.montant_paye) }}</strong>
            </div>
            <div>
              <span>Solde</span>
              <strong>{{ formatCurrency(enfant.solde) }}</strong>
            </div>
            <div class="invoice-statuses">
              <span class="status-chip" :class="invoiceStatusClass(enfant.statut_facture)">
                {{ invoiceStatusLabel(enfant.statut_facture) }}
              </span>
              <span
                class="status-chip"
                :class="invoiceDeadlineClass(enfant.facture.resume?.statut_echeance)"
              >
                {{ invoiceDeadlineLabel(enfant.facture.resume?.statut_echeance) }}
              </span>
            </div>
          </div>

          <p v-if="enfant.facture?.resume?.prochaine_echeance" class="fee-deadline">
            Prochaine échéance : {{ formatDateOnly(enfant.facture.resume.prochaine_echeance) }}
          </p>

          <p v-if="Number(enfant.facture?.resume?.trop_percu || 0) > 0" class="invoice-overpaid">
            Trop-perçu : {{ formatCurrency(enfant.facture.resume.trop_percu) }}
          </p>

          <div v-if="enfant.facture?.lignes?.length" class="fee-lines">
            <div v-for="ligne in enfant.facture.lignes" :key="ligne.id" class="fee-line">
              <div>
                <strong>{{ ligne.libelle }}</strong>
                <small>
                  {{ ligne.date_echeance ? `Échéance : ${formatDateOnly(ligne.date_echeance)}` : 'Aucune échéance' }}
                </small>
              </div>
              <div class="fee-line-amount">
                <strong>{{ formatCurrency(ligne.montant) }}</strong>
                <span class="status-chip" :class="deadlineStatus(ligne.date_echeance).cssClass">
                  {{ deadlineStatus(ligne.date_echeance).label }}
                </span>
              </div>
            </div>
          </div>

          <div v-else-if="enfant.frais.length" class="fee-lines">
            <div v-for="frais in enfant.frais" :key="frais.id" class="fee-line">
              <div>
                <strong>{{ frais.libelle }}</strong>
                <small>
                  {{ frais.date_echeance ? `Échéance : ${formatDateOnly(frais.date_echeance)}` : 'Aucune échéance' }}
                </small>
              </div>
              <div class="fee-line-amount">
                <strong>{{ formatCurrency(frais.montant) }}</strong>
                <span class="status-chip" :class="deadlineStatus(frais.date_echeance).cssClass">
                  {{ deadlineStatus(frais.date_echeance).label }}
                </span>
              </div>
            </div>
          </div>

          <p v-else class="empty-state small">
            Aucun barème n’est publié pour cette classe sur l’année sélectionnée.
          </p>

          <p v-if="!enfant.facture && enfant.frais.length" class="invoice-pending-note">
            Ces montants correspondent aux barèmes publiés. La facture sera disponible dès qu’elle
            aura été émise par l’administration.
          </p>
        </article>
      </div>

      <p v-else class="empty-state">
        Aucun enfant n’est rattaché à votre compte pour le moment.
      </p>
    </section>

    <section class="content-grid">
      <article class="panel payment-panel" ref="paymentPanel">
        <div class="panel-head">
          <div>
            <p class="mini-label">Paiement</p>
            <h2>Regler une scolarite</h2>
          </div>
          <button
            type="button"
            class="primary-button icon-button"
            @click="makePaiement"
            :disabled="savingPaiement || !peutPayer"
            :title="paiementButtonTitle"
            aria-label="Payer maintenant">
            <AppIcon v-if="savingPaiement" name="loader" class="is-spinning" />
            <AppIcon v-else name="credit-card" />
            <span class="btn-label">{{ savingPaiement ? 'Redirection...' : 'Payer maintenant' }}</span>
          </button>
        </div>

        <form class="stack-form" @submit.prevent="makePaiement">
          <select v-model="paiementForm.eleve_id" required @change="syncPaiementFromEleve">
            <option value="">Choisir un eleve</option>
            <option v-for="eleve in eleves" :key="eleve.id" :value="String(eleve.id)">
              {{ eleve.nom }} {{ eleve.prenom || '' }}
            </option>
          </select>

          <div class="split-fields">
            <select v-model="paiementForm.ecole_id" required disabled>
              <option value="">Choisir une ecole</option>
              <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
                {{ ecole.nom }}
              </option>
            </select>

            <select v-model="paiementForm.classe_id" required disabled>
              <option value="">Choisir une classe</option>
              <option v-for="classe in paiementClasses" :key="classe.id" :value="String(classe.id)">
                {{ classe.nom }}
              </option>
            </select>
          </div>

          <p class="field-hint">
            L’école et la classe sont automatiquement déterminées par l’élève sélectionné.
          </p>

          <input
            v-model.number="paiementForm.montant"
            type="number"
            :min="paiementConfig.montant_min"
            :max="paiementConfig.montant_max"
            step="500"
            placeholder="Montant en FCFA"
            required
          />

          <select v-model="paiementForm.mode_paiement">
            <option value="mobile_money">Mobile Money (Orange Money / Moov Money)</option>
            <option value="orange_money">Orange Money Mali</option>
            <option value="moov_money">Moov Money Mali</option>
            <option value="carte_bancaire">Carte bancaire</option>
          </select>

          <p class="field-hint">
            Montant accepté : de {{ formatCurrency(paiementConfig.montant_min) }} à
            {{ formatCurrency(paiementConfig.montant_max) }}. La confirmation est toujours
            vérifiée par le serveur avant d’être enregistrée.
          </p>

          <p v-if="!telephoneVerified" class="field-hint warning-hint">
            Vérifiez votre numéro de téléphone pour activer le paiement.
          </p>
          <p v-else-if="paiementConfig.chargee && !paiementConfig.disponible" class="field-hint warning-hint">
            Le paiement en ligne est indisponible. Aucun débit ne sera effectué.
          </p>
        </form>
      </article>

      <article class="panel side-panel">
        <div class="panel-head compact-head">
          <div>
            <p class="mini-label">Resume</p>
            <h2>Dernieres operations</h2>
          </div>
          <span class="chip">{{ paiements.length }}</span>
        </div>

        <div v-if="paiements.length" class="payments-list">
          <div v-for="paiement in paiements.slice(0, 5)" :key="paiement.id" class="payment-row">
            <div>
              <strong>{{ formatCurrency(paiement.montant) }}</strong>
              <p>{{ paiement.eleve?.nom || 'Eleve' }} · {{ formatDate(paiement.date_paiement || paiement.created_at) }}</p>
            </div>
            <div class="payment-row-side">
              <span class="status-chip" :class="paiement.statut">{{ paiementStatusLabel(paiement.statut) }}</span>
              <button
                v-if="paiement.statut === 'en_attente'"
                type="button"
                class="ghost-button compact-button icon-button"
                :disabled="refreshingPaiementId === paiement.id"
                @click="actualiserPaiement(paiement)"
                title="Vérifier" aria-label="Vérifier">
                <AppIcon v-if="refreshingPaiementId === paiement.id" name="loader" class="is-spinning" />
                <AppIcon v-else name="shield-check" />
                <span class="btn-label">{{ refreshingPaiementId === paiement.id ? 'Vérification...' : 'Vérifier' }}</span>
              </button>
              <button
                v-if="paiement.statut === 'valide'"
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
        <p v-else class="empty-state">Aucun paiement enregistre pour le moment.</p>
      </article>
    </section>

    <section class="content-grid lower-grid">
      <article ref="elevePanel" class="panel add-student-panel">
        <div class="panel-head">
          <div>
            <p class="mini-label">Eleves</p>
            <h2>{{ editing.eleveId ? 'Modifier un eleve' : 'Ajouter un eleve' }}</h2>
          </div>
          <button
            type="button"
            class="primary-button icon-button"
            @click="toggleEleveForm"
            :disabled="!emailVerified"
            :title="emailVerified ? '' : 'Vérifiez votre email pour gérer vos élèves.'"
            aria-label="Ajouter un eleve">
            <AppIcon v-if="showEleveForm" name="x" />
            <AppIcon v-else name="plus" />
            <span class="btn-label">{{ showEleveForm ? 'Fermer le formulaire' : 'Ajouter un eleve' }}</span>
          </button>
        </div>

        <transition name="fade-slide">
          <form v-if="showEleveForm" class="stack-form" @submit.prevent="saveEleve">
            <div class="split-fields">
              <input v-model.trim="eleveForm.nom" type="text" placeholder="Nom" required />
              <input v-model.trim="eleveForm.prenom" type="text" placeholder="Prenom" />
            </div>

            <input v-model="eleveForm.date_naissance" type="date" />

            <div class="split-fields">
              <select v-model="eleveForm.ecole_id" required @change="onEcoleChangeForEleve">
                <option value="">Choisir une ecole</option>
                <option v-for="ecole in ecoles" :key="ecole.id" :value="String(ecole.id)">
                  {{ ecole.nom }}
                </option>
              </select>

              <select v-model="eleveForm.classe_id" required>
                <option value="">Choisir une classe</option>
                <option v-for="classe in eleveClasses" :key="classe.id" :value="String(classe.id)">
                  {{ classe.nom }}
                </option>
              </select>
            </div>

            <label class="field-group">
              <span>Code d’invitation de l’école</span>
              <input
                v-model.trim="eleveForm.code_invitation"
                type="text"
                class="code-input"
                :required="codeInvitationRequired"
                maxlength="20"
                autocomplete="off"
                autocapitalize="characters"
                spellcheck="false"
                placeholder="Ex. ABCD2EFG3H"
              />
              <small v-if="editing.eleveId && !codeInvitationRequired" class="field-hint">
                Laissez ce champ vide pour conserver l’école actuelle. Un code est requis uniquement si vous changez d’école.
              </small>
              <small v-else class="field-hint">
                Ce code vous est fourni par l’école. Il est obligatoire pour rattacher l’élève.
              </small>
            </label>

            <div class="form-actions">
              <button type="submit" class="primary-button icon-button" :disabled="savingEleve || !emailVerified" title="(editing.eleveId ? 'Mettre a jour' : &quot;Valider l'ajout&quot;)" aria-label="(editing.eleveId ? 'Mettre a jour' : &quot;Valider l'ajout&quot;)">
                <AppIcon v-if="savingEleve" name="loader" class="is-spinning" />
                <AppIcon v-else name="save" />
                <span class="btn-label">{{ savingEleve ? 'Traitement...' : (editing.eleveId ? 'Mettre a jour' : "Valider l'ajout") }}</span>
              </button>
              <button type="button" class="ghost-button icon-button" @click="closeEleveForm" title="Annuler" aria-label="Annuler">
                <AppIcon name="x" />
                <span class="btn-label">Annuler</span>
              </button>
            </div>
          </form>
        </transition>

        <p v-if="!showEleveForm" class="inline-hint">
          Cliquez sur <strong>Ajouter un eleve</strong> pour afficher le formulaire d'inscription, ou sur
          <strong>Modifier</strong> dans la liste pour mettre a jour une fiche.
        </p>
      </article>

      <article class="panel roster-panel">
        <div class="panel-head compact-head">
          <div>
            <p class="mini-label">Suivi</p>
            <h2>Mes enfants</h2>
          </div>
          <span class="chip">{{ ecoleSelectionnee ? elevesFiltres.length : eleves.length }}</span>
        </div>

        <div v-if="ecolesParent.length > 1" class="fees-toolbar history-filter roster-filter">
        <label class="field-group">
          <span>École</span>
          <select v-model="ecoleSelectionnee">
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecolesParent" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
        </label>
      </div>

      <div v-if="elevesFiltres.length" class="student-list">
          <div v-for="eleve in elevesFiltres" :key="eleve.id" class="student-card">
            <div>
              <strong>{{ eleve.nom }} {{ eleve.prenom || '' }}</strong>
              <p>{{ eleve.ecole?.nom || 'Ecole non definie' }}</p>
            </div>
            <div class="student-meta">
              <span>{{ eleve.classe?.nom || 'Classe non definie' }}</span>
              <small>{{ eleve.date_naissance ? formatDateOnly(eleve.date_naissance) : 'Date non renseignee' }}</small>
              <small
                v-if="Number(eleve.paiements_count || 0) > 0 || Number(eleve.factures_count || 0) > 0"
                class="protected-note"
              >
                Historique protégé
                <template v-if="Number(eleve.paiements_count || 0) > 0">
                  · {{ eleve.paiements_count }} paiement(s)
                </template>
                <template v-if="Number(eleve.factures_count || 0) > 0">
                  · {{ eleve.factures_count }} facture(s)
                </template>
              </small>

              <div class="student-actions">
                <button
                  type="button"
                  class="ghost-button compact-button icon-button"
                  :disabled="!emailVerified"
                  :title="emailVerified ? '' : 'Vérifiez votre email pour modifier cet élève.'"
                  @click="editEleve(eleve)"
                  aria-label="Modifier">
                  <AppIcon name="pencil" />
                  <span class="btn-label">Modifier</span>
                </button>
                <button
                  type="button"
                  class="danger-button compact-button icon-button"
                  :disabled="!emailVerified || Number(eleve.paiements_count || 0) > 0 || Number(eleve.factures_count || 0) > 0 || deletingEleveId === eleve.id"
                  :title="
                    !emailVerified
                      ? 'Vérifiez votre email pour supprimer cet élève.'
                      : Number(eleve.paiements_count || 0) > 0 || Number(eleve.factures_count || 0) > 0
                        ? 'Suppression impossible : un historique de paiements ou une facture est associé à cet élève.'
                        : 'Supprimer cet eleve'
                  "
                  @click="deleteEleve(eleve)"
                  aria-label="Supprimer">
                  <AppIcon v-if="deletingEleveId === eleve.id" name="loader" class="is-spinning" />
                  <AppIcon v-else name="trash" />
                  <span class="btn-label">{{ deletingEleveId === eleve.id ? 'Suppression...' : 'Supprimer' }}</span>
                </button>
              </div>
            </div>
          </div>
        </div>
        <p v-else class="empty-state">Aucun eleve enregistre pour le moment.</p>
      </article>
    </section>

    <section class="panel history-panel">
      <div class="panel-head compact-head">
        <div>
          <p class="mini-label">Historique</p>
          <h2>Tous les paiements</h2>
        </div>
        <span class="chip">{{ paiementsFiltres.length }}</span>
      </div>

      <div v-if="ecolesParent.length > 1" class="fees-toolbar history-filter">
        <label class="field-group">
          <span>École</span>
          <select v-model="ecoleSelectionnee">
            <option value="">Toutes les écoles</option>
            <option v-for="ecole in ecolesParent" :key="ecole.id" :value="String(ecole.id)">
              {{ ecole.nom }}
            </option>
          </select>
        </label>
      </div>

      <div class="table-shell" v-if="paiementsFiltres.length">
        <table>
          <thead>
            <tr>
              <th>Reference</th>
              <th>Eleve</th>
              <th>Ecole</th>
              <th>Montant</th>
              <th>Date</th>
              <th>Statut</th>
              <th>Reçu</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="paiement in paiementsFiltres" :key="paiement.id">
              <td>{{ paiement.reference_transaction }}</td>
              <td>{{ paiement.eleve?.nom || '-' }}</td>
              <td>{{ paiement.ecole?.nom || '-' }}</td>
              <td>{{ formatCurrency(paiement.montant) }}</td>
              <td>{{ formatDate(paiement.date_paiement || paiement.created_at) }}</td>
              <td>
                <span class="status-chip" :class="paiement.statut">{{ paiementStatusLabel(paiement.statut) }}</span>
              </td>
              <td>
                <button
                  v-if="paiement.statut === 'en_attente'"
                  type="button"
                  class="ghost-button compact-button icon-button"
                  :disabled="refreshingPaiementId === paiement.id"
                  @click="actualiserPaiement(paiement)"
                  title="Vérifier" aria-label="Vérifier">
                  <AppIcon v-if="refreshingPaiementId === paiement.id" name="loader" class="is-spinning" />
                  <AppIcon v-else name="shield-check" />
                  <span class="btn-label">{{ refreshingPaiementId === paiement.id ? 'Vérification...' : 'Vérifier' }}</span>
                </button>
                <button
                  v-if="paiement.statut === 'valide'"
                  type="button"
                  class="ghost-button compact-button icon-button"
                  :disabled="generatingReceiptId === paiement.id"
                  @click="openRecu(paiement)"
                  title="Reçu" aria-label="Reçu">
                  <AppIcon v-if="generatingReceiptId === paiement.id" name="loader" class="is-spinning" />
                  <AppIcon v-else name="receipt" />
                  <span class="btn-label">{{ generatingReceiptId === paiement.id ? 'Ouverture...' : 'Reçu' }}</span>
                </button>
                <span v-if="paiement.statut === 'echoue'" class="receipt-missing">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="empty-state">Aucun paiement pour le moment.</p>
    </section>
  </div>
</template>

<script setup>
/**
 * Tableau de bord parent.
 *
 * Vue principale de l'espace parent : synthèse des enfants, soldes et
 * paiements. Les actions de paiement sont déléguées aux services backend ;
 * la vue orchestre les formulaires et l'affichage.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, clearAuthSession, getStoredUser, setAuthSession } from '../api'
import DashboardAppBar from '../components/DashboardAppBar.vue'
import { confirm } from '../composables/useConfirm'

const router = useRouter()
const route = useRoute()
const user = ref(getStoredUser())
const ecoles = ref([])
const eleves = ref([])
const paiements = ref([])
const loading = ref(true)
const anneesScolaires = ref([])
const enfantsFrais = ref([])
const anneeSelectionnee = ref('')
const ecoleSelectionnee = ref('')
const totalFactureGeneral = ref(0)
const totalPayeGeneral = ref(0)
const soldeGeneral = ref(0)
const loadingFrais = ref(false)
const eleveClasses = ref([])
const paiementClasses = ref([])
const savingEleve = ref(false)
const savingPaiement = ref(false)
const savingProfile = ref(false)
const resendingVerification = ref(false)
const deletingEleveId = ref(null)
const generatingReceiptId = ref(null)
const refreshingPaiementId = ref(null)
const showEleveForm = ref(false)
const showProfileForm = ref(false)
const showPhonePanel = ref(false)
const profilePanel = ref(null)
const phonePanel = ref(null)
const paymentPanel = ref(null)
const elevePanel = ref(null)
const sendingOtp = ref(false)
const verifyingOtp = ref(false)
const otpTelephone = ref('')
const otpCode = ref('')
const otpSent = ref(false)
const otpDebugCode = ref('')
const otpCooldown = ref(0)
let otpCooldownTimer = null
let paiementPollTimer = null
const feedback = reactive({
  message: '',
  type: 'success',
})

const telephoneStatus = reactive({
  telephone: '',
  telephone_normalise: '',
  telephone_masque: '',
  verifie: false,
  verifie_le: null,
  indicatif: '+223',
  longueur_min: 8,
  longueur_max: 9,
  code_length: 6,
  validite_minutes: 10,
  renvoi_cooldown_secondes: 60,
  tentatives_max: 5,
  mode_sms: 'log',
  code_test_disponible: false,
})

const editing = reactive({
  eleveId: null,
  ecoleId: null,
})

const eleveForm = reactive({
  nom: '',
  prenom: '',
  date_naissance: '',
  ecole_id: '',
  classe_id: '',
  code_invitation: '',
})

const profileForm = reactive({
  nom: '',
  telephone: '',
  current_password: '',
  password: '',
  password_confirmation: '',
})

const paiementForm = reactive({
  eleve_id: '',
  ecole_id: '',
  classe_id: '',
  montant: 1000,
  mode_paiement: 'mobile_money',
})

const paiementConfig = reactive({
  chargee: false,
  disponible: true,
  simulation: false,
  driver: 'simulation',
  devise: 'XOF',
  montant_min: 1000,
  montant_max: 2500000,
  message: '',
})

const totalPaid = computed(() =>
  paiements.value
    .filter((paiement) => paiement.statut === 'valide')
    .reduce((sum, paiement) => sum + Number(paiement.montant || 0), 0),
)

const emailVerified = computed(() => Boolean(user.value?.email_verified_at))

const telephoneVerified = computed(() => Boolean(user.value?.telephone_verified_at))

const telephoneAffiche = computed(() => user.value?.telephone || 'non renseigné')

const ecolesParent = computed(() => {
  const byId = new Map()

  for (const eleve of eleves.value) {
    if (eleve.ecole?.id && !byId.has(eleve.ecole.id)) {
      byId.set(eleve.ecole.id, eleve.ecole)
    }
  }

  return [...byId.values()]
})

const ecoleSelectionneeId = computed(() => ecoleSelectionnee.value || null)

const enfantsFraisFiltres = computed(() => {
  if (!ecoleSelectionnee.value) {
    return enfantsFrais.value
  }

  return enfantsFrais.value.filter(
    (enfant) => String(enfant.eleve?.ecole?.id) === ecoleSelectionnee.value,
  )
})

const totalFactureFiltre = computed(() =>
  enfantsFraisFiltres.value.reduce(
    (sum, enfant) => sum + Number(enfant.facture?.total ?? 0),
    0,
  ),
)

const totalPayeFiltre = computed(() =>
  enfantsFraisFiltres.value.reduce(
    (sum, enfant) => sum + Number(enfant.montant_paye || 0),
    0,
  ),
)

const soldeFiltre = computed(() =>
  enfantsFraisFiltres.value.reduce(
    (sum, enfant) => sum + Number(enfant.solde || 0),
    0,
  ),
)

const paiementsFiltres = computed(() => {
  if (!ecoleSelectionnee.value) {
    return paiements.value
  }

  return paiements.value.filter(
    (paiement) => String(paiement.ecole_id || paiement.ecole?.id) === ecoleSelectionnee.value,
  )
})

const elevesFiltres = computed(() => {
  if (!ecoleSelectionnee.value) {
    return eleves.value
  }

  return eleves.value.filter(
    (eleve) => String(eleve.ecole_id || eleve.ecole?.id) === ecoleSelectionnee.value,
  )
})

const peutPayer = computed(
  () =>
    (!paiementConfig.email_requis || emailVerified.value) &&
    (!paiementConfig.telephone_requis || telephoneVerified.value) &&
    paiementConfig.chargee &&
    paiementConfig.disponible,
)

const paiementButtonTitle = computed(() => {
  if (paiementConfig.email_requis && !emailVerified.value) {
    return 'Vérifiez votre email pour effectuer un paiement.'
  }

  if (paiementConfig.telephone_requis && !telephoneVerified.value) {
    return 'Vérifiez votre numéro de téléphone pour effectuer un paiement.'
  }

  if (paiementConfig.chargee && !paiementConfig.disponible) {
    return 'Le paiement en ligne est momentanément indisponible.'
  }

  return 'Payer maintenant'
})

const profileTelephoneVerified = computed(
  () =>
    telephoneVerified.value &&
    String(profileForm.telephone || '').trim() === String(user.value?.telephone || '').trim(),
)

const codePlaceholder = computed(() => '0'.repeat(Number(telephoneStatus.code_length || 6)))

const codeInvitationRequired = computed(() => {
  if (!editing.eleveId) {
    return true
  }

  return String(editing.ecoleId) !== String(eleveForm.ecole_id)
})

function setFeedback(message, type = 'success') {
  feedback.message = message
  feedback.type = type
}

function extractError(err, fallback) {
  const validationErrors = err.response?.data?.errors
  return validationErrors
    ? Object.values(validationErrors).flat().join(' ')
    : err.response?.data?.message || fallback
}

async function resendVerification() {
  resendingVerification.value = true
  setFeedback('')

  try {
    const { data } = await api.post('/email/verification-notification')
    await refreshUser()
    setFeedback(data.message || 'Un nouvel email de vérification a été envoyé.', 'success')
  } catch (err) {
    setFeedback(extractError(err, "Impossible d'envoyer l'email de vérification."), 'error')
  } finally {
    resendingVerification.value = false
  }
}

async function loadPaiementConfiguration() {
  try {
    const { data } = await api.get('/paiements/configuration')

    Object.assign(paiementConfig, {
      chargee: true,
      disponible: Boolean(data.disponible),
      simulation: Boolean(data.simulation),
      driver: data.driver || 'indisponible',
      devise: data.devise || 'XOF',
      montant_min: Number(data.montant_min || 1000),
      montant_max: Number(data.montant_max || 2500000),
      message: data.message || '',
    })

    if (Number(paiementForm.montant || 0) < paiementConfig.montant_min) {
      paiementForm.montant = paiementConfig.montant_min
    }
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    paiementConfig.chargee = true
    paiementConfig.disponible = false
    paiementConfig.message = 'Impossible de charger la configuration de paiement.'
  }
}

function scrollToPaymentPanel() {
  const el = paymentPanel.value
  if (el && typeof el.scrollIntoView === 'function') {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

async function openPhonePanel() {
  showPhonePanel.value = true
  otpTelephone.value =
    telephoneStatus.telephone_normalise ||
    telephoneStatus.telephone ||
    user.value?.telephone ||
    ''

  await nextTick()
  phonePanel.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function closePhonePanel() {
  showPhonePanel.value = false
  resetOtpState()
}

function resetOtpState() {
  otpSent.value = false
  otpCode.value = ''
  otpDebugCode.value = ''
  otpCooldown.value = 0
  stopOtpCooldown()
}

function onOtpTelephoneChange() {
  if (!otpSent.value) {
    return
  }

  otpSent.value = false
  otpCode.value = ''
  otpDebugCode.value = ''
}

function stopOtpCooldown() {
  if (otpCooldownTimer !== null) {
    window.clearInterval(otpCooldownTimer)
    otpCooldownTimer = null
  }
}

function startOtpCooldown(seconds) {
  stopOtpCooldown()
  otpCooldown.value = Math.max(0, Number(seconds || 0))

  if (otpCooldown.value <= 0) {
    return
  }

  otpCooldownTimer = window.setInterval(() => {
    otpCooldown.value = Math.max(0, otpCooldown.value - 1)

    if (otpCooldown.value === 0) {
      stopOtpCooldown()
    }
  }, 1000)
}

async function envoyerCodeOtp() {
  if (sendingOtp.value || otpCooldown.value > 0) {
    return
  }

  sendingOtp.value = true
  setFeedback('')

  try {
    const { data } = await api.post('/parent/telephone/envoyer-code', {
      telephone: otpTelephone.value,
    })

    otpTelephone.value = data.telephone || otpTelephone.value
    otpSent.value = true
    otpCode.value = ''
    otpDebugCode.value = data.code_test || ''
    startOtpCooldown(
      Number(data.cooldown_secondes || telephoneStatus.renvoi_cooldown_secondes || 60),
    )
    setFeedback(data.message || 'Un code de vérification a été envoyé par SMS.', 'success')
  } catch (err) {
    const retryAfter = Number(
      err.response?.data?.retry_after || err.response?.headers?.['retry-after'] || 0,
    )

    if (retryAfter > 0) {
      startOtpCooldown(retryAfter)
    }

    setFeedback(extractError(err, "Impossible d'envoyer le code de vérification."), 'error')
  } finally {
    sendingOtp.value = false
  }
}

async function verifierCodeOtp() {
  if (verifyingOtp.value) {
    return
  }

  verifyingOtp.value = true
  setFeedback('')

  try {
    const { data } = await api.post('/parent/telephone/verifier-code', {
      code: otpCode.value,
    })

    user.value = data.user
    setAuthSession({
      token: localStorage.getItem('token'),
      user: data.user,
      role: data.user.role,
    })

    Object.assign(telephoneStatus, {
      telephone: data.user.telephone,
      telephone_normalise: data.user.telephone,
      verifie: true,
      verifie_le: data.user.telephone_verified_at,
    })

    resetOtpState()
    setFeedback(data.message || 'Votre numéro de téléphone est vérifié.', 'success')
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de vérifier ce code.'), 'error')
  } finally {
    verifyingOtp.value = false
  }
}

function resetEleveForm() {
  editing.eleveId = null
  editing.ecoleId = null
  eleveForm.nom = ''
  eleveForm.prenom = ''
  eleveForm.date_naissance = ''
  eleveForm.ecole_id = ''
  eleveForm.classe_id = ''
  eleveForm.code_invitation = ''
  eleveClasses.value = []
}

function resetPaiementForm() {
  paiementForm.eleve_id = ''
  paiementForm.ecole_id = ''
  paiementForm.classe_id = ''
  paiementForm.montant = Number(paiementConfig.montant_min || 1000)
  paiementForm.mode_paiement = 'mobile_money'
  paiementClasses.value = []
}

function toggleEleveForm() {
  if (!emailVerified.value) {
    setFeedback('Vérifiez votre adresse email avant de gérer vos élèves.', 'error')
    return
  }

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

function resetProfileForm() {
  profileForm.nom = user.value?.nom || ''
  profileForm.telephone = user.value?.telephone || ''
  profileForm.current_password = ''
  profileForm.password = ''
  profileForm.password_confirmation = ''
}

async function openProfileFromAppbar() {
  if (!showProfileForm.value) {
    resetProfileForm()
    showProfileForm.value = true
  }

  await nextTick()
  profilePanel.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function closeProfileForm() {
  showProfileForm.value = false
  resetProfileForm()
}

async function loadClasses(ecoleId) {
  if (!ecoleId) {
    return []
  }

  const { data } = await api.get(`/classes-by-ecole/${ecoleId}`)
  return data
}

async function refreshUser() {
  const { data } = await api.get('/me')
  user.value = data
  setAuthSession({
    token: localStorage.getItem('token'),
    user: data,
    role: data.role,
  })
}

/*
 * Chargement initial regroupé.
 *
 * Le tableau de bord demandait auparavant cinq requêtes HTTP au démarrage
 * (profil, référentiel écoles/classes, élèves, historique, statut téléphone).
 * Elles arrivent maintenant en une seule réponse ; les routes individuelles
 * restent utilisées pour les rafraîchissements ciblés.
 */
async function loadBootstrap() {
  const { data } = await api.get('/parent/bootstrap')

  user.value = data.user
  setAuthSession({
    token: localStorage.getItem('token'),
    user: data.user,
    role: data.user.role,
  })

  ecoles.value = data.referentiel || []
  eleves.value = data.eleves || []
  paiements.value = data.paiements || []

  Object.assign(telephoneStatus, data.telephone || {})

  if (!otpTelephone.value) {
    otpTelephone.value =
      data.telephone?.telephone_normalise ||
      data.telephone?.telephone ||
      data.user?.telephone ||
      ''
  }
}

async function refreshData() {
  const [{ data: ecolesData }, { data: elevesData }, { data: paiementsData }] = await Promise.all([
    api.get('/ecoles'),
    api.get('/parent/eleves'),
    api.get('/parent/paiements/historique'),
  ])

  ecoles.value = ecolesData
  eleves.value = elevesData
  paiements.value = paiementsData
}

async function loadFraisScolaires(silent = false) {
  loadingFrais.value = true

  try {
    const { data } = await api.get('/parent/frais-scolaires', {
      params: anneeSelectionnee.value ? { annee_scolaire_id: anneeSelectionnee.value } : {},
    })

    anneesScolaires.value = Array.isArray(data.annees) ? data.annees : []
    enfantsFrais.value = Array.isArray(data.enfants) ? data.enfants : []
    totalFactureGeneral.value = Number(data.total_facture || 0)
    totalPayeGeneral.value = Number(data.total_paye || 0)
    soldeGeneral.value = Number(data.solde_general || 0)
    anneeSelectionnee.value = data.annee_selectionnee
      ? String(data.annee_selectionnee.id)
      : ''
  } catch (err) {
    if (err.response?.status === 401) {
      return
    }

    if (!silent) {
      setFeedback(extractError(err, 'Impossible de charger les frais scolaires.'), 'error')
    }
  } finally {
    loadingFrais.value = false
  }
}

async function onEcoleChangeForEleve() {
  eleveForm.classe_id = ''
  eleveForm.code_invitation = ''
  eleveClasses.value = await loadClasses(eleveForm.ecole_id)
}

async function syncPaiementFromEleve() {
  const selectedEleve = eleves.value.find((eleve) => String(eleve.id) === paiementForm.eleve_id)

  if (!selectedEleve) {
    return
  }

  paiementForm.ecole_id = String(selectedEleve.ecole_id)
  paiementClasses.value = await loadClasses(selectedEleve.ecole_id)
  paiementForm.classe_id = String(selectedEleve.classe_id)
}

async function editEleve(eleve) {
  if (!emailVerified.value) {
    setFeedback('Vérifiez votre adresse email avant de modifier un élève.', 'error')
    return
  }

  setFeedback('')
  editing.eleveId = eleve.id
  editing.ecoleId = eleve.ecole_id
  eleveForm.nom = eleve.nom || ''
  eleveForm.prenom = eleve.prenom || ''
  eleveForm.date_naissance = eleve.date_naissance ? String(eleve.date_naissance).slice(0, 10) : ''
  eleveForm.ecole_id = String(eleve.ecole_id)
  eleveForm.classe_id = String(eleve.classe_id)
  eleveForm.code_invitation = ''
  showEleveForm.value = true

  try {
    eleveClasses.value = await loadClasses(eleve.ecole_id)
  } catch {
    eleveClasses.value = []
    setFeedback('Impossible de charger les classes de cet eleve.', 'error')
  }

  await nextTick()
  elevePanel.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

async function saveEleve() {
  if (!emailVerified.value) {
    setFeedback('Vérifiez votre adresse email avant de gérer vos élèves.', 'error')
    return
  }

  savingEleve.value = true
  setFeedback('')

  const isEditing = Boolean(editing.eleveId)
  const payload = {
    nom: eleveForm.nom,
    prenom: eleveForm.prenom || null,
    date_naissance: eleveForm.date_naissance || null,
    ecole_id: Number(eleveForm.ecole_id),
    classe_id: Number(eleveForm.classe_id),
    code_invitation: eleveForm.code_invitation || null,
  }

  try {
    if (isEditing) {
      await api.put(`/parent/eleves/${editing.eleveId}`, payload)
    } else {
      await api.post('/parent/eleves', payload)
    }

    await refreshData()
    await loadFraisScolaires(true)
    closeEleveForm()
    setFeedback(isEditing ? 'Eleve mis a jour avec succes.' : 'Eleve ajoute avec succes.')
  } catch (err) {
    setFeedback(
      extractError(err, isEditing ? "Impossible de modifier l'eleve." : "Impossible d'ajouter l'eleve."),
      'error',
    )
  } finally {
    savingEleve.value = false
  }
}

async function openRecu(paiement) {
  if (paiement.statut !== 'valide') {
    setFeedback('Un reçu ne peut être généré que pour un paiement validé.', 'error')
    return
  }

  generatingReceiptId.value = paiement.id
  setFeedback('')

  try {
    const { data } = await api.post(`/parent/paiements/${paiement.id}/recu`)
    const code = data.recu?.code

    if (!code) {
      throw new Error('Code de reçu manquant.')
    }

    await router.push({ name: 'parent-receipt', params: { code } })
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de générer le reçu.'), 'error')
  } finally {
    generatingReceiptId.value = null
  }
}

async function deleteEleve(eleve) {
  if (!emailVerified.value) {
    setFeedback('Vérifiez votre adresse email avant de supprimer un élève.', 'error')
    return
  }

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
    message: `${label} sera retiré de votre compte. Cette action est définitive.`,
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
    await api.delete(`/parent/eleves/${eleve.id}`)

    if (editing.eleveId === eleve.id) {
      closeEleveForm()
    }

    await refreshData()
    await loadFraisScolaires(true)
    setFeedback('Eleve supprime avec succes.')
  } catch (err) {
    setFeedback(extractError(err, "Impossible de supprimer l'eleve."), 'error')
  } finally {
    deletingEleveId.value = null
  }
}

async function saveProfile() {
  savingProfile.value = true
  setFeedback('')

  const payload = {
    nom: profileForm.nom,
    telephone: profileForm.telephone,
  }

  if (profileForm.password) {
    payload.current_password = profileForm.current_password
    payload.password = profileForm.password
    payload.password_confirmation = profileForm.password_confirmation
  }

  const telephonePrecedent = String(user.value?.telephone || '').trim()

  try {
    const { data } = await api.put('/parent/profil', payload)
    const currentToken = data.token || localStorage.getItem('token')
    const telephoneModifie =
      telephonePrecedent !== String(data.user?.telephone || '').trim()

    user.value = data.user

    if (currentToken) {
      setAuthSession({
        token: currentToken,
        user: data.user,
        role: data.user.role,
      })
    }

    if (telephoneModifie) {
      // Le serveur invalide la vérification et les codes en attente.
      resetOtpState()
      showPhonePanel.value = false
      otpTelephone.value = data.user.telephone || ''

      Object.assign(telephoneStatus, {
        telephone: data.user.telephone,
        telephone_normalise: data.user.telephone,
        verifie: false,
        verifie_le: null,
      })
    }

    closeProfileForm()
    setFeedback(
      telephoneModifie
        ? 'Profil mis a jour. Vérifiez votre nouveau numéro de téléphone par SMS.'
        : data.token
          ? 'Profil et mot de passe mis a jour. Les autres sessions ont ete deconnectees.'
          : 'Profil mis a jour avec succes.',
      telephoneModifie ? 'error' : 'success',
    )
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de mettre a jour le profil.'), 'error')
  } finally {
    savingProfile.value = false
  }
}

function stopPaiementPoll() {
  if (paiementPollTimer !== null) {
    window.clearTimeout(paiementPollTimer)
    paiementPollTimer = null
  }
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

function planifierVerificationPaiement(reference, tentative) {
  stopPaiementPoll()

  if (tentative >= 4) {
    return
  }

  paiementPollTimer = window.setTimeout(() => {
    paiementPollTimer = null
    verifierStatutPaiement(reference, true, tentative + 1)
  }, 8000)
}

async function verifierStatutPaiement(reference, depuisRetour = false, tentative = 0) {
  try {
    const { data } = await api.get(
      `/parent/paiements/${encodeURIComponent(reference)}/statut`,
    )
    const paiement = data.paiement
    const statut = paiement?.statut || data.statut || 'en_attente'

    await refreshData()
    await loadFraisScolaires(true)

    if (statut === 'valide') {
      stopPaiementPoll()
      setFeedback(
        paiementConfig.simulation
          ? 'Paiement simulé validé. Le reçu peut être généré depuis l’historique.'
          : 'Paiement confirmé par le prestataire. Le reçu peut être généré depuis l’historique.',
        'success',
      )
      return
    }

    if (statut === 'echoue') {
      stopPaiementPoll()
      setFeedback(
        'Le paiement n’a pas été confirmé. Aucun montant n’a été débité. Vous pouvez réessayer.',
        'error',
      )
      return
    }

    if (depuisRetour) {
      setFeedback(
        data.verification_indisponible
          ? 'Paiement enregistré. La confirmation du prestataire est momentanément indisponible ; actualisez le statut dans quelques instants.'
          : 'Paiement enregistré. La confirmation du prestataire est en cours ; cette page se mettra à jour automatiquement.',
        'info',
      )
    }

    if (depuisRetour && tentative < 4) {
      planifierVerificationPaiement(reference, tentative)
    }
  } catch (err) {
    stopPaiementPoll()

    if (err.response?.status === 404) {
      setFeedback('Paiement introuvable ou non rattaché à votre compte.', 'error')
      return
    }

    setFeedback(extractError(err, 'Impossible de vérifier le statut du paiement.'), 'error')
  }
}

async function traiterRetourPaiement() {
  const reference =
    typeof route.query.paiement_ref === 'string' ? route.query.paiement_ref : ''

  if (!reference) {
    return
  }

  const statutInitial =
    typeof route.query.paiement_statut === 'string' ? route.query.paiement_statut : ''
  const query = { ...route.query }
  delete query.paiement_ref
  delete query.paiement_statut

  await router.replace({ path: route.path, query })

  if (statutInitial === 'introuvable') {
    setFeedback('Paiement introuvable. Vérifiez votre historique ou contactez le support.', 'error')
    return
  }

  if (statutInitial === 'indisponible') {
    setFeedback(
      'Le prestataire de paiement est momentanément indisponible. Actualisez le statut dans quelques instants.',
      'error',
    )
    return
  }

  await verifierStatutPaiement(reference, true)
}

async function actualiserPaiement(paiement) {
  refreshingPaiementId.value = paiement.id
  setFeedback('')

  try {
    const { data } = await api.get(
      `/parent/paiements/${encodeURIComponent(paiement.reference_transaction)}/statut`,
    )
    const statut = data.paiement?.statut || data.statut

    await refreshData()
    await loadFraisScolaires(true)

    if (statut === 'valide') {
      setFeedback(
        paiementConfig.simulation
          ? 'Paiement simulé validé. Le reçu peut être généré depuis l’historique.'
          : 'Paiement confirmé par le prestataire. Le reçu peut être généré depuis l’historique.',
        'success',
      )
    } else if (statut === 'echoue') {
      setFeedback('Le paiement a échoué. Aucun montant n’a été débité.', 'error')
    } else {
      setFeedback('Le paiement est toujours en attente de confirmation.', 'info')
    }
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de vérifier ce paiement.'), 'error')
  } finally {
    refreshingPaiementId.value = null
  }
}

async function makePaiement() {
  if (paiementConfig.email_requis && !emailVerified.value) {
    setFeedback('Vérifiez votre adresse email avant d’effectuer un paiement.', 'error')
    return
  }

  if (paiementConfig.telephone_requis && !telephoneVerified.value) {
    setFeedback('Vérifiez votre numéro de téléphone avant d’effectuer un paiement.', 'error')
    openPhonePanel()
    return
  }

  if (!paiementConfig.chargee) {
    setFeedback('La configuration du paiement est en cours de chargement.', 'info')
    return
  }

  if (!paiementConfig.disponible) {
    setFeedback(
      paiementConfig.message || 'Le paiement en ligne est momentanément indisponible.',
      'error',
    )
    return
  }

  if (!paiementForm.eleve_id || !paiementForm.ecole_id || !paiementForm.classe_id) {
    setFeedback('Sélectionnez un élève avant d’effectuer un paiement.', 'error')
    return
  }

  const montant = Number(paiementForm.montant)

  if (
    !Number.isInteger(montant) ||
    montant < paiementConfig.montant_min ||
    montant > paiementConfig.montant_max
  ) {
    setFeedback(
      `Le montant doit être un nombre entier compris entre ${formatCurrency(
        paiementConfig.montant_min,
      )} et ${formatCurrency(paiementConfig.montant_max)}.`,
      'error',
    )
    return
  }

  savingPaiement.value = true
  setFeedback('')

  try {
    const { data } = await api.post('/parent/paiements/payer', {
      eleve_id: Number(paiementForm.eleve_id),
      ecole_id: Number(paiementForm.ecole_id),
      classe_id: Number(paiementForm.classe_id),
      montant,
      mode_paiement: paiementForm.mode_paiement,
    })

    if (!data.paiement_url) {
      throw new Error('Lien de paiement manquant.')
    }

    setFeedback(
      data.simulation
        ? 'Redirection vers le guichet de démonstration...'
        : 'Redirection vers le guichet sécurisé CinetPay...',
      'info',
    )

    window.location.assign(data.paiement_url)
  } catch (err) {
    setFeedback(extractError(err, 'Impossible de traiter le paiement.'), 'error')
    savingPaiement.value = false
  }
}

async function logout() {
  try {
    await api.post('/logout')
  } catch {
    // Token deja invalide.
  } finally {
    clearAuthSession()
    router.push('/login')
  }
}

function formatCurrency(value) {
  return new Intl.NumberFormat('fr-FR', {
    style: 'currency',
    currency: 'XOF',
    maximumFractionDigits: 0,
  }).format(Number(value || 0))
}

function formatDate(value) {
  if (!value) {
    return '-'
  }

  return new Date(value).toLocaleString('fr-FR')
}

function formatDateOnly(value) {
  if (!value) {
    return '-'
  }

  const parts = String(value).slice(0, 10).split('-').map(Number)

  if (parts.length !== 3 || parts.some((part) => Number.isNaN(part))) {
    return '-'
  }

  return new Date(parts[0], parts[1] - 1, parts[2]).toLocaleDateString('fr-FR')
}

function deadlineStatus(value) {
  if (!value) {
    return { label: 'Sans échéance', cssClass: 'neutral' }
  }

  const parts = String(value).slice(0, 10).split('-').map(Number)

  if (parts.length !== 3 || parts.some((part) => Number.isNaN(part))) {
    return { label: 'Sans échéance', cssClass: 'neutral' }
  }

  const due = new Date(parts[0], parts[1] - 1, parts[2])
  const today = new Date()
  today.setHours(0, 0, 0, 0)

  const days = Math.round((due.getTime() - today.getTime()) / 86400000)

  if (days < 0) {
    return { label: 'En retard', cssClass: 'echoue' }
  }

  if (days <= 7) {
    return { label: 'Échéance proche', cssClass: 'en_attente' }
  }

  return { label: 'À venir', cssClass: 'valide' }
}

function invoiceStatusLabel(status) {
  return {
    impayee: 'Impayée',
    partielle: 'Partielle',
    payee: 'Payée',
    non_facturee: 'Non facturée',
  }[status] || 'Non facturée'
}

function invoiceStatusClass(status) {
  return {
    impayee: 'impayee',
    partielle: 'partielle',
    payee: 'payee',
    non_facturee: 'neutral',
  }[status] || 'neutral'
}

function invoiceDeadlineLabel(status) {
  return {
    en_retard: 'En retard',
    proche: 'Échéance proche',
    a_venir: 'À venir',
    sans_echeance: 'Sans échéance',
    soldee: 'Soldée',
  }[status] || 'Sans échéance'
}

function invoiceDeadlineClass(status) {
  return {
    en_retard: 'echoue',
    proche: 'en_attente',
    a_venir: 'a_venir',
    sans_echeance: 'neutral',
    soldee: 'soldee',
  }[status] || 'neutral'
}

onMounted(async () => {
  try {
    await Promise.all([
      loadBootstrap(),
      loadFraisScolaires(),
      loadPaiementConfiguration(),
    ])

    await traiterRetourPaiement()
  } catch {
    clearAuthSession()
    router.push('/login')
  } finally {
    loading.value = false
  }
})

onBeforeUnmount(() => {
  stopOtpCooldown()
  stopPaiementPoll()
})
</script>

<style scoped>
/*
 * Tableau de bord parent : fond ivoire dégradé et espace supérieur pour la
 * barre flottante.
 */
.parent-shell {
  --card-border: rgba(16, 35, 63, 0.18);
  --card-bg: linear-gradient(145deg, rgba(255, 253, 248, 0.98), rgba(251, 248, 241, 0.93));
  --card-shadow: 0 1px 0 rgba(255, 253, 248, 0.92) inset, 0 20px 44px rgba(16, 35, 63, 0.07);
  --card-shadow-hover: 0 1px 0 rgba(255, 253, 248, 0.96) inset, 0 28px 60px rgba(16, 35, 63, 0.13);

  position: relative;
  min-height: 100vh;
  padding: 154px clamp(18px, 3vw, 44px) 40px;
  background:
    radial-gradient(circle at top left, rgba(198, 161, 91, 0.16), transparent 24%),
    radial-gradient(circle at top right, rgba(16, 35, 63, 0.07), transparent 26%),
    linear-gradient(180deg, var(--sp-ivory-soft) 0%, var(--sp-ivory-soft) 50%, var(--sp-ivory) 100%);
}

.parent-backdrop {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(16, 35, 63, 0.03) 1px, transparent 1px),
    linear-gradient(90deg, rgba(16, 35, 63, 0.03) 1px, transparent 1px);
  background-size: 34px 34px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.35), transparent 84%);
  pointer-events: none;
}

.parent-shell > :not(.parent-backdrop):not(.floating-appbar) {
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

.payment-row,
.student-card,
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
    radial-gradient(circle at 90% 10%, rgba(198, 161, 91, 0.14), transparent 32%),
    radial-gradient(circle at 2% 100%, rgba(198, 161, 91, 0.11), transparent 30%),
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
    0 0 0 58px rgba(198, 161, 91, 0.028);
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
  max-width: 660px;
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

.hero-action:hover:not(:disabled),
.hero-action:focus-visible {
  border-color: rgba(198, 161, 91, 0.72);
  background: var(--sp-navy);
  box-shadow: 0 12px 26px rgba(16, 35, 63, 0.2);
  color: #f2e4c4;
  transform: translateY(-2px);
}

.hero-action.is-primary:hover:not(:disabled),
.hero-action.is-primary:focus-visible {
  background: linear-gradient(145deg, var(--sp-navy-soft), var(--sp-navy));
}

.hero-action:focus-visible {
  outline: 3px solid rgba(198, 161, 91, 0.32);
  outline-offset: 3px;
}

.hero-action:disabled {
  opacity: 0.62;
  cursor: not-allowed;
}

.hero-action.is-loading svg {
  animation: hero-action-pulse 1.1s ease-in-out infinite;
}

@keyframes hero-action-pulse {
  0%,
  100% {
    opacity: 1;
    transform: scale(1);
  }

  50% {
    opacity: 0.45;
    transform: scale(0.9);
  }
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

.hero-action:last-child::after {
  right: 0;
  left: auto;
  transform: translate(0, 4px);
}

.hero-action:last-child:hover::after,
.hero-action:last-child:focus-visible::after {
  transform: translate(0, 0);
}

.hero-action:last-child::before {
  right: 19px;
  left: auto;
  transform: translate(0, 4px) rotate(45deg);
}

.hero-action:last-child:hover::before,
.hero-action:last-child:focus-visible::before {
  transform: translate(0, 0) rotate(45deg);
}

.identity-chip,
.chip,
.status-chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border-radius: 999px;
  padding: 10px 14px;
  font-weight: 700;
}

.identity-chip,
.chip {
  background: #f1e7d3;
  color: var(--sp-gold-dark);
}

.identity-chip {
  max-width: 100%;
  overflow-wrap: anywhere;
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

.feedback-banner.success {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.feedback-banner.error {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.feedback-banner.info {
  background: var(--sp-info-soft);
  color: #29405f;
}

.simulation-banner {
  margin: 20px 0 0;
  border: 1px dashed rgba(16, 35, 63, 0.3);
  border-radius: 14px;
  padding: 14px 18px;
  background: var(--sp-info-soft);
  color: #29405f;
  font-size: 0.92rem;
  line-height: 1.55;
}

.warning-hint {
  color: var(--sp-red) !important;
  font-weight: 600;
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

.phone-verification-banner {
  border-left-color: var(--sp-navy);
  background: linear-gradient(135deg, #eef2f7, #e8eef5);
  color: #33415a;
}

.phone-verification-banner .verification-icon {
  background: var(--sp-navy);
  font-size: 0.62rem;
  letter-spacing: 0.02em;
}

.phone-verification-banner strong {
  color: var(--sp-navy);
}

.phone-panel {
  margin-top: 24px;
  scroll-margin-top: 140px;
}

.phone-intro {
  margin: 0 0 18px;
  color: var(--sp-muted);
  line-height: 1.55;
}

.phone-form,
.otp-code-form {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: end;
  gap: 14px;
}

.otp-code-form {
  margin-top: 16px;
}

.phone-form .primary-button,
.otp-code-form .primary-button {
  align-self: end;
  white-space: nowrap;
}

.phone-verified-block {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 18px;
  border: 1px solid rgba(31, 111, 92, 0.18);
  border-radius: 14px;
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.phone-verified-block p {
  margin: 0;
  line-height: 1.55;
}

.local-mode-hint {
  margin-top: 12px;
  padding: 10px 12px;
  border: 1px dashed rgba(138, 106, 47, 0.3);
  border-radius: 10px;
  background: var(--sp-ivory-soft);
}

.inline-hint.local-code-hint {
  margin-top: 10px;
  padding: 10px 12px;
  border-radius: 10px;
  background: #f1e7d3;
  color: var(--sp-navy);
}

.cooldown-hint {
  margin-top: 8px;
}

.field-hint.check-hint {
  color: var(--sp-green);
  font-weight: 700;
}

.form-actions.phone-panel-actions {
  display: flex;
  justify-content: flex-start;
  margin-top: 18px;
}

.stats-grid,
.content-grid {
  display: grid;
  gap: 24px;
  margin-top: 24px;
}

.stats-grid {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr));
}

.content-grid {
  grid-template-columns: minmax(0, 1.35fr) minmax(300px, 0.95fr);
  align-items: start;
}

.stats-grid > *,
.content-grid > * {
  min-width: 0;
}

.lower-grid {
  align-items: start;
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
  padding: clamp(20px, 2.2vw, 26px);
  border-radius: 22px;
}

/*
 * Cartes du dashboard parent : même hauteur que le dashboard superadmin.
 * Tout le contenu de la carte défile à l'intérieur de celle-ci.
 */
.fees-panel,
.payment-panel,
.side-panel,
.add-student-panel,
.roster-panel,
.history-panel {
  height: 420px;
  overflow-y: auto;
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

.compact-head {
  margin-bottom: 16px;
}

.stack-form,
.payments-list,
.student-list {
  display: grid;
  gap: 14px;
}

.split-fields,
.form-actions {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
}

.payment-row,
.student-card {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 14px 18px;
  padding: 16px 18px;
  border-radius: 14px;
}

.payment-row > div,
.student-card > div {
  min-width: 0;
}

.payment-row .status-chip {
  justify-self: end;
}

.payment-row-side {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 9px;
}

.receipt-missing {
  color: var(--sp-muted);
}

.payment-row p,
.student-card p {
  overflow-wrap: anywhere;
  line-height: 1.45;
}

.payment-row p,
.student-card p,
.empty-state,
.inline-hint {
  margin: 6px 0 0;
  color: var(--sp-muted);
}

.inline-hint {
  padding: 8px 0 0;
}

.field-hint {
  margin: 0;
  color: var(--sp-muted);
  font-size: 0.82rem;
  line-height: 1.4;
}

.code-input {
  text-transform: uppercase;
  letter-spacing: 0.12em;
  font-weight: 700;
}

.field-group {
  display: grid;
  gap: 8px;
}

.field-group > span {
  color: var(--sp-muted);
  font-size: 0.82rem;
  font-weight: 700;
}

.profile-panel {
  margin-top: 24px;
  scroll-margin-top: 140px;
}

.add-student-panel {
  scroll-margin-top: 140px;
}

.profile-security {
  display: grid;
  gap: 14px;
  padding: 18px;
  border-radius: 14px;
  background: var(--sp-ivory-soft);
  border: 1px solid var(--sp-neutral-soft);
}

.password-fields {
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr));
}

.student-meta {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  min-width: 0;
  gap: 6px;
  color: var(--sp-ink);
  text-align: right;
}

.student-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 4px;
}

.compact-button {
  padding: 8px 12px;
  border-radius: 12px;
  font-size: 0.8rem;
}

.danger-button {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.danger-button:hover:not(:disabled) {
  background: #f6d3ce;
}

.protected-note {
  color: var(--sp-gold-dark);
  font-size: 0.74rem;
}

.fees-panel {
  margin-top: 24px;
}

.fees-panel .panel-head {
  align-items: flex-start;
}

.fees-total {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 4px;
  min-width: 0;
  text-align: right;
}

.fees-summary {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 16px 24px;
}

.fees-total.highlight strong {
  color: var(--sp-gold-dark);
}

.fees-total span {
  color: var(--sp-muted);
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.fees-total strong {
  overflow-wrap: anywhere;
  color: var(--sp-ink);
  font-size: clamp(1.25rem, 2vw, 1.6rem);
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.02em;
}

.fees-toolbar {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  align-items: end;
  gap: 14px 20px;
  padding: 16px 18px;
  border: 1px solid var(--sp-neutral-soft);
  border-radius: 14px;
  background: var(--sp-ivory-soft);
}

.fees-toolbar .field-hint {
  align-self: center;
  margin: 0;
}

.fee-children-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr));
  gap: 16px;
  margin-top: 18px;
}

.fee-child-card {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
  padding: 18px;
  border: 1px solid rgba(16, 35, 63, 0.14);
  border-radius: 16px;
  background: linear-gradient(145deg, rgba(255, 253, 248, 0.98), rgba(251, 248, 241, 0.92));
  box-shadow: 0 1px 0 rgba(255, 253, 248, 0.9) inset, 0 10px 28px rgba(16, 35, 63, 0.05);
  transition:
    transform 240ms ease,
    box-shadow 240ms ease,
    border-color 240ms ease;
}

.fee-child-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
}

.fee-child-head > div {
  min-width: 0;
}

.fee-child-head strong {
  overflow-wrap: anywhere;
  color: var(--sp-ink);
}

.fee-child-head p {
  margin: 5px 0 0;
  overflow-wrap: anywhere;
  color: var(--sp-muted);
  font-size: 0.86rem;
  line-height: 1.4;
}

.invoice-reference {
  display: block;
  margin-top: 6px;
  overflow-wrap: anywhere;
  color: var(--sp-gold-dark);
  font-size: 0.76rem;
  font-weight: 700;
}

.invoice-reference.muted {
  color: #a39a8b;
}

.invoice-summary {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr)) auto;
  gap: 10px 14px;
  padding: 12px 14px;
  border: 1px solid #f1e7d3;
  border-radius: 12px;
  background: var(--sp-ivory-soft);
}

.invoice-summary > div {
  display: grid;
  gap: 4px;
  min-width: 0;
}

.invoice-summary span {
  color: var(--sp-muted);
  font-size: 0.7rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.invoice-summary strong {
  overflow-wrap: anywhere;
  color: var(--sp-ink);
  font-variant-numeric: tabular-nums;
}

.invoice-statuses {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 6px;
}

.fee-deadline,
.invoice-overpaid,
.invoice-pending-note {
  margin: 0;
  font-size: 0.8rem;
  line-height: 1.45;
}

.fee-deadline {
  color: var(--sp-muted);
}

.invoice-overpaid {
  color: var(--sp-gold-dark);
  font-weight: 700;
}

.invoice-pending-note {
  color: var(--sp-muted);
  font-size: 0.78rem;
}

.fee-child-total {
  flex: 0 0 auto;
  border-radius: 999px;
  padding: 8px 12px;
  background: #f1e7d3;
  color: var(--sp-gold-dark);
  font-variant-numeric: tabular-nums;
  font-weight: 800;
  white-space: nowrap;
}

.fee-lines {
  display: grid;
  gap: 10px;
}

.fee-line {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border: 1px solid #e8e0d3;
  border-radius: 12px;
  background: rgba(255, 253, 248, 0.92);
}

.fee-line > div {
  min-width: 0;
}

.fee-line strong {
  display: block;
  overflow-wrap: anywhere;
  color: var(--sp-ink);
  font-size: 0.92rem;
  line-height: 1.35;
}

.fee-line small {
  display: block;
  margin-top: 4px;
  color: var(--sp-muted);
  font-size: 0.78rem;
}

.fee-line-amount {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  align-items: flex-end;
  gap: 6px;
}

.fee-line-amount > strong {
  font-variant-numeric: tabular-nums;
}

.fee-line-amount .status-chip {
  padding: 4px 9px;
  font-size: 0.7rem;
  letter-spacing: 0.02em;
}

.empty-state.small {
  margin-top: 0;
  padding: 14px;
  border: 1px dashed #ddd4c4;
  background: var(--sp-paper);
  font-size: 0.84rem;
}

.status-chip.neutral {
  background: var(--sp-neutral-soft);
  color: var(--sp-muted);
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

.status-chip.payee,
.status-chip.soldee {
  background: var(--sp-green-soft);
  color: var(--sp-green);
}

.status-chip.partielle,
.status-chip.proche {
  background: #f7ecd5;
  color: var(--sp-gold-dark);
}

.status-chip.impayee,
.status-chip.en_retard {
  background: var(--sp-red-soft);
  color: var(--sp-red);
}

.status-chip.a_venir {
  background: var(--sp-ivory-warm);
  color: var(--sp-gold-dark);
}

.status-chip.non_facturee,
.status-chip.sans_echeance {
  background: var(--sp-neutral-soft);
  color: var(--sp-muted);
}

.history-panel {
  margin-top: 24px;
}

.table-shell {
  max-width: 100%;
  margin-top: 20px;
  overflow: auto;
  border-radius: 14px;
  scrollbar-gutter: stable;
}

.table-shell table {
  width: 100%;
  min-width: 820px;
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

input:disabled,
select:disabled {
  background: var(--sp-ivory-warm);
  color: var(--sp-muted);
  cursor: not-allowed;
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

.primary-button:hover:not(:disabled),
.secondary-button:hover:not(:disabled) {
  box-shadow: 0 13px 26px rgba(138, 106, 47, 0.24);
  transform: translateY(-1px);
}

.ghost-button:hover:not(:disabled) {
  background: #e5ddcf;
}

button:disabled {
  opacity: 0.7;
  cursor: not-allowed;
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

  .payment-row:hover,
  .student-card:hover,
  .table-shell:hover {
    border-color: rgba(198, 161, 91, 0.24);
    box-shadow: 0 1px 0 rgba(255, 253, 248, 0.95) inset, 0 16px 34px rgba(16, 35, 63, 0.09);
    transform: translateY(-2px);
  }

  .fee-child-card:hover {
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
  .payment-row,
  .student-card,
  .table-shell,
  .fee-child-card,
  .hero-card::after,
  .stat-card::after,
  button,
  .table-shell tbody tr {
    transition: none;
  }

  .hero-card:hover,
  .panel:hover,
  .stat-card:hover,
  .payment-row:hover,
  .student-card:hover,
  .table-shell:hover,
  .fee-child-card:hover {
    transform: none;
  }

  .hero-action.is-loading svg {
    animation: none;
  }
}

@media (max-width: 1040px) {
  .content-grid {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 760px) {
  .parent-shell {
    padding: 132px 14px 28px;
  }

  .hero-card,
  .panel-head {
    flex-direction: column;
    align-items: flex-start;
  }

  .hero-actions {
    width: 100%;
    justify-content: flex-start;
  }

  .student-meta {
    width: 100%;
    align-items: flex-start;
    text-align: left;
  }

  .payment-row,
  .student-card {
    grid-template-columns: 1fr;
  }

  .payment-row .status-chip {
    justify-self: start;
  }

  .payment-row-side {
    align-items: flex-start;
  }

  .verification-banner {
    align-items: flex-start;
    flex-direction: column;
  }

  .phone-form,
  .otp-code-form {
    grid-template-columns: 1fr;
  }

  .phone-form .primary-button,
  .otp-code-form .primary-button {
    width: 100%;
  }

  .phone-verified-block {
    flex-direction: column;
    align-items: flex-start;
  }

  .student-actions {
    justify-content: flex-start;
  }

  .split-fields,
  .form-actions {
    grid-template-columns: 1fr;
  }

  .fees-toolbar {
    grid-template-columns: 1fr;
  }

  .fees-total {
    align-items: flex-start;
    text-align: left;
  }

  .fees-summary {
    width: 100%;
    justify-content: flex-start;
  }

  .invoice-summary {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .invoice-statuses {
    grid-column: 1 / -1;
    flex-direction: row;
    flex-wrap: wrap;
    align-items: flex-start;
  }

  .fee-line {
    flex-direction: column;
    align-items: flex-start;
  }

  .fee-line-amount {
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    width: 100%;
  }

  .table-shell th,
  .table-shell td {
    padding: 12px;
    white-space: nowrap;
  }
}

@media (max-width: 480px) {
  .parent-shell {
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

  .hero-actions {
    gap: 6px;
    padding-top: 16px;
  }

  .hero-action {
    width: 40px;
    height: 40px;
    border-radius: 12px;
  }

  .panel-head .primary-button,
  .form-actions button {
    width: 100%;
  }

  .payment-row,
  .student-card {
    align-items: flex-start;
    padding: 14px;
  }

  .student-meta {
    align-items: flex-start;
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
