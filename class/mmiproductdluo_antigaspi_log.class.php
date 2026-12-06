<?php
/**
 * RM3998 (F001) — trace de qui bloque ou débloque la sortie automatique d'un lot, et quand.
 *
 * Le blocage est l'extrafield de lot `antigaspi_autoremove_disabled`. Il change par deux chemins :
 * la bascule ajax (liste des lots, onglet stock du produit) et la fiche lot du cœur (édition des
 * extrafields). Les deux passent par un trigger de modification du lot avec `oldcopy` renseigné :
 * on compare l'ancien et le nouvel état, et on écrit un événement agenda sur le PRODUIT
 * (visible dans son onglet Événements) quand l'état a changé.
 */
require_once DOL_DOCUMENT_ROOT.'/comm/action/class/actioncomm.class.php';

class MMIProductDluo_AntigaspiLog
{
	const EXTRAKEY = 'antigaspi_autoremove_disabled';
	const CODE = 'AC_MMI_ANTIGASPI_LOCK';

	/**
	 * Nouvel état si le blocage a changé entre oldcopy et l'objet, sinon null. PURE.
	 *
	 * @param object $lot Productlot (avec ->oldcopy)
	 * @return int|null 1 bloqué, 0 débloqué, null inchangé ou ancien état inconnu
	 */
	public static function changed($lot)
	{
		if (empty($lot->oldcopy) || !is_object($lot->oldcopy))
			return null;
		$k = 'options_'.static::EXTRAKEY;
		if (!isset($lot->array_options) || !array_key_exists($k, $lot->array_options))
			return null;
		$old = !empty($lot->oldcopy->array_options[$k]) ?1 :0;
		$new = !empty($lot->array_options[$k]) ?1 :0;
		return $old === $new ?null :$new;
	}

	/** Libellé de l'événement (sert aussi à le retrouver). PURE. */
	public static function label($batch, $state)
	{
		return 'Lot '.$batch.' : sortie automatique '.($state ?'DÉSACTIVÉE (vente dernière minute jusqu\'à DDM+90 j)' :'réactivée');
	}

	/**
	 * Écrit l'événement agenda sur le produit du lot.
	 *
	 * @return int id de l'événement, <0 si erreur
	 */
	public static function record($db, $lot, $state, $user)
	{
		$ac = new ActionComm($db);
		$ac->type_code = 'AC_OTH_AUTO';
		$ac->code = static::CODE;
		$ac->label = static::label($lot->batch, $state);
		$ac->note_private = 'Lot '.$lot->batch.(!empty($lot->sellby) ?' — DDM '.dol_print_date($lot->sellby, 'day') :'')
			.' — '.($state ?'sortie automatique désactivée' :'sortie automatique réactivée').' par '.$user->login;
		$ac->datep = dol_now();
		$ac->percentage = -1;
		$ac->userownerid = $user->id;
		$ac->elementtype = 'product';
		$ac->fk_element = $lot->fk_product;
		$id = $ac->create($user);
		if ($id < 0)
			dol_syslog(__METHOD__.' '.$ac->error, LOG_WARNING);
		return $id;
	}

	/**
	 * Dernier blocage enregistré pour un lot : ['date' => 'JJ/MM/AAAA', 'login' => '…'] ou null.
	 */
	public static function last_block($db, $fk_product, $batch)
	{
		$sql = 'SELECT DATE_FORMAT(a.datep, "%d/%m/%Y") d, u.login, a.label'
			.' FROM '.MAIN_DB_PREFIX.'actioncomm a'
			.' LEFT JOIN '.MAIN_DB_PREFIX.'user u ON u.rowid = a.fk_user_author'
			.' WHERE a.code = "'.static::CODE.'" AND a.elementtype = "product" AND a.fk_element = '.((int) $fk_product)
			.' AND a.label LIKE "'.$db->escape('Lot '.$batch.' : ').'%"'
			.' ORDER BY a.datep DESC, a.id DESC LIMIT 1';
		$q = $db->query($sql);
		$o = $q ?$db->fetch_object($q) :null;
		// seul un blocage compte : si le dernier événement est un déblocage, rien à afficher
		if (!$o || strpos($o->label, 'DÉSACTIVÉE') === false)
			return null;
		return array('date' => $o->d, 'login' => $o->login);
	}
}
