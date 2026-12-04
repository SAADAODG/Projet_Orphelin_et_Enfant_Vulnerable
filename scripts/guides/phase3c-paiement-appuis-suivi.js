// Phase 3c : réception des fonds (DGFE), appui d'un partenaire et suivi de fin d'année (DP), consultations (DR).
const { navigateur, connecter, BASE } = require('./commun');
const { capturer, confirmer } = require('./capture');

const SESSION = process.env.SESSION || '1';
const VP = { viewport: { width: 1280, height: 800 } };

(async () => {
  const browser = await navigateur();

  // ---------- DGFE : paiement ----------
  let { context, page } = await connecter(browser, 'agent', VP);
  await page.goto(BASE + `/admin/parrainage/sessions/${SESSION}/paiements`);
  const caseEtab = page.locator('[data-case-etab]').first();
  await caseEtab.scrollIntoViewIfNeeded();
  await caseEtab.check();
  await page.fill('input[name="reference"], input[placeholder="Facultative"]', 'VIR-2026-0457');
  await capturer(page, 'dgfe-24-marquer-recus', { reperes: [{ sel: '[data-case-etab]', n: 1 }, { sel: 'input[placeholder="Facultative"]', n: 2 }, { sel: '[data-bouton-reception]', n: 3 }] });
  await page.click('[data-bouton-reception]');
  if (await page.locator('.swal2-confirm').isVisible({ timeout: 1500 }).catch(() => false)) {
    await Promise.all([page.waitForNavigation(), page.click('.swal2-confirm')]);
  } else {
    await page.waitForLoadState('networkidle');
  }
  await capturer(page, 'dgfe-25-paiement-enregistre', { sansDefilement: true });
  await page.click('[data-bs-target="#exportPaiementModal"]');
  await page.locator('#exportPaiementModal').waitFor({ state: 'visible' });
  await page.waitForTimeout(400);
  await capturer(page, 'dgfe-26-export-paiement', { zone: '#exportPaiementModal .modal-content' });
  await context.close();

  // ---------- DP : appui d'un partenaire ----------
  ({ context, page } = await connecter(browser, 'dp', VP));
  await page.goto(BASE + '/admin/parrainage/appuis');
  await capturer(page, 'dp-20-appuis', { sansDefilement: true, reperes: [{ sel: '[data-bs-target="#nouvelAppuiModal"]', n: 1 }] });
  await page.click('[data-bs-target="#nouvelAppuiModal"]');
  const m = page.locator('#nouvelAppuiModal');
  await m.waitFor({ state: 'visible' });
  await m.locator('#recherche_oev').fill('SAWADOGO Boukary');
  await m.locator('[data-oev-resultats] button, [data-oev-resultats] a').first().waitFor({ timeout: 8000 });
  await capturer(page, 'dp-21-appui-recherche-oev', { zone: '#nouvelAppuiModal .modal-content', reperes: [{ sel: '#nouvelAppuiModal #recherche_oev', n: 1 }, { sel: '#nouvelAppuiModal [data-oev-resultats] > *', n: 2 }] });
  await m.locator('[data-oev-resultats] button, [data-oev-resultats] a').first().click();
  await m.locator('#parrain_id').selectOption({ index: 1 });
  const nature = await m.locator('#nature_appui_id option').evaluateAll((os) => (os.find((o) => /Matériel/i.test(o.textContent)) || os[1]).value);
  await m.locator('#nature_appui_id').selectOption(nature);
  await m.locator('#montant').fill('85000');
  await m.locator('#date_debut').fill('2026-10-05');
  await m.locator('#observations').fill('Kit scolaire complet et vélo pour se rendre à l’école (6 km).');
  await capturer(page, 'dp-22-appui-formulaire', { zone: '#nouvelAppuiModal .modal-content', reperes: [{ sel: '#nouvelAppuiModal #parrain_id', n: 1 }, { sel: '#nouvelAppuiModal #nature_appui_id', n: 2 }, { sel: '#nouvelAppuiModal #montant', n: 3 }] });
  await Promise.all([page.waitForNavigation(), m.locator('button[type=submit]').click()]);
  await capturer(page, 'dp-23-appui-enregistre', { sansDefilement: true });

  // ---------- DP : suivi de fin d'année ----------
  await page.goto(BASE + '/admin/parrainage/suivis');
  await capturer(page, 'dp-24-suivis', { sansDefilement: true });
  const ligne = page.locator('tr:has-text("KABORE"):has-text("Salimata"), [data-ligne]:has-text("Salimata"), .panel:has-text("Salimata")').first();
  const bouton = page.locator('button[data-bs-target^="#suivi-"]').filter({ has: page.locator('xpath=.') }).first();
  const cible = await page.locator('button[data-bs-target^="#suivi-"]').evaluateAll((bs) => {
    const b = bs.find((x) => x.closest('tr, .list-group-item, .card, .sel-ligne, div')?.innerText.includes('Salimata')) || bs[0];
    return b.getAttribute('data-bs-target');
  });
  await page.click(`button[data-bs-target="${cible}"]`);
  const zone = page.locator(cible);
  await zone.waitFor({ state: 'visible' });
  await zone.locator('input[name="resultat"]').first().check({ force: true });
  await page.waitForTimeout(200);
  const moyenne = zone.locator('input[name="moyenne"]');
  if (await moyenne.isVisible()) await moyenne.fill('6,80');
  const orient = zone.locator('input[name="orientation"]');
  if (await orient.count() && await orient.first().isVisible()) await orient.first().check({ force: true });
  const classe = zone.locator('select[name="prochaine_classe"]');
  if (await classe.isVisible()) await classe.selectOption('6e');
  const frais = zone.locator('input[name="prochains_frais"]:visible');
  if (await frais.count() && !(await frais.first().inputValue())) await frais.first().fill('17500');
  await zone.locator('input[name="a_reconduire"][value="1"]').check({ force: true });
  await zone.locator('input[name="resultat"]').first().evaluate((e) => window.scrollTo(0, e.getBoundingClientRect().top + window.scrollY - 150));
  await page.waitForTimeout(300);
  await capturer(page, 'dp-25-suivi-formulaire', { sansDefilement: true, reperes: [{ sel: `${cible} input[name="resultat"] + label`, n: 1 }, { sel: `${cible} input[name="a_reconduire"][value="1"] + label`, n: 2 }, { sel: `${cible} button[type=submit]`, n: 3 }] });
  await Promise.all([page.waitForNavigation(), zone.locator('button[type=submit]').click()]);
  await capturer(page, 'dp-26-suivi-enregistre', { sansDefilement: true });
  await page.goto(BASE + '/admin/parrainage/pilotage');
  await capturer(page, 'dp-27-pilotage', { sansDefilement: true });
  await context.close();

  // ---------- DR : consultation du paiement de sa région ----------
  ({ context, page } = await connecter(browser, 'dr', VP));
  await page.goto(BASE + `/admin/parrainage/sessions/${SESSION}/paiements`);
  await capturer(page, 'dr-10-paiements-region', { sansDefilement: true });
  await page.goto(BASE + '/admin/parrainage/sessions');
  await capturer(page, 'dr-11-sessions', { sansDefilement: true });
  await context.close();
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
