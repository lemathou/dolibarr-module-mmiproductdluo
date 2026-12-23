<?php
/**
 * RM3998 — sortie antigaspi de nuit (MMIProductDluo_Stock::lot_ddm_old_remove).
 *
 * Ce qui est protégé :
 *   · un lot normal périmé (DDM + MMIPRODUCTDLUO_PERIME) est sorti ;
 *   · un lot bloqué (« ne pas sortir automatiquement ») reste en stock pendant la vente
 *     « dernière minute », jusqu'à DDM + MMIPRODUCTDLUO_PERIME_ALLONGE jours inclus ;
 *   · au-delà, il est sorti DANS TOUS LES CAS (arbitrage du 2026-12-06) ;
 *   · l'email range chaque lot dans sa rubrique et annonce la date de sortie des lots bloqués.
 *
 * Unitaire (règle + email, sans base) puis intégration sur la base de dev, dans une
 * transaction ANNULÉE à la fin : aucune donnée ne reste. Aucun email envoyé.
 *
 * Lancer : php7.4 htdocs/custom/mmiproductdluo/test/antigaspi_sortie_test.php — NE PAS lancer en prod.
 */
if (php_sapi_name() !== 'cli') { exit(1); }
define('NOREQUIREMENU', 1); define('NOREQUIREHTML', 1); define('NOCSRFCHECK', 1);
$racine = realpath(__DIR__.'/../../..');
$_SERVER['DOCUMENT_ROOT'] = $racine;
chdir($racine);
require_once $racine.'/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/stock/class/productlot.class.php';
dol_include_once('/custom/mmiproductdluo/class/mmiproductdluo_stock.class.php');

global $db, $conf, $user;

$fails = 0;
function check($label, $cond, $detail = '')
{
	global $fails;
	echo ($cond ? 'ok   ' : 'FAIL ').$label.(!$cond && $detail !== '' ? ' — '.$detail : '')."\n";
	if (!$cond) $fails++;
}

// ── 1. Règle (pure) ──────────────────────────────────────────────────────────
check('lot normal à +70 j : sorti', MMIProductDluo_Stock::old_lot_action(70, 0, 90) === 'remove');
check('lot normal à +200 j : sorti', MMIProductDluo_Stock::old_lot_action(200, 0, 90) === 'remove');
check('lot bloqué à +70 j : gardé (vente dernière minute)', MMIProductDluo_Stock::old_lot_action(70, 1, 90) === 'keep_dm');
check('lot bloqué à +90 j : gardé (borne incluse, comme la vente)', MMIProductDluo_Stock::old_lot_action(90, 1, 90) === 'keep_dm');
check('lot bloqué à +91 j : sorti', MMIProductDluo_Stock::old_lot_action(91, 1, 90) === 'remove_allonge');
check('lot bloqué à +400 j : sorti', MMIProductDluo_Stock::old_lot_action(400, '1', 90) === 'remove_allonge');

// ── 2. Email (pur) ───────────────────────────────────────────────────────────
$vide = array(0=>[], 1=>[], 2=>[], 3=>[], 4=>[]);
list($s, $b) = MMIProductDluo_Stock::build_mail($vide, '06/12');
check('rien à faire : sujet « aucune sortie »', $s === 'ANTI-GASPI 06/12 : aucune sortie', $s);
check('rien à faire : toutes les rubriques disent « aucun »', substr_count($b, '— aucun') === 4, $b);

$l = $vide;
$l[0][] = array('info'=>'A - lot 1', 'qty'=>3, 'detail'=>'quantité sortie 3');
$l[4][] = array('info'=>'B - lot 2', 'qty'=>2, 'detail'=>'quantité sortie 2');
$l[3][] = array('info'=>'C - lot 3', 'qty'=>7, 'detail'=>'7 en stock, sortie automatique le 31/12/2026');
$l[2][] = array('info'=>'D - lot 4', 'qty'=>1, 'detail'=>'ÉCHEC de la sortie de 1');
list($s, $b) = MMIProductDluo_Stock::build_mail($l, '06/12', 'ANTI-GASPI');
check('sujet : erreurs, sorties et dernière minute comptées', $s === 'ANTI-GASPI 06/12 : 1 erreur(s) · 2 lot(s) sorti(s) · 1 lot(s) en vente dernière minute', $s);
check('les erreurs viennent en tête', strpos($b, 'ERREURS') === 0, $b);
check('lots bloqués sortis à la borne : rubrique dédiée', strpos($b, "fin de vente dernière minute) — 1 lot(s), 2 unité(s)\r\n- B - lot 2") !== false, $b);
check('lots en dernière minute : date de sortie annoncée', strpos($b, 'C - lot 3 : 7 en stock, sortie automatique le 31/12/2026') !== false, $b);

