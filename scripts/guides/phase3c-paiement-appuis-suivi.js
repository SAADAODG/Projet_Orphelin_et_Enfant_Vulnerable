// Phase 3c : réception des fonds et liste d'OEV pour un parrain enregistrée comme appuis (DGFE), constat de
// remise des appuis et suivi de fin d'année (DP), listes validées et consultations (DR).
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

  // ---------- DGFE : liste d'OEV pour un parrain, enregistrée comme appuis (la DGFE seule) ----------
  // (la saisie unitaire et l'import Excel d'appuis ont été retirés : la liste remise au parrain vaut appui)
  await page.goto(BASE + '/admin/parrainage/parrains/1');
  await Promise.all([page.waitForNavigation(), page.click('a:has-text("Liste d’OEV pour ce parrain")')]);
  // Natures proposées par le parrain (cochées d'office) ; la case d'enregistrement n'est active qu'avec une nature
  if (await page.locator('#enregistrer_appuis').isDisabled()) {
    // Liste à cocher : la première nature, appliquée à la fermeture de la liste (recharge l'aperçu)
    await page.locator('#m-natures').click();
    await page.locator('input[name="natures[]"]').first().check();
    await Promise.all([page.waitForNavigation(), page.locator('#m-natures').click()]);
  }
  await page.locator('#enregistrer_appuis').check();
  await page.fill('#montant_appui', '85000');
  // Formulaire entier (de la nature d'appui aux boutons de téléchargement) : plus haut que la fenêtre
  await capturer(page, 'dgfe-40-liste-oev-parrain', {
    zone: '#formParrain',
    marge: 8,
    reperes: [{ sel: '#m-natures', n: 1 },{ sel: 'label[for="enregistrer_appuis"]', n: 2 }, { sel: 'button[data-export-excel]', n: 3 }],
  });
  await Promise.all([page.waitForEvent('download'), page.click('button[data-export-excel]')]);
  await context.close();

  // ---------- DP : suivi des appuis, constat de remise à l'enfant ----------
  ({ context, page } = await connecter(browser, 'dp', VP));
  await page.goto(BASE + '/admin/parrainage/appuis');
  await capturer(page, 'dp-20-suivi-appuis', { sansDefilement: true, reperes: [{ sel: 'section[aria-label="Suivi de la remise des appuis"]', n: 1 }, { sel: 'button[data-bs-target="#modaleConstat"]', n: 2 }] });
  await page.locator('button[data-bs-target="#modaleConstat"]').first().click();
  await page.locator('#modaleConstat.show').waitFor({ state: 'visible' });
  await page.waitForTimeout(400);
  await page.locator('label[for="constat-partiel"]').click();
  await page.fill('#constat_observation', 'Kit scolaire remis le 2 octobre ; uniforme pas encore reçu.');
  await capturer(page, 'dp-21-constat-appui', { zone: '#modaleConstat .modal-content', reperes: [{ sel: 'label[for="constat-partiel"]', n: 1 }, { sel: '#constat_observation', n: 2 }] });
  await Promise.all([page.waitForNavigation(), page.locator('#modaleConstat button[type=submit]').click()]);
  await capturer(page, 'dp-23-constat-enregistre', { sansDefilement: true });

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
  // Le formulaire s'ouvre dans une fenêtre (modale)
  await page.locator(`${cible}.show`).waitFor({ state: 'visible' });
  await page.waitForTimeout(400);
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
  await page.waitForTimeout(300);
  await capturer(page, 'dp-25-suivi-formulaire', { zone: `${cible} .modal-content`, reperes: [{ sel: `${cible} input[name="resultat"] + label`, n: 1 }, { sel: `${cible} input[name="a_reconduire"][value="1"] + label`, n: 2 }, { sel: `${cible} button[type=submit]`, n: 3 }] });
  await Promise.all([page.waitForNavigation(), zone.locator('button[type=submit]').click()]);
  await capturer(page, 'dp-26-suivi-enregistre', { sansDefilement: true });
  await page.goto(BASE + '/admin/parrainage/pilotage');
  await capturer(page, 'dp-27-pilotage', { sansDefilement: true });
  await context.close();

  // ---------- DR : listes validées, consultation du paiement de sa région (il n'ouvre pas les sessions) ----------
  ({ context, page } = await connecter(browser, 'dr', VP));
  await page.goto(BASE + '/admin/parrainage/listes-validees');
  await capturer(page, 'dr-12-listes-validees', { sansDefilement: true, reperes: [{ sel: 'section[aria-label="À compléter"]', n: 1 }] });
  await Promise.all([page.waitForNavigation(), page.click('a:has-text("Paiement des établissements")')]);
  await capturer(page, 'dr-10-paiements-region', { sansDefilement: true });
  await context.close();
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
