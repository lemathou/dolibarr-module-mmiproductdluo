<?php

dol_include_once('custom/mmicommon/class/mmi_delayed.class.php');
// @todo if conf active mmiprestasync
dol_include_once('/custom/mmiprestasync/class/mmi_prestasync.class.php');
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/productbatch.class.php';

/**
 * Décale l'execution à la mort de l'objet => à la fin du script puisque singleton
 */
class MMIProductDluo_Stock extends MMI_Delayed_1_0
{

// CLASS

/**
 * @var MMIProductDluo_Stock $_instance
 */
protected static $_instance;

// OBJECT

public function execute_value($value)
{
	$this->stock_calculate($value);
}

/**
 * RM3998 — que faire d'un lot périmé en stock (DDM dépassée de plus de MMIPRODUCTDLUO_PERIME jours).
 *
 *  · lot normal                                  → sortie de stock ;
 *  · lot bloqué (antigaspi_autoremove_disabled)  → en vente « dernière minute » jusqu'à
 *    DDM + MMIPRODUCTDLUO_PERIME_ALLONGE jours inclus (même borne que la vente : LotPicker,
 *    J_PERIME_ALLONGE en boutique), puis sortie de stock DANS TOUS LES CAS.
 *
 * PURE : aucun accès base.
 *
 * @param int $days_past  jours écoulés depuis la DDM (positif = dépassée)
 * @param int $blocked    1 si la sortie automatique est désactivée sur le lot
 * @param int $allonge    borne de la vente « dernière minute » (90 par défaut)
 * @return string 'remove' | 'remove_allonge' | 'keep_dm'
 */
public static function old_lot_action($days_past, $blocked, $allonge)
{
	if (empty($blocked))
		return 'remove';
	return ((int) $days_past > (int) $allonge) ?'remove_allonge' :'keep_dm';
}

/**
 * RM3998 (F001) — « , bloqué le JJ/MM/AAAA par login » si le blocage du lot a été tracé, sinon ''.
 */
public static function blocked_by($db, $fk_product, $batch)
{
	require_once DOL_DOCUMENT_ROOT.'/custom/mmiproductdluo/class/mmiproductdluo_antigaspi_log.class.php';
	$b = MMIProductDluo_AntigaspiLog::last_block($db, $fk_product, $batch);
	return $b ?', bloqué le '.$b['date'].' par '.$b['login'] :'';
}

/**
 * RM3998 — sujet et corps de l'email quotidien. PURE.
 *
 * @param array  $list   rubriques remplies par lot_ddm_old_remove()
 * @param string $date   date affichée (JJ/MM)
 * @param string $prefix préfixe du sujet (MMIPRODUCTDLUO_ANTIGASPI_EMAIL_SUBJECT)
 * @return array [sujet, corps]
 */
public static function build_mail($list, $date, $prefix = 'ANTI-GASPI')
{
	$n = function ($k) use ($list) { return empty($list[$k]) ?0 :count($list[$k]); };
	$qty = function ($k) use ($list) { $t = 0; foreach (empty($list[$k]) ?[] :$list[$k] as $r) $t += $r['qty']; return $t; };
	$line = function ($r) { return '- '.$r['info'].(isset($r['detail']) ?' : '.$r['detail'] :''); };

	$parts = [];
	if ($n(2))
		$parts[] = $n(2).' erreur(s)';
	$parts[] = $n(0) + $n(4) ?($n(0) + $n(4)).' lot(s) sorti(s)' :'aucune sortie';
	if ($n(3))
		$parts[] = $n(3).' lot(s) en vente dernière minute';
	$subject = $prefix.' '.$date.' : '.implode(' · ', $parts);

	$body = '';
	if ($n(2))
		$body .= 'ERREURS DE SORTIE — '.$n(2)." lot(s), à traiter à la main :\r\n".implode("\r\n", array_map($line, $list[2]))."\r\n\r\n";
	$body .= 'SORTIS CETTE NUIT (DDM dépassée) — '.($n(0) ?$n(0).' lot(s), '.$qty(0).' unité(s)' :'aucun')."\r\n";
	if ($n(0))
		$body .= implode("\r\n", array_map($line, $list[0]))."\r\n";
	$body .= "\r\n".'SORTIS CETTE NUIT (lots bloqués arrivés en fin de vente dernière minute) — '.($n(4) ?$n(4).' lot(s), '.$qty(4).' unité(s)' :'aucun')."\r\n";
	if ($n(4))
		$body .= implode("\r\n", array_map($line, $list[4]))."\r\n";
	$body .= "\r\n".'EN VENTE DERNIÈRE MINUTE (lots bloqués, sortis automatiquement à la date indiquée) — '.($n(3) ?$n(3).' lot(s), '.$qty(3).' unité(s)' :'aucun')."\r\n";
	if ($n(3))
		$body .= implode("\r\n", array_map($line, $list[3]))."\r\n";
	$body .= "\r\n".'CONSERVÉS (stock réservé par une commande non expédiée) — '.($n(1) ?$n(1).' lot(s)' :'aucun')."\r\n";
	if ($n(1))
		$body .= implode("\r\n", array_map($line, $list[1]))."\r\n";

	return [$subject, $body];
}

/**
 * Sortie de stock des lots périmés (cron de nuit, API lot_ddm_old_remove) et email récapitulatif.
 *
 * @param int  $fk_product  0 = tous les produits ; sinon restreint à ce produit (tests)
 * @param bool $send        false = pas d'email (tests)
 * @return array rubriques : 0 sortis, 1 réservés, 2 erreurs, 3 en vente dernière minute, 4 sortis à la borne allongée
 */
public function lot_ddm_old_remove($fk_product = 0, $send = true)
{
	global $conf, $user, $langs;

	$langs->loadLangs(array("admin", "mmiproductdluo@mmiproductdluo"));

	$datediff = !empty($conf->global->MMIPRODUCTDLUO_PERIME) ?(int) $conf->global->MMIPRODUCTDLUO_PERIME :60;
	$allonge = !empty($conf->global->MMIPRODUCTDLUO_PERIME_ALLONGE) ?(int) $conf->global->MMIPRODUCTDLUO_PERIME_ALLONGE :90;
	$email_from = getDolGlobalString('MMIPRODUCTDLUO_ANTIGASPI_EMAIL_FROM');
	$email_to = getDolGlobalString('MMIPRODUCTDLUO_ANTIGASPI_EMAIL_TO');
	$email_subject = getDolGlobalString('MMIPRODUCTDLUO_ANTIGASPI_EMAIL_SUBJECT', 'ANTI-GASPI');

	$list = [0=>[], 1=>[], 2=>[], 3=>[], 4=>[]];

	$reserved = [];

	// Lots avec du stock et DDM dépassée depuis MMIPRODUCTDLUO_PERIME jours
	$sql = 'SELECT p.ref, pl.fk_product, pl.batch, pl.eatby, IF(pl.eatby, UNIX_TIMESTAMP(pl.eatby), "") AS eatby_ts, pl.sellby, IF(pl.sellby, UNIX_TIMESTAMP(pl.sellby), "") AS sellby_ts, pb.fk_product_stock, s.fk_entrepot, pb.qty, -DATEDIFF(pl.`sellby`, NOW()) AS `days_past`, DATE_FORMAT(pl.`sellby`, "%d/%m/%Y") AS `ddm`, DATE_FORMAT(DATE_ADD(pl.`sellby`, INTERVAL '.($allonge + 1).' DAY), "%d/%m/%Y") AS `dm_until`, p.pmp, p.cost_price, pl2.antigaspi_autoremove_disabled
		FROM `'.MAIN_DB_PREFIX.'product_lot` pl
		LEFT JOIN `'.MAIN_DB_PREFIX.'product_lot_extrafields` pl2 ON pl2.fk_object=pl.rowid
		INNER JOIN `'.MAIN_DB_PREFIX.'product` p ON p.rowid=pl.fk_product
		INNER JOIN `'.MAIN_DB_PREFIX.'product_stock` s ON s.fk_product=pl.fk_product
		INNER JOIN `'.MAIN_DB_PREFIX.'product_batch` pb ON pb.fk_product_stock=s.rowid AND pb.batch=pl.batch
		WHERE DATEDIFF(pl.`sellby`, NOW()) < -'.$datediff.' AND pb.qty>0'
		.($fk_product > 0 ?' AND pl.fk_product='.((int) $fk_product) :'').'
		ORDER BY pl.fk_product, pl.batch, s.rowid';
	$q = $this->db->query($sql);
	foreach($q as $r) {
		if (!$r['ref'] || substr($r['ref'], 0, 5)=='TEST-' || substr($r['batch'], 0, 5)=='TEST-')
			continue;

		$product = new Product($this->db);
		$product->fetch($r['fk_product']);
		$info = $product->ref.' - '.$product->label.' - lot '.$r['batch'].' - DDM '.$r['ddm'].' (+'.$r['days_past'].' j)';

		$action = static::old_lot_action($r['days_past'], $r['antigaspi_autoremove_disabled'], $allonge);

		// Lot bloqué encore dans sa période de vente « dernière minute »
		if ($action == 'keep_dm') {
			$list[3][] = ['info'=>$info, 'qty'=>$r['qty'], 'detail'=>$r['qty'].' en stock, sortie automatique le '.$r['dm_until'].static::blocked_by($this->db, $r['fk_product'], $r['batch'])];
			continue;
		}

		// Stock réservé en dehors des kits (commandes non expédiées) : on ne le sort pas
		if (!isset($reserved[$r['fk_product']]))
			$reserved[$r['fk_product']] = $this->reserved_qty($r['fk_product'], 'outkit_only');
		$sens = 1;
		if ($reserved[$r['fk_product']] >= $r['qty']) {
			$list[1][] = ['info'=>$info, 'qty'=>$r['qty'], 'detail'=>'quantité réservée '.$r['qty']];
			$reserved[$r['fk_product']] -= $r['qty'];
			continue;
		}
		elseif ($reserved[$r['fk_product']]) {
			$list[1][] = ['info'=>$info, 'qty'=>$reserved[$r['fk_product']], 'detail'=>'quantité réservée '.$reserved[$r['fk_product']]];
			$qte = $r['qty'] - $reserved[$r['fk_product']];
			$reserved[$r['fk_product']] = 0;
		}
		else {
			$qte = $r['qty'];
		}

		// PMP si on l'a, prix de revient sinon
		$price = !empty($r['pmp']) ?$r['pmp'] :$r['cost_price'];

		$res = $product->correct_stock_batch(
			$user,
			$r['fk_entrepot'],
			$qte,
			$sens,
			$action == 'remove_allonge' ?'Sortie Antigaspi fin de vente dernière minute (DDM+'.$allonge.' j)' :'Sortie Antigaspi RAZ pour panier',
			$price,
			$r['eatby_ts'], // dlc
			$r['sellby_ts'], // dluo
			$r['batch'],
			'' // $inventorycode
		);

		$list[$res > 0 ?($action == 'remove_allonge' ?4 :0) :2][] = ['info'=>$info, 'qty'=>$qte, 'detail'=>($res > 0 ?'quantité sortie ' :'ÉCHEC de la sortie de ').$qte];
	}

	if ($send && $email_to && $email_from) {
		list($subject, $body) = static::build_mail($list, dol_print_date(dol_now(), '%d/%m'), $email_subject);
		mail($email_to,
			'=?utf-8?B?'.base64_encode($subject).'?=',
			$body,
			'From: '.$email_from."\n".'Content-Type: text/plain; charset=UTF-8'."\n");
	}

	return $list;
}

public function stock_calculate($fk_product)
{
	global $conf, $user;
	
	//die();

	$datediff = !empty($conf->global->MMIPRODUCTDLUO_ANTIGASPI) ?$conf->global->MMIPRODUCTDLUO_ANTIGASPI :2;
	//var_dump($datediff); die();
	//trigger_error((string)$datediff);

	// Emplacements de stock
	$sql = 'SELECT p.fk_default_warehouse, s.rowid, s.fk_entrepot
		FROM `'.MAIN_DB_PREFIX.'product` p
		LEFT JOIN `'.MAIN_DB_PREFIX.'product_stock` s ON s.fk_product=p.rowid
		WHERE p.rowid='.$fk_product;
	//echo '<pre>'.$sql.'</pre>';
	$q = $this->db->query($sql);
	foreach($q as $row) {
		//var_dump($row);
		// @todo choper le premier emplacement de stock qui vient !
		if (empty($fk_product_stock)) {
			$fk_product_stock = $row['rowid'];
		}
		// @todo choper le bon entrepot, regarder le stock ce sera mieux
		if (empty($fk_entrepot)) {
			if (!empty($row['fk_default_warehouse'])) {
				$fk_entrepot = $row['fk_default_warehouse'];
				break;
			}
			elseif (!empty($row['fk_entrepot'])) {
				$fk_entrepot = $row['fk_entrepot'];
				break;
			}
		}
	}
	if (empty($fk_entrepot))
		$fk_entrepot = 1;
	//trigger_error($fk_entrepot);

	// sync associated product_stock after update
	if (!empty($fk_product_stock) && class_exists('mmi_prestasync'))
		mmi_prestasync::ws_trigger('stock', 'product_stock', 'osync', $fk_product_stock);

	// On calcule le stock : composants à lots => stock DDM non courte ;
	// composants sans lot (non-DDM) => repli sur le stock physique product_stock.reel (RM2407).
	// L'ancienne requête faisait des INNER JOIN sur product_batch/product_lot : tout composant
	// sans lot était invisible au min (stock box surévalué, voire non recalculé si aucun lot).
	$sql = 'SELECT p.rowid, pc.qty, COALESCE(bt.qte_valid, st.reel_tot, 0) as qte, COALESCE(st.reel_tot, 0) as qte_tot
		FROM `'.MAIN_DB_PREFIX.'product_association` pc
		INNER JOIN `'.MAIN_DB_PREFIX.'product` p ON p.rowid=pc.fk_product_fils
		LEFT JOIN (
			SELECT s.fk_product, SUM(s.reel) as reel_tot
			FROM `'.MAIN_DB_PREFIX.'product_stock` s
			GROUP BY s.fk_product
		) st ON st.fk_product=p.rowid
		LEFT JOIN (
			SELECT s.fk_product, SUM(IF((DATEDIFF(l.sellby, NOW()) >= '.$datediff.' OR pp2.kit_ddm_any=1) AND b.qty IS NOT NULL, b.qty, 0)) as qte_valid
			FROM `'.MAIN_DB_PREFIX.'product_stock` s
			INNER JOIN `'.MAIN_DB_PREFIX.'product_batch` b ON b.fk_product_stock=s.rowid
			INNER JOIN `'.MAIN_DB_PREFIX.'product_lot` l ON l.fk_product=s.fk_product AND l.batch=b.batch
			LEFT JOIN `'.MAIN_DB_PREFIX.'product_extrafields` pp2 ON pp2.fk_object='.$fk_product.'
			GROUP BY s.fk_product
		) bt ON bt.fk_product=p.rowid
		WHERE pc.fk_product_pere='.$fk_product.'
			AND pc.qty>0
		GROUP BY p.rowid';
	// DATEDIFF(b.sellby, NOW()) as `datediff`, b.sellby, b.batch
	//echo '<pre>'.$sql.'</pre>'; die();
	//trigger_error($sql);

	$q = $this->db->query($sql);
	$qte = NULL;

	// Le plus petit
	foreach($q as $row) {
		//var_dump($row);
		//trigger_error($row);
		// Prise en compte du stock réservé (commandes en cours) par produit
		$qte_reserved = $this->reserved_qty($row['rowid']);
		$qte_new = floor(($row['qte']-$qte_reserved)/$row['qty']);
		//$row['qte_tot'];
		if (is_null($qte) || $qte_new<$qte)
			$qte = max(0, $qte_new);
	}

	// On n'a pas a prendre en compte les encours de kit car on a systématiquement les élements qui le composent dans les commandes.

	$product = new Product($this->db);
	$product->fetch($fk_product);
	
	// Pas de mouvement si pas de changement
	if (!is_null($qte) && $product->stock_reel != $qte) {
		$sens = $qte-$product->stock_reel > 0 ?0 :1;
		$qte = $product->stock_reel-$qte > 0 ?$product->stock_reel-$qte :$qte-$product->stock_reel;
		//trigger_error($qte);

		if ($qte > 0)
			$res = $product->correct_stock(
				$user,
				$fk_entrepot,
				$qte,
				$sens,
				'Recalcul kit/panier depuis composant',
				0,
				date('YmdHis'),
				'',
				NULL,
				1);
	}

	return true;
}

/**
 * @todo prendre en compte les différents types de paramétrages de calcul de stock théorique
 * On ne compte que ce qui a été ajouté via un kit, le reste étant
 */
public function reserved_qty($fk_product, $kit_check='inkit_only')
{
	global $conf;

	$datediff = !empty($conf->global->MMIPRODUCTDLUO_ANTIGASPI) ?$conf->global->MMIPRODUCTDLUO_ANTIGASPI :2;

	$qty = 0;

	if ($kit_check) {
		// Check si on a du stock DDM antigaspi, dans ce cas les commandes hors kit se font uniquement sur de l'antigaspi et on n'a que les encours kit à prendre en considération pour le calcul de l'encours
		$sql = 'SELECT 1
			FROM `'.MAIN_DB_PREFIX.'product_stock` s
			INNER JOIN `'.MAIN_DB_PREFIX.'product_batch` b ON b.fk_product_stock=s.rowid
			INNER JOIN `'.MAIN_DB_PREFIX.'product_lot` l ON l.fk_product=s.fk_product AND l.batch=b.batch
			WHERE s.fk_product='.$fk_product.'
				AND b.qty > 0 AND DATEDIFF(l.sellby, NOW()) < '.$datediff.'
			LIMIT 1';
		$q = $this->db->query($sql);
		
		$isddm = $q->num_rows>0;
	}
	else {
		$isddm = false;
	}

	// Commandes en cours
	// c.fk_statut IN (0, 1, 2) => brouillons, validés, envoi en cours
	// st.statut >= 1 => Statut presta qui renvoie une commande valide
	$sql = 'SELECT COUNT(DISTINCT c.fk_soc) as nb_customers, COUNT(DISTINCT c.rowid) as nb, COUNT(cd.rowid) as nb_rows, SUM(cd.qty) as qty
		FROM '.MAIN_DB_PREFIX.'commandedet as cd
		INNER JOIN '.MAIN_DB_PREFIX.'commande as c ON c.rowid = cd.fk_commande
		LEFT JOIN '.MAIN_DB_PREFIX.'commandedet_extrafields as cd2 ON cd2.fk_object = cd.rowid
		WHERE cd.fk_product = '.$fk_product.'
			AND c.fk_statut IN (1, 2)'
			.($isddm && $kit_check=='inkit_only' ?' AND cd2.fk_parent_pack IS NOT NULL' :'')
			.($isddm && $kit_check=='outkit_only' ?' AND cd2.fk_parent_pack IS NULL' :'');
	/*
		LEFT JOIN '.MAIN_DB_PREFIX.'commande_extrafields c2 ON c2.fk_object=c.rowid
		LEFT JOIN '.MAIN_DB_PREFIX.'ps_order_state st ON st.id_order_state=c2.p_state
			AND (c.fk_statut in (1, 2) OR (c.fk_statut=0 AND st.statut >= 1))';
	*/
	//trigger_error($sql);
	$q = $this->db->query($sql);
	foreach($q as $row) {
		//trigger_error($row);
		$qty += $row['qty'] ?: 0;
	}

	// Expéditions effectuées sur les commandes en cours
	// e.fk_statut IN (1, 2) => validated et closed
	$sql = 'SELECT COUNT(DISTINCT e.fk_soc) as nb_customers, COUNT(DISTINCT e.rowid) as nb, COUNT(ed.rowid) as nb_rows, SUM(ed.qty) as qty
		FROM '.MAIN_DB_PREFIX.'expeditiondet as ed
		INNER JOIN '.MAIN_DB_PREFIX.'commandedet as cd ON cd.rowid=ed.fk_origin_line
		LEFT JOIN '.MAIN_DB_PREFIX.'commandedet_extrafields as cd2 ON cd2.fk_object = cd.rowid
		INNER JOIN '.MAIN_DB_PREFIX.'commande as c ON c.rowid = cd.fk_commande
		INNER JOIN '.MAIN_DB_PREFIX.'expedition as e ON e.rowid = ed.fk_expedition
		WHERE cd.fk_product = '.$fk_product.'
			AND c.fk_statut IN (1, 2)
			AND e.fk_statut IN (1, 2)'
			.($isddm && $kit_check=='inkit_only' ?' AND cd2.fk_parent_pack IS NOT NULL' :'')
			.($isddm && $kit_check=='outkit_only' ?' AND cd2.fk_parent_pack IS NULL' :'');
	//trigger_error($sql);
	$q = $this->db->query($sql);
	foreach($q as $row) {
		//trigger_error($row);
		$qty -= $row['qty'] ?: 0;
	}

	//var_dump($row);

	return $qty;
}

}

MMIProductDluo_Stock::__init();
