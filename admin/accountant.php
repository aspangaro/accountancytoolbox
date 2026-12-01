<?php
/* Copyright (C) 2024-2026  Alexandre Spangaro          <alexandre@inovea-conseil.com>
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
 * \file    accountancytoolbox/admin/accountant.php
 * \ingroup accountancytoolbox
 * \brief   Accountant page
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"] . "/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1)) . "/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1)) . "/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1))) . "/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1))) . "/main.inc.php";
}
// Try main.inc.php using relative path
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
 * @var Conf            $conf
 * @var Societe         $mysoc
 * @var DoliDB          $db
 * @var HookManager     $hookmanager
 * @var Translate       $langs
 * @var User            $user
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
dol_include_once('/accountancytoolbox/lib/accountancytoolbox.lib.php');

/** @var Conf $conf @var DoliDB $db @var Translate $langs @var User $user @var Societe $mysoc */
$langs->loadLangs(array('admin', 'companies', 'accountancy', 'accountancytoolbox@accountancytoolbox'));

if (!$user->admin) {
	accessforbidden();
}

$backtopage = GETPOST('backtopage', 'alpha');
$action = GETPOST('action', 'aZ09');

$action = GETPOST('action', 'aZ09');

// Missions gérées par le module (clé => libellé + paramètres d'affichage)
$vatLabel = (getDolGlobalString('DEADLINE_FR_VATPERIODICITY', 'monthly') === 'quarterly') ? 'TaxDeadlineLabelVATQuarterly' : 'TaxDeadlineLabelVATMonthly';
$missions = array('tva' => array('label' => $vatLabel, 'mode' => 'dayofmonth', 'def' => 5));
if (getDolGlobalString('DEADLINE_FR_COMPANYTAXTYPE', 'IS') === 'IS') {
	$missions['isinstalment'] = array('label' => 'TaxDeadlineLabelISInstalment', 'mode' => 'daysbefore', 'def' => 7);
	$missions['isbalance']    = array('label' => 'TaxDeadlineLabelISBalance', 'mode' => 'daysbefore', 'def' => 7);
}
if (getDolGlobalInt('DEADLINE_FR_INCLUDECFE')) {
	$missions['cfe'] = array('label' => 'TaxDeadlineLabelCFEBalance', 'mode' => 'daysbefore', 'def' => 7);
}
if (getDolGlobalInt('DEADLINE_FR_INCLUDECVAE')) {
	$missions['cvaeinstalment1'] = array('label' => 'TaxDeadlineLabelCVAEInstalment1', 'mode' => 'daysbefore', 'def' => 7);
	$missions['cvaeinstalment2'] = array('label' => 'TaxDeadlineLabelCVAEInstalment2', 'mode' => 'daysbefore', 'def' => 7);
	$missions['cvaebalance']     = array('label' => 'TaxDeadlineLabelCVAEBalance', 'mode' => 'daysbefore', 'def' => 7);
}
if (getDolGlobalInt('DEADLINE_FR_INCLUDEDAS2')) {
	$missions['das2'] = array('label' => 'TaxDeadlineLabelDAS2', 'mode' => 'daysbefore', 'def' => 7);
}

/*
 * Actions
 */
