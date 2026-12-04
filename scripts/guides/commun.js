// Outils communs aux scripts de captures du guide utilisateur (base jetable oev_guide, port 8077).
const path = require('path');
const { chromium } = require('playwright');

const BASE = process.env.GUIDE_URL || 'http://127.0.0.1:8077';
// Chromium de Playwright par défaut ; CHROME_PATH pour en imposer un autre (ex. version déjà installée)
const CHROME = process.env.CHROME_PATH || undefined;

const COMPTES = {
  admin: 'admin@oev.gov.bf',
  responsable: 'responsable@oev.gov.bf',
  agent: 'agent@oev.gov.bf',
  dr: 'dr@oev.gov.bf',
  dp: 'dp@oev.gov.bf',
};

async function navigateur() {
  return chromium.launch({ ...(CHROME ? { executablePath: CHROME } : {}), headless: true });
}

/** Contexte connecté sous un profil ; collecte les violations CSP et erreurs JS. */
async function connecter(browser, profil, opts = {}) {
  const context = await browser.newContext({
    viewport: opts.viewport || { width: 1440, height: 900 },
    deviceScaleFactor: 1,
    locale: 'fr-FR',
  });
  const page = await context.newPage();
  page.erreurs = [];
  page.on('pageerror', (e) => page.erreurs.push('JS: ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') page.erreurs.push('console: ' + m.text()); });
  await page.goto(BASE + '/login');
  await page.fill('input[name="email"]', COMPTES[profil]);
  await page.fill('input[name="password"]', 'admin1234');
  await Promise.all([page.waitForNavigation(), page.click('button[type="submit"]')]);
  return { context, page };
}

module.exports = { BASE, COMPTES, navigateur, connecter };
