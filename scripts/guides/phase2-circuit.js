// Phase 2 : circuit de vérification (DR), correction (DP), intégration et complément (DGFE).
const { navigateur, connecter, BASE } = require('./commun');
const { capturer, confirmer } = require('./capture');
const { preparerPieces } = require('./fichiers');

const VP = { viewport: { width: 1280, height: 800 } };

async function ouvrirDossier(page, nom) {
  await page.locator(`a:has-text("${nom}"), tr:has-text("${nom}") a, [href*="/admin/oevs/"]:has-text("${nom}")`).first().click();
  await page.waitForLoadState('networkidle');
}

(async () => {
  const browser = await navigateur();
  const pieces = await preparerPieces(browser);

  // ---------- DR : vérification ----------
  let { context, page } = await connecter(browser, 'dr', VP);
  await capturer(page, 'dr-00-tableau-de-bord', { sansDefilement: true });
  await page.goto(BASE + '/admin/validation-dossiers');
  await capturer(page, 'dr-01-validation-liste', {
    sansDefilement: true,
    reperes: [{ sel: ':is(a,button):has-text("Soumis au DR") >> nth=0', n: 1 }, { sel: '[href*="/admin/oevs/"]:has-text("KABORE")', n: 2 }],
  });
  await ouvrirDossier(page, 'KABORE');
  await capturer(page, 'dr-02-fiche-a-verifier', {
    reperes: [{ sel: '.oev-action button:has-text("Conforme")', n: 1 }, { sel: '.oev-action button:has-text("Non conforme")', n: 2 }, { sel: '.oev-action button:has-text("Rejeter")', n: 3 }],
  });
  // Aperçu des pièces jointes
  const pieceLien = page.locator('a[href*="/documents/"]').first();
  if (await pieceLien.count()) {
    await capturer(page, 'dr-03-pieces-jointes', { zone: 'section:has(a[href*="/documents/"]), .panel:has(a[href*="/documents/"])', reperes: [{ sel: 'a[href*="/documents/"]', n: 1 }] });
  }
  // Formulaire de rejet (montré, non envoyé)
  await page.click('.oev-action button:has-text("Rejeter")');
  await page.locator('#formRejet').waitFor({ state: 'visible' });
  await capturer(page, 'dr-04-formulaire-rejet', { zone: '.oev-action', reperes: [{ sel: '#motif_rejet', n: 1 }] });
  await page.click('.oev-action button:has-text("Rejeter")');
  await page.waitForTimeout(400);
  await confirmer(page, '.oev-action button:has-text("Conforme")', 'dr-05-confirmer-conforme');
  await capturer(page, 'dr-06-apres-validation', { sansDefilement: true });

  await ouvrirDossier(page, 'SAWADOGO');
  await page.click('.oev-action button:has-text("Non conforme")');
  await page.locator('#formNonConforme').waitFor({ state: 'visible' });
  await page.fill('#motif_non_conformite', 'Le rapport d’enquête sociale joint n’est pas signé par le travailleur social : joindre la version signée.');
  await capturer(page, 'dr-07-non-conforme-motif', { zone: '.oev-action', reperes: [{ sel: '#motif_non_conformite', n: 1 }, { sel: '#formNonConforme button[type=submit]', n: 2 }] });
  await Promise.all([page.waitForNavigation(), page.click('#formNonConforme button[type=submit]')]);
  await context.close();

  // ---------- DP : correction ----------
  ({ context, page } = await connecter(browser, 'dp', VP));
  await capturer(page, 'dp-12-tableau-non-conforme', { sansDefilement: true, reperes: [{ sel: 'a:has-text("renvoyés par le DR"), :text("NON CONFORMES")', n: 1 }] });
  await page.goto(BASE + '/admin/oevs?etat=non_conforme');
  await ouvrirDossier(page, 'SAWADOGO');
  await capturer(page, 'dp-13-motif-non-conformite', {
    sansDefilement: true,
    reperes: [{ sel: ':text("pas signé")', n: 1 }, { sel: 'a:has-text("Modifier / compléter"), a:has-text("Corriger")', n: 2 }],
  });
  await page.click('a:has-text("Modifier / compléter"), a:has-text("Corriger")');
  await page.waitForLoadState('networkidle');
  await page.click('.oev-step-btn[data-aller="5"]').catch(() => {});
  await page.waitForTimeout(400);
  if ((await page.evaluate(() => [...document.querySelectorAll('#oevWizard [data-etape]')].find((p) => !p.hidden)?.dataset.etape)) !== '5') {
    for (let i = 0; i < 4; i++) { await page.click('[data-suivant]'); await page.waitForTimeout(300); }
  }
  await page.locator('#oevWizard input[type=file][name="enquete_sociale"]').setInputFiles(pieces.enquete_sociale);
  await page.waitForTimeout(300);
  await capturer(page, 'dp-14-remplacer-piece', { zone: '[data-etape="5"]', reperes: [{ sel: '[data-carte-piece="enquete_sociale"]', n: 1 }] });
  await page.click('[data-suivant]');
  await page.waitForTimeout(400);
  await capturer(page, 'dp-15-enregistrer-et-soumettre', { reperes: [{ sel: '[data-avec-soumission]', n: 1 }] });
  await Promise.all([page.waitForNavigation(), page.click('[data-avec-soumission]')]);
  await capturer(page, 'dp-16-resoumis', { sansDefilement: true });
  await context.close();

  // ---------- DR : validation du dossier corrigé ----------
  ({ context, page } = await connecter(browser, 'dr', VP));
  await page.goto(BASE + '/admin/validation-dossiers');
  await ouvrirDossier(page, 'SAWADOGO');
  await confirmer(page, '.oev-action button:has-text("Conforme")');
  await context.close();

  // ---------- DGFE : intégration et complément ----------
  ({ context, page } = await connecter(browser, 'agent', VP));
  await capturer(page, 'dgfe-00-tableau-de-bord', { sansDefilement: true });
  await page.goto(BASE + '/admin/integration-oev');
  await capturer(page, 'dgfe-01-integration-liste', { sansDefilement: true, reperes: [{ sel: '[href*="/admin/oevs/"]:has-text("KABORE")', n: 1 }] });
  await ouvrirDossier(page, 'KABORE');
  await capturer(page, 'dgfe-02-fiche-a-integrer', {
    reperes: [{ sel: '.oev-action button:has-text("Intégrer comme OEV")', n: 1 }, { sel: '.oev-action button:has-text("Demander un complément")', n: 2 }, { sel: '.oev-action button:has-text("Rejeter")', n: 3 }],
  });
  await confirmer(page, '.oev-action button:has-text("Intégrer comme OEV")', 'dgfe-03-confirmer-integration');
  await capturer(page, 'dgfe-04-oev-integre', { sansDefilement: true, reperes: [{ sel: '.swal2-popup', n: 1 }, { sel: '.oev-badge, :text("OEV-2026") >> nth=0', n: 2 }] }).catch(async () => capturer(page, 'dgfe-04-oev-integre', { sansDefilement: true }));

  await page.goto(BASE + '/admin/integration-oev');
  await ouvrirDossier(page, 'SAWADOGO');
  await page.click('.oev-action button:has-text("Demander un complément")');
  await page.locator('#formComplement').waitFor({ state: 'visible' });
  await page.fill('#motif_complement', 'Préciser l’établissement scolaire envisagé pour le retour à l’école de l’enfant.');
  await capturer(page, 'dgfe-05-demande-complement', { zone: '.oev-action', reperes: [{ sel: '#motif_complement', n: 1 }, { sel: '#formComplement button[type=submit]', n: 2 }] });
  await Promise.all([page.waitForNavigation(), page.click('#formComplement button[type=submit]')]);
  await context.close();

  // ---------- DR : traitement du complément ----------
  ({ context, page } = await connecter(browser, 'dr', VP));
  await page.goto(BASE + '/admin/validation-dossiers?etat=complement');
  await ouvrirDossier(page, 'SAWADOGO');
  await capturer(page, 'dr-08-complement-demande', {
    reperes: [{ sel: '.oev-action a:has-text("Compléter le dossier")', n: 1 }, { sel: '.oev-action button:has-text("Valider et renvoyer")', n: 2 }, { sel: '.oev-action button:has-text("Renvoyer au DP")', n: 3 }],
  });
  await confirmer(page, '.oev-action button:has-text("Valider et renvoyer")');
  await context.close();

  // ---------- DGFE : intégration du second dossier ----------
  ({ context, page } = await connecter(browser, 'agent', VP));
  await page.goto(BASE + '/admin/integration-oev');
  await ouvrirDossier(page, 'SAWADOGO');
  await confirmer(page, '.oev-action button:has-text("Intégrer comme OEV")');
  await context.close();
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