// ── 2 bis. Détection d'un changement de blocage (pure) ───────────────────────
dol_include_once('/custom/mmiproductdluo/class/mmiproductdluo_antigaspi_log.class.php');
$mk = function ($old, $new, $withold = true) {
	$o = new stdClass(); $o->array_options = array('options_antigaspi_autoremove_disabled' => $new);
	if ($withold) { $o->oldcopy = new stdClass(); $o->oldcopy->array_options = array('options_antigaspi_autoremove_disabled' => $old); }
	return $o;
};
check('blocage : 0 → 1 détecté', MMIProductDluo_AntigaspiLog::changed($mk(0, 1)) === 1);
check('déblocage : 1 → 0 détecté', MMIProductDluo_AntigaspiLog::changed($mk(1, 0)) === 0);
check('vide → 0 : pas de changement', MMIProductDluo_AntigaspiLog::changed($mk(null, '0')) === null);
check('1 → 1 : pas de changement', MMIProductDluo_AntigaspiLog::changed($mk('1', 1)) === null);
check('sans état d\'avant : rien n\'est tracé', MMIProductDluo_AntigaspiLog::changed($mk(0, 1, false)) === null);

// ── 3. Intégration (base de dev, transaction annulée) ────────────────────────
$conf->global->MAIN_DISABLE_ALL_MAILS = 1;
$conf->global->MMIPRESTASYNC_SYNC = 0;
$conf->global->MMIPRODUCT_STOCK_NEGATIVE_ALERT = 0;
$conf->global->MMIPRODUCTDLUO_PERIME = 59;
$conf->global->MMIPRODUCTDLUO_PERIME_ALLONGE = 90;

if (empty($user) || empty($user->id)) {
	$user = new User($db);
	$o = $db->fetch_object($db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'user WHERE admin=1 AND statut=1 ORDER BY rowid LIMIT 1'));
	$user->fetch($o->rowid);
	$user->getrights();
}
$wh = (int) $db->fetch_object($db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'entrepot WHERE statut=1 ORDER BY rowid LIMIT 1'))->rowid;

$db->begin();

$p = new Product($db);
$p->ref = 'RM3998T'.dol_print_date(dol_now(), '%H%M%S');
$p->label = 'Test RM3998 antigaspi';
$p->type = 0; $p->status = 1; $p->status_buy = 1; $p->status_batch = 1;
$pid = $p->create($user);
check('produit à lots créé', $pid > 0, $p->error);

/** Entrée de stock d'un lot, DDM à $days jours dans le passé, bloqué ou non. */
function lot_in($pid, $wh, $batch, $days, $qty, $blocked)
{
	global $db, $user;
	$m = new MouvementStock($db);
	$r = $m->_create($user, $pid, $wh, $qty, 0, 1, 'Test RM3998', '', '', '', dol_now() - $days * 86400, $batch);
	if ($r <= 0) { echo 'mouvement KO : '.$m->error."\n"; return false; }
	if ($blocked) {
		$lot = new Productlot($db);
		$lot->fetch(0, $pid, $batch);
		$lot->array_options['options_antigaspi_autoremove_disabled'] = 1;
		$lot->insertExtraFields();
	}
	return true;
}
function lot_qty($pid, $batch)
{
	global $db;
	$o = $db->fetch_object($db->query('SELECT SUM(pb.qty) q FROM '.MAIN_DB_PREFIX.'product_batch pb JOIN '.MAIN_DB_PREFIX.'product_stock s ON s.rowid=pb.fk_product_stock WHERE s.fk_product='.((int) $pid)." AND pb.batch='".$db->escape($batch)."'"));
	return (float) $o->q;
}

lot_in($pid, $wh, 'RM3998-NORMAL70', 70, 5, 0);
lot_in($pid, $wh, 'RM3998-BLOQ70', 70, 4, 1);
lot_in($pid, $wh, 'RM3998-BLOQ90', 90, 3, 1);
lot_in($pid, $wh, 'RM3998-BLOQ95', 95, 2, 1);
lot_in($pid, $wh, 'RM3998-FRAIS', -30, 6, 0);
lot_in($pid, $wh, 'RM3998-TRACE', 70, 2, 0);

