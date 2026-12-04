// Pièces justificatives fictives (PDF « DOCUMENT FICTIF ») et photo-silhouette, générées par Chromium.
const fs = require('fs');
const path = require('path');

const DOSSIER = path.join(require('os').tmpdir(), 'oev-guide-pieces');

async function preparerPieces(browser) {
  fs.mkdirSync(DOSSIER, { recursive: true });
  const page = await browser.newPage();
  const pieces = {
    acte_naissance: 'Extrait d’acte de naissance', certificat_scolarite: 'Certificat de scolarité', bulletin: 'Bulletin de fin d’année',
    cnib_tuteur: 'CNIB du tuteur', enquete_sociale: 'Rapport d’enquête sociale', convention: 'Convention de parrainage',
  };
  const fichiers = {};
  for (const [cle, titre] of Object.entries(pieces)) {
    await page.setContent(`<div style="font-family:sans-serif;padding:80px;text-align:center">
      <h1 style="font-size:40px">${titre}</h1><p style="font-size:28px;color:#b91c1c">DOCUMENT FICTIF — DÉMONSTRATION</p>
      <p>Pièce générée pour le guide utilisateur de la plateforme OEV.</p></div>`);
    fichiers[cle] = path.join(DOSSIER, cle + '.pdf');
    await page.pdf({ path: fichiers[cle], format: 'A4' });
  }
  await page.setViewportSize({ width: 360, height: 440 });
  await page.setContent(`<body style="margin:0;background:#e2e8f0;display:flex;align-items:center;justify-content:center;height:440px">
    <svg width="260" height="300" viewBox="0 0 260 300"><circle cx="130" cy="105" r="70" fill="#94a3b8"/>
    <path d="M20 300c0-70 50-115 110-115s110 45 110 115z" fill="#94a3b8"/></svg></body>`);
  fichiers.photo = path.join(DOSSIER, 'photo.png');
  await page.screenshot({ path: fichiers.photo });
  await page.close();
  return fichiers;
}

module.exports = { preparerPieces };
