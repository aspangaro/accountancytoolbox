<?php
/* Copyright (C) 2026       Alexandre Spangaro      <alexandre@inovea-conseil.com>
 *
 * This program is free software: you can redistribute it and/or modify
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
 * \file       accountancytoolbox/admin/audit_supplier.php
 * \ingroup    accountancytoolbox
 * \brief      Configuration des points de contrôle de l'audit fournisseurs
 */

// Load Dolibarr environment
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

/**
 * @var Conf      $conf
 * @var DoliDB    $db
 * @var Translate $langs
 * @var User      $user
 */
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/accountancytoolbox/lib/accountancytoolbox.lib.php');
dol_include_once('/accountancytoolbox/class/auditconfig.class.php');

$langs->loadLangs(array('accountancy', 'admin', 'suppliers', 'accountancytoolbox@accountancytoolbox', 'audit@accountancytoolbox'));

if (!$user->admin) {
	accessforbidden();
}

$action  = GETPOST('action', 'aZ09');
$code    = GETPOST('code', 'aZ09');
$section = GETPOST('section', 'aZ09');
$catalog = AuditConfig::getSupplierCatalog();

$allowedCodes = array();
foreach ($catalog as $secDef) {
	foreach ($secDef['rules'] as $r) {
		$allowedCodes[$r['code']] = true;
	}
}

/*
 * Actions
 */
if (in_array($action, array('enable_rule', 'disable_rule', 'enable_section', 'disable_section', 'set_duration'), true)) {
	$token = GETPOST('token', 'alphanohtml');
	if (empty($token) || (!hash_equals(newToken(), $token) && !hash_equals(currentToken(), $token))) {
		accessforbidden('SecurityTokenHasExpiredSoActionHasBeenCanceledPleaseRetry');
	}

	if ($action === 'set_duration') {
		$months = GETPOSTINT('duration_months');
		if ($months <= 0) {
			$months = 12;
		}
		if (dolibarr_set_const($db, 'ACCOUNTANCYTOOLBOX_AUDIT_SUPPLIER_DURATION', (string) $months, 'chaine', 0, '', $conf->entity) > 0) {
			setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
		}
	} elseif (in_array($action, array('enable_rule', 'disable_rule'), true) && isset($allowedCodes[$code])) {
		$constName = AuditConfig::getDisableConstName($code);
		$val = ($action === 'disable_rule') ? '1' : '0';
		if (dolibarr_set_const($db, $constName, $val, 'chaine', 0, '', $conf->entity) > 0) {
			setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
		}
	} elseif (in_array($action, array('enable_section', 'disable_section'), true) && isset($catalog[$section])) {
		$val = ($action === 'disable_section') ? '1' : '0';
		foreach ($catalog[$section]['rules'] as $r) {
			$constName = AuditConfig::getDisableConstName($r['code']);
			dolibarr_set_const($db, $constName, $val, 'chaine', 0, '', $conf->entity);
		}
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}

	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

/*
 * View
 */
$title = $langs->trans('AccountancyToolboxSetup').' - '.$langs->trans('ATB_AuditMenuSupplier');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-accountancytoolbox page-admin-audit-supplier');

auditAdminLayoutStart('supplier', $title);

print '<div class="info">'.$langs->trans('ATB_AuditAdminSupplierIntro').'</div><br>';

$token = newToken();

$durationMonths = (int) (getDolGlobalString('ACCOUNTANCYTOOLBOX_AUDIT_SUPPLIER_DURATION') ?: 12);
if ($durationMonths <= 0) {
	$durationMonths = 12;
}

print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.$token.'">';
print '<input type="hidden" name="action" value="set_duration">';
print '<div class="div-table-responsive-no-min" style="margin-bottom:18px;">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<th class="titlefield">'.$langs->trans('ATB_AuditAdminAnalysisDuration').'</th>';
print '<th>'.$langs->trans('ATB_AuditAdminAnalysisDurationHelp').'</th>';
print '<th class="right">'.$langs->trans('Action').'</th>';
print '</tr>';
print '<tr class="oddeven">';
print '<td>'.$langs->trans('ATB_AuditAdminAnalysisDuration').'</td>';
print '<td class="opacitymedium small">'.$langs->trans('ATB_AuditAdminAnalysisDurationHelp').'</td>';
print '<td class="right nowraponall">';
print '<input type="number" class="flat width50" min="1" name="duration_months" value="'.(int) $durationMonths.'"> '.$langs->trans('ATB_AuditAdminDurationUnit').' ';
print '<input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Modify')).'">';
print '</td>';
print '</tr>';
print '</table>';
print '</div>';
print '</form><br>';

foreach ($catalog as $secKey => $secDef) {
	$enableAllUrl  = $_SERVER['PHP_SELF'].'?action=enable_section&section='.urlencode($secKey).'&token='.$token;
	$disableAllUrl = $_SERVER['PHP_SELF'].'?action=disable_section&section='.urlencode($secKey).'&token='.$token;

	print '<div class="div-table-responsive-no-min" style="margin-bottom:18px;">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<th class="titlefield">'.$langs->trans($secDef['title_key']).'</th>';
	print '<th>'.$langs->trans('ATB_AuditAdminColDescription').'</th>';
	print '<th class="right nowraponall">';
	print '<a class="reposition small paddingrightonly" href="'.dol_escape_htmltag($enableAllUrl).'">'.$langs->trans('ATB_AuditAdminEnableAll').'</a> | ';
	print '<a class="reposition small paddingleftonly" href="'.dol_escape_htmltag($disableAllUrl).'">'.$langs->trans('ATB_AuditAdminDisableAll').'</a>';
	print '</th>';
	print '</tr>';

	foreach ($secDef['rules'] as $r) {
		print '<tr class="oddeven">';
		print '<td>'.$langs->trans($r['title_key']).'</td>';
		print '<td class="opacitymedium small">'.$langs->trans($r['desc_key']).'</td>';
		print '<td class="right nowraponall">'.AuditConfig::renderRuleSwitch($r['code'], $conf->entity).'</td>';
		print '</tr>';
	}

	print '</table>';
	print '</div>';
}

auditAdminLayoutEnd();

llxFooter();
$db->close();
