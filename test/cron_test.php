<?php
/**
 * RM4044 — la sortie antigaspi tourne comme tâche planifiée native Dolibarr.
 * La tâche est créée telle que déclarée par le descripteur du module, puis lancée par le moteur
 * (Cronjob::run_jobs), comme cron_run_jobs.php le fera en prod. Transaction ANNULÉE, aucun email.
 * Lancer : php7.4 htdocs/custom/mmiproductdluo/test/cron_test.php — NE PAS lancer en prod.
 */
if (php_sapi_name() !== "cli") { exit(1); }
define("NOREQUIREMENU", 1); define("NOREQUIREHTML", 1); define("NOCSRFCHECK", 1);
$racine = realpath(__DIR__."/../../.."); $_SERVER["DOCUMENT_ROOT"] = $racine; chdir($racine);
require_once $racine."/master.inc.php";
global $db, $conf, $user;
$fails = 0;
function check($label, $cond, $detail = "") { global $fails; echo ($cond ? "ok   " : "FAIL ").$label.(!$cond && $detail !== "" ? " — ".$detail : "")."\n"; if (!$cond) $fails++; }
if (empty($user) || empty($user->id)) { $user = new User($db); $o = $db->fetch_object($db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."user WHERE admin=1 AND statut=1 ORDER BY rowid LIMIT 1")); $user->fetch($o->rowid); $user->getrights(); }
$conf->global->MAIN_DISABLE_ALL_MAILS = 1; $conf->global->MMIPRESTASYNC_SYNC = 0;
/** Crée la tâche planifiée telle que déclarée par le descripteur, puis la lance par le moteur Dolibarr. */
function run_declared_job($modclass, $modfile, $label, $params = null)
{
	global $db, $user;
	require_once DOL_DOCUMENT_ROOT.'/cron/class/cronjob.class.php';
	require_once $modfile;
	$mod = new $modclass($db);
	$decl = null;
	foreach ($mod->cronjobs as $c) if ($c['label'] === $label) $decl = $c;
	if (!$decl) return array('error' => 'tâche '.$label.' non déclarée dans '.$modclass);
	$job = new Cronjob($db);
	$job->label = $decl['label'].' (test '.mt_rand().')'; $job->jobtype = $decl['jobtype'];
	$job->classesname = $decl['class']; $job->objectname = $decl['objectname'];
	$job->methodename = $decl['method']; $job->params = $params === null ? $decl['parameters'] : $params;
	$job->frequency = $decl['frequency']; $job->unitfrequency = $decl['unitfrequency'];
	$job->datestart = dol_now(); $job->status = 1; $job->module_name = strtolower(preg_replace('/^mod/', '', $modclass));
	$job->entity = 1; $job->priority = 50; $job->test = '1';
	$job->datenextrun = dol_now();
	if ($job->create($user) <= 0) return array('error' => 'create: '.$job->error.' '.implode(', ', $job->errors));
	$job->run_jobs($user->login);
	return array('result' => (int) $job->lastresult, 'output' => (string) $job->lastoutput, 'decl' => $decl);
}
require_once DOL_DOCUMENT_ROOT.'/custom/mmiproductdluo/class/mmiproductdluo_cron.class.php';

// Résumé (pur)
$s = MMIProductDluo_Cron::summary(array(0=>array(1,2), 1=>array(), 2=>array(), 3=>array(1), 4=>array(1)));
check('résumé : compte chaque rubrique', $s === 'Sortie antigaspi : 2 lot(s) sorti(s), 1 sorti(s) en fin de vente dernière minute, 1 en vente dernière minute, 0 conservé(s) (stock réservé), 0 erreur(s).', $s);

$conf->global->MMIPRODUCTDLUO_ANTIGASPI_EMAIL_TO = '';   // jamais d'email depuis un test
$db->begin();
// Le singleton ouvre sa propre connexion : on lui donne celle de la transaction
$stock = MMIProductDluo_Stock::_instance();
Closure::bind(function ($db) { $this->db = $db; }, $stock, get_class($stock))($db);

$r = run_declared_job('modMMIProductDluo', DOL_DOCUMENT_ROOT.'/custom/mmiproductdluo/core/modules/modMMIProductDluo.class.php', 'MMIProductDluoLotDdmOldRemove');
check('déclarée dans le descripteur', empty($r['error']), isset($r['error']) ? $r['error'] : '');
check('désactivée par défaut dans le descripteur (elle sort du stock)', isset($r['decl']) && $r['decl']['status'] === 0);
check('quotidienne', isset($r['decl']) && $r['decl']['frequency'] * $r['decl']['unitfrequency'] === 86400);
check('lancée par le moteur Dolibarr : succès', isset($r['result']) && $r['result'] === 0, json_encode($r));
check('résultat lisible dans la fiche de la tâche', isset($r['output']) && strpos($r['output'], 'Sortie antigaspi :') !== false, isset($r['output']) ? $r['output'] : '');
$db->rollback();

echo ($fails ? $fails.' échec(s)' : 'tout est OK')."\n";
exit($fails ? 1 : 0);
