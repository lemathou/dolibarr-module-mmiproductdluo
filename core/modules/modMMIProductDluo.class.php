<?php
/* Copyright (C) 2004-2018  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2018-2019  Nicolas ZABOURI         <info@inovea-conseil.com>
 * Copyright (C) 2019-2020  Frédéric France         <frederic.france@netlogic.fr>
 * Copyright (C) 2022 Moulin Mathieu <contact@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * 	\defgroup   mmiproductdluo     Module MMIProductDluo
 *  \brief      MMIProductDluo module descriptor.
 *
 *  \file       htdocs/mmiproductdluo/core/modules/modMMIProductDluo.class.php
 *  \ingroup    mmiproductdluo
 *  \brief      Description and activation file for module MMIProductDluo
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 *  Description and activation class for module MMIProductDluo
 */
class modMMIProductDluo extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $langs, $conf;
		$this->db = $db;

		// Id for module (must be unique).
		// Use here a free id (See in Home -> System information -> Dolibarr for list of used modules id).
		$this->numero = 437812; // TODO Go on page https://wiki.dolibarr.org/index.php/List_of_modules_id to reserve an id number for your module

		// Key text used to identify module (for permissions, menus, etc...)
		$this->rights_class = 'mmiproductdluo';

		// Family can be 'base' (core modules),'crm','financial','hr','projects','products','ecm','technic' (transverse modules),'interface' (link with external tools),'other','...'
		// It is used to group modules by family in module setup page
		$this->family = "products";

		// Module position in the family on 2 digits ('01', '10', '20', ...)
		$this->module_position = '90';

		// Gives the possibility for the module, to provide his own family info and position of this family (Overwrite $this->family and $this->module_position. Avoid this)
		//$this->familyinfo = array('myownfamily' => array('position' => '01', 'label' => $langs->trans("MyOwnFamily")));
		// Module label (no space allowed), used if translation string 'ModuleMMIProductDluoName' not found (MMIProductDluo is name of module).
		$this->name = preg_replace('/^mod/i', '', get_class($this));

		// Module description, used if translation string 'ModuleMMIProductDluoDesc' not found (MMIProductDluo is name of module).
		$this->description = "MMIProductDluoDescription";
		// Used only if file README.md and README-LL.md not found.
		$this->descriptionlong = "MMIProductDluoDescription";

		// Author
		$this->editor_name = 'MMI Mathieu Moulin iProspective';
		$this->editor_url = 'https://iprospective.fr';

		// Possible values for version are: 'development', 'experimental', 'dolibarr', 'dolibarr_deprecated' or a version string like 'x.y.z'
		$this->version = '1.0';
		// Url to the file with your last numberversion of this module
		//$this->url_last_version = 'http://www.example.com/versionmodule.txt';

		// Key used in llx_const table to save module status enabled/disabled (where MMIPRODUCTDLUO is value of property name of module in uppercase)
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);

		// Name of image file used for this module.
		// If file is in theme/yourtheme/img directory under name object_pictovalue.png, use this->picto='pictovalue'
		// If file is in module/img directory under name object_pictovalue.png, use this->picto='pictovalue@module'
		// To use a supported fa-xxx css style of font awesome, use this->picto='xxx'
		$this->picto = 'logo@mmiproductdluo';

		// Define some features supported by module (triggers, login, substitutions, menus, css, etc...)
		$this->module_parts = array(
			// Set this to 1 if module has its own trigger directory (core/triggers)
			'triggers' => 1,
			// Set this to 1 if module has its own login method file (core/login)
			'login' => 0,
			// Set this to 1 if module has its own substitution function file (core/substitutions)
			'substitutions' => 0,
			// Set this to 1 if module has its own menus handler directory (core/menus)
			'menus' => 0,
			// Set this to 1 if module overwrite template dir (core/tpl)
			'tpl' => 0,
			// Set this to 1 if module has its own barcode directory (core/modules/barcode)
			'barcode' => 0,
			// Set this to 1 if module has its own models directory (core/modules/xxx)
			'models' => 0,
			// Set this to 1 if module has its own printing directory (core/modules/printing)
			'printing' => 0,
			// Set this to 1 if module has its own theme directory (theme)
			'theme' => 0,
			// Set this to relative path of css file if module has its own css file
			'css' => array(
				//    '/mmiproductdluo/css/mmiproductdluo.css.php',
			),
			// Set this to relative path of js file if module must load a js on all pages
			'js' => array(
				//   '/mmiproductdluo/js/mmiproductdluo.js.php',
			),
			// Set here all hooks context managed by module. To find available hook context, make a "grep -r '>initHooks(' *" on source code. You can also set hook context to 'all'
			'hooks' => array(
				'ordercard',              // RM3040 : saisie de commande = CAISSE (douchette + choix du lot)
				// RM3040 — prix d'une ligne selon la DDM du lot. La règle a quitté le cœur
				// (product/ajax/products.php), où elle ne connaissait que deux bandes sur quatre,
				// pour revenir ici, où elle a sa place et où elle partage celle du picking.
				'productajax',
				'receptioncard',
				'expeditioncard',
				'productcard',
				'stockreplenishlist',
				'ordersupplierdispatch',
				'productcompositioncard',
				'product_lotlist',
				'stockproductcard',
				//   'data' => array(
				//       'hookcontext1',
				//       'hookcontext2',
				//   ),
				//   'entity' => '0',
			),
			// Set this to 1 if features of module are opened to external users
			'moduleforexternal' => 0,
		);

		// Data directories to create when module is enabled.
		// Example: this->dirs = array("/mmiproductdluo/temp","/mmiproductdluo/subdir");
		$this->dirs = array("/mmiproductdluo/temp");

		// Config pages. Put here list of php page, stored into mmiproductdluo/admin directory, to use to setup module.
		$this->config_page_url = array("setup.php@mmiproductdluo");

		// Dependencies
		// A condition to hide module
		$this->hidden = false;
		// List of module class names as string that must be enabled if this module is enabled. Example: array('always1'=>'modModuleToEnable1','always2'=>'modModuleToEnable2', 'FR1'=>'modModuleToEnableFR'...)
		$this->depends = array('modMMICommon', 'modProductBatch', 'modMMIProduct');
		$this->requiredby = array(); // List of module class names as string to disable if this one is disabled. Example: array('modModuleToDisable1', ...)
		$this->conflictwith = array(); // List of module class names as string this module is in conflict with. Example: array('modModuleToDisable1', ...)

		// The language file dedicated to your module
		$this->langfiles = array("mmiproductdluo@mmiproductdluo");

		// Prerequisites
		$this->phpmin = array(5, 6); // Minimum version of PHP required by module
		$this->need_dolibarr_version = array(11, -3); // Minimum version of Dolibarr required by module

		// Messages at activation
		$this->warnings_activation = array(); // Warning to show when we activate module. array('always'='text') or array('FR'='textfr','ES'='textes'...)
		$this->warnings_activation_ext = array(); // Warning to show when we activate an external module. array('always'='text') or array('FR'='textfr','ES'='textes'...)
		//$this->automatic_activation = array('FR'=>'MMIProductDluoWasAutomaticallyActivatedBecauseOfYourCountryChoice');
		//$this->always_enabled = true;								// If true, can't be disabled

		// Constants
		// List of particular constants to add when module is enabled (key, 'chaine', value, desc, visible, 'current' or 'allentities', deleteonunactive)
		// Example: $this->const=array(1 => array('MMIPRODUCTDLUO_MYNEWCONST1', 'chaine', 'myvalue', 'This is a constant to add', 1),
		//                             2 => array('MMIPRODUCTDLUO_MYNEWCONST2', 'chaine', 'myvalue', 'This is another constant to add', 0, 'current', 1)
		// );
		$this->const = array();

		// Some keys to add into the overwriting translation tables
		/*$this->overwrite_translation = array(
			'en_US:ParentCompany'=>'Parent company or reseller',
			'fr_FR:ParentCompany'=>'Maison mère ou revendeur'
		)*/

		if (!isset($conf->mmiproductdluo) || !isset($conf->mmiproductdluo->enabled)) {
			$conf->mmiproductdluo = new stdClass();
			$conf->mmiproductdluo->enabled = 0;
		}

		// Array to add new pages in new tabs
		$this->tabs = array();
		// Example:
		// $this->tabs[] = array('data'=>'objecttype:+tabname1:Title1:mylangfile@mmiproductdluo:$user->rights->mmiproductdluo->read:/mmiproductdluo/mynewtab1.php?id=__ID__');  					// To add a new tab identified by code tabname1
		// $this->tabs[] = array('data'=>'objecttype:+tabname2:SUBSTITUTION_Title2:mylangfile@mmiproductdluo:$user->rights->othermodule->read:/mmiproductdluo/mynewtab2.php?id=__ID__',  	// To add another new tab identified by code tabname2. Label will be result of calling all substitution functions on 'Title2' key.
		// $this->tabs[] = array('data'=>'objecttype:-tabname:NU:conditiontoremove');                                                     										// To remove an existing tab identified by code tabname
		//
		// Where objecttype can be
		// 'categories_x'	  to add a tab in category view (replace 'x' by type of category (0=product, 1=supplier, 2=customer, 3=member)
		// 'contact'          to add a tab in contact view
		// 'contract'         to add a tab in contract view
		// 'group'            to add a tab in group view
		// 'intervention'     to add a tab in intervention view
		// 'invoice'          to add a tab in customer invoice view
		// 'invoice_supplier' to add a tab in supplier invoice view
		// 'member'           to add a tab in fundation member view
		// 'opensurveypoll'	  to add a tab in opensurvey poll view
		// 'order'            to add a tab in customer order view
		// 'order_supplier'   to add a tab in supplier order view
		// 'payment'		  to add a tab in payment view
		// 'payment_supplier' to add a tab in supplier payment view
		// 'product'          to add a tab in product view
		// 'propal'           to add a tab in propal view
		// 'project'          to add a tab in project view
		// 'stock'            to add a tab in stock view
		// 'thirdparty'       to add a tab in third party view
		// 'user'             to add a tab in user view

		// Dictionaries
		$this->dictionaries = array();
		/* Example:
		$this->dictionaries=array(
			'langs'=>'mmiproductdluo@mmiproductdluo',
			// List of tables we want to see into dictonnary editor
			'tabname'=>array(MAIN_DB_PREFIX."table1", MAIN_DB_PREFIX."table2", MAIN_DB_PREFIX."table3"),
			// Label of tables
			'tablib'=>array("Table1", "Table2", "Table3"),
			// Request to select fields
			'tabsql'=>array('SELECT f.rowid as rowid, f.code, f.label, f.active FROM '.MAIN_DB_PREFIX.'table1 as f', 'SELECT f.rowid as rowid, f.code, f.label, f.active FROM '.MAIN_DB_PREFIX.'table2 as f', 'SELECT f.rowid as rowid, f.code, f.label, f.active FROM '.MAIN_DB_PREFIX.'table3 as f'),
			// Sort order
			'tabsqlsort'=>array("label ASC", "label ASC", "label ASC"),
			// List of fields (result of select to show dictionary)
			'tabfield'=>array("code,label", "code,label", "code,label"),
			// List of fields (list of fields to edit a record)
			'tabfieldvalue'=>array("code,label", "code,label", "code,label"),
			// List of fields (list of fields for insert)
			'tabfieldinsert'=>array("code,label", "code,label", "code,label"),
			// Name of columns with primary key (try to always name it 'rowid')
			'tabrowid'=>array("rowid", "rowid", "rowid"),
			// Condition to show each dictionary
			'tabcond'=>array($conf->mmiproductdluo->enabled, $conf->mmiproductdluo->enabled, $conf->mmiproductdluo->enabled)
		);
		*/

		// Boxes/Widgets
		// Add here list of php file(s) stored in mmiproductdluo/core/boxes that contains a class to show a widget.
		$this->boxes = array(
			//  0 => array(
			//      'file' => 'mmiproductdluowidget1.php@mmiproductdluo',
			//      'note' => 'Widget provided by MMIProductDluo',
			//      'enabledbydefaulton' => 'Home',
			//  ),
			//  ...
		);

		// Cronjobs (List of cron jobs entries to add when module is enabled)
		// unit_frequency must be 60 for minute, 3600 for hour, 86400 for day, 604800 for week
		$this->cronjobs = array(
			// RM4044 : sortie antigaspi de nuit (remplace le curl vers l'API). Désactivée par défaut :
			// elle sort du stock, à activer en connaissance de cause (Outils > Tâches planifiées).
			0 => array(
				'label' => 'MMIProductDluoLotDdmOldRemove',
				'jobtype' => 'method',
				'class' => '/mmiproductdluo/class/mmiproductdluo_cron.class.php',
				'objectname' => 'MMIProductDluo_Cron',
				'method' => 'lotDdmOldRemove',
				'parameters' => '',
				'comment' => 'Sortie antigaspi : sort du stock les lots périmés (DDM + MMIPRODUCTDLUO_PERIME, lots bloqués à DDM + MMIPRODUCTDLUO_PERIME_ALLONGE) et envoie le récapitulatif',
				'frequency' => 1,
				'unitfrequency' => 86400,
				'datestart' => strtotime('today 02:00'),
				'status' => 0,
				'test' => 'isModEnabled("mmiproductdluo")',
				'priority' => 50,
			),
			//  0 => array(
			//      'label' => 'MyJob label',
			//      'jobtype' => 'method',
			//      'class' => '/mmiproductdluo/class/myobject.class.php',
			//      'objectname' => 'MyObject',
			//      'method' => 'doScheduledJob',
			//      'parameters' => '',
			//      'comment' => 'Comment',
			//      'frequency' => 2,
			//      'unitfrequency' => 3600,
			//      'status' => 0,
			//      'test' => '$conf->mmiproductdluo->enabled',
			//      'priority' => 50,
			//  ),
		);
		// Example: $this->cronjobs=array(
		//    0=>array('label'=>'My label', 'jobtype'=>'method', 'class'=>'/dir/class/file.class.php', 'objectname'=>'MyClass', 'method'=>'myMethod', 'parameters'=>'param1, param2', 'comment'=>'Comment', 'frequency'=>2, 'unitfrequency'=>3600, 'status'=>0, 'test'=>'$conf->mmiproductdluo->enabled', 'priority'=>50),
		//    1=>array('label'=>'My label', 'jobtype'=>'command', 'command'=>'', 'parameters'=>'param1, param2', 'comment'=>'Comment', 'frequency'=>1, 'unitfrequency'=>3600*24, 'status'=>0, 'test'=>'$conf->mmiproductdluo->enabled', 'priority'=>50)
		// );

		// Permissions provided by this module
		$this->rights = array();
		$r = 0;

		// RM3492 — pas de droit « mode caisse » : un droit ne sait pas exclure les
		// administrateurs. `getrights()` force toutes les permissions pour un admin, et
		// `insert_permissions()` accorde en plus chaque nouveau droit à tous les comptes admin.
		// Le ciblage se fait donc par APPARTENANCE AU GROUPE désigné par
		// MMIPRODUCTDLUO_CAISSE_GROUP (cf. ActionsMMIProductDluo::estEnCaisse).

		// Add here entries to declare new permissions
		/* BEGIN MODULEBUILDER PERMISSIONS
		$this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1); // Permission id (must not be already used)
		$this->rights[$r][1] = 'Read objects of MMIProductDluo'; // Permission label
		$this->rights[$r][4] = 'myobject';
		$this->rights[$r][5] = 'read'; // In php code, permission will be checked by test if ($user->rights->mmiproductdluo->myobject->read)
		$r++;
		$this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1); // Permission id (must not be already used)
		$this->rights[$r][1] = 'Create/Update objects of MMIProductDluo'; // Permission label
		$this->rights[$r][4] = 'myobject';
		$this->rights[$r][5] = 'write'; // In php code, permission will be checked by test if ($user->rights->mmiproductdluo->myobject->write)
		$r++;
		$this->rights[$r][0] = $this->numero . sprintf("%02d", $r + 1); // Permission id (must not be already used)
		$this->rights[$r][1] = 'Delete objects of MMIProductDluo'; // Permission label
		$this->rights[$r][4] = 'myobject';
		$this->rights[$r][5] = 'delete'; // In php code, permission will be checked by test if ($user->rights->mmiproductdluo->myobject->delete)
		$r++;
		/* END MODULEBUILDER PERMISSIONS */

		// Main menu entries to add
		$this->menu = array();
		$r = 0;
		// Add here entries to declare new menus
		/* BEGIN MODULEBUILDER TOPMENU
		$this->menu[$r++] = array(
			'fk_menu'=>'', // '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type'=>'top', // This is a Top menu entry
			'titre'=>'ModuleMMIProductDluoName',
			'prefix' => img_picto('', $this->picto, 'class="paddingright pictofixedwidth valignmiddle"'),
			'mainmenu'=>'mmiproductdluo',
			'leftmenu'=>'',
			'url'=>'/mmiproductdluo/mmiproductdluoindex.php',
			'langs'=>'mmiproductdluo@mmiproductdluo', // Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position'=>1000 + $r,
			'enabled'=>'$conf->mmiproductdluo->enabled', // Define condition to show or hide menu entry. Use '$conf->mmiproductdluo->enabled' if entry must be visible if module is enabled.
			'perms'=>'1', // Use 'perms'=>'$user->rights->mmiproductdluo->myobject->read' if you want your menu with a permission rules
			'target'=>'',
			'user'=>2, // 0=Menu for internal users, 1=external users, 2=both
		);
		/* END MODULEBUILDER TOPMENU */
		/* BEGIN MODULEBUILDER LEFTMENU MYOBJECT
		$this->menu[$r++]=array(
			'fk_menu'=>'fk_mainmenu=mmiproductdluo',      // '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type'=>'left',                          // This is a Top menu entry
			'titre'=>'MyObject',
			'prefix' => img_picto('', $this->picto, 'class="paddingright pictofixedwidth valignmiddle"'),
			'mainmenu'=>'mmiproductdluo',
			'leftmenu'=>'myobject',
			'url'=>'/mmiproductdluo/mmiproductdluoindex.php',
			'langs'=>'mmiproductdluo@mmiproductdluo',	        // Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position'=>1000+$r,
			'enabled'=>'$conf->mmiproductdluo->enabled',  // Define condition to show or hide menu entry. Use '$conf->mmiproductdluo->enabled' if entry must be visible if module is enabled.
			'perms'=>'$user->rights->mmiproductdluo->myobject->read',			                // Use 'perms'=>'$user->rights->mmiproductdluo->level1->level2' if you want your menu with a permission rules
			'target'=>'',
			'user'=>2,				                // 0=Menu for internal users, 1=external users, 2=both
		);
		$this->menu[$r++]=array(
			'fk_menu'=>'fk_mainmenu=mmiproductdluo,fk_leftmenu=myobject',	    // '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type'=>'left',			                // This is a Left menu entry
			'titre'=>'List_MyObject',
			'mainmenu'=>'mmiproductdluo',
			'leftmenu'=>'mmiproductdluo_myobject_list',
			'url'=>'/mmiproductdluo/myobject_list.php',
			'langs'=>'mmiproductdluo@mmiproductdluo',	        // Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position'=>1000+$r,
			'enabled'=>'$conf->mmiproductdluo->enabled',  // Define condition to show or hide menu entry. Use '$conf->mmiproductdluo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms'=>'$user->rights->mmiproductdluo->myobject->read',			                // Use 'perms'=>'$user->rights->mmiproductdluo->level1->level2' if you want your menu with a permission rules
			'target'=>'',
			'user'=>2,				                // 0=Menu for internal users, 1=external users, 2=both
		);
		$this->menu[$r++]=array(
			'fk_menu'=>'fk_mainmenu=mmiproductdluo,fk_leftmenu=myobject',	    // '' if this is a top menu. For left menu, use 'fk_mainmenu=xxx' or 'fk_mainmenu=xxx,fk_leftmenu=yyy' where xxx is mainmenucode and yyy is a leftmenucode
			'type'=>'left',			                // This is a Left menu entry
			'titre'=>'New_MyObject',
			'mainmenu'=>'mmiproductdluo',
			'leftmenu'=>'mmiproductdluo_myobject_new',
			'url'=>'/mmiproductdluo/myobject_card.php?action=create',
			'langs'=>'mmiproductdluo@mmiproductdluo',	        // Lang file to use (without .lang) by module. File must be in langs/code_CODE/ directory.
			'position'=>1000+$r,
			'enabled'=>'$conf->mmiproductdluo->enabled',  // Define condition to show or hide menu entry. Use '$conf->mmiproductdluo->enabled' if entry must be visible if module is enabled. Use '$leftmenu==\'system\'' to show if leftmenu system is selected.
			'perms'=>'$user->rights->mmiproductdluo->myobject->write',			                // Use 'perms'=>'$user->rights->mmiproductdluo->level1->level2' if you want your menu with a permission rules
			'target'=>'',
			'user'=>2,				                // 0=Menu for internal users, 1=external users, 2=both
		);
		END MODULEBUILDER LEFTMENU MYOBJECT */
		// Exports profiles provided by this module
		$r = 1;
		/* BEGIN MODULEBUILDER EXPORT MYOBJECT */
		/*
		$langs->load("mmiproductdluo@mmiproductdluo");
		$this->export_code[$r]=$this->rights_class.'_'.$r;
		$this->export_label[$r]='MyObjectLines';	// Translation key (used only if key ExportDataset_xxx_z not found)
		$this->export_icon[$r]='myobject@mmiproductdluo';
		// Define $this->export_fields_array, $this->export_TypeFields_array and $this->export_entities_array
		$keyforclass = 'MyObject'; $keyforclassfile='/mmiproductdluo/class/myobject.class.php'; $keyforelement='myobject@mmiproductdluo';
		include DOL_DOCUMENT_ROOT.'/core/commonfieldsinexport.inc.php';
		//$this->export_fields_array[$r]['t.fieldtoadd']='FieldToAdd'; $this->export_TypeFields_array[$r]['t.fieldtoadd']='Text';
		//unset($this->export_fields_array[$r]['t.fieldtoremove']);
		//$keyforclass = 'MyObjectLine'; $keyforclassfile='/mmiproductdluo/class/myobject.class.php'; $keyforelement='myobjectline@mmiproductdluo'; $keyforalias='tl';
		//include DOL_DOCUMENT_ROOT.'/core/commonfieldsinexport.inc.php';
		$keyforselect='myobject'; $keyforaliasextra='extra'; $keyforelement='myobject@mmiproductdluo';
		include DOL_DOCUMENT_ROOT.'/core/extrafieldsinexport.inc.php';
		//$keyforselect='myobjectline'; $keyforaliasextra='extraline'; $keyforelement='myobjectline@mmiproductdluo';
		//include DOL_DOCUMENT_ROOT.'/core/extrafieldsinexport.inc.php';
		//$this->export_dependencies_array[$r] = array('myobjectline'=>array('tl.rowid','tl.ref')); // To force to activate one or several fields if we select some fields that need same (like to select a unique key if we ask a field of a child to avoid the DISTINCT to discard them, or for computed field than need several other fields)
		//$this->export_special_array[$r] = array('t.field'=>'...');
		//$this->export_examplevalues_array[$r] = array('t.field'=>'Example');
		//$this->export_help_array[$r] = array('t.field'=>'FieldDescHelp');
		$this->export_sql_start[$r]='SELECT DISTINCT ';
		$this->export_sql_end[$r]  =' FROM '.MAIN_DB_PREFIX.'myobject as t';
		//$this->export_sql_end[$r]  =' LEFT JOIN '.MAIN_DB_PREFIX.'myobject_line as tl ON tl.fk_myobject = t.rowid';
		$this->export_sql_end[$r] .=' WHERE 1 = 1';
		$this->export_sql_end[$r] .=' AND t.entity IN ('.getEntity('myobject').')';
		$r++; */
		/* END MODULEBUILDER EXPORT MYOBJECT */

		// Imports profiles provided by this module
		$r = 1;
		/* BEGIN MODULEBUILDER IMPORT MYOBJECT */
		/*
		 $langs->load("mmiproductdluo@mmiproductdluo");
		 $this->export_code[$r]=$this->rights_class.'_'.$r;
		 $this->export_label[$r]='MyObjectLines';	// Translation key (used only if key ExportDataset_xxx_z not found)
		 $this->export_icon[$r]='myobject@mmiproductdluo';
		 $keyforclass = 'MyObject'; $keyforclassfile='/mmiproductdluo/class/myobject.class.php'; $keyforelement='myobject@mmiproductdluo';
		 include DOL_DOCUMENT_ROOT.'/core/commonfieldsinexport.inc.php';
		 $keyforselect='myobject'; $keyforaliasextra='extra'; $keyforelement='myobject@mmiproductdluo';
		 include DOL_DOCUMENT_ROOT.'/core/extrafieldsinexport.inc.php';
		 //$this->export_dependencies_array[$r]=array('mysubobject'=>'ts.rowid', 't.myfield'=>array('t.myfield2','t.myfield3')); // To force to activate one or several fields if we select some fields that need same (like to select a unique key if we ask a field of a child to avoid the DISTINCT to discard them, or for computed field than need several other fields)
		 $this->export_sql_start[$r]='SELECT DISTINCT ';
		 $this->export_sql_end[$r]  =' FROM '.MAIN_DB_PREFIX.'myobject as t';
		 $this->export_sql_end[$r] .=' WHERE 1 = 1';
		 $this->export_sql_end[$r] .=' AND t.entity IN ('.getEntity('myobject').')';
		 $r++; */
		/* END MODULEBUILDER IMPORT MYOBJECT */
	}

	/**
	 *  Function called when module is enabled.
	 *  The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database.
	 *  It also creates data directories
	 *
	 *  @param      string  $options    Options when enabling module ('', 'noboxes')
	 *  @return     int             	1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		global $conf, $langs;

		require_once __DIR__.'/../../../mmicommon/lib/mmi_parameters.lib.php';
		$paramFile = __DIR__.'/../../core/parameters.inc.php';
		if (is_file($paramFile)) {
			$arrayofparameters = array();
			require $paramFile;
			$this->const = mmi_parameters_merge_const($this->const, $arrayofparameters);
		}


		$result = $this->_load_tables('/mmiproductdluo/sql/');
		if ($result < 0) {
			return -1; // Do not activate module if error 'not allowed' returned when loading module SQL queries (the _load_table run sql with run_sql with the error allowed parameter set to 'default')
		}

		// Create extrafields during init
		include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($this->db);
		// Produit
        $extrafields->addExtraField('kit_ddm_any', $langs->trans('Extrafield_kit_ddm_any'), 'boolean', 10, '', 'product', 0, 0, '', "", 1, '', -1, $langs->trans('ExtrafieldToolTip_kit_ddm_any'), '', $conf->entity, 'mmiproductdluo@mmiproductdluo', '$conf->mmiproductdluo->enabled');
		// Lot
        $extrafields->addExtraField('antigaspi_autoremove_disabled', $langs->trans('Extrafield_antigaspi_autoremove_disabled'), 'boolean', 10, '', 'product_lot', 0, 0, '', "", 1, '', -1, "", '', $conf->entity, 'mmiproductdluo@mmiproductdluo', '$conf->mmiproductdluo->enabled');
		// RM3040 — la ligne de commande porte DEUX informations, et pas une seule.
		//
		//   · le PALIER est le CONTRAT : c'est la bande que le client a achetée, donc la remise
		//     consentie. Toujours renseigné. Calculé à la date de SAISIE puis figé — un lot
		//     franchit une borne avec le temps, et une commande ne doit pas changer de bande
		//     toute seule entre la saisie et la livraison ;
		//   · le LOT est le choix EXPLICITE, quand il y en a un : caisse (l'opérateur voit le
		//     lot passer sous ses yeux) ou commande du catalogue pro. Le renseigner renseigne
		//     le palier automatiquement, déduit de sa DDM.
		//
		// Un seul champ ne suffisait pas : le contrat n'est pas le même selon le canal de
		// vente — une bande pour un particulier, un lot pour un pro (arbitrage 2026-09-29).
        $extrafields->addExtraField('palier', $langs->trans('Extrafield_palier'), 'select', 99, '', 'commandedet', 0, 0, '', array('options' => array(
            'normal'       => 'Date longue',
            'date_courte'  => 'Date courte',
            'antigaspi'    => 'Antigaspi',
            'antigaspi_dm' => 'Antigaspi dernière minute',
        )), 1, '', -1, $langs->trans('ExtrafieldToolTip_palier'), '', $conf->entity, 'mmiproductdluo@mmiproductdluo', '$conf->mmiproductdluo->enabled');
		// `link` vers Productlot plutôt qu'un numéro de lot en texte : c'est la convention déjà
		// suivie ici (fk_entrepot, fk_adresse), elle donne le lien cliquable vers la fiche lot,
		// et elle supprime une classe de bug — le champ texte qu'on remplace était en
		// varchar(30) alors qu'un numéro de lot Dolibarr fait 128 caractères.
        $extrafields->addExtraField('fk_product_lot', $langs->trans('Extrafield_fk_product_lot'), 'link', 100, '', 'commandedet', 0, 0, '', array('options' => array(
            'Productlot:product/stock/class/productlot.class.php' => null,
        )), 1, '', -1, $langs->trans('ExtrafieldToolTip_fk_product_lot'), '', $conf->entity, 'mmiproductdluo@mmiproductdluo', '$conf->mmiproductdluo->enabled');
		// `mmi_lot` était la première forme du champ (RM3040, 2026-09-15) : jamais partie en
		// production, remplacée par les deux ci-dessus. On la retire pour ne pas laisser une
		// colonne morte que quelqu'un croirait renseignée.
        // `attributes` est un CACHE : sans ce chargement il est vide et la garde ne voyait
        // jamais le champ à retirer — l'ancien restait en place à côté des nouveaux.
        $extrafields->fetch_name_optionals_label('commandedet');
        if (!empty($extrafields->attributes['commandedet']['type']['mmi_lot'])) {
            // Ceinture de sécurité : cet `init()` tourne sur TOUTES les instances, y compris
            // celles que nous ne voyons pas d'ici. `mmi_lot` n'a jamais quitté le poste de dev
            // — vérifié par l'historique du module, par dpsync, par la boutique et par la base
            // — mais supprimer un extrafield DÉTRUIT sa colonne et ce qu'elle contient. Si la
            // colonne porte la moindre donnée quelque part, on ne touche à rien et on le DIT :
            // une donnée perdue en silence ne se rattrape pas, un champ en trop se supprime à la
            // main en trois secondes.
            // `getRow` rend un OBJET, `false` si la requête échoue (colonne absente par
            // exemple). On part du principe inverse du confort : tant qu'on n'a pas COMPTÉ
            // zéro, on ne supprime pas.
            $compte = $this->db->getRow(
                'SELECT COUNT(*) AS n FROM '.MAIN_DB_PREFIX."commandedet_extrafields
                 WHERE mmi_lot IS NOT NULL AND mmi_lot <> ''"
            );
            $porteDesDonnees = is_object($compte) ? (int) $compte->n : -1;
            if ($porteDesDonnees !== 0) {
                $this->error = 'extrafield `mmi_lot` CONSERVÉ : '
                    .($porteDesDonnees < 0 ? 'impossible de compter ses valeurs'
                        : $porteDesDonnees.' ligne(s) le renseignent')
                    .'. Remplacé par `palier` + `fk_product_lot` (RM3040) ; à retirer à la main'
                    .' après reprise de ces valeurs.';
                dol_syslog(get_class($this).'::init '.$this->error, LOG_WARNING);
            } else {
                $extrafields->delete('mmi_lot', 'commandedet');
            }
        }

		// Permissions
		$this->remove($options);

		$sql = array();

		return $this->_init($sql, $options);
	}

	/**
	 *  Function called when module is disabled.
	 *  Remove from database constants, boxes and permissions from Dolibarr database.
	 *  Data directories are not deleted
	 *
	 *  @param      string	$options    Options when enabling module ('', 'noboxes')
	 *  @return     int                 1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}
