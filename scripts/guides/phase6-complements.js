// Phase 6 : fonctionnalités complémentaires (profil, extraction détaillée, OEV sortants, brouillon de dossier,
// fiche parrain, paiements par région, filtres des plaintes, paramètres du site public, référentiels).
const { navigateur, connecter, BASE } = require('./commun');
const { capturer } = require('./capture');
const { completerEtape } = require('./formulaire');
const VALEURS = require('./valeurs-dossier');

const VP = { viewport: { width: 1280, height: 800 } };
const echecs = [];
async function etape(nom, fn) {
  try { await fn(); } catch (e) { echecs.push(nom + ' : ' + e.message.split('\n')[0]); console.log('  ✗ ' + nom + ' : ' + e.message.split('\n')[0]); }
}

(async () => {
  const browser = await navigateur();
  let context, page;

  // ---------- DP (fonctions communes et propres au DP) ----------
  ({ context, page } = await connecter(browser, 'dp', VP));
  await etape('profil', async () => {
    await page.goto(BASE + '/admin/profile');
    await capturer(page, 'commun-07-profil', { sansDefilement: true, reperes: [{ sel: '#profileName', n: 1 }, { sel: '#profileEmail', n: 2 }] });
  });
  await etape('extraction critères', async () => {
    await page.goto(BASE + '/admin/filtrage-extraction');
    await page.click('button:has-text("Critères")');
    await page.waitForTimeout(500);
    await capturer(page, 'commun-12-extraction-criteres', { sansDefilement: true, reperes: [{ sel: 'button:has-text("Critères")', n: 1 }, { sel: 'button:has-text("Appliquer les filtres")', n: 2 }] });
    await page.locator(':is(a,button):has-text("Extraire")').first().click();
    await page.locator('.modal.show').waitFor();
    await page.waitForTimeout(400);
    await capturer(page, 'commun-13-extraction-export', {
      zone: '.modal.show .modal-content',
      reperes: [{ sel: '.modal.show :is(a,button):has-text("Tout cocher")', n: 1 }, { sel: '.modal.show button:has-text("PDF")', n: 2 }, { sel: '.modal.show button:has-text("Excel")', n: 3 }],
    });
  });
  await etape('OEV sortants', async () => {
    await page.goto(BASE + '/admin/oevs-sortants');
    await capturer(page, 'commun-14-oev-sortants', { sansDefilement: true, reperes: [{ sel: 'a:has-text("OEV sortants")', n: 1 }] });
  });
  await etape('dossiers intégrés', async () => {
    await page.goto(BASE + '/admin/oevs');
    await page.click('a:has-text("Dossiers intégrés")');
    await page.waitForLoadState('networkidle');
    await capturer(page, 'dp-17-dossiers-integres', { sansDefilement: true, reperes: [{ sel: 'a:has-text("Dossiers intégrés")', n: 1 }] });
  });
  await etape('brouillon', async () => {
    // « Suivant » enregistre l'étape en arrière-plan (notification), puis la saisie est listée dans « Brouillons à terminer »
    await page.goto(BASE + '/admin/oevs/create');
    await completerEtape(page, { ...VALEURS.salimata, nom: 'COMPAORE', prenom: 'Aminata' });
    await page.click('[data-suivant]');
    await page.locator('.swal2-toast').waitFor();
    await capturer(page, 'dp-19-etape-enregistree', { sansDefilement: true, reperes: [{ sel: '.swal2-toast', n: 1 }, { sel: '[data-suivant]', n: 2 }] });
    await page.goto(BASE + '/admin/oevs');
    await capturer(page, 'dp-18-brouillons', { zone: 'section[aria-labelledby="titre-brouillons"]', reperes: [{ sel: 'a:has-text("Reprendre")', n: 1 }] });
  });
  await context.close();

  // ---------- Niveau central ----------
  ({ context, page } = await connecter(browser, 'agent', VP));
  await etape('fiche parrain', async () => {
    await page.goto(BASE + '/admin/parrainage/parrains/1');
    await capturer(page, 'dgfe-36-fiche-parrain-actions', {
      sansDefilement: true,
      reperes: [{ sel: 'a:has-text("Modifier")', n: 1 }, { sel: 'a:has-text("Ses appuis")', n: 2 }, { sel: 'a[href*="/convention"]', n: 3 }, { sel: 'button[aria-label="Supprimer le protocole d’entente"]', n: 4 }],
    });
    await page.goto(BASE + '/admin/parrainage/parrains/1/edit');
    await capturer(page, 'dgfe-37-modifier-parrain', { sansDefilement: true, reperes: [{ sel: '#actif', n: 1 }] });
  });
  await etape('paiements par région', async () => {
    await page.goto(BASE + '/admin/parrainage/sessions/1/paiements?par=region');
    await capturer(page, 'dgfe-38-paiements-region', { sansDefilement: true, reperes: [{ sel: 'select[name="par"]', n: 1 }, { sel: 'td:has-text("Fonds reçus"), :is(button,span):has-text("Fonds reçus")', n: 2 }] });
    await page.goto(BASE + '/admin/parrainage/sessions/1/paiements');
    const annuler = page.locator('button:has-text("Annuler")[form^="annuler-"]').first();
    await annuler.scrollIntoViewIfNeeded();
    await capturer(page, 'dgfe-39-annuler-reception', { reperes: [{ sel: 'button:has-text("Annuler")[form^="annuler-"]', n: 1 }] });
  });
  await etape('plaintes filtres', async () => {
    await page.goto(BASE + '/admin/plaintes');
    await capturer(page, 'dgfe-40-plaintes-filtres', {
      sansDefilement: true,
      reperes: [{ sel: '.statut-tabs', n: 1 }, { sel: '#filtre-objet', n: 2 }, { sel: 'button:has-text("Extraire")', n: 3 }],
    });
  });
  await context.close();

  // ---------- Administrateur ----------
  ({ context, page } = await connecter(browser, 'admin', VP));
  await etape('liens rapides', async () => {
    await page.goto(BASE + '/admin/parametres');
    await page.locator('h2:has(span:text-is("Liens rapides"))').first().evaluate((e) => window.scrollTo(0, e.getBoundingClientRect().top + window.scrollY - 110));
    await page.waitForTimeout(300);
    await capturer(page, 'admin-15-liens-services', { sansDefilement: true, reperes: [{ sel: 'h2:has(span:text-is("Liens rapides"))', n: 1 }, { sel: 'h2:has(span:text-is("Services"))', n: 2 }] });
  });
  await etape('nouvelle école', async () => {
    await page.goto(BASE + '/admin/parametres/ecoles/create');
    await capturer(page, 'admin-16-nouvelle-ecole', { sansDefilement: true, reperes: [{ sel: '#banque', n: 1 }, { sel: '#rib', n: 2 }] });
  });
  await etape('liste de référence', async () => {
    await page.goto(BASE + '/admin/parametres/listes/vulnerabilites');
    await capturer(page, 'admin-17-liste-reference-detail', { sansDefilement: true, reperes: [{ sel: 'button:has-text("Ajouter")', n: 1 }, { sel: 'tbody tr >> nth=0', n: 2 }] });
  });
  await etape('provinces', async () => {
    await page.goto(BASE + '/admin/localites/provinces');
    await capturer(page, 'admin-18-provinces', { sansDefilement: true });
  });
  await context.close();
  await browser.close();
  console.log('Échecs :', echecs.length ? echecs : 'aucun');
})().catch((e) => { console.error(e); process.exit(1); });
