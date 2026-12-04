// Remplissage du formulaire « Constituer dossier enfant » (6 étapes) avec des données fictives.

/** Remplit les champs obligatoires visibles et vides de l'étape affichée. Retourne le nombre de champs remplis. */
async function remplirEtape(page, valeurs) {
  return page.evaluate((valeurs) => {
    const panneau = [...document.querySelectorAll('#oevWizard [data-etape]')].find((p) => !p.hidden);
    const visible = (el) => el.offsetParent !== null && !el.disabled;
    const obligatoire = (el) => el.required || el.hasAttribute('data-requis-si') && el.closest('[data-si]') === null
      || el.matches('[required]');
    let n = 0;
    const declencher = (el) => { el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); };

    // Radios : un groupe obligatoire visible sans choix
    const groupes = {};
    panneau.querySelectorAll('input[type=radio]').forEach((r) => { if (visible(r)) (groupes[r.name] ||= []).push(r); });
    for (const [nom, radios] of Object.entries(groupes)) {
      if (radios.some((r) => r.checked)) continue;
      if (!radios.some((r) => r.required) && !(nom in valeurs)) continue;
      const voulu = radios.find((r) => r.value === String(valeurs[nom])) || radios[0];
      voulu.checked = true; declencher(voulu); n++;
    }

    panneau.querySelectorAll('input:not([type=radio]):not([type=checkbox]):not([type=file]):not([type=hidden]), select, textarea').forEach((el) => {
      if (!visible(el) || el.value) return;
      const requis = el.required || (el.dataset.requisSi !== undefined && el.labels?.[0]?.querySelector('[data-si]:not([hidden])'));
      if (!requis && !(el.name in valeurs)) return;
      if (el.name in valeurs) {
        el.value = valeurs[el.name];
      } else if (el.tagName === 'SELECT') {
        const opt = [...el.options].find((o) => o.value && !o.disabled && o.value !== 'autre');
        if (!opt) return;
        el.value = opt.value;
      } else if (el.type === 'date') {
        el.value = '2015-03-14';
      } else if (el.type === 'number') {
        el.value = el.min && Number(el.min) > 0 ? el.min : '1';
      } else if (el.type === 'tel' || /contact|telephone/.test(el.name)) {
        el.value = '70 12 34 56';
      } else if (el.tagName === 'TEXTAREA') {
        el.value = 'Information de démonstration.';
      } else {
        el.value = 'Démonstration';
      }
      if (!el.value) return;
      declencher(el); n++;
    });

    // Cases à cocher obligatoires (au moins une) : groupes marqués required
    panneau.querySelectorAll('input[type=checkbox][required]').forEach((c) => {
      if (visible(c) && !c.checked) { c.checked = true; declencher(c); n++; }
    });
    return n;
  }, valeurs);
}

async function etapeCourante(page) {
  return page.evaluate(() => [...document.querySelectorAll('#oevWizard [data-etape]')].find((p) => !p.hidden)?.dataset.etape);
}

/** Remplit l'étape (plusieurs passes : listes en cascade, champs conditionnels). */
async function completerEtape(page, valeurs) {
  for (let passe = 0; passe < 6; passe++) {
    const n = await remplirEtape(page, valeurs);
    await page.waitForTimeout(400); // chargement des listes dépendantes (provinces, communes…)
    if (n === 0) break;
  }
}

/** Champs invalides visibles de l'étape (diagnostic). */
async function invalides(page) {
  return page.evaluate(() => {
    const panneau = [...document.querySelectorAll('#oevWizard [data-etape]')].find((p) => !p.hidden);
    return [...panneau.querySelectorAll('.is-invalid, :invalid')].filter((e) => e.offsetParent !== null && e.name)
      .map((e) => e.name + ' (' + (e.labels?.[0]?.textContent.trim().replace(/\s+/g, ' ') || '') + ')');
  });
}

module.exports = { remplirEtape, completerEtape, etapeCourante, invalides };
