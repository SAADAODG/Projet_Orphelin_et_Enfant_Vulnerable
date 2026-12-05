// Captures annotées pour le guide utilisateur : cadres rouges numérotés autour des éléments à repérer.
const fs = require('fs');
const path = require('path');

const SORTIE = path.resolve(__dirname, '../../docs/interne/guides/captures');
fs.mkdirSync(SORTIE, { recursive: true });
const journal = [];

/**
 * @param page      page Playwright
 * @param nom       nom du fichier (sans extension), ex. « dp-03-nouveau-dossier »
 * @param options   { reperes: [{ sel, n, texte?, index? }], zone: sélecteur à cadrer (sinon fenêtre), marge, avant: fn }
 */
async function capturer(page, nom, options = {}) {
  const reperes = options.reperes || [];
  if (options.zone) {
    await page.locator(options.zone).first().scrollIntoViewIfNeeded();
  } else if (reperes[0] && !options.sansDefilement) {
    await page.locator(reperes[0].sel).nth(reperes[0].index || 0).evaluate((e) => e.scrollIntoView({ block: 'center' }));
  }
  await page.waitForTimeout(250);

  for (const r of reperes) {
    const loc = page.locator(r.sel).nth(r.index || 0);
    const boite = await loc.boundingBox();
    if (!boite) throw new Error(`Repère introuvable pour ${nom} : ${r.sel}`);
    await page.evaluate(({ b, n, texte }) => {
      const x = b.x + window.scrollX, y = b.y + window.scrollY;
      const cadre = document.createElement('div');
      cadre.className = 'repere-guide';
      Object.assign(cadre.style, {
        position: 'absolute', left: (x - 5) + 'px', top: (y - 5) + 'px', width: (b.width + 10) + 'px', height: (b.height + 10) + 'px',
        border: '3px solid #dc2626', borderRadius: '10px', boxShadow: '0 0 0 4px rgba(220,38,38,.18)', zIndex: 99998, pointerEvents: 'none',
      });
      document.body.appendChild(cadre);
      const pastille = document.createElement('div');
      pastille.className = 'repere-guide';
      pastille.textContent = n;
      Object.assign(pastille.style, {
        position: 'absolute', left: Math.max(2, x - 18) + 'px', top: Math.max(2, y - 18) + 'px', width: '28px', height: '28px',
        borderRadius: '50%', background: '#dc2626', color: '#fff', font: '700 15px/28px system-ui, sans-serif', textAlign: 'center',
        boxShadow: '0 2px 6px rgba(0,0,0,.35)', zIndex: 99999, pointerEvents: 'none',
      });
      document.body.appendChild(pastille);
      if (texte) {
        const bulle = document.createElement('div');
        bulle.className = 'repere-guide';
        bulle.textContent = texte;
        Object.assign(bulle.style, {
          position: 'absolute', left: (x + 16) + 'px', top: Math.max(2, y - 34) + 'px', padding: '3px 9px', borderRadius: '6px',
          background: '#dc2626', color: '#fff', font: '600 13px/20px system-ui, sans-serif', whiteSpace: 'nowrap', zIndex: 99999, pointerEvents: 'none',
        });
        document.body.appendChild(bulle);
      }
    }, { b: boite, n: r.n, texte: r.texte });
  }

  const fichier = path.join(SORTIE, nom + '.jpg');
  const format = { type: 'jpeg', quality: 85 };
  if (options.zone) {
    // Capture en page entière : un bandeau collant (barre du haut) se dessinerait au milieu de la zone
    await page.evaluate(() => document.querySelectorAll('body *').forEach((e) => {
      if (getComputedStyle(e).position === 'sticky') { e.dataset.guideSticky = '1'; e.style.position = 'static'; }
    }));
    const loc = page.locator(options.zone).first();
    const b = await loc.boundingBox();
    const m = options.marge ?? 16;
    const vp = page.viewportSize();
    // boundingBox est relatif à la fenêtre ; le cadrage en page entière attend des coordonnées de page
    const [sx, sy] = await page.evaluate(() => [window.scrollX, window.scrollY]);
    const x = Math.max(0, b.x + sx - m), y = Math.max(0, b.y + sy - m);
    await page.screenshot({
      ...format,
      path: fichier,
      clip: { x, y, width: Math.min(vp.width - Math.max(0, b.x - m), b.width + 2 * m), height: Math.min(vp.height * 1.6, b.height + 2 * m) },
      fullPage: true,
    });
    await page.evaluate(() => document.querySelectorAll('[data-guide-sticky]').forEach((e) => { e.style.position = ''; delete e.dataset.guideSticky; }));
  } else {
    await page.screenshot({ ...format, path: fichier });
  }
  await page.evaluate(() => document.querySelectorAll('.repere-guide').forEach((e) => e.remove()));
  journal.push(nom);
  if (page.erreurs?.length) {
    console.log(`  ⚠ erreurs sur ${nom} :`, page.erreurs.splice(0));
  }
  console.log('  📸 ' + nom);
}

/** Clique un bouton de formulaire à confirmation (SweetAlert2) et valide la fenêtre. */
async function confirmer(page, selecteurBouton, captureNom) {
  await page.locator(selecteurBouton).first().click();
  await page.locator('.swal2-popup').waitFor();
  if (captureNom) await capturer(page, captureNom, { zone: '.swal2-popup', reperes: [{ sel: '.swal2-confirm', n: 1 }] });
  await Promise.all([page.waitForNavigation(), page.locator('.swal2-confirm').click()]);
}

module.exports = { capturer, confirmer, SORTIE, journal };
