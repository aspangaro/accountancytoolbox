<?php
/* Copyright (C) 2025-2026  Alexandre Spangaro          <support@inovea-conseil.com>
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
 * \file    accountancytoolbox/lib/accountancytoolbox.lib.php
 * \ingroup accountancytoolbox
 * \brief   Library files with common functions for AccountancyToolbox
 */

dol_include_once('/accountancytoolbox/class/auditchartlibrary.class.php');
dol_include_once('/accountancytoolbox/class/auditdefaults.class.php');
dol_include_once('/accountancytoolbox/class/auditsituation.class.php');

/**
 * Prepare admin pages header
 *
 * @return array
 */
function accountancytoolboxAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load("accountancytoolbox@accountancytoolbox");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/accountancytoolbox/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("Parameters");
	$head[$h][2] = 'setup';
	$h++;

	$head[$h][0] = dol_buildpath('/accountancytoolbox/admin/accountant.php', 1);
	$head[$h][1] = $langs->trans('AccountantFirm');
	$head[$h][2] = 'accountant';
	$h++;

	$head[$h][0] = dol_buildpath("/accountancytoolbox/admin/taxfr.php", 1);
	$head[$h][1] = $langs->trans("FiscaliteLiasseTab");
	$head[$h][2] = 'fiscal';
	$h++;

	$head[$h][0] = dol_buildpath("/accountancytoolbox/tva/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("VAT");
	$head[$h][2] = 'tva';
	$h++;

    $head[$h][0] = dol_buildpath("/accountancytoolbox/admin/audit.php", 1);
    $head[$h][1] = $langs->trans("ATB_AuditAdminTab");
    $head[$h][2] = 'audit';
    $h++;

	$head[$h][0] = dol_buildpath("/accountancytoolbox/admin/deferred.php", 1);
	$head[$h][1] = $langs->trans("Deferred_Management");
	$head[$h][2] = 'deferred';
	$h++;

	$head[$h][0] = dol_buildpath("/accountancytoolbox/admin/cron.php", 1);
	$head[$h][1] = $langs->trans("CronParameters");
	$head[$h][2] = 'cron';
	$h++;

	$head[$h][0] = dol_buildpath("/accountancytoolbox/admin/api.php", 1);
	$head[$h][1] = $langs->trans("AccountancyToolboxApiTitle");
	$head[$h][2] = 'api';
	$h++;

	$head[$h][0] = dol_buildpath("/accountancytoolbox/admin/documentation.php", 1);
	$head[$h][1] = $langs->trans("Documentation");
	$head[$h][2] = 'documentation';
	$h++;

	$head[$h][0] = dol_buildpath("/accountancytoolbox/admin/support.php", 1);
	$head[$h][1] = $langs->trans("About") . " / " . $langs->trans("Support");
	$head[$h][2] = 'support';
	$h++;

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	//$this->tabs = array(
	//	'entity:+tabname:Title:@accountancytoolbox:/accountancytoolbox/mypage.php?id=__ID__'
	//); // to add new tab
	//$this->tabs = array(
	//	'entity:-tabname:Title:@accountancytoolbox:/accountancytoolbox/mypage.php?id=__ID__'
	//); // to remove a tab
	complete_head_from_modules($conf, $langs, null, $head, $h, 'accountancytoolbox@accountancytoolbox');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'accountancytoolbox@accountancytoolbox', 'remove');

	return $head;
}

/**
 * Retourne les entrées du menu latéral de configuration Fiscalité & Liasse
 *
 * @return array<string,array{label:string,url:string,icon:string}>
 */
function taxfrAdminMenuEntries()
{
	global $langs;

	$langs->load("accountancytoolbox@accountancytoolbox");

	return array(
		'setup' => array(
			'label' => $langs->transnoentitiesnoconv("TaxfrMenuGeneralLiasse"),
			'url'   => dol_buildpath('/accountancytoolbox/admin/taxfr.php', 1),
			'icon'  => 'fa-landmark',
		),
		'reintegrations' => array(
			'label' => $langs->transnoentitiesnoconv("TaxfrMenuReintegrations"),
			'url'   => dol_buildpath('/accountancytoolbox/admin/reintegrations.php', 1),
			'icon'  => 'fa-calculator',
		),
	);
}

/**
 * Ouvre un écran d'administration avec onglets hauts + menu latéral gauche unifié
 *
 * @param string $mainTab       Onglet principal actif ('fiscal', 'tva', ...)
 * @param string $activeSubPage Clé de la sous-page active dans le menu gauche
 * @param string $pageTitle     Titre affiché en haut de page
 * @param string $sidebarTitle  Titre de l'en-tête du menu gauche
 * @param string $ariaLabel     Libellé d'accessibilité de la navigation
 * @param array  $menuEntries   Entrées du menu gauche ['key' => ['label', 'url', 'icon']]
 * @return void
 */
