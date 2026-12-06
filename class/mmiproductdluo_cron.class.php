<?php
/**
 * RM4044 — tâches planifiées natives Dolibarr (Outils > Tâches planifiées) du module.
 *
 * Remplace l'appel nocturne par curl de la route REST mmiproductdluoapi/lot_ddm_old_remove.
 * Contrat Dolibarr (cronjob::run_jobs) : constructeur ($db), retour 0 = succès, message dans $output.
 */
require_once DOL_DOCUMENT_ROOT.'/custom/mmiproductdluo/class/mmiproductdluo_stock.class.php';

class MMIProductDluo_Cron
{
	/** @var DoliDB */
	public $db;
	/** @var string résumé affiché dans la fiche de la tâche planifiée */
	public $output = '';
	/** @var string */
	public $error = '';

	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Sortie antigaspi de nuit : lots périmés sortis du stock, email récapitulatif (RM3998).
	 *
	 * @return int 0 si tout est sorti, -1 si au moins une sortie a échoué (tâche en erreur, visible)
	 */
	public function lotDdmOldRemove()
	{
		$list = MMIProductDluo_Stock::_instance()->lot_ddm_old_remove();
		$this->output = static::summary($list);
		if (!empty($list[2])) {
			$this->error = $this->output;
			return -1;
		}
		return 0;
	}

	/** Résumé d'une passe. PURE. */
	public static function summary($list)
	{
		$n = function ($k) use ($list) { return empty($list[$k]) ?0 :count($list[$k]); };
		return 'Sortie antigaspi : '.$n(0).' lot(s) sorti(s), '.$n(4).' sorti(s) en fin de vente dernière minute, '
			.$n(3).' en vente dernière minute, '.$n(1).' conservé(s) (stock réservé), '.$n(2).' erreur(s).';
	}
}
