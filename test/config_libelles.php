<?php
/**
 *  RM3718 — recette de l'ÉCRAN DE CONFIGURATION du module.
 *
 *  Trois défauts qu'on ne voit qu'en ouvrant la page, et qu'aucun test ne couvrait :
 *
 *   1. un paramètre sans libellé s'affiche sous son nom de constante
 *      (« MMIPRODUCTDLUO_CAISSE_GROUP ») — l'écran devient illisible pour qui n'a pas le code
 *      sous les yeux, et c'est le cas de quatre paramètres sur dix-neuf avant ce ticket ;
 *   2. un libellé contenant un « % » seul est DÉVORÉ par `sprintf()`, que
 *      `Translate::trans()` applique à toute traduction : « %% de remise prix promo » s'affiche
 *      « 0e remise prix promo », parce que « %% d » est lu comme une conversion entière.
 *      Mesuré le 2026-11-10 sur PHP 7.4 comme sur PHP 8.5 ;
 *   3. une valeur de liste sans libellé laisse le <select> vide ou cryptique.
 *
 *  Lecture seule : aucune écriture.
 *
 *  Lancer : php htdocs/custom/mmiproductdluo/test/config_libelles.php
 */
if (php_sapi_name() !== 'cli') { exit; }
define('NOREQUIREMENU', 1); define('NOREQUIREHTML', 1); define('NOCSRFCHECK', 1);
$racine = realpath(__DIR__.'/../../..');
$_SERVER['DOCUMENT_ROOT'] = $racine; chdir($racine);
require_once $racine.'/master.inc.php';

$fails = 0;
function check($label, $got, $want)
{
    global $fails;
    $ok = ($got === $want);
    if (!$ok) { $fails++; }
    printf("%s %-72s got=%s want=%s\n", $ok ? '  ok  ' : 'FAIL  ', $label, var_export($got, true), var_export($want, true));
}

$fichierParams = dol_buildpath('/custom/mmiproductdluo/core/parameters.inc.php', 0);
$arrayofparameters = array();
require $fichierParams;
check('les parametres du module sont chargeables', count($arrayofparameters) > 0, true);

// --- Les sections : l'ecran doit etre decoupe, et la caisse doit avoir la sienne.
echo "== l'ecran est decoupe en sections ==\n";
$separateurs = array();
foreach ($arrayofparameters as $k => $v) {
    if (isset($v['type']) && $v['type'] === 'separator') { $separateurs[] = $k; }
}
check('au moins deux sections', count($separateurs) >= 2, true);
check('une section « caisse » existe', in_array('MMIPRODUCTDLUO_SEC_CAISSE', $separateurs, true), true);
// Le groupe et l'option d'ajout automatique doivent tomber DANS cette section, c'est-a-dire
// apres son separateur et avant le suivant : c'est l'ordre du tableau qui fait la mise en page.
$noms = array_keys($arrayofparameters);
$iCaisse = array_search('MMIPRODUCTDLUO_SEC_CAISSE', $noms, true);
$iSuivant = count($noms);
foreach ($separateurs as $sep) {
    $i = array_search($sep, $noms, true);
    if ($i > $iCaisse && $i < $iSuivant) { $iSuivant = $i; }
}
foreach (array('MMIPRODUCTDLUO_CAISSE_GROUP', 'MMIPRODUCTDLUO_CAISSE_AUTOLINE_DISABLED') as $attendu) {
    $i = array_search($attendu, $noms, true);
    check($attendu.' est dans la section caisse', ($i !== false && $i > $iCaisse && $i < $iSuivant), true);
}

// --- Aucun parametre ne doit s'afficher sous son nom de constante, dans AUCUNE des langues.
foreach (array('fr_FR', 'en_US') as $code) {
    echo "\n== tous les parametres ont un libelle en ".$code." ==\n";
    $l = new Translate('', $conf);
    $l->setDefaultLang($code);
    $l->loadLangs(array('admin', 'mmiproductdluo@mmiproductdluo'));

    // On lit le fichier de langue DE CETTE LANGUE, et non `tab_translate` : Dolibarr charge
    // en_US en repli, donc un libelle francais absent s'affiche en anglais et `tab_translate`
    // le trouve quand meme. C'est ce repli qui rendait la contre-epreuve muette : supprimer la
    // ligne francaise ne faisait rien tomber. Sur une instance francaise, un libelle qui sort
    // en anglais est un defaut, pas une solution.
    $propre = array();
    foreach (file(__DIR__.'/../langs/'.$code.'/mmiproductdluo.lang', FILE_IGNORE_NEW_LINES) as $ligne) {
        if ($ligne === '' || $ligne[0] === '#') { continue; }
        $pos = strpos($ligne, '=');
        if ($pos === false) { continue; }
        $propre[trim(substr($ligne, 0, $pos))] = trim(substr($ligne, $pos + 1));
    }

    $sansLibelle = array();
    $devores = array();
    $listesSansLibelle = array();

    foreach ($arrayofparameters as $constname => $val) {
        if (empty($val['enabled'])) { continue; }
        $brut = isset($propre[$constname]) ? $propre[$constname] : null;
        if ($brut === null || $brut === '') {
            $sansLibelle[] = $constname;
            continue;
        }
        // Le libelle REELLEMENT affiche : c'est ce que trans() rend, sprintf() compris.
        // trans() encode aussi en entites HTML (« é » -> « &eacute; ») : on les redecode, sinon
        // tout libelle accentue passerait pour abime et le controle ne mesurerait plus rien.
        $rendu = html_entity_decode((string) $l->trans($constname), ENT_COMPAT, 'UTF-8');
        // Un « % » seul suivi d'une lettre ou d'une espace a ete mange : le rendu differe du
        // brut autrement que par l'echappement « %% » -> « % ».
        if ($rendu === '' || $rendu !== str_replace('%%', '%', $brut)) {
            $devores[] = $constname.' : « '.$brut.' » -> « '.$rendu.' »';
        }
        if (isset($val['list']) && is_array($val['list'])) {
            foreach ($val['list'] as $cle => $libelle) {
                if (!isset($propre[$libelle]) || $propre[$libelle] === '') {
                    $listesSansLibelle[] = $constname.'['.$cle.'] -> '.$libelle;
                }
            }
        }
    }

    if ($sansLibelle) { echo "   manquants : ".implode(', ', $sansLibelle)."\n"; }
    check($code.' : parametres sans libelle', count($sansLibelle), 0);
    if ($devores) { foreach ($devores as $d) { echo "   devore par sprintf : ".$d."\n"; } }
    check($code.' : libelles abimes par sprintf', count($devores), 0);
    if ($listesSansLibelle) { echo "   listes : ".implode(', ', $listesSansLibelle)."\n"; }
    check($code.' : valeurs de liste sans libelle', count($listesSansLibelle), 0);
}

// --- Contre-epreuve du controle « devore par sprintf » : sans elle, le controle ci-dessus
// --- pourrait etre vert parce qu'il ne mesure rien. On rejoue exactement ce que fait trans().
echo "\n== contre-epreuve : le controle du « %% » detecte bien un libelle abime ==\n";
$abime = '% de remise prix promo';
$apres = @sprintf($abime, '', '', '', '');
check('un « %% » seul suivi d\'une lettre est bien dévoré', $apres !== $abime, true);
check('... et echappe en « %%%% » il survit', @sprintf('%% de remise prix promo', '', '', '', ''), '% de remise prix promo');

echo "\n";
echo $fails ? $fails." CAS NON CONFORME(S)\n" : "TOUS CONFORMES\n";
exit($fails ? 1 : 0);
