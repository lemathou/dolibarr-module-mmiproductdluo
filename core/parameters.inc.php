<?php

// Onglets de la page de configuration (RM4003, moteur mmicommon RM4001). Chaque séparateur
// nomme son onglet ('tab') ; les paramètres qui le suivent en héritent. Un mmicommon sans
// gestion des onglets ignore ces clés et affiche la page à plat.
$arrayofparametertabs = array(
	'ddm'=>array('label'=>'MMIProductDluoTabDdm'),
	'order'=>array('label'=>'MMIProductDluoTabOrder'),
	'stock'=>array('label'=>'MMIProductDluoTabStock'),
);

// Parametres du module. Source unique pour le setup et l'activation.
//
// RM3718 — l'ordre et les separateurs sont la MISE EN PAGE de l'ecran de configuration :
// `mmicommon/admin/mmisetup_1.inc.php` parcourt ce tableau dans l'ordre et rend un
// 'separator' comme un intitule de section. Un parametre deplace change donc de section.
// Les separateurs sont ignores a l'activation (`mmi_parameters_to_const`) et a
// l'enregistrement (`GETPOSTISSET` ne les trouve pas) : ils ne creent aucune constante.
$arrayofparameters = array(

	// ------------------------------------------------------------------ Paliers de DDM
	// Les quatre bornes qui decoupent la vie d'un lot. Elles existent AUSSI en boutique et
	// doivent y rester identiques, sans quoi la meme DDM ne se lit pas pareil des deux cotes.
	'MMIPRODUCTDLUO_SEC_PALIERS'=>array('type'=>'separator', 'enabled'=>1, 'tab'=>'ddm'),
	'MMIPRODUCTDLUO_PROMO'=>array('type'=>'string','enabled'=>1, 'default'=>'30'),
	// Parenthèse mal placée (préexistant) : le 'default' tombait HORS du tableau du paramètre,
	// ce qui privait ANTIGASPI de sa valeur par défaut ET ajoutait un faux paramètre nommé
	// « default » à l'écran de configuration.
	'MMIPRODUCTDLUO_ANTIGASPI'=>array('type'=>'string', 'enabled'=>1, 'default'=>'2'),
	'MMIPRODUCTDLUO_PERIME'=>array('type'=>'string', 'enabled'=>1, 'default'=>'59'),
	// RM3040 — bornes et remise du palier « antigaspi dernière minute », qui existaient en
	// boutique (J_PERIME_ALLONGE, REMISE_DM) et manquaient ici : sans elles l'ERP ne connaît
	// que trois paliers sur quatre, et la même DDM ne se lit pas pareil des deux côtés.
	'MMIPRODUCTDLUO_PERIME_ALLONGE'=>array('type'=>'string','enabled'=>1, 'default'=>'90'),

	// ------------------------------------------------- Saisie de commande : lot et remises
	// Vaut pour TOUTE saisie de ligne, caisse ou non : l'ecran de commande est le meme.
	'MMIPRODUCTDLUO_SEC_ORDER'=>array('type'=>'separator', 'enabled'=>1, 'tab'=>'order'),
	// RM3040 — lot proposé par défaut à la saisie d'une ligne : « courte_longue » (la DDM la
	// plus proche parmi date longue et date courte) ou « longue » (date longue seule). Dans les
	// deux cas, s'il ne reste que de l'antigaspi, on sert le lot le MOINS dégradé.
	// Enumere, et non texte libre : une valeur hors liste ne proposerait plus aucun lot.
	'MMIPRODUCTDLUO_LOT_DEFAULT_MODE'=>array('type'=>'array','enabled'=>1, 'default'=>'courte_longue',
		'list'=>array(
			'courte_longue'=>'MMIPRODUCTDLUO_LOT_DEFAULT_MODE_COURTE_LONGUE',
			'longue'=>'MMIPRODUCTDLUO_LOT_DEFAULT_MODE_LONGUE',
		)),
	// RM3718 — un lot est proposé d'office à la saisie, avec son palier et sa remise. Débrayée,
	// cette option laisse la liste SANS choix : ni lot, ni palier, ni remise, jusqu'au clic de
	// l'opérateur. Elle vaut pour tout le monde, caisse ou non — c'est le même écran de saisie.
	// Sans présélection il n'y a rien à ajouter sans geste : l'ajout automatique de la caisse
	// est alors sans objet, et le code le force à zéro plutôt que de poser une ligne vide.
	'MMIPRODUCTDLUO_LOT_PRESELECT_DISABLED'=>array('type'=>'yesno','enabled'=>1, 'default'=>0),
	'MMIPRODUCTDLUO_ORDER_PROMOPRICE_ENABLE'=>array('type'=>'yesno','enabled'=>1, 'default'=>0),
	'MMIPRODUCTDLUO_ORDER_PROMOPRICE_PROMO'=>array('type'=>'numeric','enabled'=>1, 'default'=>'10'),
	'MMIPRODUCTDLUO_ORDER_PROMOPRICE_ANTIGASPI'=>array('type'=>'numeric','enabled'=>1, 'default'=>'25'),
	'MMIPRODUCTDLUO_ORDER_PROMOPRICE_DM'=>array('type'=>'numeric','enabled'=>1, 'default'=>'70'),

	// ------------------------------------------------------------------------------ Caisse
	'MMIPRODUCTDLUO_SEC_CAISSE'=>array('type'=>'separator', 'enabled'=>1, 'tab'=>'order'),
	// RM3492 — mode caisse : identifiant du GROUPE d'utilisateurs pour lequel la ligne se
	// valide seule au scan et dont un clic sur un lot valide la ligne. Vide ⇒ inactif.
	// Un groupe et non un droit : un droit est accorde d'office a tout administrateur.
	'MMIPRODUCTDLUO_CAISSE_GROUP'=>array('type'=>'numeric','enabled'=>1),
	// RM3718 — debraye le seul ajout automatique de la ligne, en gardant la validation au clic
	// sur un lot. Formule en NEGATIF a dessein : la valeur par defaut d'un `yesno` absent de la
	// base est vide, et `ajax_constantonoff` affiche la valeur stockee. Une option « activer
	// l'ajout automatique » s'afficherait donc « non » sur une base ou le module est deja
	// installe, tout en se comportant en « oui » — l'ecran mentirait. En negatif, absent vaut
	// « ne pas debrayer », ce qui est a la fois le comportement en place et ce qui s'affiche.
	'MMIPRODUCTDLUO_CAISSE_AUTOLINE_DISABLED'=>array('type'=>'yesno','enabled'=>1, 'default'=>0),
	// RM3718 — l'AUTRE geste de la caisse : un clic sur un lot vaut choix ET validation de la
	// ligne. Débrayé, le clic ne fait plus que choisir le lot. Les deux options sont
	// indépendantes : on peut garder l'ajout automatique au scan tout en rendant le clic
	// inoffensif, ou l'inverse. Les deux posées, le mode caisse ne pose plus aucune ligne tout
	// seul — ce qui équivaut à vider le groupe, en le disant.
	'MMIPRODUCTDLUO_CAISSE_CLICKLINE_DISABLED'=>array('type'=>'yesno','enabled'=>1, 'default'=>0),

	// ---------------------------------------------------------------------- Stock et kits
	'MMIPRODUCTDLUO_SEC_STOCK'=>array('type'=>'separator', 'enabled'=>1, 'tab'=>'stock'),
	'MMIPRODUCTDLUO_STOCK_COMPOSED_DDM_AUTO'=>array('type'=>'yesno','enabled'=>1, 'default'=>0),
	'MMIPRODUCTDLUO_KIT_SHOW_LOT_STOCK'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>0),
	'STOCK_HIDE_ALL_EMPTY_BATCH_BY_DEFAULT'=>array('type'=>'yesno','enabled'=>1, 'default'=>0),

	// ------------------------------------------------------------------ Reception des lots
	'MMIPRODUCTDLUO_SEC_RECEPTION'=>array('type'=>'separator', 'enabled'=>1, 'tab'=>'stock'),
	'MMIPRODUCTDLUO_SUPPLIERORDER_DISPATCH_SEARCHBYEAN'=>array('type'=>'yesno', 'enabled'=>1, 'default'=>0),
	'RECEPTION_BATCH_MUST_HAVE_DATE'=>array('type'=>'yesno','enabled'=>1, 'default'=>0),

	// ------------------------------------------------------- Notifications anti-gaspi
	'MMIPRODUCTDLUO_SEC_NOTIF'=>array('type'=>'separator', 'enabled'=>1, 'tab'=>'ddm'),
	'MMIPRODUCTDLUO_ANTIGASPI_EMAIL_FROM'=>array('type'=>'string','enabled'=>1),
	'MMIPRODUCTDLUO_ANTIGASPI_EMAIL_TO'=>array('type'=>'string','enabled'=>1),
	'MMIPRODUCTDLUO_ANTIGASPI_EMAIL_SUBJECT'=>array('type'=>'string','enabled'=>1),
);
