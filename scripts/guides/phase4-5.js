// Phase 4 : plaintes, liste et extraction, pilotage. Phase 5 : administration.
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

  // ---------- Public : dépôt d'une plainte ----------
  await etape('plainte publique', async () => {
    const ctx = await browser.newContext({ ...VP, locale: 'fr-FR' });
    const p = await ctx.newPage();
    // Deux plaintes : une signée (fraude), une anonyme (contestation)
    const plaintes = [
      { objet: 'fraude', texte: 'Une personne a demandé 5 000 FCFA à la famille pour « accélérer » le dossier de l’enfant. (Plainte fictive de démonstration.)', nom: 'ZONGO Pauline', telephone: '70 98 76 54' },
      { objet: 'contestation', texte: 'Le dossier de mon neveu a été rejeté sans que la famille sache pourquoi. (Plainte fictive de démonstration.)' },
    ];
    for (const pl of plaintes) {
      await p.goto(BASE + '/plainte');
      await p.selectOption('#objet', pl.objet);
      await p.fill('#description', pl.texte);
      if (pl.nom) {
        await p.locator('#anonyme').uncheck({ force: true });
        await p.fill('#nom', pl.nom);
        await p.fill('#telephone', pl.telephone);
      }
      await Promise.all([p.waitForNavigation(), p.click('form.plainte-form button[type=submit]')]);
    }
    await ctx.close();
  });

  // ---------- DGFE ----------
  ({ context, page } = await connecter(browser, 'agent', VP));
  await etape('plaintes', async () => {
    await page.goto(BASE + '/admin/plaintes');
    await capturer(page, 'dgfe-30-plaintes', { sansDefilement: true });
    // Ouvrir une plainte la marque comme lue
    await Promise.all([page.waitForNavigation(), page.locator('tbody a:has-text("Voir")').first().click()]);
    await capturer(page, 'dgfe-31-plainte-fiche', { sansDefilement: true });
  });
  await etape('liste OEV', async () => {
    await page.goto(BASE + '/admin/liste-oev');
    await capturer(page, 'commun-10-liste-oev', { sansDefilement: true, reperes: [{ sel: 'input[name=q]:visible', index: 0, n: 1 }] });
  });
  await etape('extraction', async () => {
    await page.goto(BASE + '/admin/filtrage-extraction');
    await capturer(page, 'commun-11-extraction', { sansDefilement: true });
    const exp = page.locator('[data-bs-target*="xport"], a:has-text("Exporter"), button:has-text("Exporter")').first();
    if (await exp.count()) {
      await exp.click();
      await page.waitForTimeout(600);
      const modale = page.locator('.modal.show .modal-content');
      if (await modale.count()) await capturer(page, 'commun-12-extraction-export', { zone: '.modal.show .modal-content' });
    }
  });
  await etape('pilotage dgfe', async () => {
    await page.goto(BASE + '/admin/parrainage/pilotage');
    await capturer(page, 'dgfe-32-pilotage', { sansDefilement: true });
  });
  await context.close();

  // ---------- Responsable DGFE ----------
  ({ context, page } = await connecter(browser, 'responsable', VP));
  await etape('responsable utilisateurs', async () => {
    await page.goto(BASE + '/admin/users');
    await capturer(page, 'resp-01-utilisateurs', { sansDefilement: true });
  });
  await context.close();

  // ---------- Administrateur ----------
  ({ context, page } = await connecter(browser, 'admin', VP));
  await etape('admin utilisateurs', async () => {
    await page.goto(BASE + '/admin/users');
    await capturer(page, 'admin-01-utilisateurs', { sansDefilement: true, reperes: [{ sel: '[data-bs-target="#ajouterUtilisateurModal"]', n: 1 }] });
    await page.click('[data-bs-target="#ajouterUtilisateurModal"]');
    const m = page.locator('#ajouterUtilisateurModal');
    await m.waitFor({ state: 'visible' });
    await m.locator('#modal-name').fill('TRAORE Estelle');
    await m.locator('#modal-email').fill('estelle.traore@oev.gov.bf');
    await m.locator('#modal-password').fill('Provisoire2026!');
    await m.locator('#modal-password-confirmation').fill('Provisoire2026!');
    await m.locator('#modal-role').selectOption('DP');
    await page.waitForTimeout(300);
    const region = m.locator('select[name="region_id"]:visible');
    if (await region.count()) { await region.selectOption({ index: 1 }); await page.waitForTimeout(300); }
    const prov = m.locator('select[name="province_id"]:visible');
    if (await prov.count()) await prov.selectOption({ index: 1 });
    await capturer(page, 'admin-02-nouvel-utilisateur', { zone: '#ajouterUtilisateurModal .modal-content', reperes: [{ sel: '#modal-role', n: 1 }, { sel: '#ajouterUtilisateurModal select[name="province_id"]:visible', n: 2 }] });
    await Promise.all([page.waitForNavigation(), m.locator('button[type=submit]').click()]);
    await capturer(page, 'admin-03-utilisateur-cree', { sansDefilement: true });
    const modifier = page.locator('tr:has-text("TRAORE Estelle") [data-bs-target^="#modifierUtilisateur"]').first();
    await modifier.click();
    await page.locator('.modal.show').waitFor();
    await page.waitForTimeout(400);
    await capturer(page, 'admin-04-modifier-utilisateur', { zone: '.modal.show .modal-content' });
  });
  await etape('admin rôles', async () => {
    await page.goto(BASE + '/admin/roles-permissions');
    await capturer(page, 'admin-05-roles', { sansDefilement: true });
    await page.locator('[data-bs-target^="#modifierRole"]').nth(4).click();
    await page.locator('.modal.show').waitFor();
    await page.waitForTimeout(400);
    await capturer(page, 'admin-06-permissions-role', { zone: '.modal.show .modal-content' });
  });
  for (const [cle, url] of Object.entries({
    'admin-07-parametres-generaux': '/admin/parametres', 'admin-08-ecoles': '/admin/parametres/ecoles', 'admin-09-age-oev': '/admin/parametres/age-oev',
    'admin-10-localites': '/admin/localites/regions', 'admin-11-listes-reference': '/admin/parametres/listes/vulnerabilites',
    'admin-12-natures-appui': '/admin/parametres/natures-appui', 'admin-13-journal': '/admin/journal',
  })) {
    await etape(cle, async () => { await page.goto(BASE + url); await page.waitForLoadState('networkidle'); await capturer(page, cle, { sansDefilement: true }); });
  }
  await etape('session retour état', async () => {
    await page.goto(BASE + '/admin/parrainage/sessions/1');
    const b = page.locator('[data-bs-target="#formRetourEtat"]');
    if (await b.count()) { await b.click(); await page.waitForTimeout(400); await capturer(page, 'admin-14-retour-etat-session', { reperes: [{ sel: '#formRetourEtat', n: 1 }] }); }
  });
  await context.close();
  await browser.close();
  console.log('Échecs :', echecs.length ? echecs : 'aucun');
})().catch((e) => { console.error(e); process.exit(1); });
