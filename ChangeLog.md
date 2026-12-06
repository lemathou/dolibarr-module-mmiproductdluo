# CHANGELOG MMIPRODUCTDLUO FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## Non publié

- RM3998 — Sortie antigaspi de nuit : un lot dont la sortie automatique est désactivée reste en vente « dernière minute » jusqu'à DDM + `MMIPRODUCTDLUO_PERIME_ALLONGE` jours (90), puis il est sorti du stock dans tous les cas. Auparavant il restait en stock indéfiniment.
- RM3998 — Email quotidien réorganisé : erreurs en tête, sujet chiffré, rubriques « sortis », « sortis en fin de vente dernière minute », « en vente dernière minute » (avec la date de sortie prévue) et « conservés (stock réservé) ».
- RM3998 (F001) — Trace du blocage : chaque changement de « sortie automatique désactivée » d'un lot (bascule ajax ou fiche lot) écrit un événement agenda `AC_MMI_ANTIGASPI_LOCK` sur le produit (qui, quand) ; l'email affiche « bloqué le JJ/MM/AAAA par login » pour les lots en vente dernière minute.
- Test : `test/antigaspi_sortie_test.php`.

## 1.0

Initial version
