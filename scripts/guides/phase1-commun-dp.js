// Phase 1 : prise en main commune, puis le DP constitue et soumet deux dossiers fictifs.
const { navigateur, connecter, BASE } = require('./commun');
const { capturer, confirmer } = require('./capture');
const { completerEtape, etapeCourante, invalides } = require('./formulaire');
const { preparerPieces } = require('./fichiers');
const VALEURS = require('./valeurs-dossier');
// « Enregistrer le dossier » : ni « Enregistrer et soumettre », ni « Enregistrer le brouillon » (aussi de type submit)
const ENREGISTRER = '#oevWizard [data-enregistrer] button[type=submit]:not([data-avec-soumission])';

async function etapeSuivante(page, valeurs) {
  const avant = await etapeCourante(page);
  await completerEtape(page, valeurs);
  await page.click('[data-suivant]');
  await page.waitForTimeout(500);
  if ((await etapeCourante(page)) === avant) throw new Error('Étape ' + avant + ' bloquée : ' + (await invalides(page)));
}

async function constituer(page, valeurs, pieces, { captures }) {
  await page.goto(BASE + '/admin/oevs');
  if (captures) {
    await capturer(page, 'dp-01-dossiers-en-cours', {
      sansDefilement: true,
      reperes: [{ sel: 'a:has-text("Nouveau dossier")', n: 1 }, { sel: 'input[name=q][aria-label="Rechercher un dossier"]', n: 2 }],
    });
  }
  await page.click('a:has-text("Nouveau dossier")');
  await page.waitForLoadState('networkidle');
  // Étape 1
  await completerEtape(page, valeurs);
  if (captures) {
    await capturer(page, 'dp-02-etape1-enfant', { sansDefilement: true, reperes: [{ sel: '.oev-stepper', n: 1 }, { sel: '#nom', n: 2 }] });
    await page.locator('[data-etape="1"] .oev-bloc').nth(1).scrollIntoViewIfNeeded();
    await capturer(page, 'dp-03-etape1-adresse', { zone: '[data-etape="1"] .oev-bloc >> nth=1' });
  }
  await etapeSuivante(page, valeurs);
  await completerEtape(page, valeurs);
  if (captures) await capturer(page, 'dp-04-etape2-parents', { zone: '[data-etape="2"]', marge: 8 });
  await etapeSuivante(page, valeurs);
  await completerEtape(page, valeurs);
  if (captures) {
    await capturer(page, 'dp-05-etape3-situation', { zone: '[data-etape="3"] .oev-bloc >> nth=0', reperes: [{ sel: '[data-etape="3"] .oev-case, [data-etape="3"] label:has-text("Orphelin")', n: 1 }] });
  }
  await etapeSuivante(page, valeurs);
  await completerEtape(page, valeurs);
  if (captures) await capturer(page, 'dp-06-etape4-scolarite', { zone: '[data-etape="4"] .oev-bloc >> nth=0' });
  await etapeSuivante(page, valeurs);
  // Étape 5 : pièces
  for (const type of ['acte_naissance', 'certificat_scolarite', 'bulletin', 'photo', 'cnib_tuteur', 'enquete_sociale']) {
    const champ = page.locator(`#oevWizard input[type=file][name="${type}"]`);
    if (await champ.count() && await page.locator(`[data-carte-piece="${type}"]`).isVisible()) {
      await champ.setInputFiles(pieces[type]);
    }
  }
  await page.waitForTimeout(300);
  if (captures) await capturer(page, 'dp-07-etape5-pieces', { zone: '[data-etape="5"]', reperes: [{ sel: '[data-carte-piece="photo"]', n: 1 }] });
  await etapeSuivante(page, valeurs);
  if (captures) {
    await capturer(page, 'dp-08-etape6-recapitulatif', {
      reperes: [{ sel: '[data-etape="6"] a:has-text("Modifier"), [data-etape="6"] button:has-text("Modifier")', n: 1 },
        { sel: ENREGISTRER, n: 2 }, { sel: '[data-avec-soumission]', n: 3 }],
    });
  }
  await Promise.all([page.waitForNavigation(), page.click(ENREGISTRER)]);
  return page.url();
}

(async () => {
  const browser = await navigateur();
  const pieces = await preparerPieces(browser);

  // ---- Prise en main (commun) ----
  const ctx0 = await browser.newContext({ viewport: { width: 1280, height: 800 }, locale: 'fr-FR' });
  const p0 = await ctx0.newPage();
  await p0.goto(BASE + '/login');
  await capturer(p0, 'commun-01-connexion', {
    sansDefilement: true,
    reperes: [{ sel: '#email', n: 1 }, { sel: '#password', n: 2 }, { sel: 'form button[type=submit]', n: 3 }, { sel: 'button:has-text("Mot de passe oublié")', n: 4 }],
  });
  await p0.click('button:has-text("Mot de passe oublié")');
  await p0.locator('#motDePasseOublieModal').waitFor({ state: 'visible' });
  await p0.waitForTimeout(400);
  await capturer(p0, 'commun-02-mot-de-passe-oublie', { zone: '#motDePasseOublieModal .modal-content', reperes: [{ sel: '#forgot-email', n: 1 }] });
  await ctx0.close();

  const { context, page } = await connecter(browser, 'dp', { viewport: { width: 1280, height: 800 } });
  await capturer(page, 'commun-03-tableau-de-bord', {
    sansDefilement: true,
    reperes: [{ sel: '#adminSidebar', n: 1 }, { sel: 'form[role=search]', n: 2 }, { sel: '[data-theme-toggle]', n: 3 }, { sel: '.profile-button', n: 4 }],
  });
  await page.click('.profile-button');
  await page.waitForTimeout(300);
  await capturer(page, 'commun-04-menu-compte', { sansDefilement: true, reperes: [{ sel: '.dropdown-menu.show a:has-text("Mon guide utilisateur")', n: 1 }] });
  // Mot de passe : bloc « Changer le mot de passe » de la page Profil (l'ancienne page Paramètres du compte n'existe plus)
  await page.goto(BASE + '/admin/profile');
  await capturer(page, 'commun-05-mot-de-passe', { reperes: [{ sel: '#currentPassword', n: 1 }, { sel: '#newPassword', n: 2 }, { sel: '#passwordConfirmation', n: 3 }] });
  await page.goto(BASE + '/admin/documentation');
  await capturer(page, 'commun-06-documentation', { sansDefilement: true, reperes: [{ sel: 'a.nav-link[href*="documentation"]', n: 1 }] });
  await page.goto(BASE + '/admin/dashboard');
  await capturer(page, 'dp-00-tableau-de-bord', { sansDefilement: true, reperes: [{ sel: '.row >> nth=0', n: 1 }] });

  // ---- DP : deux dossiers ----
  const urlSalimata = await constituer(page, VALEURS.salimata, pieces, { captures: true });
  await capturer(page, 'dp-09-fiche-dossier', { sansDefilement: true, reperes: [{ sel: 'button:has-text("Soumettre au DR")', n: 1 }, { sel: 'a:has-text("Modifier / compléter")', n: 2 }] });
  await confirmer(page, 'button:has-text("Soumettre au DR")', 'dp-10-confirmer-soumission');
  await capturer(page, 'dp-11-dossier-soumis', { sansDefilement: true });

  await constituer(page, VALEURS.boukary, pieces, { captures: false });
  await confirmer(page, 'button:has-text("Soumettre au DR")');
  console.log('Dossiers :', urlSalimata, page.url());
  await context.close();
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
