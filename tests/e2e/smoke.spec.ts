import { expect, test } from '@playwright/test';

/**
 * Tests de fumée de bout en bout (Playwright).
 *
 * Ces scénarios valident les parcours critiques de l'interface réelle, dans un
 * vrai navigateur, contre le serveur local lancé (`php artisan serve`) et une
 * base préalablement peuplée (`DatabaseSeeder`).
 *
 * Prérequis implicites :
 *  - l'application répond sur `baseURL` (voir playwright.config) ;
 *  - le compte parent `jean.dupont@email.com` / `parent123` existe ;
 *  - le compte admin `admin@schoolpay.com` / `password123` existe.
 *
 * Les sélecteurs privilégient les rôles ARIA et les libellés accessibles
 * (`getByRole`, `getByPlaceholder`) plutôt que les classes CSS : un
 * changement de style ne casse pas le test, un changement d'accessibilité si.
 * Les quelques sélecteurs CSS restants ciblent des éléments purement
 * décoratifs (photo de profil, point de présence) sans équivalent ARIA.
 */

test('login page renders and password can be revealed', async ({ page }) => {
  // Page de connexion : vérifie le rendu minimal et le basculement
  // afficher / masquer du mot de passe.
  await page.goto('/login');

  await expect(page.getByRole('heading', { name: 'Connexion' })).toBeVisible();

  const password = page.getByPlaceholder('Votre mot de passe');
  // Par défaut le champ est masqué.
  await expect(password).toHaveAttribute('type', 'password');

  // Le bouton « œil » bascule le type en texte clair…
  await page.getByRole('button', { name: 'Afficher le mot de passe' }).click();
  await expect(password).toHaveAttribute('type', 'text');

  // …et revient à l'état masqué.
  await page.getByRole('button', { name: 'Masquer le mot de passe' }).click();
  await expect(password).toHaveAttribute('type', 'password');
});

test('parent can log in and reach the dashboard', async ({ page }) => {
  // Parcours nominal d'un parent : connexion puis tableau de bord.
  await page.goto('/login');

  await page.getByPlaceholder('nom@exemple.com').fill('jean.dupont@email.com');
  await page.getByPlaceholder('Votre mot de passe').fill('parent123');
  await page.getByRole('button', { name: 'Se connecter' }).click();

  // La redirection cible la route parent (le routeur retire le slash final
  // éventuel, d'où l'ancrage en fin d'URL).
  await expect(page).toHaveURL(/\/parent$/);
  // Le titre de bienvenue contient le prénom : on teste le préfixe.
  await expect(page.getByRole('heading', { name: /Bonjour/ })).toBeVisible();
});

test('admin can open their own profile form from the appbar', async ({ page }) => {
  // Vérifie que la barre d'application expose bien l'accès au profil
  // administrateur et que le formulaire est prérempli.
  await page.goto('/login');

  await page.getByPlaceholder('nom@exemple.com').fill('admin@schoolpay.com');
  await page.getByPlaceholder('Votre mot de passe').fill('password123');
  await page.getByRole('button', { name: 'Se connecter' }).click();

  await expect(page).toHaveURL(/\/superadmin$/);

  // Deux étapes : ouvrir le menu de profil, puis le formulaire d'édition.
  await page.getByRole('button', { name: 'Mon profil' }).click();
  await page.getByRole('button', { name: 'Modifier mon profil' }).click();

  // `exact: true` évite de confondre avec d'autres libellés contenant « Email ».
  const emailInput = page.getByRole('textbox', { name: 'Email', exact: true });
  await expect(emailInput).toBeVisible();
  await expect(emailInput).toHaveValue('admin@schoolpay.com');
  // Le changement de mot de passe est facultatif à la modification du profil.
  await expect(page.getByPlaceholder('Nouveau mot de passe (optionnel)')).toBeVisible();
});

test('parent can add and remove a profile photo from the appbar', async ({ page }) => {
  // Cycle complet d'une photo de profil : téléversement, affichage, suppression.
  await page.goto('/login');

  await page.getByPlaceholder('nom@exemple.com').fill('jean.dupont@email.com');
  await page.getByPlaceholder('Votre mot de passe').fill('parent123');
  await page.getByRole('button', { name: 'Se connecter' }).click();

  await expect(page).toHaveURL(/\/parent$/);

  // Le statut « en ligne » vit désormais dans l'icône de profil.
  await expect(page.locator('.account-status')).toHaveCount(0);
  await expect(page.locator('.presence-dot')).toHaveCount(1);

  await page.getByRole('button', { name: 'Mon profil' }).click();

  // Le bouton ouvre un sélecteur de fichier natif : on l'intercepte pour
  // injecter une image en mémoire (PNG 1×1) sans dépendre du disque.
  const fileChooserPromise = page.waitForEvent('filechooser');
  await page.getByRole('button', { name: 'Changer la photo de profil' }).click();
  const fileChooser = await fileChooserPromise;

  await fileChooser.setFiles({
    name: 'avatar.png',
    mimeType: 'image/png',
    buffer: Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
      'base64',
    ),
  });

  // Le délai étendu couvre l'aller-retour HTTP et le redimensionnement
  // éventuel côté serveur. Le bouton redevient actif une fois l'envoi terminé.
  await expect(page.getByRole('button', { name: 'Changer la photo de profil' })).toBeEnabled({
    timeout: 15000,
  });
  await expect(page.locator('.profile-trigger-photo')).toBeVisible();
  // Le point de présence reste superposé à la photo.
  await expect(page.locator('.presence-dot')).toHaveCount(1);
  await expect(page.getByRole('button', { name: 'Supprimer la photo de profil' })).toBeVisible();

  // La suppression passe par la boîte de confirmation globale (`ConfirmDialog`).
  await page.getByRole('button', { name: 'Supprimer la photo de profil' }).click();
  await page.locator('.confirm-overlay').getByRole('button', { name: 'Supprimer la photo' }).click();

  await expect(page.locator('.profile-trigger-photo')).toHaveCount(0, { timeout: 15000 });
  // L'icône de profil classique revient, avec le point de présence.
  await expect(page.locator('.profile-trigger svg')).toBeVisible();
  await expect(page.locator('.presence-dot')).toHaveCount(1);
});
