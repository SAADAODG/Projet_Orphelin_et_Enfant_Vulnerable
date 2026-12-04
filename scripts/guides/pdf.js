// Génère le PDF de chaque document de la rubrique Documentation (docs/interne/guides/pdf/<clé>.pdf).
// À relancer après toute modification d'un guide ou de ses captures : node pdf.js
const fs = require('fs');
const path = require('path');
const { navigateur, connecter, BASE } = require('./commun');

const SORTIE = path.resolve(__dirname, '../../docs/interne/guides/pdf');

(async () => {
  fs.mkdirSync(SORTIE, { recursive: true });
  const browser = await navigateur();
  // L'administrateur voit tous les documents ; le contenu ne dépend pas du profil connecté.
  const { page } = await connecter(browser, 'admin', { viewport: { width: 1100, height: 1400 } });

  await page.goto(BASE + '/admin/documentation');
  const cles = await page.$$eval('a[href*="/admin/documentation/"]', (as) => [...new Set(as
    .map((a) => new URL(a.href).pathname.split('/').pop())
    .filter((c) => c && !['documentation', 'mon-guide'].includes(c) && !c.includes('.')))]);

  for (const cle of cles) {
    await page.goto(`${BASE}/admin/documentation/${cle}`);
    // Toutes les images chargées et décodées (elles sont en chargement différé à l'écran)
    await page.evaluate(async () => {
      const imgs = [...document.querySelectorAll('.document-interne img')];
      imgs.forEach((i) => { i.loading = 'eager'; });
      await Promise.all(imgs.map((i) => (i.complete && i.naturalWidth ? null : i.decode().catch(() => null))));
    });
    const titre = await page.locator('h1').innerText();
    const fichier = path.join(SORTIE, cle + '.pdf');
    await page.pdf({
      path: fichier,
      format: 'A4',
      printBackground: true,
      preferCSSPageSize: true,
      displayHeaderFooter: true,
      headerTemplate: `<div style="font-size:8px;width:100%;padding:0 14mm;color:#64748b;display:flex;justify-content:space-between">
        <span>Plateforme OEV — Ministère de la Famille et de la Solidarité</span><span>${titre.replace(/</g, '&lt;')}</span></div>`,
      footerTemplate: `<div style="font-size:8px;width:100%;padding:0 14mm;color:#64748b;display:flex;justify-content:space-between">
        <span>Document interne — ne pas diffuser hors des services du Ministère</span>
        <span>Page <span class="pageNumber"></span> / <span class="totalPages"></span></span></div>`,
    });
    const ko = Math.round(fs.statSync(fichier).size / 1024);
    console.log(`  📄 ${cle}.pdf (${ko} Ko)`);
  }
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
