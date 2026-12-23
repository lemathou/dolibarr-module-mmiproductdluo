#!/usr/bin/env node
/*
 * RM3718 — lanceur du banc navigateur du mode caisse.
 *
 * `caisse_autoligne.html` reconstitue l'écran de saisie d'une ligne, bouchonne les deux
 * allers-retours et charge le vrai `js/lotpicker.js`. Ce lanceur ouvre la page une fois par
 * cas, relit le journal rendu dans le DOM et sort non nul au premier échec.
 *
 * Il faut un chromium de Playwright. Sur un poste sans node_modules local :
 *   NODE_PATH=<...>/node_modules node run.js
 *
 * Lancer : node test/browser/run.js [cas…]
 */
'use strict';
const path = require('path');
const CAS = process.argv.slice(2).length
	? process.argv.slice(2)
	: ['autoligne-on', 'autoligne-off', 'clic-off', 'tout-off', 'sans-preselection',
	   'serveur-incoherent', 'lot-unique', 'lot-unique-sans-preselection',
	   'hors-caisse', 'tva-non-conforme'];

function pilote() {
	for (const nom of ['playwright-core', 'playwright']) {
		try { return require(nom); } catch (e) { /* suivant */ }
	}
	console.error('Aucun pilote Playwright. AUCUNE validation navigateur n\'a eu lieu.');
	process.exit(2);
}

(async () => {
	const { chromium } = pilote();
	const navigateur = await chromium.launch();
	const page = path.join(__dirname, 'caisse_autoligne.html');
	let echecs = 0;

	for (const cas of CAS) {
		const onglet = await navigateur.newPage();
		const erreurs = [];
		onglet.on('console', (m) => { if (m.type() === 'error') { erreurs.push(m.text()); } });
		onglet.on('pageerror', (e) => erreurs.push(String(e)));
		await onglet.goto('file://' + page + '#' + cas);
		// Le banc enchaîne trois tours de boucle d'événements : on attend SON verdict, on ne
		// dort pas un délai arbitraire.
		await onglet.waitForFunction(
			() => /CONFORME|ECHEC/.test(document.getElementById('verdict').textContent),
			null,
			{ timeout: 10000 }
		);
		const journal = await onglet.$eval('#journal', (n) => n.textContent);
		const verdict = await onglet.$eval('#verdict', (n) => n.textContent);
		console.log('===== ' + cas);
		console.log(journal);
		console.log('   ' + verdict);
		if (erreurs.length) {
			console.log('   erreurs JS : ' + erreurs.join(' | '));
			echecs++;
		}
		if (!/VERDICT: CONFORME/.test(verdict)) { echecs++; }
		await onglet.close();
	}

	await navigateur.close();
	console.log('');
	console.log(echecs ? echecs + ' CAS NON CONFORME(S)' : 'TOUS CONFORMES');
	process.exit(echecs ? 1 : 0);
})();
