// Phase 3b (DGFE) : quotas, sélection des OEV, validation de la liste, paiement.
const { navigateur, connecter, BASE } = require('./commun');
const { capturer, confirmer } = require('./capture');

const SESSION = process.env.SESSION || '1';
const REGION = process.env.REGION || 'Sourou';

(async () => {
  const browser = await navigateur();
  const { context, page } = await connecter(browser, 'agent', { viewport: { width: 1280, height: 800 } });
  const url = BASE + '/admin/parrainage/sessions/' + SESSION;

  const depuis = process.env.DEPUIS || '';
  if (!depuis) {
  // Quotas : proposition au prorata puis enregistrement
  await page.goto(url + '?vue=quotas');
  await capturer(page, 'dgfe-14-quotas', { sansDefilement: true, reperes: [{ sel: 'a:has-text("prorata"), a[href*="prorata=1"]', n: 1 }] });
  await page.click('a[href*="prorata=1"]');
  await page.waitForLoadState('networkidle');
  await capturer(page, 'dgfe-15-quotas-prorata', { reperes: [{ sel: '[data-total-quotas]', n: 1 }, { sel: 'form[data-quotas] button[type=submit]', n: 2 }] });
  await Promise.all([page.waitForNavigation(), page.click('form[data-quotas] button[type=submit]')]);

  // Sélection
  await page.goto(url + '/selection');
  await page.fill('#estimation_scolarisation', '25000');
  await page.locator('#estimation_scolarisation').blur();
  await page.waitForTimeout(1200);
  await page.click('#m-localites');
  await page.locator(`label:has-text("${REGION}")`).first().click();
  await page.waitForTimeout(300);
  await capturer(page, 'dgfe-16-filtre-localite', { reperes: [{ sel: '#m-localites', n: 1 }] });
  await page.keyboard.press('Escape');
  // Filtres appliqués au clic sur « Appliquer les filtres » (plus d'application automatique)
  await Promise.all([page.waitForNavigation(), page.click('#formFiltresSelection button[data-appliquer]')]);
  await page.waitForTimeout(500);
  await capturer(page, 'dgfe-17-filtres-selection', { reperes: [{ sel: '#m-localites', n: 1 }, { sel: '#formFiltresSelection button[data-appliquer]', n: 2 }] });
  await capturer(page, 'dgfe-18-estimation', { zone: '#formEstimations', reperes: [{ sel: '#estimation_scolarisation', n: 1 }], marge: 60 });
  await page.locator('#formAjout').scrollIntoViewIfNeeded();
  await capturer(page, 'dgfe-19-oev-eligibles', { reperes: [{ sel: '[data-case-oev]', n: 1 }, { sel: '[data-bouton-ajout]', n: 2 }] });
  await Promise.all([page.waitForNavigation(), page.click('[data-bouton-ajout]')]);
  }
  await page.goto(url + '/selection?vue=liste');
  await capturer(page, 'dgfe-20-liste-session', { sansDefilement: true, reperes: [{ sel: 'a:has-text("Liste de la session")', n: 1 }, { sel: 'button:has-text("Valider la liste définitive")', n: 2 }] });

  // Validation de la liste définitive
  await confirmer(page, 'button:has-text("Valider la liste définitive")', 'dgfe-21-confirmer-validation');
  await page.goto(url);
  await capturer(page, 'dgfe-22-session-validee', { sansDefilement: true, reperes: [{ sel: 'form[action$="/etat"] button[type=submit]', n: 1 }] });
  await confirmer(page, 'form[action$="/etat"] button[type=submit]');

  // Paiement
  await page.goto(url + '/paiements');
  await capturer(page, 'dgfe-23-paiements', { sansDefilement: true });
  await context.close();
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
