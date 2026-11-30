import { test } from '@playwright/test';

test('measure parent payment button', async ({ page }) => {
  test.setTimeout(120000);
  await page.goto('/login');
  await page.getByPlaceholder('nom@exemple.com').fill('jean.dupont@email.com');
  await page.getByPlaceholder('Votre mot de passe').fill('parent123');
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await page.waitForURL(/\/parent$/);
  await page.waitForTimeout(2500);
  const info = await page.evaluate(() => {
    const btn = Array.from(document.querySelectorAll('button')).find((b) => b.textContent?.includes('Payer maintenant')) as HTMLElement;
    const cs = getComputedStyle(btn);
    const label = btn.querySelector('.btn-label') as HTMLElement;
    const lcs = label ? getComputedStyle(label) : null;
    return {
      btn: { w: btn.getBoundingClientRect().width, h: btn.getBoundingClientRect().height, display: cs.display, width: cs.width, height: cs.height },
      label: label ? { display: lcs!.display, clip: lcs!.clip, clipPath: lcs!.clipPath, width: lcs!.width, position: lcs!.position } : null,
    };
  });
  console.log('BTN', JSON.stringify(info));
});