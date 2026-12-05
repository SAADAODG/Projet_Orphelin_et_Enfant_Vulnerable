// Phase 4b : demande de désactivation (DR : le DP ne la demande plus) et décision (DGFE).
const { navigateur, connecter, BASE } = require('./commun');
const { capturer, confirmer } = require('./capture');

const VP = { viewport: { width: 1280, height: 800 } };
const echecs = [];
async function etape(nom, fn) {
  try { await fn(); } catch (e) { echecs.push(nom + ' : ' + e.message.split('\n')[0]); console.log('  ✗ ' + nom + ' : ' + e.message.split('\n')[0]); }
}

(async () => {
  const browser = await navigateur();
  let context, page;

  // ---------- DR : demande de désactivation ----------
  ({ context, page } = await connecter(browser, 'dr', VP));
  await etape('désactivation DR', async () => {
    await page.goto(BASE + '/admin/liste-oev?q=YAMEOGO');
    await page.locator('tbody tr:has-text("YAMEOGO") a[href*="/admin/oevs/"]').first().click();
    await page.waitForLoadState('networkidle');
    await page.click('[data-bs-target="#formDesactivation"]');
    await page.locator('#formDesactivation').waitFor({ state: 'visible' });
    // Motif « Autre » : seul motif pour lequel le champ de précision s'affiche
    await page.selectOption('#desactivation_motif', 'autre');
    await page.fill('#desactivation_commentaire', 'L’enfant a été adopté et a quitté le pays en octobre 2026.');
    await capturer(page, 'dr-13-demande-desactivation', { zone: '#formDesactivation', reperes: [{ sel: '#desactivation_motif', n: 1 }, { sel: '#desactivation_commentaire', n: 2 }] });
    await page.locator('#formDesactivation button[type=submit]').click();
    if (await page.locator('.swal2-confirm').isVisible({ timeout: 1500 }).catch(() => false)) await Promise.all([page.waitForNavigation(), page.click('.swal2-confirm')]);
    else await page.waitForLoadState('networkidle');
    await capturer(page, 'dr-14-desactivation-demandee', { sansDefilement: true });
  });
  await context.close();

  // ---------- DGFE : décision ----------
  ({ context, page } = await connecter(browser, 'agent', VP));
  await etape('OEV sortants', async () => {
    await page.goto(BASE + '/admin/oevs-sortants');
    await page.click('a:has-text("Demandes en attente")');
    await page.waitForLoadState('networkidle');
    await capturer(page, 'dgfe-34-oev-sortants', { sansDefilement: true, reperes: [{ sel: 'a:has-text("Demandes en attente")', n: 1 }, { sel: 'tbody a[href*="/admin/oevs/"]', n: 2 }] });
    await page.locator('tbody a[href*="/admin/oevs/"]').first().click();
    await page.waitForLoadState('networkidle');
    await capturer(page, 'dgfe-35-decision-desactivation', { reperes: [{ sel: 'button:has-text("Valider la désactivation")', n: 1 }, { sel: '[data-bs-target="#formRefusDesactivation"]', n: 2 }] });
    await confirmer(page, 'button:has-text("Valider la désactivation")');
  });
  await context.close();

  await browser.close();
  console.log('Échecs :', echecs.length ? echecs : 'aucun');
})().catch((e) => { console.error(e); process.exit(1); });
