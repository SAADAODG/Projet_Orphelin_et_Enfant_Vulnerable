// Phase 3a (DGFE) : parrain + protocole d’entente, session de parrainage + quotas, ouverture de la sélection.
const { navigateur, connecter, BASE } = require('./commun');
const { capturer } = require('./capture');
const { preparerPieces } = require('./fichiers');

(async () => {
  const browser = await navigateur();
  const pieces = await preparerPieces(browser);
  const { context, page } = await connecter(browser, 'agent', { viewport: { width: 1280, height: 800 } });

  // Parrain
  await page.goto(BASE + '/admin/parrainage/parrains');
  await page.click('[data-bs-target="#nouveauParrainModal"]');
  const modale = page.locator('#nouveauParrainModal');
  await modale.waitFor({ state: 'visible' });
  await modale.locator('#type').selectOption('ong');
  await modale.locator('#nom').fill('Association Avenir des Enfants (fictive)');
  await modale.locator('#contact_nom').fill('Mme OUEDRAOGO Clarisse');
  await modale.locator('#telephone').fill('+226 70 11 22 33');
  await modale.locator('#email').fill('contact@avenir-enfants.example');
  await modale.locator('#adresse').fill('Ouagadougou, secteur 15');
  await page.waitForTimeout(300);
  await capturer(page, 'dgfe-10-nouveau-parrain', { zone: '#nouveauParrainModal .modal-content', reperes: [{ sel: '#nouveauParrainModal #type', n: 1 }, { sel: '#nouveauParrainModal #nom', n: 2 }] });
  await Promise.all([page.waitForNavigation(), modale.locator('button[type=submit]').click()]);
  console.log('Après parrain :', page.url());
  if (!/parrains\/\d+/.test(page.url())) await page.click('a:has-text("Avenir des Enfants")');
  await page.waitForLoadState('networkidle');

  // Protocole d'entente (ancien « engagement ») : date de signature, durée, document signé
  await page.locator('button[data-bs-target="#modaleProtocole"]').last().click();
  await page.locator('#modaleProtocole.show #formEngagement').waitFor({ state: 'visible' });
  await page.waitForTimeout(400);
  await page.fill('#date_engagement', '2026-10-01');
  await page.fill('#duree_mois', '12');
  await page.locator('#convention').setInputFiles(pieces.convention);
  await capturer(page, 'dgfe-11-engagement', { zone: '#formEngagement', reperes: [{ sel: '#date_engagement', n: 1 }, { sel: '#convention', n: 2 }] });
  await Promise.all([page.waitForNavigation(), page.click('#formEngagement button[type=submit]')]);
  await capturer(page, 'dgfe-12-fiche-parrain', { sansDefilement: true });

  // Session
  await page.goto(BASE + '/admin/parrainage/sessions');
  await page.click('[data-bs-target="#nouvelleSessionModal"]');
  const ms = page.locator('#nouvelleSessionModal');
  await ms.waitFor({ state: 'visible' });
  await ms.locator('#description').fill('Rentrée scolaire 2026-2027 — appui scolaire');
  await ms.locator('#type_appui').selectOption('scolaire');
  await ms.locator('#enveloppe').fill('3000000');
  await ms.locator('#plafond_beneficiaire').fill('60000');
  await ms.locator('#quotas_actifs').check();
  await page.waitForTimeout(300);
  await capturer(page, 'dgfe-13-nouvelle-session', {
    zone: '#nouvelleSessionModal .modal-content',
    reperes: [{ sel: '#nouvelleSessionModal #type_appui', n: 1 }, { sel: '#nouvelleSessionModal #enveloppe', n: 2 }, { sel: '#nouvelleSessionModal #plafond_beneficiaire', n: 3 }, { sel: '#nouvelleSessionModal #quotas_actifs', n: 4 }],
  });
  await Promise.all([page.waitForNavigation(), ms.locator('button[type=submit]').click()]);
  await context.close();
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