/** Bascule le blocage comme la bascule ajax : oldcopy puis update() (trigger PRODUCTLOT_MODIFY). */
function set_block($pid, $batch, $state)
{
	global $db, $user;
	$lot = new Productlot($db);
	$lot->fetch(0, $pid, $batch);
	$lot->oldcopy = dol_clone($lot, 2);
	$lot->array_options['options_antigaspi_autoremove_disabled'] = $state;
	return $lot->update($user);
}
function trace_events($pid)
{
	global $db;
	$r = array();
	$q = $db->query('SELECT a.label, a.fk_user_author FROM '.MAIN_DB_PREFIX."actioncomm a WHERE a.code='AC_MMI_ANTIGASPI_LOCK' AND a.elementtype='product' AND a.fk_element=".((int) $pid).' ORDER BY a.id');
	while ($o = $db->fetch_object($q)) $r[] = $o;
	return $r;
}
check('blocage par update() : enregistré', set_block($pid, 'RM3998-TRACE', 1) > 0);
$ev = trace_events($pid);
check('blocage : un événement agenda sur le produit', count($ev) === 1 && strpos($ev[0]->label, 'Lot RM3998-TRACE : sortie automatique DÉSACTIVÉE') === 0, json_encode($ev));
check('blocage : auteur = utilisateur qui bloque', $ev && (int) $ev[0]->fk_user_author === (int) $user->id, json_encode($ev));
set_block($pid, 'RM3998-TRACE', 1);
check('nouvel enregistrement sans changement : pas de nouvel événement', count(trace_events($pid)) === 1);


// Le singleton (MMI_Delayed) ouvre sa propre connexion : on lui donne celle du test pour
// qu'il voie la transaction en cours (et que tout soit annulé avec elle).
$stock = MMIProductDluo_Stock::_instance();
Closure::bind(function ($db) { $this->db = $db; }, $stock, get_class($stock))($db);
$list = $stock->lot_ddm_old_remove($pid, false);
$infos = function ($k) use ($list) { return implode(' | ', array_column($list[$k], 'info')); };

check('lot normal à +70 j : sorti', lot_qty($pid, 'RM3998-NORMAL70') == 0 && strpos($infos(0), 'RM3998-NORMAL70') !== false, $infos(0));
check('lot bloqué à +70 j : toujours en stock, en dernière minute', lot_qty($pid, 'RM3998-BLOQ70') == 4 && strpos($infos(3), 'RM3998-BLOQ70') !== false, $infos(3));
check('lot bloqué à +90 j : toujours en stock', lot_qty($pid, 'RM3998-BLOQ90') == 3 && strpos($infos(3), 'RM3998-BLOQ90') !== false, $infos(3));
check('lot bloqué à +95 j : sorti malgré le blocage', lot_qty($pid, 'RM3998-BLOQ95') == 0 && strpos($infos(4), 'RM3998-BLOQ95') !== false, $infos(4));
check('lot frais : ni sorti ni listé', lot_qty($pid, 'RM3998-FRAIS') == 6 && strpos(json_encode($list), 'RM3998-FRAIS') === false);
check('aucune erreur de sortie', count($list[2]) === 0, json_encode($list[2]));

$o = $db->fetch_object($db->query('SELECT label FROM '.MAIN_DB_PREFIX.'stock_mouvement WHERE fk_product='.$pid." AND batch='RM3998-BLOQ95' AND value<0"));
check('mouvement du lot bloqué : libellé explicite', $o && strpos($o->label, 'fin de vente dernière minute') !== false, $o ? $o->label : 'aucun mouvement');

$bloq70 = array_values(array_filter($list[3], function ($r) { return strpos($r['info'], 'RM3998-BLOQ70') !== false; }));
$attendu = dol_print_date(dol_now() + 21 * 86400, '%d/%m/%Y');
check('lot bloqué à +70 j : sortie annoncée dans 21 jours ('.$attendu.')', $bloq70 && strpos($bloq70[0]['detail'], $attendu) !== false, $bloq70 ? $bloq70[0]['detail'] : '');
$trace = array_values(array_filter($list[3], function ($r) { return strpos($r['info'], 'RM3998-TRACE') !== false; }));
$jour = dol_print_date(dol_now(), '%d/%m/%Y');
check('email : lot tracé « bloqué le '.$jour.' par '.$user->login.' »', $trace && strpos($trace[0]['detail'], 'bloqué le '.$jour.' par '.$user->login) !== false, $trace ? $trace[0]['detail'] : 'lot absent');
check('email : lot bloqué sans trace → pas de « bloqué le »', $bloq70 && strpos($bloq70[0]['detail'], 'bloqué le') === false, $bloq70 ? $bloq70[0]['detail'] : '');
set_block($pid, 'RM3998-TRACE', 0);
$ev = trace_events($pid);
check('déblocage : second événement « réactivée »', count($ev) === 2 && strpos($ev[1]->label, 'réactivée') !== false, json_encode($ev));
check('après déblocage : plus de « bloqué le »', MMIProductDluo_Stock::blocked_by($db, $pid, 'RM3998-TRACE') === '');

$db->rollback();

echo ($fails ? $fails.' échec(s)' : 'tout est OK')."\n";
exit($fails ? 1 : 0);
