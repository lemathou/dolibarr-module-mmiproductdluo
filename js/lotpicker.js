/* RM3040 — choix du lot à la CAISSE (écran de commande, lecteur code-barres).
 *
 * L'écran de commande sert de caisse. La règle qui gouverne tout ce fichier :
 * **ne rien demander quand il n'y a rien à décider**. Un produit qui n'a qu'un lot en
 * stock ne doit provoquer aucun clic, aucune fenêtre, aucun temps mort ; seul un produit
 * à plusieurs lots interrompt l'opérateur, et le fait au clavier, sans souris.
 *
 * Le serveur décide (mode none|auto|choose) — ce fichier ne fait qu'obéir et afficher.
 * Voir class/mmiproductdluo_lotpicker.class.php et ajax/lots_for_product.php.
 */
(function () {
	"use strict";

	var CONF = window.mmiLotPicker || {};
	var URL = CONF.url || "";
	var L = CONF.langs || {};
	// Remises des bandes, renvoyées par le serveur : elles disent ce que NOUS avons posé, donc
	// ce que nous avons le droit de remplacer.
	var REMISES = [];

	/**
	 * La zone d'extrafields de la ligne sur laquelle on travaille.
	 *
	 * Dolibarr rend DEUX conteneurs qui peuvent coexister à l'écran : celui de la ligne en
	 * cours d'édition et celui du formulaire d'ajout en bas de page. Chercher `#options_…`
	 * dans tout le document attraperait le premier des deux, donc parfois la mauvaise ligne.
	 * L'édition est prioritaire : si elle est ouverte, c'est là que l'opérateur travaille.
	 */
	function zoneLigne() {
		return document.getElementById("extrafield_lines_area_edit")
			|| document.getElementById("extrafield_lines_area_create")
			|| document;
	}

	/**
	 * Cherche d'abord dans la zone de la ligne, puis dans toute la page.
	 *
	 * Le repli n'est pas un luxe : restreindre à `#extrafield_lines_area_edit` suppose que le
	 * champ s'y trouve, ce qui dépend de la composition de l'écran (nombre d'extrafields,
	 * modules actifs, ligne en cours). Quand ce n'est pas le cas, `armer()` sortait sans rien
	 * faire et le select2 restait seul en scène — sans aucun message, puisque tout le reste
	 * (feuille de style, script) était bien là. C'est le symptôme observé en production alors
	 * que l'env de dev, lui, plaçait le champ dans la zone.
	 */
	function dansZone(selecteur) {
		return zoneLigne().querySelector(selecteur) || document.querySelector(selecteur);
	}

	/** Le champ « lot » de la ligne en cours de saisie (extrafield fk_product_lot). */
	function champLot() {
		return dansZone('#options_fk_product_lot, [name="options_fk_product_lot"]');
	}

	/** Le champ « palier » de la même ligne : le CONTRAT, toujours renseigné. */
	function champPalier() {
		return dansZone('#options_palier, [name="options_palier"]');
	}

	/**
	 * Escamote le champ natif du lot, mais SEULEMENT quand on a de quoi le remplacer.
	 *
	 * L'extrafield est de type `link` : Dolibarr y déverse TOUS les lots de TOUS les produits,
	 * identifiés par leur seul numéro, sans date de durabilité ni stock. Illisible dès qu'il y
	 * a plus de quelques lots, et surtout faux : rien n'empêche d'y désigner le lot d'un autre
	 * produit. On le garde dans le DOM — c'est lui qui porte la valeur soumise — mais on le
	 * retire de la vue.
	 *
	 * Jamais avant d'avoir affiché l'alternative : si l'AJAX échoue ou si le produit n'est pas
	 * déterminable, l'opérateur doit conserver le champ natif plutôt que plus rien du tout.
	 */
	/**
	 * Escamote le champ natif — par une CLASSE sur <body>, pas en touchant au DOM du champ.
	 *
	 * Ce champ est un extrafield de type `link` : Dolibarr y greffe select2
	 * (`selectForFormsList` appelle `ajax_combobox`). Deux tentatives précédentes ont échoué
	 * pour la même raison de fond — elles couraient après l'habillage de select2 : un
	 * `display:none` sur le <select> ne cachait rien, puisque select2 l'avait DÉJÀ masqué et
	 * affichait son propre <span>; et retirer le <select> du DOM dépendait de l'ordre
	 * d'initialisation de select2, qui n'est pas garanti.
	 *
	 * La feuille de style posée avec ce script cible le conteneur que Dolibarr donne à chaque
	 * extrafield de ligne — `.fieldline_options_fk_product_lot`
	 * (cf. commonobject.class.php, showOptionals en mode `line`) — et masque tout ce qu'il
	 * contient de select2. Peu importe alors quand select2 se greffe, et ce qu'il fabrique.
	 *
	 * Conditionné à une classe sur <body> : tant que le picker n'a rien affiché, le champ natif
	 * reste visible. S'il échoue, l'opérateur garde un champ — illisible, mais utilisable —
	 * plutôt que plus rien du tout.
	 */
	function escamoterNatif() {
		if (document.body) {
			document.body.classList.add("mmi-lotpicker-actif");
		}
	}

	/**
	 * Rend le champ natif à l'opérateur. Appelé quand le serveur n'a pas répondu : sans lot à
	 * proposer, lui laisser un champ illisible vaut mieux que pas de champ du tout.
	 */
	function rendreNatif() {
		if (document.body) {
			document.body.classList.remove("mmi-lotpicker-actif");
		}
	}



	/**
	 * Pose le lot ET son palier. Les deux vont ensemble : choisir un lot renseigne la bande,
	 * qui est ce que le client achète. Le palier vient du SERVEUR, calculé au jour de la
	 * saisie — le recalculer ici le ferait dépendre de l'horloge du poste.
	 */
	/** Le champ « remise » de la ligne en cours (ajout ou modification). */
	function champRemise() {
		return dansZone('#remise_percent, [name="remise_percent"]');
	}

	/**
	 * Pose la remise de la bande du lot RETENU.
	 *
	 * C'est le prix qui doit suivre le lot, pas l'inverse. Le serveur, lui, ne peut pas le
	 * savoir : il répond au moment où l'opérateur choisit le PRODUIT, avant tout choix de lot,
	 * et proposait donc la remise du lot le plus ancien — qui n'est pas forcément celui qui
	 * sera servi.
	 *
	 * Une remise saisie À LA MAIN n'est jamais écrasée : on ne remplace que la valeur vide ou
	 * l'une des remises de bande, c'est-à-dire ce que nous avons posé nous-mêmes. Un geste
	 * commercial de l'opérateur doit survivre à un changement de lot.
	 */
	function poserRemise(lot) {
		var champ = champRemise();
		if (!champ || lot.remise === undefined || lot.remise === null) {
			return;
		}
		var actuel = String(champ.value).replace(",", ".").trim();
		var nombre = actuel === "" ? null : parseFloat(actuel);
		var nien = (nombre === null) || isNaN(nombre);
		var posePrecedente = !nien && REMISES.some(function (r) { return Math.abs(r - nombre) < 0.001; });
		if (!nien && !posePrecedente) {
			return;                              // saisie manuelle : on n'y touche pas
		}
		var v = parseFloat(lot.remise);
		champ.value = (isNaN(v) || v <= 0) ? "" : String(v);
		// Dolibarr recalcule le total de la ligne sur ces événements
		if (window.jQuery) {
			try { window.jQuery(champ).trigger("change").trigger("keyup"); } catch (e) { /* sans effet */ }
		} else {
			champ.dispatchEvent(new Event("change", { bubbles: true }));
		}
	}

	/**
	 * Le lot actuellement retenu sur la ligne. Mémorisé parce que la remise doit pouvoir être
	 * REPOSÉE plus tard, quand le cœur a fini son propre aller-retour (cf. `suivreAjaxCoeur`).
	 */
	var lotCourant = null;

	/* ------------------------------------------------------------------ RM3492 — mode caisse */

	// Réservé aux porteurs du droit : l'écran de commande sert aussi à saisir des commandes
	// ordinaires, où poser la ligne sous les doigts de l'opérateur serait pire que le geste
	// qu'on lui épargne.
	var AUTOVALIDE = String(CONF.autovalide) === "1";

	/**
	 * RM3718 — l'AJOUT AUTOMATIQUE de la ligne, qui se règle à part de la validation au clic.
	 *
	 * `AUTOVALIDE`  : un clic sur un lot vaut choix et validation de la ligne.
	 * `AUTOLIGNE`   : au scan, ou à l'Entrée sur le produit, la ligne se pose sans aucun geste.
	 *
	 * Deux réglages et non un, parce que les deux ne se valent pas : le clic est un geste de
	 * l'opérateur, l'ajout automatique n'en est pas un. Qui veut garder la main sur la saisie
	 * sans perdre le raccourci du clic ne devait pas avoir à vider le groupe de la caisse.
	 *
	 * Clé absente de la configuration (un cœur plus ancien que ce fichier, le temps d'un
	 * déploiement) : on retombe sur `AUTOVALIDE`, soit le comportement d'avant cette option.
	 * Sans ce repli, une demi-livraison couperait l'ajout automatique sans que personne
	 * ne l'ait demandé.
	 */
	var AUTOLIGNE = (typeof CONF.autoligne === "undefined")
		? AUTOVALIDE
		: (String(CONF.autoligne) === "1");

	/**
	 * RM3718 — un lot est-il PROPOSÉ d'office ?
	 *
	 * Débrayée, la liste s'affiche sans choix : ni lot, ni palier, ni remise, jusqu'au geste de
	 * l'opérateur. Ce réglage ne concerne pas que la caisse — c'est le même écran de saisie pour
	 * tout le monde, et proposer d'office le lot le plus ancien, c'est proposer d'office sa
	 * remise, donc vendre à −25 % ou −70 % par défaut.
	 *
	 * Clé absente : on présélectionne, qui est le comportement d'avant cette option.
	 */
	var PRESELECTION = (typeof CONF.preselection === "undefined")
		? true
		: (String(CONF.preselection) === "1");

	// Invariant : sans présélection il n'y a RIEN à ajouter sans geste — la ligne partirait sans
	// lot, sans palier et sans remise. Le serveur coupe déjà l'ajout automatique dans ce cas ;
	// on le redit ici pour que le fichier ne dépende pas de la bonne volonté de l'appelant.
	AUTOLIGNE = AUTOLIGNE && PRESELECTION;

	// Une seule soumission, quoi qu'il arrive : un double clic, un Entrée qui part deux fois ou
	// deux réponses tardives ne doivent pas créer deux lignes.
	var dejaSoumis = false;

	/**
	 * Tour de saisie courant. Incrémenté à CHAQUE choix de produit.
	 *
	 * L'opérateur peut scanner un article puis se raviser avant que les réponses ne soient
	 * revenues : sans ce compteur, la réponse du premier produit validerait la ligne du second.
	 */
	var tour = 0;
	var attente = null;   // { tour, picker, coeur, ok, demande }

	/** Bouton « Ajouter » du formulaire de saisie — absent en mode édition de ligne. */
	function boutonAjout() {
		return document.getElementById("addline");
	}

	/** Bouton « Enregistrer » de la ligne en cours d'édition. */
	function boutonEnregistrer() {
		// L'id du cœur contient une espace ("savelinebutton marginbottomonly"), donc inutilisable
		// comme sélecteur : on passe par le name, qui est fiable.
		return document.querySelector('input[name="save"]');
	}

	/**
	 * Vrai sur le formulaire d'AJOUT de ligne.
	 *
	 * `commande/card.php` n'appelle `formAddObjectLine()` que si `$action != 'editline'` : les
	 * deux boutons ne coexistent jamais, la distinction est donc sans ambiguïté.
	 */
	function enCreation() {
		return !!boutonAjout();
	}

	function validerMaintenant() {
		if (dejaSoumis) {
			return;
		}
		var b = enCreation() ? boutonAjout() : boutonEnregistrer();
		if (!b) {
			return;                              // ni ajout ni édition : rien à valider
		}
		dejaSoumis = true;
		b.click();                               // input[type=submit] : soumet avec son propre name
	}

	/**
	 * Valide la ligne dès que c'est SÛR, et pas avant.
	 *
	 * Deux requêtes partent du même choix de produit : la nôtre (lot, bande, remise) et celle du
	 * cœur (prix, remise, TVA). L'ordre d'arrivée n'est pas déterminé. Valider avant la réponse
	 * du cœur enregistrerait une ligne dont le prix n'a pas encore été écrit — donc on attend
	 * les deux. Si l'une n'arrive pas, on ne valide pas : l'opérateur retrouve le comportement
	 * d'avant, ligne remplie et bouton à presser, ce qui est le repli sans danger.
	 */
	/** Le champ de TVA de la ligne en cours. */
	function champTva() {
		return dansZone('#tva_tx, [name="tva_tx"]');
	}

	/**
	 * Le formulaire porte-t-il le taux du produit ?
	 *
	 * C'est le CONTRÔLE qui manquait : attendre le bon événement ne suffit pas, il faut
	 * constater l'état. Tant que le champ ne porte pas le taux annoncé par le serveur, la ligne
	 * n'est pas validée — elle part sinon au taux par défaut, et c'est une facture fausse.
	 * Le taux peut être affiché « 5.5 » ou « 5.5 (CODE) » : on compare sur la partie numérique.
	 */
	function tvaConforme() {
		if (!attente || !attente.tvaAttendue) {
			return true;                         // rien d'annoncé : on ne bloque pas sur une inconnue
		}
		var champ = champTva();
		if (!champ) {
			return true;                         // pas de champ de TVA sur cet écran
		}
		var vu = String(champ.value).replace(",", ".");
		var num = parseFloat(vu);
		var att = parseFloat(attente.tvaAttendue);
		if (isNaN(num) || isNaN(att)) {
			return false;
		}
		return (Math.abs(num - att) < 0.001);
	}

	function tenterValidation() {
		// RM3718 — plus de garde `!AUTOVALIDE` ici. `AUTOVALIDE` ne gouverne que le CLIC, et
		// le mettre en tête de cette fonction coupait aussi l'ajout automatique au scan : les
		// deux options n'étaient plus indépendantes. Le banc navigateur l'a dit tout de suite
		// (cas `clic-off` : la ligne ne partait plus au scan).
		//
		// `attente.demande` suffit, et c'est le bon point de contrôle : il ne devient vrai que
		// par AUTOLIGNE à l'ouverture du tour, ou par `demanderValidation()` sur le clic, elle
		// seule gardée par AUTOVALIDE. Hors caisse, ni l'un ni l'autre : rien ne se valide.
		if (dejaSoumis || !attente || !attente.demande) {
			return;
		}
		if (!attente.picker || !attente.ok) {
			return;
		}
		if (enCreation() && !attente.coeur) {
			return;
		}
		if (!tvaConforme()) {
			// Le cœur a répondu mais le champ ne porte pas encore le bon taux : on laisse la
			// main à l'opérateur plutôt que d'enregistrer une ligne fausse.
			return;
		}
		validerMaintenant();
	}

	/**
	 * Demande la validation. Appelée sans geste de l'opérateur au scan, et sur son clic quand il
	 * choisit un autre lot.
	 *
	 * En ÉDITION il n'y a pas de tour de saisie en cours — le produit n'y change pas, le cœur ne
	 * requête rien : le geste vaut validation immédiate.
	 */
	function demanderValidation() {
		if (!AUTOVALIDE) {
			return;
		}
		if (!attente) {
			validerMaintenant();
			return;
		}
		attente.demande = true;
		tenterValidation();
	}

	function poser(lot) {
		lotCourant = lot;
		var champ = champLot();
		if (champ) {
			champ.value = lot.fk_product_lot || "";
		}
		poserRemise(lot);
		var pal = champPalier();
		if (pal && lot.palier) {
			pal.value = lot.palier;
			// un <select> natif ignore une valeur absente : on ne prétend pas l'avoir posée
			if (pal.tagName === "SELECT" && pal.value !== lot.palier) {
				pal.value = "";
			}
		}
	}

	/**
	 * Le produit de la ligne sur laquelle on travaille.
	 *
	 * À la SAISIE d'une nouvelle ligne, c'est le sélecteur de produit (`#idprod`). À la
	 * MODIFICATION d'une ligne existante, le produit n'est plus un choix : Dolibarr le passe
	 * en champ caché `#product_id` (cf. core/tpl/objectline_edit.tpl.php). Sans ce second cas,
	 * le picker restait muet en édition et laissait le champ natif, illisible, seul en scène.
	 */
	function produitCourant() {
		var el = dansZone('#product_id, [name="productid"]')
			|| document.querySelector('#product_id, [name="productid"]')
			|| document.querySelector('#idprod, [name="idprod"], #idprodfournprice');
		return el && el.value ? parseInt(el.value, 10) : 0;
	}

	/** Le lot déjà enregistré sur la ligne, s'il y en a un (cas de la modification). */
	function lotDejaPose() {
		var champ = champLot();
		return champ && champ.value ? parseInt(champ.value, 10) : 0;
	}

	function vider(node) {
		while (node && node.firstChild) {
			node.removeChild(node.firstChild);
		}
	}

	/** Zone d'affichage, juste sous le champ lot : créée à la demande, jamais dupliquée. */
	function zone() {
		var z = document.getElementById("mmi-lotpicker");
		if (!z) {
			var champ = champLot();
			if (!champ) {
				return null;
			}
			z = document.createElement("div");
			z.id = "mmi-lotpicker";
			z.className = "mmi-lotpicker";
			champ.parentNode.insertBefore(z, champ.nextSibling);
		}
		return z;
	}

	function message(texte, classe) {
		var z = zone();
		if (!z) {
			return;
		}
		vider(z);
		var s = document.createElement("span");
		s.className = "mmi-lotpicker-msg " + (classe || "");
		s.appendChild(document.createTextNode(texte));
		z.appendChild(s);
	}

	/** Un seul lot : on le pose et on le dit — l'opérateur n'a rien à faire. */
	function retenir(lot) {
		poser(lot);
		message((L.auto || "Lot retenu automatiquement") + " : " + (lot.label || lot.batch), "ok");
		escamoterNatif();   // le message dit le lot : le select natif n'ajoute rien
	}

	/**
	 * Plusieurs lots : une liste, le meilleur choix en tête (le serveur a trié par DDM la
	 * plus proche), utilisable au clavier — la liste prend le focus, ↑/↓ puis Entrée.
	 */
	function demander(lots, defaut) {
		var z = zone();
		if (!z) {
			return;
		}
		// À la modification d'une ligne, le lot enregistré fait foi sur la proposition du
		// serveur : on ne change pas sous les doigts de l'opérateur ce qu'il avait choisi.
		var pose = lotDejaPose();
		if (pose) {
			defaut = pose;
		}
		vider(z);
		var lab = document.createElement("label");
		lab.className = "mmi-lotpicker-label";
		lab.appendChild(document.createTextNode((L.choose || "Choisir le lot") + " "));
		var sel = document.createElement("select");
		sel.className = "mmi-lotpicker-select flat";
		// RM3718 — sans présélection, une entrée VIDE en tête porte le « aucun choix ». Un
		// <select> ne sait pas ne rien sélectionner : il faut lui donner de quoi le faire.
		// Pas en MODIFICATION cependant (`pose`) : la ligne porte déjà un lot, et l'offrir à
		// l'abandon d'un coup de flèche serait un piège, pas un réglage.
		var choix = (!PRESELECTION && !pose) ? [null].concat(lots) : lots;
		// Taille visible : la liste est la VOIE ROYALE dès qu'il y a un choix, et elle doit
		// s'attraper à la souris aussi bien qu'au clavier. Déroulée, chaque lot est une cible
		// de clic franche ; repliée, il faudrait ouvrir le menu avant de pouvoir viser.
		sel.size = Math.min(choix.length, 6);
		var choisi = 0;
		choix.forEach(function (lot, i) {
			var opt = document.createElement("option");
			opt.value = lot ? lot.fk_product_lot : "";
			opt.setAttribute("data-palier", (lot && lot.palier) ? lot.palier : "");
			opt.appendChild(document.createTextNode(lot ? (lot.label || lot.batch) : (L.nochoice || "—")));
			sel.appendChild(opt);
			// le lot proposé par le serveur : préselectionné, jamais imposé
			if (lot && defaut && parseInt(lot.fk_product_lot, 10) === parseInt(defaut, 10)) {
				choisi = i;
			}
		});
		sel.selectedIndex = choisi;
		/** Le lot désigné par la liste, ou rien si l'opérateur n'a pas encore choisi. */
		function lotChoisi() {
			return choix[sel.selectedIndex] || null;
		}
		function appliquer() {
			var lot = lotChoisi();
			if (lot) {
				poser(lot);
			}
		}
		sel.addEventListener("change", appliquer);
		// RM3492 — un clic sur un LOT vaut choix ET validation de la ligne. On exige que la cible
		// soit l'<option> : dans une liste déroulée, cliquer la bordure ou le fond viserait le
		// <select> lui-même et validerait sans que l'opérateur ait désigné quoi que ce soit.
		sel.addEventListener("click", function (e) {
			appliquer();
			// RM3718 — l'entrée vide est une <option> comme les autres : cliquer « aucun choix »
			// ne doit pas valider une ligne sans lot ni remise.
			if (e.target && e.target.tagName === "OPTION" && lotChoisi()) {
				demanderValidation();
			}
		});
		sel.addEventListener("keydown", function (e) {
			if (e.key === "Enter") {            // Entrée : on pose le lot, puis on valide la ligne
				e.preventDefault();
				appliquer();
				if (lotChoisi()) {
					demanderValidation();
				}
			}
		});
		appliquer();                            // le champ porte déjà la proposition
		lab.appendChild(sel);
		z.appendChild(lab);
		escamoterNatif();                       // l'alternative est en place : on peut cacher le natif
		// Le focus se prend à la SAISIE (douchette : l'opérateur enchaîne sans la souris). En
		// MODIFICATION, le voler déplacerait la page sous le curseur de quelqu'un qui était
		// venu corriger un prix ou une quantité.
		if (!pose) {
			sel.focus();
		}
	}

	/**
	 * Interroge le serveur pour un produit et applique sa décision.
	 *
	 * @param fk_product  produit à interroger
	 * @param monTour     tour de saisie à l'origine de l'appel, ou 0 hors mode caisse (chargement
	 *                    de page, ligne en édition) : la réponse ne validera alors rien.
	 */
	function pourProduit(fk_product, monTour) {
		if (!URL || !fk_product) {
			return;
		}
		var req = new XMLHttpRequest();
		req.open("GET", URL + "?fk_product=" + encodeURIComponent(fk_product), true);
		req.onreadystatechange = function () {
			if (req.readyState !== 4) {
				return;
			}
			// Une réponse qui concerne un produit abandonné entre-temps ne doit plus rien poser.
			var aJour = (!monTour || (attente && attente.tour === monTour));
			var d;
			try {
				d = JSON.parse(req.responseText);
			} catch (e) {
				rendreNatif();                   // réponse illisible : on rend le champ d'origine
				return;
			}
			if (!d || !d.success) {
				rendreNatif();
				return;
			}
			if (!aJour) {
				return;
			}
			if (d.remises && d.remises.length) {
				REMISES = d.remises.map(Number);
			}
			if (attente && monTour && attente.tour === monTour) {
				attente.tvaAttendue = (d.tva_tx === undefined || d.tva_tx === null) ? "" : String(d.tva_tx);
			}
			var validable;
			if (d.mode === "auto") {
				// RM3718 — un seul lot en stock : normalement on le pose et on le dit, l'opérateur
				// n'a rien à décider. Présélection débrayée, il y a quand même une décision — celle
				// de vendre à la remise de ce lot : on l'affiche en liste d'un seul élément, sans
				// choix fait. `retenir()` poserait le lot, son palier ET sa remise.
				if (PRESELECTION) {
					retenir(d.lot);
				} else {
					demander([d.lot]);
				}
				validable = true;
			} else if (d.mode === "choose") {
				demander(d.lots);                // lots[0] = la DDM la plus proche, donc le lot le plus ancien
				validable = true;
			} else {
				message(L.nolot || "Aucun lot en stock pour ce produit", "muted");
				escamoterNatif();
				// Produit NON géré en lot : un article ordinaire, qui se scanne et se valide.
				// Produit géré en lot mais sans lot vendable : on ne valide rien — la vente
				// demande une décision, et le message est là pour la provoquer.
				validable = (Number(d.tobatch) !== 1);
			}
			if (attente && monTour && attente.tour === monTour) {
				attente.picker = true;
				attente.ok = validable;
				tenterValidation();
			}
		};
		req.send();
	}

	/**
	 * Repose la remise du lot retenu dès que le cœur a répondu.
	 *
	 * `objectline_create.tpl.php` réécrit `#remise_percent` à la fin de SON aller-retour
	 * (bloc « MMI Discount ») avec la remise que le hook calcule pour le lot le PLUS ANCIEN du
	 * produit — pas pour celui qui sera servi. Or les deux requêtes partent du même événement :
	 * laquelle répond la dernière n'est pas déterminable, et c'est la dernière qui fait le prix.
	 *
	 * Symptôme observé en caisse : un lot en dernière minute bien présélectionné, mais la remise
	 * restée à 0 — il fallait recliquer le lot pour la faire apparaître. Et le travers inverse
	 * est pire : une ligne qui part à −70 % alors que l'opérateur a choisi un lot sain.
	 *
	 * On ne force donc aucun clic et on n'attend aucun délai : on se branche sur la fin de la
	 * requête du cœur, qui est le seul moment où l'on sait qu'il n'écrira plus.
	 */
	function suivreAjaxCoeur() {
		if (!window.jQuery) {
			return;                              // sans jQuery, le cœur ne fait pas cet appel non plus
		}
		window.jQuery(document).ajaxComplete(function (e, xhr, settings) {
			var url = (settings && settings.url) ? String(settings.url) : "";
			// DEUX requêtes distinctes passent par ce fichier : la RECHERCHE du select2
			// (`?socid=…&htmlname=idprod&outjson=1`), très fréquente, et `?action=fetch`, la
			// seule qui écrive prix, remise et TVA. Filtrer sur le nom du fichier prenait la
			// première pour la seconde : la ligne partait avant que la TVA ne soit posée, donc
			// au taux par défaut — 20 % au lieu de 5,5 %, constaté en caisse le 2026-10-27.
			if (url.indexOf("product/ajax/products.php") === -1 || url.indexOf("action=fetch") === -1) {
				return;                          // ce n'est pas la requête qui pose le prix
			}
			if (lotCourant) {
				poserRemise(lotCourant);
			}
			if (attente) {
				attente.coeur = true;
				tenterValidation();
			}
		});
	}

	function armer() {
		var champ = champLot();
		if (!champ) {
			return;                              // pas sur un écran de saisie de ligne
		}
		// On escamote DÈS MAINTENANT, pas après la réponse du serveur. Le champ natif est un
		// select2 qui liste tous les lots de tous les produits : le laisser visible le temps
		// d'un aller-retour, c'est le laisser visible tout court quand cet aller-retour ne se
		// produit pas — ligne dont le produit n'est pas détectable, requête qui n'aboutit pas.
		// `rendreNatif()` le rétablit si le serveur ne répond pas exploitablement.
		escamoterNatif();
		suivreAjaxCoeur();                       // le cœur écrit aussi la remise : on repasse après lui
		// Le produit change : par la douchette (le champ se remplit puis « change »), par la
		// liste, ou par le select2 de Dolibarr — on écoute les trois de la même façon. La
		// douchette termine par un Entrée, qui sélectionne le produit : elle passe donc par ce
		// même chemin, sans traitement particulier.
		var prod = document.querySelector('#idprod, [name="idprod"]');
		if (prod) {
			var surChoixProduit = function () {
				var p = produitCourant();
				if (!p) {
					return;
				}
				// Nouveau tour : il périme les réponses encore en vol pour le produit précédent.
				tour++;
				// `demande` suit AUTOLIGNE, et non AUTOVALIDE : c'est ICI que se décide si la
				// ligne part sans geste. Le clic sur un lot, lui, passe par
				// `demanderValidation()`, qui pose `demande` à vrai quel que soit AUTOLIGNE.
				attente = { tour: tour, picker: false, coeur: false, ok: false, demande: AUTOLIGNE, tvaAttendue: "" };
				pourProduit(p, tour);
			};
			prod.addEventListener("change", surChoixProduit);
			if (window.jQuery) {
				window.jQuery(prod).on("select2:select change", surChoixProduit);
			}
		}
		// produit déjà connu au chargement : saisie reprise après erreur, ou ligne en cours de
		// MODIFICATION — dans ce dernier cas c'est le seul déclencheur, le produit n'y change pas.
		// Aucun tour n'est ouvert ici : rien ne doit se valider du simple fait d'ouvrir un écran.
		if (produitCourant()) {
			pourProduit(produitCourant(), 0);
		}
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", armer);
	} else {
		armer();
	}

	// exposé pour les tests et pour un appel manuel depuis un autre écran
	window.mmiLotPickerApi = { pourProduit: pourProduit, retenir: retenir, demander: demander, poser: poser };
})();