function accountancytoolboxAdminSidebarStart($mainTab, $activeSubPage, $pageTitle, $sidebarTitle, $ariaLabel, $menuEntries)
{
	global $langs;

	$langs->load("accountancytoolbox@accountancytoolbox");

	$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
	print load_fiche_titre($pageTitle, $linkback, 'title_setup');

	$head = accountancytoolboxAdminPrepareHead();
	print dol_get_fiche_head($head, $mainTab, $langs->trans("Module432623Name"), -1, "inoveaconseil@accountancytoolbox");
	?>
	<style>
        .atb-admin-layout, .atb-tva-layout { display: flex; gap: 22px; align-items: flex-start; margin-top: 6px; }
        .atb-admin-sidebar, .atb-tva-sidebar {
            width: 240px;
            flex-shrink: 0;
            background: var(--colorbacktitle1, #f9fafb);
            border: 1px solid var(--colortopborder, #e5e7eb);
            border-radius: 6px;
            overflow: hidden;
        }
        .atb-admin-sidebar-title, .atb-tva-sidebar-title {
            padding: 10px 14px;
            font-size: .8em;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: var(--colortext, #555);
            background: var(--colorbacktitle2, #f1f3f5);
            border-bottom: 1px solid var(--colortopborder, #e5e7eb);
        }
        .atb-admin-sidebar a, .atb-tva-sidebar a {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 10px 14px;
            font-size: .9em;
            color: var(--colortext, #333);
            text-decoration: none;
            border-left: 3px solid transparent;
            border-bottom: 1px solid var(--colortopborder, #f0f0f0);
            transition: background .15s, border-color .15s;
        }
        .atb-admin-sidebar a:last-child, .atb-tva-sidebar a:last-child { border-bottom: none; }
        .atb-admin-sidebar a:hover, .atb-tva-sidebar a:hover { background: var(--colorbacklinepair1, #f3f4f6); text-decoration: none; }
        .atb-admin-sidebar a.active, .atb-tva-sidebar a.active {
            font-weight: 600;
            background: var(--colorbacklinepair1, #eef4ff);
            border-left-color: var(--butactionbg, #263c5c);
            color: var(--butactionbg, #263c5c);
        }
        .atb-admin-sidebar a .fa, .atb-admin-sidebar a .fas,
        .atb-tva-sidebar a .fa, .atb-tva-sidebar a .fas { width: 16px; text-align: center; opacity: .8; }
        .atb-admin-sidebar a.submenu, .atb-tva-sidebar a.submenu { position: relative; padding-left: 28px; }
        .atb-admin-sidebar a.submenu::before, .atb-tva-sidebar a.submenu::before { content: "\2022"; position: absolute; left: 14px; color: var(--colortext, #999); opacity: .6; }
        .atb-admin-content, .atb-tva-content { flex: 1; min-width: 0; }
        @media (max-width: 820px) {
            .atb-admin-layout, .atb-tva-layout { flex-direction: column; }
            .atb-admin-sidebar, .atb-tva-sidebar { width: 100%; }
        }
	</style>
	<div class="atb-admin-layout">
	<nav class="atb-admin-sidebar" aria-label="<?php echo dol_escape_htmltag($ariaLabel); ?>">
		<div class="atb-admin-sidebar-title"><?php echo dol_escape_htmltag($sidebarTitle); ?></div>
		<?php foreach ($menuEntries as $key => $entry) {
			$class = ($key === $activeSubPage ? 'active' : '').(empty($entry['sub']) ? '' : ' submenu');
			$classAttr = $class !== '' ? ' class="'.trim($class).'"' : '';
			echo '<a href="'.dol_escape_htmltag($entry['url']).'"'.$classAttr.'>';
			echo '<span class="fas '.dol_escape_htmltag($entry['icon']).'"></span>';
			echo '<span>'.dol_escape_htmltag($entry['label']).'</span>';
			echo '</a>';
		} ?>
	</nav>
	<div class="atb-admin-content">
	<?php
}

/**
 * Ferme le conteneur du menu gauche et la fiche d'onglets
 *
 * @return void
 */
function accountancytoolboxAdminSidebarEnd()
{
	echo '</div></div>';
	print dol_get_fiche_end();
}

/**
 * Ouvre l'en-tête d'administration sur l'onglet Fiscalité & Liasse avec son menu gauche
 *
 * @param string $activeSubPage Clé de la sous-page active ('setup', 'reintegrations')
 * @param string $pageTitle     Titre de la page
 * @return void
 */
function taxfrAdminLayoutStart($activeSubPage, $pageTitle)
{
	global $langs;

	$langs->load("accountancytoolbox@accountancytoolbox");

	accountancytoolboxAdminSidebarStart(
		'fiscal',
		$activeSubPage,
		$pageTitle,
		$langs->trans("TaxfrSidebarTitle"),
		$langs->trans("FiscaliteLiasseTab"),
		taxfrAdminMenuEntries()
	);
}

/**
 * Ferme le conteneur du menu gauche et la fiche d'onglets Fiscalité & Liasse
 *
 * @return void
 */
function taxfrAdminLayoutEnd()
{
	accountancytoolboxAdminSidebarEnd();
}

/**
 * Retourne les entrées du menu latéral de configuration Audit
 *
 * @return array<string,array{label:string,url:string,icon:string}>
 */
function auditAdminMenuEntries()
{
    global $langs;

    $langs->loadLangs(array("accountancytoolbox@accountancytoolbox", "audit@accountancytoolbox"));

    return array(
            'situation' => array(
                    'label' => $langs->transnoentitiesnoconv("ATB_AuditMenuSituation"),
                    'url'   => dol_buildpath('/accountancytoolbox/admin/audit.php', 1),
                    'icon'  => 'fa-clipboard-check',
            ),
            'customer' => array(
                    'label' => $langs->transnoentitiesnoconv("ATB_AuditMenuCustomer"),
                    'url'   => dol_buildpath('/accountancytoolbox/admin/audit_customer.php', 1),
                    'icon'  => 'fa-file-invoice',
            ),
            'supplier' => array(
                    'label' => $langs->transnoentitiesnoconv("ATB_AuditMenuSupplier"),
                    'url'   => dol_buildpath('/accountancytoolbox/admin/audit_supplier.php', 1),
                    'icon'  => 'fa-file-invoice-dollar',
            ),
    );
}

/**
 * Ouvre l'en-tête d'administration sur l'onglet Audit avec son menu gauche
 *
 * @param string $activeSubPage Clé de la sous-page active ('situation', 'supplier')
 * @param string $pageTitle     Titre de la page
 * @return void
 */
function auditAdminLayoutStart($activeSubPage, $pageTitle)
{
    global $langs;

    $langs->loadLangs(array("accountancytoolbox@accountancytoolbox", "audit@accountancytoolbox"));

    accountancytoolboxAdminSidebarStart(
            'audit',
            $activeSubPage,
            $pageTitle,
            $langs->transnoentitiesnoconv("ATB_AuditSidebarTitle"),
            $langs->transnoentitiesnoconv("ATB_AuditAdminTab"),
            auditAdminMenuEntries()
    );
}

/**
 * Ferme le conteneur du menu gauche et la fiche d'onglets Audit
 *
 * @return void
 */
function auditAdminLayoutEnd()
{
    accountancytoolboxAdminSidebarEnd();
}

/**
 * Prepare admin pages header
 *
 * @return array
 */
function accountancytoolboxTaxPrepareHead()
{
	global $langs, $conf;

	$langs->load("accountancytoolbox@accountancytoolbox");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/accountancytoolbox/deadlines.php", 1);
	$head[$h][1] = $langs->trans("TaxDeadlinesTabUpcoming");
	$head[$h][2] = 'upcoming';
	$h++;

	$head[$h][0] = dol_buildpath("/accountancytoolbox/deadlines_history.php", 1);
	$head[$h][1] = $langs->trans("TaxDeadlinesTabHistory");
	$head[$h][2] = 'history';
	$h++;

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	//$this->tabs = array(
	//	'entity:+tabname:Title:@accountancytoolbox:/accountancytoolbox/mypage.php?id=__ID__'
	//); // to add new tab
	//$this->tabs = array(
	//	'entity:-tabname:Title:@accountancytoolbox:/accountancytoolbox/mypage.php?id=__ID__'
	//); // to remove a tab
	complete_head_from_modules($conf, $langs, null, $head, $h, 'accountancytoolbox@accountancytoolbox');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'accountancytoolbox@accountancytoolbox', 'remove');

	return $head;
}

/**
 * Calcule la date limite avant laquelle une pièce non ventilée est considérée en retard,
 * en s'appuyant sur le paramétrage des échéances TVA (deadlines.php).
 *
 * @return array{cutoff_ts:int,last_late_day_ts:int,due_ts:int,period_label:string}
 */
function accountancytoolboxGetAccountingLateCutoff()
{
	global $langs;

	$now = dol_now('tzuser');
	$y = (int) dol_print_date($now, '%Y');
	$m = (int) dol_print_date($now, '%m');

	$vatperiodicity = getDolGlobalString('DEADLINE_FR_VATPERIODICITY', 'monthly');
	if ($vatperiodicity == 'yearly') {
		$vatperiodicity = 'quarterly';
	}
	$vatdueday = getDolGlobalInt('DEADLINE_FR_VATDUEDAY', 24);

	if ($vatperiodicity == 'quarterly') {
		// Trimestre en cours (T1=1..3, T2=4..6, T3=7..9, T4=10..12)
		$currentQuarter = (int) ceil($m / 3);
		$firstMonthQuarter = ($currentQuarter - 1) * 3 + 1;
		$firstDayCurrentQuarter = dol_mktime(0, 0, 0, $firstMonthQuarter, 1, $y);

		// Échéance du trimestre précédent : le $vatdueday du 1er mois du trimestre en cours
		$maxDay = (int) dol_print_date(dol_get_last_day($y, $firstMonthQuarter), '%d');
		$legalDue = dol_mktime(12, 0, 0, $firstMonthQuarter, min($vatdueday, $maxDay), $y);
		$acc = accountancytoolboxAccountantDue('tva', $legalDue);
		$effectiveDue = dol_mktime(
			23,
			59,
			59,
			(int) dol_print_date($acc['date'], '%m'),
			(int) dol_print_date($acc['date'], '%d'),
			(int) dol_print_date($acc['date'], '%Y')
		);

		if ($now <= $effectiveDue) {
			// Le trimestre précédent est encore dans les délais : retard = avant le trimestre précédent
			$cutoffTs = dol_time_plus_duree($firstDayCurrentQuarter, -3, 'm');
		} else {
			// Échéance dépassée : retard = tout ce qui précède le trimestre en cours
			$cutoffTs = $firstDayCurrentQuarter;
		}
	} else {
		// Périodicité mensuelle (par défaut)
		$firstDayCurrentMonth = dol_mktime(0, 0, 0, $m, 1, $y);

		// Échéance du mois précédent : le $vatdueday du mois en cours
		$maxDay = (int) dol_print_date(dol_get_last_day($y, $m), '%d');
		$legalDue = dol_mktime(12, 0, 0, $m, min($vatdueday, $maxDay), $y);
		$acc = accountancytoolboxAccountantDue('tva', $legalDue);
		$effectiveDue = dol_mktime(
			23,
			59,
			59,
			(int) dol_print_date($acc['date'], '%m'),
			(int) dol_print_date($acc['date'], '%d'),
			(int) dol_print_date($acc['date'], '%Y')
		);

		if ($now <= $effectiveDue) {
			// Le mois précédent (ex. octobre en novembre avant le 24) est la période en cours de traitement
			$cutoffTs = dol_time_plus_duree($firstDayCurrentMonth, -1, 'm');
		} else {
			// L'échéance TVA du mois précédent est dépassée : le mois précédent passe en retard
			$cutoffTs = $firstDayCurrentMonth;
		}
	}

	// Veille de la date pivot (pour le filtre search_date_end dans les listes Dolibarr)
	$lastLateDayTs = $cutoffTs - 1;

	return array(
		'cutoff_ts' => $cutoffTs,
		'last_late_day_ts' => $lastLateDayTs,
		'due_ts' => $effectiveDue,
		'period_label' => dol_print_date($cutoffTs, 'day'),
	);
}

/**
 * Onglets communs aux pages d'audit comptable
 *
 * @return array
 */
function accountancytoolboxAuditPrepareHead()
{
    global $langs;

    $moduleBaseUrl = accountancytoolboxBaseUrl();

    $h = 0;
    $head = array();

    $head[$h][0] = $moduleBaseUrl.'/audit/audit_chart.php';
    $head[$h][1] = $langs->trans("ATB_AuditTabChart");
    $head[$h][2] = 'auditchart';
    $h++;

    $head[$h][0] = $moduleBaseUrl.'/audit/audit_defaults.php';
    $head[$h][1] = $langs->trans("ATB_AuditTabDefaults");
    $head[$h][2] = 'auditdefaults';
    $h++;

    $head[$h][0] = $moduleBaseUrl.'/audit/audit_situation.php';
    $head[$h][1] = $langs->trans("ATB_AuditTabSituation");
    $head[$h][2] = 'auditsituation';
    $h++;

    return $head;
}

/**
 * Bandeau de synthèse affiché en haut de chaque page d'audit : Erreur / Avertissement / Conforme
 *
 * @param  int $nbErrors   Nombre d'erreurs
 * @param  int $nbWarnings Nombre d'avertissements
 * @param  int $nbOk       Nombre de points conformes
 * @return string          HTML
 */
function accountancytoolboxPrintAuditSummary($nbErrors, $nbWarnings, $nbOk)
{
    global $langs;

    $items = array(
            array(
                    'label' => $langs->trans('Error'),
                    'count' => (int) $nbErrors,
                    'type'  => ((int) $nbErrors > 0 ? 'danger' : 'secondary'),
                    'icon'  => 'times-circle',
                    'color' => ((int) $nbErrors > 0 ? '#b91c1c' : '#6b7280'),
                    'bg'    => ((int) $nbErrors > 0 ? '#fef2f2' : '#f9fafb'),
                    'border'=> ((int) $nbErrors > 0 ? '#fecaca' : '#e5e7eb'),
            ),
            array(
                    'label' => $langs->trans('Warning'),
                    'count' => (int) $nbWarnings,
                    'type'  => ((int) $nbWarnings > 0 ? 'warning' : 'secondary'),
                    'icon'  => 'exclamation-triangle',
                    'color' => ((int) $nbWarnings > 0 ? '#b45309' : '#6b7280'),
                    'bg'    => ((int) $nbWarnings > 0 ? '#fffbeb' : '#f9fafb'),
                    'border'=> ((int) $nbWarnings > 0 ? '#fde68a' : '#e5e7eb'),
            ),
            array(
                    'label' => $langs->trans('AuditStatusConforme'),
                    'count' => (int) $nbOk,
                    'type'  => 'success',
                    'icon'  => 'check-circle',
                    'color' => '#15803d',
                    'bg'    => '#f0fdf4',
                    'border'=> '#bbf7d0',
            ),
    );

    $out = '<div class="audit-summary-bar" style="display:flex; flex-wrap:wrap; gap:12px; margin:12px 0 18px 0;">';
    foreach ($items as $it) {
        $out .= '<div style="flex:1 1 180px; display:flex; align-items:center; justify-content:space-between; padding:12px 16px; border-radius:8px; background:'.$it['bg'].'; border:1px solid '.$it['border'].';">';
        $out .= '<div style="display:flex; align-items:center; gap:10px; color:'.$it['color'].'; font-weight:600;">';
        $out .= '<span class="fa fa-'.$it['icon'].'" style="font-size:1.25em;"></span>';
        $out .= '<span>'.dol_escape_htmltag($it['label']).'</span>';
        $out .= '</div>';
        $out .= dolGetBadge($it['count'], '', $it['type'], 'pill');
        $out .= '</div>';
    }
    $out .= '</div>';

    return $out;
}

/**
 * Calcule les indicateurs rapides d'audit pour les tuiles natives du dashboard (index.php)
 *
 * @param  DoliDB $db   Base de données
 * @param  User   $user Utilisateur courant
 * @return string       HTML des cartes KPI d'audit avec la structure native Dolibarr (.info-box)
 */
function accountancytoolboxGetAuditTilesHtml($db, $user)
{
    global $conf, $langs;

    if (!isModEnabled('accounting') || !$user->hasRight('accounting', 'mouvements', 'lire')) {
        return '';
    }

    $langs->loadLangs(array('accountancytoolbox@accountancytoolbox', 'accountancy'));

    $openedDashBoardSize = getDolGlobalString('MAIN_USE_BIG_OPENED_DASH_BOARD') ? '' : 'info-box-sm';

    // 1. Audit Plan Comptable
    $pcgVersion = '';
    $chartId = getDolGlobalInt('CHARTOFACCOUNTS');
    if ($chartId > 0) {
        $res = $db->query("SELECT pcg_version FROM ".$db->prefix()."accounting_system WHERE rowid = ".((int) $chartId));
        if ($res && ($obj = $db->fetch_object($res))) {
            $pcgVersion = $obj->pcg_version;
        }
    }
    $library = new AuditChartLibrary($db, $conf->entity);
    $suggested = AuditChartLibrary::suggest(getDolGlobalString('MAIN_INFO_SOCIETE_FORME_JURIDIQUE'));
    $cmp = $library->compare($suggested, $pcgVersion);

    $chartErrors = ($pcgVersion === '' ? 1 : 0) + count($cmp['missing']);
    $chartWarnings = count($cmp['inactive']) + count($cmp['used']) + count($cmp['relabel']);
    $chartOk = count($cmp['present']);

    // 2. Audit Comptes par défaut
    $charts = AuditChartLibrary::charts();
    $family = $suggested;
    foreach ($charts as $c => $def) {
        if ($def['pcg_version'] === $pcgVersion) {
            $family = $c;
        }
    }
    $asso = (!empty($charts[$family]['statements']) && $charts[$family]['statements'] === 'asso');
    $dolibarrAccounts = ($pcgVersion !== '' ? $library->dolibarrAccounts($pcgVersion) : array());
    $defaultsObj = new AuditDefaults($db, $conf->entity);
    $defaultRows = $defaultsObj->analyze($dolibarrAccounts, $asso, AuditChartLibrary::accounts($family));

    $defErrors = 0;
    $defWarnings = 0;
    $defOk = 0;
    foreach ($defaultRows as $row) {
        if (in_array($row['status'], array('wrong', 'notinchart'), true)) {
            $defErrors++;
        } elseif ($row['status'] === 'missing') {
            $defWarnings++;
        } else {
            $defOk++;
        }
    }

    // 3. Audit Situation & Grand Livre
    $control = new AuditSituation($db, $conf->entity, getEntity('accountancy'));
    $control->loadContext();
    $control->checkSettings();
    $control->checkThirdpartiesAndProducts();
    $control->checkBankSetupOnly();
    $quickSummary = $control->findings->summary();

    $sitErrors = $quickSummary['error'];
    $sitWarnings = $quickSummary['warning'] + $quickSummary['info'];
    $sitOk = $quickSummary['passed'];

    $cachedLedger = json_decode(getDolGlobalString('ACCOUNTANCYTOOLBOX_LAST_LEDGER_AUDIT'), true);
    if (is_array($cachedLedger)) {
        $sitErrors += (int) ($cachedLedger['error'] ?? 0);
        $sitWarnings += (int) ($cachedLedger['warning'] ?? 0) + (int) ($cachedLedger['info'] ?? 0);
        $sitOk += (int) ($cachedLedger['passed'] ?? 0);
    }

    $moduleBaseUrl = accountancytoolboxBaseUrl();

    $auditBoards = array(
            array(
                    'key'      => 'audit_chart',
                    'title'    => $langs->transnoentitiesnoconv('ATB_AuditTileChartTitle'),
                    'url'      => $moduleBaseUrl.'/audit/audit_chart.php',
                    'icon'     => 'fas fa-sitemap',
                    'bg_class' => 'bg-infobox-accounting',
                    'errors'   => $chartErrors,
                    'warnings' => $chartWarnings,
                    'ok'       => $chartOk,
            ),
            array(
                    'key'      => 'audit_defaults',
                    'title'    => $langs->transnoentitiesnoconv('ATB_AuditTileDefaultsTitle'),
                    'url'      => $moduleBaseUrl.'/audit/audit_defaults.php',
                    'icon'     => 'fas fa-sliders-h',
                    'bg_class' => 'bg-infobox-bank_account',
                    'errors'   => $defErrors,
                    'warnings' => $defWarnings,
                    'ok'       => $defOk,
            ),
            array(
                    'key'      => 'audit_situation',
                    'title'    => $langs->transnoentitiesnoconv('ATB_AuditTileSituationTitle'),
                    'url'      => $moduleBaseUrl.'/audit/audit_situation.php',
                    'icon'     => 'fas fa-clipboard-check',
                    'bg_class' => 'bg-infobox-project',
                    'errors'   => $sitErrors,
                    'warnings' => $sitWarnings,
                    'ok'       => $sitOk,
            ),
    );

    $html = '<div class="opened-dash-board-wrap"><div class="box-flex-container">'."\n";

    foreach ($auditBoards as $board) {
        $titleEsc = dol_escape_htmltag($board['title']);
        $urlEsc = dol_escape_htmltag($board['url']);

        $html .= '<div class="box-flex-item"><div class="box-flex-item-with-margin">'."\n";
        $html .= '	<div class="info-box '.$openedDashBoardSize.'">'."\n";
        $html .= '		<a href="'.$urlEsc.'" class="info-box-icon '.$board['bg_class'].'" style="text-decoration:none;">'."\n";
        $html .= '			<i class="'.$board['icon'].'"></i>'."\n";
        $html .= '		</a>'."\n";
        $html .= '		<div class="info-box-content">'."\n";
        $html .= '			<div class="info-box-title" title="'.$titleEsc.'">'."\n";
        $html .= '				<a href="'.$urlEsc.'" class="info-box-text info-box-text-a" style="font-weight:inherit; color:inherit;">'.$titleEsc.'</a>'."\n";
        $html .= '			</div>'."\n";
        $html .= '			<div class="info-box-lines">'."\n";

        // Ligne 1 : Erreurs
        $errBadgeClass = ($board['errors'] > 0) ? 'badge badge-danger' : 'opacitymedium';
        $html .= '				<div class="info-box-line spanoverflow nowrap">';
        $html .= '					<a href="'.$urlEsc.'" class="info-box-text info-box-text-a"><div class="marginrightonly inline-block valignmiddle info-box-line-text">'.$langs->trans('Error').'</div></a>';
        $html .= '					<div class="inline-block nowraponall"><a href="'.$urlEsc.'" class="info-box-text info-box-text-a"><span class="'.$errBadgeClass.'">'.$board['errors'].'</span></a></div>';
        $html .= '				</div>'."\n";

        // Ligne 2 : Alertes / Avertissements
        $warnBadgeClass = ($board['warnings'] > 0) ? 'badge badge-warning' : 'opacitymedium';
        $html .= '				<div class="info-box-line spanoverflow nowrap">';
        $html .= '					<a href="'.$urlEsc.'" class="info-box-text info-box-text-a"><div class="marginrightonly inline-block valignmiddle info-box-line-text">'.$langs->trans('Warning').'</div></a>';
        $html .= '					<div class="inline-block nowraponall"><a href="'.$urlEsc.'" class="info-box-text info-box-text-a"><span class="'.$warnBadgeClass.'">'.$board['warnings'].'</span></a></div>';
        $html .= '				</div>'."\n";

        // Ligne 3 : Conformes
        $okBadgeClass = ($board['ok'] > 0) ? 'badge badge-success' : 'opacitymedium';
        $html .= '				<div class="info-box-line spanoverflow nowrap">';
        $html .= '					<a href="'.$urlEsc.'" class="info-box-text info-box-text-a"><div class="marginrightonly inline-block valignmiddle info-box-line-text">'.$langs->trans('ATB_AuditStatusConforme').'</div></a>';
        $html .= '					<div class="inline-block nowraponall"><a href="'.$urlEsc.'" class="info-box-text info-box-text-a"><span class="'.$okBadgeClass.'">'.$board['ok'].'</span></a></div>';
        $html .= '				</div>'."\n";

        $html .= '			</div><!-- /.info-box-lines -->'."\n";
        $html .= '		</div><!-- /.info-box-content -->'."\n";
        $html .= '	</div><!-- /.info-box -->'."\n";
        $html .= '</div><!-- /.box-flex-item-with-margin -->'."\n";
        $html .= '</div><!-- /.box-flex-item -->'."\n";
    }

    // Éléments filler Dolibarr identiques à accountancytoolboxGetTiles()
    for ($i = 0; $i < 4; $i++) {
        $html .= '<div class="box-flex-item filler"></div>';
    }

    $html .= '</div></div>'."\n";

    return $html;
}

/**
 * Retourne l'URL de base réelle du module accountancytoolbox (avec /custom ou /shared_custom)
 *
 * @return string
 */
function accountancytoolboxBaseUrl()
{
    // 1. Si dol_buildpath trouve déjà un préfixe (/custom ou /shared_custom), on le garde
    $built = dirname(dol_buildpath('/accountancytoolbox/index.php', 1));
    if ($built !== '/accountancytoolbox' && $built !== DOL_URL_ROOT.'/accountancytoolbox') {
        return rtrim($built, '/');
    }

    // 2. Sinon, on extrait le chemin réel avant /accountancytoolbox depuis l'URL courante du navigateur
    $script = !empty($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : (!empty($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '');
    if (preg_match('#^(.*?/accountancytoolbox)(?:/|$)#', $script, $m)) {
        return rtrim($m[1], '/');
    }

    return rtrim($built, '/');
}

/**
 * Return the HTML of the dashboard tiles using Dolibarr native dashboard structure.
 *
 * @param	DoliDB	$db				Database handler
 * @param	User	$user			Current user
 * @param	string	$closureTileHtml	Optional HTML content for the closure score tile
 * @return	string					HTML of the tiles grid
 */
function accountancytoolboxGetTiles($db, $user, $closureTileHtml = '')
{
    global $conf, $langs;

    $langs->loadLangs(array("accountancytoolbox@accountancytoolbox", "accountancy", "bills", "trips", "companies"));

    $openedDashBoardSize = getDolGlobalString('MAIN_USE_BIG_OPENED_DASH_BOARD') ? '' : 'info-box-sm';
    $dashboardgroups = array();

    // -------------------------------------------------------------------------
    // 1. Tuile "Préparation clôture" (en 1re position sur la ligne)
    // -------------------------------------------------------------------------
    if (!empty($closureTileHtml)) {
        $dashboardgroups['accountancytoolbox_closure'] = array(
                'custom_html' => $closureTileHtml,
                'boards'      => array(true),
        );
    }

    // -------------------------------------------------------------------------
    // 2. Tuile "À traiter" (en 2e position sur la ligne : liaisons en attente + retard TVA)
    // -------------------------------------------------------------------------
    if (isModEnabled('accounting') && $user->hasRight('accounting', 'bind', 'write')) {
        $todoBoards = array();
        $lateInfo = accountancytoolboxGetAccountingLateCutoff();
        $cutoffSqlDate = $db->idate($lateInfo['cutoff_ts']);
        $startBindingTs = getDolGlobalInt('ACCOUNTING_DATE_START_BINDING');

        // Paramètres GET de fin de période pour le lien sur le badge de retard
        $lateEndParams = 'search_date_endday='.((int) dol_print_date($lateInfo['last_late_day_ts'], '%d'));
        $lateEndParams .= '&search_date_endmonth='.((int) dol_print_date($lateInfo['last_late_day_ts'], '%m'));
        $lateEndParams .= '&search_date_endyear='.((int) dol_print_date($lateInfo['last_late_day_ts'], '%Y'));

        $lateTooltip = sprintf(
                $langs->trans("AccountancyToolboxLateBindingTooltip"),
                dol_print_date($lateInfo['cutoff_ts'], 'day'),
                dol_print_date($lateInfo['due_ts'], 'day')
        );

        // 2a. Liaisons factures clients
        if (isModEnabled('invoice')) {
            $sqlBase = "SELECT COUNT(l.rowid) as nb";
            $sqlBase .= " FROM ".MAIN_DB_PREFIX."facture as f";
            $sqlBase .= " INNER JOIN ".MAIN_DB_PREFIX."facturedet as l ON f.rowid = l.fk_facture";
            $sqlBase .= " WHERE f.fk_statut > 0 AND l.fk_code_ventilation <= 0 AND l.product_type <= 2";
            $sqlBase .= " AND f.entity IN (".getEntity('invoice', 0).")";
            if (getDolGlobalString('FACTURE_DEPOSITS_ARE_JUST_PAYMENTS')) {
                $sqlBase .= " AND f.type IN (0, 1, 2, 3, 5)";
            }
            if ($startBindingTs) {
                $sqlBase .= " AND f.datef >= '".$db->idate($startBindingTs)."'";
            }

            $board = new stdClass();
            $board->label = $langs->trans("PendingCustomerInvoiceBindings");
            $board->labelShort = $langs->trans("PendingCustomerInvoiceBindings");
            $board->nbtodo = accountancytoolboxCount($db, $sqlBase);
            $board->nbtodolate = accountancytoolboxCount($db, $sqlBase." AND f.datef < '".$cutoffSqlDate."'");
            $board->url = DOL_URL_ROOT.'/accountancy/customer/list.php';
            $board->url_late = DOL_URL_ROOT.'/accountancy/customer/list.php?'.$lateEndParams;
            $board->late_tooltip = $lateTooltip;
            $todoBoards[] = $board;
        }

        // 2b. Liaisons factures fournisseurs
        if (isModEnabled('supplier_invoice')) {
            $sqlBase = "SELECT COUNT(l.rowid) as nb";
            $sqlBase .= " FROM ".MAIN_DB_PREFIX."facture_fourn as f";
            $sqlBase .= " INNER JOIN ".MAIN_DB_PREFIX."facture_fourn_det as l ON f.rowid = l.fk_facture_fourn";
            $sqlBase .= " WHERE f.fk_statut > 0 AND l.fk_code_ventilation <= 0 AND l.product_type <= 2";
            $sqlBase .= " AND f.entity IN (".getEntity('supplier_invoice', 0).")";
            if ($startBindingTs) {
                $sqlBase .= " AND f.datef >= '".$db->idate($startBindingTs)."'";
            }

            $board = new stdClass();
            $board->label = $langs->trans("PendingSupplierInvoiceBindings");
            $board->labelShort = $langs->trans("PendingSupplierInvoiceBindings");
            $board->nbtodo = accountancytoolboxCount($db, $sqlBase);
            $board->nbtodolate = accountancytoolboxCount($db, $sqlBase." AND f.datef < '".$cutoffSqlDate."'");
            $board->url = DOL_URL_ROOT.'/accountancy/supplier/list.php';
            $board->url_late = DOL_URL_ROOT.'/accountancy/supplier/list.php?'.$lateEndParams;
            $board->late_tooltip = $lateTooltip;
            $todoBoards[] = $board;
        }

        // 2c. Liaisons notes de frais
        if (isModEnabled('expensereport')) {
            $sqlBase = "SELECT COUNT(erd.rowid) as nb";
            $sqlBase .= " FROM ".MAIN_DB_PREFIX."expensereport as er";
            $sqlBase .= " INNER JOIN ".MAIN_DB_PREFIX."expensereport_det as erd ON er.rowid = erd.fk_expensereport";
            $sqlBase .= " WHERE er.fk_statut IN (5, 6) AND erd.fk_code_ventilation <= 0";
            $sqlBase .= " AND er.entity IN (".getEntity('expensereport', 0).")";
            if ($startBindingTs) {
                $sqlBase .= " AND COALESCE(erd.date, er.date_debut) >= '".$db->idate($startBindingTs)."'";
            }

            $board = new stdClass();
            $board->label = $langs->trans("PendingExpenseReportBindings");
            $board->labelShort = $langs->trans("PendingExpenseReportBindings");
            $board->nbtodo = accountancytoolboxCount($db, $sqlBase);
            $board->nbtodolate = accountancytoolboxCount($db, $sqlBase." AND COALESCE(erd.date, er.date_debut) < '".$cutoffSqlDate."'");
            $board->url = DOL_URL_ROOT.'/accountancy/expensereport/list.php';
            $board->url_late = DOL_URL_ROOT.'/accountancy/expensereport/list.php?'.$lateEndParams;
            $board->late_tooltip = $lateTooltip;
            $todoBoards[] = $board;
        }

        if (!empty($todoBoards)) {
            $dashboardgroups['accountancytoolbox_todo'] = array(
                    'groupName' => $langs->trans("AccountancyToolboxTodoTitle"),
                    'icon' => 'fa fa-tasks',
                    'boards' => $todoBoards,
            );
        }
    }

    // -------------------------------------------------------------------------
    // 3. Tuile "Configuration à faire" (en 3e position sur la ligne)
    // -------------------------------------------------------------------------
    if ($user->hasRight('societe', 'lire')) {
        $configBoards = array();

        $sqlCus = "SELECT COUNT(s.rowid) as nb FROM ".MAIN_DB_PREFIX."societe as s";
        $sqlCus .= " WHERE s.entity IN (".getEntity('societe').")";
        $sqlCus .= " AND s.client IN (1, 3) AND s.status = 1";
        $sqlCus .= " AND (s.code_compta IS NULL OR s.code_compta = '')";

        $boardCus = new stdClass();
        $boardCus->label = $langs->trans("CustomersWithoutAuxAccount");
        $boardCus->labelShort = $langs->trans("CustomersWithoutAuxAccount");
        $boardCus->nbtodo = accountancytoolboxCount($db, $sqlCus);
        $boardCus->nbtodolate = 0;
        $boardCus->url = dol_buildpath('/accountancytoolbox/renumbering.php', 1).'?type=c&search_empty_code_compta=1';
        $boardCus->url_late = '';
        $configBoards[] = $boardCus;

        if ($user->hasRight('fournisseur', 'lire')) {
            $sqlSup = "SELECT COUNT(s.rowid) as nb FROM ".MAIN_DB_PREFIX."societe as s";
            $sqlSup .= " WHERE s.entity IN (".getEntity('societe').")";
            $sqlSup .= " AND s.fournisseur = 1 AND s.status = 1";
            $sqlSup .= " AND (s.code_compta_fournisseur IS NULL OR s.code_compta_fournisseur = '')";

            $boardSup = new stdClass();
            $boardSup->label = $langs->trans("SuppliersWithoutAuxAccount");
            $boardSup->labelShort = $langs->trans("SuppliersWithoutAuxAccount");
            $boardSup->nbtodo = accountancytoolboxCount($db, $sqlSup);
            $boardSup->nbtodolate = 0;
            $boardSup->url = dol_buildpath('/accountancytoolbox/renumbering.php', 1).'?type=f&search_empty_code_compta_fournisseur=1';
            $boardSup->url_late = '';
            $configBoards[] = $boardSup;
        }

        if (isModEnabled('expensereport') && $user->admin) {
            $sqlFee = "SELECT COUNT(f.id) as nb FROM ".MAIN_DB_PREFIX."c_type_fees as f";
            $sqlFee .= " WHERE f.active = 1";
            $sqlFee .= " AND (f.accountancy_code IS NULL OR f.accountancy_code = '' OR f.accountancy_code = '-1')";

            $boardFee = new stdClass();
            $boardFee->label = $langs->trans("ExpenseFeeTypesWithoutAccount");
            $boardFee->labelShort = $langs->trans("ExpenseFeeTypesWithoutAccount");
            $boardFee->nbtodo = accountancytoolboxCount($db, $sqlFee);
            $boardFee->nbtodolate = 0;
            $boardFee->url = dol_buildpath('/accountancytoolbox/tva/admin/fees_rates.php', 1).'?search_active=1&search_empty_account=1';
            $boardFee->url_late = '';
            $configBoards[] = $boardFee;
        }

        $dashboardgroups['accountancytoolbox_config'] = array(
                'groupName' => $langs->trans("AccountancyToolboxConfigTodoTitle"),
                'icon' => 'fa fa-cogs',
                'boards' => $configBoards,
        );
    }

    // -------------------------------------------------------------------------
    // Rendu HTML natif du dashboard Dolibarr
    // -------------------------------------------------------------------------
    $openedDashBoard = '<div class="opened-dash-board-wrap"><div class="box-flex-container">'."\n";

    foreach ($dashboardgroups as $groupKey => $groupElement) {
        if (empty($groupElement['boards'])) {
            continue;
        }

        if (!empty($groupElement['custom_html'])) {
            $openedDashBoard .= '<div class="box-flex-item"><div class="box-flex-item-with-margin">'."\n";
            $openedDashBoard .= $groupElement['custom_html']."\n";
            $openedDashBoard .= '</div><!-- /.box-flex-item-with-margin -->'."\n";
            $openedDashBoard .= '</div><!-- /.box-flex-item -->'."\n";
            continue;
        }

        $groupName = $groupElement['groupName'];
        $groupKeyLowerCase = strtolower($groupKey);

        $openedDashBoard .= '<div class="box-flex-item"><div class="box-flex-item-with-margin">'."\n";
        $openedDashBoard .= '	<div class="info-box '.$openedDashBoardSize.'">'."\n";
        $openedDashBoard .= '		<span class="info-box-icon bg-infobox-'.$groupKeyLowerCase.'">'."\n";
        $openedDashBoard .= '		<i class="'.$groupElement['icon'].'"></i>'."\n";
        $openedDashBoard .= '		</span>'."\n";
        $openedDashBoard .= '		<div class="info-box-content">'."\n";
        $openedDashBoard .= '			<div class="info-box-title" title="'.dol_escape_htmltag($groupName).'">'.$groupName.'</div>'."\n";
        $openedDashBoard .= '			<div class="info-box-lines">'."\n";

        foreach ($groupElement['boards'] as $board) {
            $openedDashBoard .= '<div class="info-box-line spanoverflow nowrap">';

            $infoName = '<div class="marginrightonly inline-block valignmiddle info-box-line-text" title="'.dol_escape_htmltag($board->label).'">'.$board->labelShort.'</div>';
            $nbtodClass = ($board->nbtodo > 0) ? 'badge badge-info' : 'opacitymedium';
            $labeltoshow = $board->label.' ('.$board->nbtodo.')';

            $openedDashBoard .= '<a href="'.$board->url.'" class="info-box-text info-box-text-a">';
            $openedDashBoard .= $infoName;
            $openedDashBoard .= '</a>';
            $openedDashBoard .= '<div class="inline-block nowraponall">';
            $openedDashBoard .= '<a href="'.$board->url.'" class="info-box-text info-box-text-a">';
            $openedDashBoard .= '<span class="classfortooltip'.($nbtodClass ? ' '.$nbtodClass : '').'" title="'.dol_escape_htmltag($labeltoshow).'">';
            $openedDashBoard .= $board->nbtodo;
            $openedDashBoard .= '</span>';
            $openedDashBoard .= '</a>';

            if (!empty($board->nbtodolate) && $board->nbtodolate > 0) {
                $titleLate = !empty($board->late_tooltip) ? $board->late_tooltip : $langs->trans("NActionsLate", $board->nbtodolate);
                $textLate = '<span title="'.dol_escape_htmltag($titleLate).'" class="classfortooltip badge badge-warning">';
                $textLate .= '<i class="fa fa-exclamation-triangle hideonsmartphone"></i> '.$board->nbtodolate;
                $textLate .= '</span>';

                if (!empty($board->url_late)) {
                    $openedDashBoard .= '</div>';
                    $openedDashBoard .= ' <div class="inline-block"><a href="'.$board->url_late.'" class="info-box-text info-box-text-a paddingleft">';
                    $openedDashBoard .= $textLate;
                    $openedDashBoard .= '</a>';
                } else {
                    $openedDashBoard .= ' '.$textLate;
                }
            }

            $openedDashBoard .= '</div>'."\n";
            $openedDashBoard .= '</div>'."\n"; // info-box-line
        }

        $openedDashBoard .= '			</div><!-- /.info-box-lines --></div><!-- /.info-box-content -->'."\n";
        $openedDashBoard .= '	</div><!-- /.info-box -->'."\n";
        $openedDashBoard .= '</div><!-- /.box-flex-item-with-margin -->'."\n";
        $openedDashBoard .= '</div><!-- /.box-flex-item -->'."\n";
    }

    // Éléments filler Dolibarr pour préserver la largeur des tuiles en flexbox
    for ($i = 0; $i < 4; $i++) {
        $openedDashBoard .= '<div class="box-flex-item filler"></div>';
    }

    $openedDashBoard .= '</div></div>'."\n";

    return $openedDashBoard;
}

/**
 * Run a "SELECT COUNT(*) as nb" query and return the number.
 *
 * @param	DoliDB	$db		Database handler
 * @param	string	$sql	SQL query returning a column "nb"
 * @return	int				Count, or -1 on error
 */
function accountancytoolboxCount($db, $sql)
{
	$resql = $db->query($sql);
	if (!$resql) {
		dol_print_error($db);
		return -1;
	}
	$obj = $db->fetch_object($resql);
	$db->free($resql);
	return $obj ? (int) $obj->nb : 0;
}

/**
 * Retourne l'échéance à afficher selon que la mission est confiée au cabinet ou non.
 *
 * @param string $key      Clé de la mission : tva, isinstalment, isbalance, cfe, cvaeinstalment1, cvaeinstalment2, cvaebalance, das2
 * @param int    $legalTs  Date limite légale (timestamp)
 * @return array           array('date' => timestamp à afficher, 'byfirm' => bool)
 */
function accountancytoolboxAccountantDue($key, $legalTs)
{
	$const = 'DEADLINE_FR_ACCOUNTANT'.strtoupper($key);
	if (!getDolGlobalInt($const)) {
		return array('date' => $legalTs, 'byfirm' => false);
	}
	$val = getDolGlobalInt($const.'DAY', $key === 'tva' ? 5 : 7);
	if ($key === 'tva') {
		// Jour fixe du mois, dans le mois de l'échéance légale
		$y = (int) dol_print_date($legalTs, '%Y');
		$m = (int) dol_print_date($legalTs, '%m');
		$ts = dol_mktime(12, 0, 0, $m, min(max($val, 1), 31), $y);
	} else {
		// X jours avant la date légale
		$ts = dol_time_plus_duree($legalTs, -$val, 'd');
	}
	return array('date' => min($ts, $legalTs), 'byfirm' => true);
}

/**
 * Prepare admin pages header
 *
 * @return array
 */
function capitalsharedPrepareHead($object)
{
	global $db, $langs, $conf, $user;

	$langs->load("accountancytoolbox@accountancytoolbox");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/accountancytoolbox/capital/card.php", 1).'?rowid='.$object->id;
	$head[$h][1] = $langs->trans("AccountancyToolboxTabCapital");
	$head[$h][2] = 'card';
	$h++;

	$nbNote = 0;
	if (!empty($object->note_private)) {
		$nbNote++;
	}
	$head[$h][0] = dol_buildpath('/accountancytoolbox/capital/note.php', 1).'?rowid='.$object->id;
	$head[$h][1] = $langs->trans('Note');
	if ($nbNote > 0) {
		$head[$h][1] .= (($nbNote <= 1) ? '' : '<span class="badge marginleftonlyshort">'.$nbNote.'</span>');
	}
	$head[$h][2] = 'note';
	$h++;

	require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
	$upload_dir = $conf->accountancytoolbox->dir_output.'/capital/'.$object->id;
	$nbFiles = count(dol_dir_list($upload_dir, 'files', 0, '', '(\.meta|_preview.*\.png)$'));
	$head[$h][0] = dol_buildpath('/accountancytoolbox/capital/document.php', 1).'?rowid='.$object->id;
	$head[$h][1] = $langs->trans("Documents");
	if ($nbFiles > 0) {
		$head[$h][1] .= '<span class="badge marginleftonlyshort">'.$nbFiles.'</span>';
	}
	$head[$h][2] = 'documents';
	$h++;

	$nbEvent = 0;
	if (isModEnabled('agenda')) {
		$sql = "SELECT COUNT(id) as nb FROM ".MAIN_DB_PREFIX."actioncomm";
		$sql .= " WHERE fk_element = ".((int) $object->id);
		$sql .= " AND elementtype = 'capitalshareholder@accountancytoolbox'";
		$resql = $db->query($sql);
		if ($resql) {
			$obj = $db->fetch_object($resql);
			$nbEvent = $obj->nb;
		}
	}
	$head[$h][0] = dol_buildpath('/accountancytoolbox/capital/agenda.php', 1).'?rowid='.$object->id;
	$head[$h][1] = $langs->trans("Events");
	if ($nbEvent > 0) {
		$head[$h][1] .= '<span class="badge marginleftonlyshort">'.$nbEvent.'</span>';
	}
	$head[$h][2] = 'agenda';
	$h++;

	complete_head_from_modules($conf, $langs, $object, $head, $h, 'capitalshareholder@accountancytoolbox');
	complete_head_from_modules($conf, $langs, $object, $head, $h, 'capitalshareholder@accountancytoolbox', 'remove');

	return $head;
}

/* =====================================================================
 * Portail comptable
 * ===================================================================== */

function portalAdminPrepareHead()
{
	global $langs, $conf, $user;

	$langs->loadLangs(array('accountancytoolbox@accountancytoolbox', 'portal@accountancytoolbox'));
	$head = array();
	$h = 0;
	$head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal.php', 1);
	$head[$h][1] = $langs->trans('ATBPortalSidebarTitle');
	$head[$h][2] = 'settings';
	$h++;

    if (getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED')) {
        $head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal_invitations.php', 1);
        $head[$h][1] = $langs->trans('Invitations');
        $head[$h][2] = 'invitations';
        $h++;
        $head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal_accounts.php', 1);
        $head[$h][1] = $langs->trans('PortalAccounts');
        $head[$h][2] = 'accounts';
        $h++;
        $head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal_transmissions.php', 1);
        $head[$h][1] = $langs->trans('Transmissions');
        $head[$h][2] = 'transmissions';
        $h++;
        $head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal_journal.php', 1);
        $head[$h][1] = $langs->trans('ATBPortalJournalTab');
        $head[$h][2] = 'journal';
        $h++;
    }

	return $head;
}

/**
 * Libellé lisible d'un type d'événement d'audit (source unique des libellés).
 *
 * @param Translate $langs Traducteur
 * @param string    $type  Code de l'événement
 * @return string
 */
function portalEventLabel($langs, $type)
{
	$type = (string) $type;
	$key = 'ATBPortalEvent_'.$type;
	$label = $langs->trans($key);
	if ($label !== $key) {
		return $label;
	}
	// Événements natifs Dolibarr journalisés avec le préfixe dolibarr_ (ex. dolibarr_BILL_VALIDATE)
	if (strpos($type, 'dolibarr_') === 0) {
		return substr($type, strlen('dolibarr_'));
	}
	return $type;
}

/**
 * Classe CSS du badge de résultat d'un événement d'audit.
 *
 * @param string $result success|failure|blocked
 * @return string
 */
function portalEventResultCss($result)
{
	switch ((string) $result) {
		case 'failure':
			return 'cp-badge cp-badge--ko';
		case 'blocked':
			return 'cp-badge cp-badge--warn';
		default:
			return 'cp-badge cp-badge--ok';
	}
}

/**
 * Return public portal base URL.
 *
 * @return string
 */
function portalPublicBaseUrl()
{
	$custom = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_BASE_URL');
	if ($custom !== '') {
		return rtrim($custom, '/');
	}

	return rtrim(dol_buildpath('/accountancytoolbox/public', 2), '/');
}

/**
 * Return a stable hash for an IP without storing the raw IP.
 *
 * @param string $ip IP address
 * @return string
 */
function portalHashIp($ip)
{
	$salt = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_AUDIT_SALT');
	if ($salt === '') {
		$salt = getDolGlobalString('MAIN_SECURITY_SALT');
	}
	return hash('sha256', $salt.'|'.$ip);
}

/**
 * Check a comma-separated permission/scopes list.
 *
 * @param string $csv CSV list
 * @param string $permission Permission to check
 * @return bool
 */
function portalCsvHas($csv, $permission)
{
	$items = array_filter(array_map('trim', explode(',', (string) $csv)));
	return in_array($permission, $items, true) || in_array('*', $items, true);
}

/**
 * Return supported portal languages.
 *
 * @return array<string,string>
 */
function portalSupportedLanguages()
{
	return array(
		'fr_FR' => 'Français',
		'en_US' => 'English',
		'de_DE' => 'Deutsch',
		'es_ES' => 'Español',
		'it_IT' => 'Italiano',
	);
}

/**
 * Generate UUID v4.
 *
 * @return string
 */
function portalUuidV4()
{
	$data = random_bytes(16);
	$data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
	$data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
	return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/**
 * Resolve the portal sender e-mail address.
 *
 * Order: configured value, then the Dolibarr company e-mail, then the global
 * Dolibarr sender. The value stays editable in the module setup page.
 *
 * @return string
 */
function portalEmailFrom()
{
	global $mysoc;

	$from = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_FROM');
	if ($from === '') {
		$from = (is_object($mysoc) && !empty($mysoc->email)) ? $mysoc->email : getDolGlobalString('MAIN_MAIL_EMAIL_FROM');
	}
	return $from;
}

/**
 * Build the company signature block from the Dolibarr company (mysoc).
 *
 * @return string Plain-text signature, "\n" separated (no trailing newline)
 */
function portalCompanySignature()
{
	global $mysoc;

	if (!is_object($mysoc)) {
		return '';
	}
	$lines = array();
	if (!empty($mysoc->name)) {
		$lines[] = $mysoc->name;
	}
	$address = trim((string) ($mysoc->address ?? ''));
	if ($address !== '') {
		$lines[] = str_replace(array("\r\n", "\r", "\n"), ' ', $address);
	}
	$cityLine = trim(((string) ($mysoc->zip ?? '')).' '.((string) ($mysoc->town ?? '')));
	if ($cityLine !== '') {
		$lines[] = $cityLine;
	}
	if (!empty($mysoc->phone)) {
		$lines[] = $mysoc->phone;
	}
	if (!empty($mysoc->email)) {
		$lines[] = $mysoc->email;
	}
	if (!empty($mysoc->url)) {
		$lines[] = $mysoc->url;
	}
	return implode("\n", $lines);
}

/**
 * Build the default explanatory message sent to the accountant.
 *
 * Used to pre-fill ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY. Returns HTML (the field is edited
 * with the native Dolibarr WYSIWYG editor and the e-mails are sent as HTML).
 * The DoliCompta+ credit stays appended by the mailer and is not part of this text.
 *
 * @return string HTML
 */
function portalDefaultEmailBody()
{
	global $langs, $mysoc;

	if (is_object($langs)) {
		$langs->loadLangs(array('accountancytoolbox@accountancytoolbox', 'portal@accountancytoolbox'));
	}
	$companyName = (is_object($mysoc) && !empty($mysoc->name)) ? $mysoc->name : '';
	$t = function ($key, $arg = null) use ($langs) {
		if (!is_object($langs)) {
			return $key;
		}
		return $arg === null ? $langs->transnoentities($key) : $langs->transnoentities($key, $arg);
	};
	$esc = function ($s) {
		return dol_escape_htmltag((string) $s);
	};

	// Corps sobre : ce mail accompagne l'ENVOI DE DOCUMENTS (pas une invitation/présentation).
	$parts = array();
	$parts[] = '<p>'.$esc($t('ATBPortalMsgGreeting')).'</p>';
	$parts[] = '<p>'.$esc($t('ATBPortalDocMailIntro', $companyName)).'</p>';
	$parts[] = '<p>'.$esc($t('ATBPortalMsgClosing')).'</p>';
	$signature = portalCompanySignature();
	if ($signature !== '') {
		// $keepn=1 pour conserver les \n, puis nl2br -> vrais retours à la ligne (corrige les « n » parasites).
		$parts[] = '<p>'.nl2br(dol_escape_htmltag($signature, 0, 1)).'</p>';
	}
	return implode("\n", $parts);
}

/**
 * Return the accountant e-mail message body actually used at send time.
 *
 * The configured value (ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY) when set, otherwise the
 * default explanatory template with the company signature.
 *
 * @return string
 */
function portalEmailBody()
{
	$body = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY');
	return $body !== '' ? $body : portalDefaultEmailBody();
}

/**
 * Build an e-mail-friendly HTML call-to-action button.
 *
 * @param string $url Target URL
 * @param string $label Button label
 * @param string $color Button background color (charte graphique), default blue
 * @return string HTML
 */
function portalHtmlButton($url, $label, $color = '')
{
	if ($color === '') {
		$color = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_BUTTON_COLOR', '#2f6db3');
	}
	return '<p style="text-align:center;margin:24px 0;">'
		.'<a href="'.dol_escape_htmltag($url).'" style="background:'.dol_escape_htmltag($color).';color:#ffffff;padding:12px 24px;'
		.'border-radius:6px;text-decoration:none;font-weight:bold;display:inline-block;">'
		.dol_escape_htmltag($label).'</a></p>';
}

/**
 * Couleur du bouton des e-mails du portail (charte graphique de la société émettrice).
 *
 * @return string
 */
function portalButtonColor()
{
	$color = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_BUTTON_COLOR', '#2f6db3');
	return $color !== '' ? $color : '#2f6db3';
}

/**
 * Logo léger de la société émettrice, encodé en data URI pour l'e-mail d'invitation.
 *
 * @return string
 */
function portalInvitationEmailLogo()
{
	$logo = getDolGlobalString('MAIN_LOGO');
	if ($logo === '') {
		return '';
	}
	$candidates = array(
		DOL_DATA_ROOT.'/mycompany/logos/thumbs/small_'.$logo,
		DOL_DATA_ROOT.'/mycompany/logos/'.$logo,
	);
	$mimes = array('png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif');
	foreach ($candidates as $path) {
		$ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
		if (!is_file($path) || filesize($path) > 100000 || !isset($mimes[$ext])) {
			continue;
		}
		return 'data:'.$mimes[$ext].';base64,'.base64_encode((string) file_get_contents($path));
	}
	return '';
}

/**
 * Bloc signature de l'e-mail d'invitation : émetteur, société et coordonnées.
 *
 * @return string Texte brut, lignes séparées par "\n"
 */
function portalInvitationSignature()
{
	global $langs, $mysoc, $user;

	$lines = array();
	if (is_object($user)) {
		$emitterName = trim($user->getFullName($langs));
		$job = trim((string) (isset($user->job) ? $user->job : ''));
		if ($emitterName !== '') {
			$lines[] = $emitterName.($job !== '' ? ' — '.$job : '');
		}
	}
	if (is_object($mysoc) && !empty($mysoc->name)) {
		$lines[] = $mysoc->name;
	}
	$contact = array();
	if (is_object($mysoc)) {
		if (!empty($mysoc->phone)) {
			$contact[] = $mysoc->phone;
		}
		if (!empty($mysoc->email)) {
			$contact[] = $mysoc->email;
		}
		if (!empty($mysoc->url)) {
			$contact[] = $mysoc->url;
		}
	}
	if (!empty($contact)) {
		$lines[] = implode(' | ', $contact);
	}
	return implode("\n", $lines);
}

/**
 * Construit l'objet et le corps HTML de l'e-mail d'invitation au portail (lien d'activation).
 *
 * @param string $url       Lien d'activation personnel (jeton à usage unique)
 * @param string $firstname Prénom du destinataire (facultatif)
 * @return array{subject:string,html:string}
 */
function portalBuildInvitationEmail($url, $firstname = '')
{
	global $langs, $mysoc;

	$companyName = (is_object($mysoc) && !empty($mysoc->name)) ? $mysoc->name : '';
	$ttl = max(1, (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_INVITATION_TTL_HOURS', 72));

	$html = '';
	$logo = portalInvitationEmailLogo();
	if ($logo !== '') {
		$html .= '<p style="margin:0 0 12px;"><img src="'.$logo.'" width="150" alt="'.dol_escape_htmltag($companyName).'"></p>';
	}
	$greeting = trim((string) $firstname) !== ''
		? $langs->transnoentities('ATBPortalMsgHello', $firstname)
		: $langs->transnoentities('ATBPortalMsgGreeting');
	$html .= '<p>'.dol_escape_htmltag($greeting).'</p>';
	$html .= '<p>'.dol_escape_htmltag($langs->transnoentities('ATBPortalInvitationEmailIntro', $companyName)).'</p>';
	$html .= '<p>'.dol_escape_htmltag($langs->transnoentities('ATBPortalInvitationFeaturesTitle')).'</p>';
	$html .= '<ul>';
	for ($i = 1; $i <= 3; $i++) {
		$html .= '<li>'.dol_escape_htmltag($langs->transnoentities('ATBPortalInvitationFeature'.$i)).'</li>';
	}
	$html .= '</ul>';
	$html .= '<p>'.dol_escape_htmltag($langs->transnoentities('ATBPortalInvitationActivation')).'</p>';
	$html .= portalHtmlButton($url, $langs->transnoentities('ATBPortalAccessPortalButton'), portalButtonColor());
	$html .= '<p style="font-size:.9em;color:#666;">'.dol_escape_htmltag($langs->transnoentities('ATBPortalInvitationLinkHelp', $ttl, $url)).'</p>';
	$html .= '<p>'.dol_escape_htmltag($langs->transnoentities('ATBPortalInvitationClosing')).'</p>';
	$html .= '<p>'.dol_escape_htmltag($langs->transnoentities('ATBPortalBestRegards')).'<br>'.nl2br(dol_escape_htmltag(portalInvitationSignature(), 0, 1)).'</p>';
	$html .= '<p>----<br>'.$langs->transnoentities('ATBPortalCredit').'</p>';

	return array(
		'subject' => $langs->transnoentities('ATBPortalInvitationEmailSubject', $companyName),
		'html' => $html,
	);
}

/**
 * Whether the e-mail OTP second factor is enabled for the portal.
 *
 * @return bool
 */
function portalOtpEnabled()
{
	return getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_OTP_ENABLED', 1) ? true : false;
}

/**
 * OTP validity in minutes (minimum 2).
 *
 * @return int
 */
function portalOtpTtlMinutes()
{
	return max(2, (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_OTP_TTL_MINUTES', 10));
}

/**
 * Require a POST request carrying a valid anti-CSRF token, or stop the page.
 *
 * The check is done here and not left to the core: MAIN_SECURITY_CSRF_WITH_TOKEN can be
 * set to 0 on an instance, and the absence of a core error would then mean "no check at
 * all" rather than "check passed". Same comparison as main.inc.php ($_SESSION['token']).
 *
 * @return void
 */
function portalRequirePostToken()
{
	global $langs;

	if (empty($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
		accessforbidden(is_object($langs) ? $langs->trans('ErrorBadValueForCode') : 'Bad request');
	}
	$expected = empty($_SESSION['token']) ? '' : (string) $_SESSION['token'];
	$provided = (string) GETPOST('token', 'alpha');
	if ($expected === '' || !hash_equals($expected, $provided)) {
		accessforbidden(is_object($langs) ? $langs->trans('ErrorBadValueForCode') : 'Invalid token');
	}
}

/**
 * Expense report statuses exposed to the accountant.
 *
 * Dolibarr statuses: 0 draft, 2 validated (waiting approval), 4 canceled,
 * 5 approved, 6 paid, 99 refused. Only 2, 5 and 6 may ever be exposed: a draft,
 * canceled or refused expense report is not an accounting document.
 *
 * @return array<int,int> Sorted list of allowed statuses (never empty)
 */
function portalExpenseStatuses()
{
	$allowed = array(2, 5, 6);
	$configured = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_EXPENSE_STATUSES', '5,6');
	$statuses = array();
	foreach (explode(',', (string) $configured) as $one) {
		$one = (int) trim($one);
		if (in_array($one, $allowed, true) && !in_array($one, $statuses, true)) {
			$statuses[] = $one;
		}
	}
	if (empty($statuses)) {
		$statuses = array(5, 6);
	}
	sort($statuses);
	return $statuses;
}

/**
 * Supported presets for the expense report status setting.
 *
 * @return array<string,string> Stored value => translation key
 */
function portalExpenseStatusPresets()
{
	return array(
		'5,6' => 'ATBPortalExpenseStatusesApprovedPaid',
		'2,5,6' => 'ATBPortalExpenseStatusesWithValidated',
		'6' => 'ATBPortalExpenseStatusesPaidOnly',
	);
}

/**
 * Attachment exposure mode.
 *
 * 0 = no attachment at all, 1 = expense reports only (default), 2 = every source.
 * The default is 1 so that updating the module never opens invoice attachments
 * that were not reachable before.
 *
 * @return int
 */
function portalAttachmentsMode()
{
	$mode = (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_ATTACHMENTS_MODE', 1);
	return ($mode >= 0 && $mode <= 2) ? $mode : 1;
}

/**
 * Supported values for the attachment mode setting.
 *
 * @return array<int,string> Stored value => translation key
 */
function portalAttachmentsModes()
{
	return array(
		0 => 'ATBPortalAttachmentsNone',
		1 => 'ATBPortalAttachmentsExpenseOnly',
		2 => 'ATBPortalAttachmentsAllSources',
	);
}

/**
 * Whether attachments may be listed and served for a given document source.
 *
 * @param string $source customer|supplier|expense
 * @return bool
 */
function portalAttachmentsAllowed($source)
{
	$mode = portalAttachmentsMode();
	if ($mode === 0) {
		return false;
	}
	if ($mode === 1) {
		return (string) $source === 'expense';
	}
	return true;
}

/**
 * Whitelist of attachment extensions and their served MIME type.
 *
 * Nothing outside this list is ever listed nor served, and the content type
 * always comes from this map, never from the stored file name.
 *
 * @return array<string,string>
 */
function portalAttachmentMimes()
{
	return array(
		'pdf' => 'application/pdf',
		'jpg' => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png' => 'image/png',
		'webp' => 'image/webp',
		'heic' => 'image/heic',
	);
}

/**
 * Served MIME type of an attachment, or an empty string when not allowed.
 *
 * @param string $filename File name
 * @return string
 */
function portalAttachmentMime($filename)
{
	$ext = strtolower((string) pathinfo((string) $filename, PATHINFO_EXTENSION));
	$mimes = portalAttachmentMimes();
	return isset($mimes[$ext]) ? $mimes[$ext] : '';
}

/**
 * Display name of an employee (expense report owner).
 *
 * @param string $firstname First name
 * @param string $lastname Last name
 * @param string $login Fallback when both names are empty
 * @return string
 */
function portalEmployeeName($firstname, $lastname, $login = '')
{
	$name = trim(trim((string) $firstname).' '.trim((string) $lastname));
	return $name !== '' ? $name : (string) $login;
}

/**
 * Ensure the OTP table exists (lazy, idempotent, per-entity database).
 *
 * The table also ships in sql/ for fresh installs; this guarantees availability
 * on already-installed instances without a module disable/enable cycle.
 *
 * @param DoliDB $db Database handler
 * @return void
 */
function portalEnsureOtpTable($db)
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	if ($db->type == 'pgsql') {
		// PostgreSQL: no inline index in CREATE TABLE, indexes created once with the table.
		$found = $db->DDLListTables($db->database_name, $db->prefix().'accountancytoolbox_portal_otp');
		if (is_array($found) && count($found) > 0) {
			return;
		}
		$sql = "CREATE TABLE ".$db->prefix()."accountancytoolbox_portal_otp (";
		$sql .= "rowid integer AUTO_INCREMENT PRIMARY KEY,";
		$sql .= "entity integer NOT NULL DEFAULT 1,";
		$sql .= "fk_account integer NOT NULL,";
		$sql .= "code_hash char(64) NOT NULL,";
		$sql .= "attempts smallint NOT NULL DEFAULT 0,";
		$sql .= "status smallint NOT NULL DEFAULT 0,";
		$sql .= "datec datetime NOT NULL,";
		$sql .= "expires_at datetime NOT NULL,";
		$sql .= "consumed_at datetime DEFAULT NULL,";
		$sql .= "ip_hash char(64) DEFAULT NULL";
		$sql .= ") ENGINE=innodb;";
		if ($db->query($sql)) {
			$db->query("ALTER TABLE ".$db->prefix()."accountancytoolbox_portal_otp ADD INDEX idx_accountancytoolbox_portal_otp_account (entity, fk_account)");
			$db->query("ALTER TABLE ".$db->prefix()."accountancytoolbox_portal_otp ADD INDEX idx_accountancytoolbox_portal_otp_expires (expires_at)");
		}
		return;
	}
	$sql = "CREATE TABLE IF NOT EXISTS ".$db->prefix()."accountancytoolbox_portal_otp (";
	$sql .= "rowid integer AUTO_INCREMENT PRIMARY KEY,";
	$sql .= "entity integer NOT NULL DEFAULT 1,";
	$sql .= "fk_account integer NOT NULL,";
	$sql .= "code_hash char(64) NOT NULL,";
	$sql .= "attempts smallint NOT NULL DEFAULT 0,";
	$sql .= "status smallint NOT NULL DEFAULT 0,";
	$sql .= "datec datetime NOT NULL,";
	$sql .= "expires_at datetime NOT NULL,";
	$sql .= "consumed_at datetime DEFAULT NULL,";
	$sql .= "ip_hash char(64) DEFAULT NULL,";
	$sql .= "INDEX idx_accountancytoolbox_portal_otp_account (entity, fk_account),";
	$sql .= "INDEX idx_accountancytoolbox_portal_otp_expires (expires_at)";
	$sql .= ") ENGINE=innodb";
	$db->query($sql);
}

/**
 * Retourne les entrées du menu latéral gauche de gestion du portail comptable
 *
 * @return array<string,array{label:string,url:string,icon:string}>
 */
function portalAdminMenuEntries()
{
    global $langs;

    $langs->loadLangs(array("accountancytoolbox@accountancytoolbox", "portal@accountancytoolbox"));

    $entries = array(
            'accountant' => array(
                    'label' => $langs->transnoentitiesnoconv("AccountantFirm"),
                    'url'   => dol_buildpath('/accountancytoolbox/admin/accountant.php', 1),
                    'icon'  => 'fa-user-tie',
            ),
            'setup' => array(
                    'label' => $langs->transnoentitiesnoconv("ATBPortal"),
                    'url'   => dol_buildpath('/accountancytoolbox/admin/portal.php', 1),
                    'icon'  => 'fa-cog',
                    'sub'   => 1,
            )
    );

    if (getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED')) {
        $entries['invitations'] = array(
                'label' => $langs->transnoentitiesnoconv("Invitations"),
                'url'   => dol_buildpath('/accountancytoolbox/admin/portal_invitations.php', 1),
                'icon'  => 'fa-envelope-open-text',
                'sub'   => 1,
        );
        $entries['accounts'] = array(
                'label' => $langs->transnoentitiesnoconv("PortalAccounts"),
                'url'   => dol_buildpath('/accountancytoolbox/admin/portal_accounts.php', 1),
                'icon'  => 'fa-users',
                'sub'   => 1,
        );
        $entries['transmissions'] = array(
                'label' => $langs->transnoentitiesnoconv("Transmissions"),
                'url'   => dol_buildpath('/accountancytoolbox/admin/portal_transmissions.php', 1),
                'icon'  => 'fa-exchange-alt',
                'sub'   => 1,
        );
        $entries['journal'] = array(
                'label' => $langs->transnoentitiesnoconv("ATBPortalJournalTab"),
                'url'   => dol_buildpath('/accountancytoolbox/admin/portal_journal.php', 1),
                'icon'  => 'fa-shield-alt',
                'sub'   => 1,
        );
    }

    return $entries;
}

/**
 * Ouvre l'en-tête d'administration sur l'onglet Cabinet comptable avec le menu gauche du portail
 *
 * @param string $activeSubPage Clé de la sous-page active ('accountant', 'setup', 'invitations', 'accounts', 'transmissions', 'journal')
 * @param string $pageTitle     Titre de la page
 * @return void
 */
function portalAdminLayoutStart($activeSubPage, $pageTitle)
{
	global $langs;

	$langs->loadLangs(array("accountancytoolbox@accountancytoolbox", "portal@accountancytoolbox"));

	accountancytoolboxAdminSidebarStart('accountant', $activeSubPage, $pageTitle, $langs->trans("ATBPortalSetup"), $langs->trans("ATBPortalSetup"), portalAdminMenuEntries());
}

/**
 * Ferme le conteneur du menu gauche et la fiche d'onglets du portail comptable
 *
 * @return void
 */
function portalAdminLayoutEnd()
{
	accountancytoolboxAdminSidebarEnd();
}
