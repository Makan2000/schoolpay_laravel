import { test } from '@playwright/test';

test('measure settings button', async ({ page }) => {
  test.setTimeout(120000);
  await page.goto('/login');
  await page.getByPlaceholder('nom@exemple.com').fill('jean.dupont@email.com');
  await page.getByPlaceholder('Votre mot de passe').fill('parent123');
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await page.waitForURL(/\/parent$/);
  await page.goto('/parent/parametres');
  await page.waitForTimeout(2500);
  const info = await page.evaluate(() => {
    const btn = document.querySelector('button.primary-button.icon-button') as HTMLElement;
    const cs = getComputedStyle(btn);
    const icon = btn.querySelector('.app-icon, svg, [class*="icon"]') as HTMLElement;
    const ics = icon ? getComputedStyle(icon) : null;
    return {
      btn: { w: btn.getBoundingClientRect().width, h: btn.getBoundingClientRect().height, display: cs.display },
      icon: icon ? { tag: icon.tagName, cls: icon.className, w: icon.getBoundingClientRect().width, h: icon.getBoundingClientRect().height, display: ics!.display, visibility: ics!.visibility, opacity: ics!.opacity } : null,
      html: btn.outerHTML.slice(0, 200),
    };
  });
  console.log('SETTINGSBTN', JSON.stringify(info));
});