if (($action == 'update' && !GETPOST('cancel', 'alpha')) || $action == 'updateedit') {
	$error = 0;

	// Contrôle des identifiants professionnels (même logique que subcontractors.php)
	if ($mysoc->country_code == 'FR') {
		$tmp = new Societe($db);
		$arr = getCountry(GETPOSTINT('country_id'), 'all', $db, $langs, 0);
		$tmp->country_code = $arr['code'];
		$tmp->country_id = getCountry($arr['code'], '3', $db, $langs, 0);
		$tmp->idprof1 = GETPOST('idprof1');
		$tmp->idprof2 = GETPOST('idprof2');
		if ($tmp->idprof1 && isValidProfIds(1, $tmp) <= 0) {
			setEventMessages($langs->trans('ErrorBadValueForParameter', $tmp->idprof1, $langs->transcountry('ProfId1Short', $tmp->country_code)), null, 'errors');
			$error++;
		}
		if ($tmp->idprof2 && isValidProfIds(2, $tmp) <= 0) {
			setEventMessages($langs->trans('ErrorBadValueForParameter', $tmp->idprof2, $langs->transcountry('ProfId2Short', $tmp->country_code)), null, 'errors');
			$error++;
		}
	}

	if (!$error) {
		$e = $conf->entity;
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_NAME', GETPOST('nom', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_ADDRESS', GETPOST('address', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_TOWN', GETPOST('town', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_ZIP', GETPOST('zipcode', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_STATE', GETPOSTINT('state_id'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_REGION', GETPOST('region_code', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_COUNTRY', GETPOSTINT('country_id'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_PHONE', GETPOST('phone', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_MAIL', GETPOST('mail', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_WEB', GETPOST('web', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_IDPROF1', GETPOST('idprof1', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_IDPROF2', GETPOST('idprof2', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_CODE', GETPOST('code', 'alphanohtml'), 'chaine', 0, '', $e);
		dolibarr_set_const($db, 'MAIN_INFO_ACCOUNTANT_NOTE', GETPOST('note', 'restricthtml'), 'chaine', 0, '', $e);

		// Répartition des missions (constantes sans underscore interne, comme DEADLINE_FR_VATPERIODICITY)
		if ($action == 'update') {
			foreach ($missions as $key => $m) {
				$c = 'DEADLINE_FR_ACCOUNTANT'.strtoupper($key);
				dolibarr_set_const($db, $c, GETPOSTINT($c) ? 1 : 0, 'chaine', 0, '', $e);
				$max = ($m['mode'] == 'dayofmonth') ? 31 : 90;
				$val = min(max(GETPOSTINT($c.'DAY'), ($m['mode'] == 'dayofmonth') ? 1 : 0), $max);
				dolibarr_set_const($db, $c.'DAY', $val, 'chaine', 0, '', $e);
			}
		}

		if ($action != 'updateedit') {
			setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
		}
	}
}

/*
 * View
 */
$form = new Form($db);
$formcompany = new FormCompany($db);

$title = $langs->trans('AccountancyToolboxSetup') . ' - ' . $langs->trans('AccountantFirm');

llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-accountancytoolbox page-admin-accountingfirm');

portalAdminLayoutStart('accountant', $title);

print '<form enctype="multipart/form-data" method="POST" action="'.$_SERVER['PHP_SELF'].'" name="form_index">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';

if (!empty($conf->use_javascript_ajax)) {
	print "\n".'<script type="text/javascript">';
	print '$(document).ready(function () {
        $("#selectcountry_id").change(function() {
            document.form_index.action.value="updateedit";
            document.form_index.submit();
        });
    });';
	print '</script>'."\n";
}

// --- Coordonnées du cabinet ---
print load_fiche_titre($langs->trans('AccountingProvider'), '', 'accounting', 0, '', '', '', '');

print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><td class="titlefieldcreate">'.$langs->trans('CompanyInfo').'</td><td></td></tr>';

$v = function ($post, $const) {
	return GETPOSTISSET($post) ? GETPOST($post, 'alphanohtml') : getDolGlobalString($const);
};
$countryId = GETPOSTISSET('country_id') ? GETPOSTINT('country_id') : getDolGlobalInt('MAIN_INFO_ACCOUNTANT_COUNTRY');

print '<tr class="oddeven"><td><label for="name">'.$langs->trans('CompanyName').'</label></td><td>';
print '<input name="nom" id="name" class="minwidth200" value="'.dol_escape_htmltag($v('nom', 'MAIN_INFO_ACCOUNTANT_NAME')).'"></td></tr>';

print '<tr class="oddeven"><td><label for="address">'.$langs->trans('CompanyAddress').'</label></td><td>';
print '<textarea name="address" id="address" class="quatrevingtpercent" rows="'.ROWS_3.'">'.dol_escape_htmltag($v('address', 'MAIN_INFO_ACCOUNTANT_ADDRESS'), 0, 1).'</textarea></td></tr>';

print '<tr class="oddeven"><td><label for="zipcode">'.$langs->trans('CompanyZip').'</label></td><td>';
print '<input class="width100" name="zipcode" id="zipcode" value="'.dol_escape_htmltag($v('zipcode', 'MAIN_INFO_ACCOUNTANT_ZIP')).'"></td></tr>';

print '<tr class="oddeven"><td><label for="town">'.$langs->trans('CompanyTown').'</label></td><td>';
print '<input name="town" class="minwidth100" id="town" value="'.dol_escape_htmltag($v('town', 'MAIN_INFO_ACCOUNTANT_TOWN')).'"></td></tr>';

print '<tr class="oddeven"><td><label for="selectcountry_id">'.$langs->trans('Country').'</label></td><td>';
print img_picto('', 'globe-americas', 'class="pictofixedwidth"');
print $form->select_country($countryId, 'country_id');
print info_admin($langs->trans('YouCanChangeValuesForThisListFromDictionarySetup'), 1);
print '</td></tr>';

print '<tr class="oddeven"><td><label for="state_id">'.$langs->trans('State').'</label></td><td>';
print img_picto('', 'state', 'class="pictofixedwidth"');
print $formcompany->select_state(GETPOSTISSET('state_id') ? GETPOSTINT('state_id') : getDolGlobalString('MAIN_INFO_ACCOUNTANT_STATE'), $countryId, 'state_id');
print '</td></tr>';

print '<tr class="oddeven"><td><label for="phone">'.$langs->trans('Phone').'</label></td><td>';
if (method_exists($form, 'showPhoneInput')) {
    print $form->showPhoneInput(getDolGlobalString('MAIN_INFO_ACCOUNTANT_PHONE'), 'phone', getDolGlobalInt('MAIN_INFO_ACCOUNTANT_COUNTRY'), 'object_phoning', 'maxwidth150 widthcentpercentminusx');
} else {
    print img_picto('', 'object_phoning', '', 0, 0, 0, '', 'pictofixedwidth');
    print '<input name="phone" id="phone" class="maxwidth150 widthcentpercentminusx" value="'.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_ACCOUNTANT_PHONE')).'">';
}
print '</td></tr>';

print '<tr class="oddeven"><td><label for="mail">'.$langs->trans('EMail').'</label></td><td>';
print img_picto('', 'object_email', '', 0, 0, 0, '', 'pictofixedwidth');
print '<input name="mail" id="mail" class="minwidth200" value="'.dol_escape_htmltag($v('mail', 'MAIN_INFO_ACCOUNTANT_MAIL')).'"></td></tr>';

print '<tr class="oddeven"><td><label for="web">'.$langs->trans('Web').'</label></td><td>';
print img_picto('', 'globe', '', 0, 0, 0, '', 'pictofixedwidth');
print '<input name="web" id="web" class="minwidth300" value="'.dol_escape_htmltag($v('web', 'MAIN_INFO_ACCOUNTANT_WEB')).'"></td></tr>';

print '<tr class="oddeven"><td><label for="idprof1">'.$langs->transcountry('ProfId1', $mysoc->country_code).'</label></td><td>';
print '<input name="idprof1" id="idprof1" class="minwidth200" value="'.dol_escape_htmltag($v('idprof1', 'MAIN_INFO_ACCOUNTANT_IDPROF1')).'"></td></tr>';

print '<tr class="oddeven"><td><label for="idprof2">'.$langs->transcountry('ProfId2', $mysoc->country_code).'</label></td><td>';
print '<input name="idprof2" id="idprof2" class="minwidth200" value="'.dol_escape_htmltag($v('idprof2', 'MAIN_INFO_ACCOUNTANT_IDPROF2')).'"></td></tr>';

print '<tr class="oddeven"><td><label for="code">'.$langs->trans('AccountantFileNumber').'</label></td><td>';
print '<input name="code" id="code" class="minwidth200" value="'.dol_escape_htmltag($v('code', 'MAIN_INFO_ACCOUNTANT_CODE')).'"></td></tr>';

print '<tr class="oddeven"><td class="tdtop"><label for="note">'.$langs->trans('Note').'</label></td><td>';
print '<textarea class="flat quatrevingtpercent" name="note" id="note" rows="'.ROWS_5.'">'.(GETPOSTISSET('note') ? GETPOST('note', 'restricthtml') : getDolGlobalString('MAIN_INFO_ACCOUNTANT_NOTE')).'</textarea></td></tr>';
print '</table></div><br>';

// --- Qui est en charge de ce point ? ---
print load_fiche_titre($langs->trans('AccountantWhoIsInCharge'), '', 'fa-user-tie', 0, '', '', '', '');
print '<style>
.atb-switch{position:relative;display:inline-block;width:46px;height:24px}
.atb-switch input{opacity:0;width:0;height:0}
.atb-slider{position:absolute;inset:0;background:#9ca3af;border-radius:24px;cursor:pointer;transition:.2s}
.atb-slider:before{content:"";position:absolute;height:18px;width:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.2s}
.atb-switch input:checked+.atb-slider{background:#2d8cf0}
.atb-switch input:checked+.atb-slider:before{transform:translateX(22px)}
.atb-side{opacity:.45;transition:.2s}
.atb-side.active{opacity:1;font-weight:700}
</style>';
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent" id="atb-missions">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans('Deadline').'</td>';
print '<td class="right">'.$langs->trans('AccountantColCompany').'</td>';
print '<td class="center" style="width:80px"></td>';
print '<td class="left">'.$langs->trans('AccountantFirm').'</td>';
print '<td>'.$langs->trans('AccountantColDueDate').'</td>';
print '</tr>';

foreach ($missions as $key => $m) {
	$c = 'DEADLINE_FR_ACCOUNTANT'.strtoupper($key);
	$on = GETPOSTISSET($c) ? GETPOSTINT($c) : getDolGlobalInt($c);
	$day = GETPOSTISSET($c.'DAY') ? GETPOSTINT($c.'DAY') : getDolGlobalInt($c.'DAY', $m['def']);
	if ($m['mode'] == 'dayofmonth') {
		$min = 1; $max = 31; $pre = $langs->trans('AccountantDayOfMonthPrefix'); $suf = $langs->trans('AccountantDayOfMonthSuffix');
	} else {
		$min = 0; $max = 90; $pre = ''; $suf = $langs->trans('AccountantDaysBefore');
	}
	print '<tr class="oddeven" data-row="'.dol_escape_htmltag($c).'">';
	print '<td>'.$langs->trans($m['label']).'</td>';
	print '<td class="right atb-side atb-company'.($on ? '' : ' active').'">'.$langs->trans('AccountantColCompany').'</td>';
	print '<td class="center"><label class="atb-switch"><input type="checkbox" name="'.$c.'" value="1"'.($on ? ' checked' : '').'><span class="atb-slider"></span></label></td>';
	print '<td class="left atb-side atb-firm'.($on ? ' active' : '').'">'.$langs->trans('AccountantFirm').'</td>';
	print '<td class="atb-date"'.($on ? '' : ' style="visibility:hidden"').'>'.$pre.' ';
	print '<input type="number" class="width50" name="'.$c.'DAY" min="'.$min.'" max="'.$max.'" value="'.((int) $day).'"> '.$suf.'</td>';
	print '</tr>';
}
print '</table></div>';
print '<div class="opacitymedium">'.$langs->trans('AccountantDueDateHelp').'</div>';

print '<script>
$(function(){
  $("#atb-missions input[type=checkbox]").on("change", function(){
    var on = this.checked, tr = $(this).closest("tr");
    tr.find(".atb-firm").toggleClass("active", on);
    tr.find(".atb-company").toggleClass("active", !on);
    tr.find(".atb-date").css("visibility", on ? "visible" : "hidden");
  });
});
</script>';

print $form->buttonsSaveCancel('Save', '', array(), false, 'reposition');
print '</form>';

portalAdminLayoutEnd();
llxFooter();
$db->close();