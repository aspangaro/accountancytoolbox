<?php
/* Copyright (C) 2026       Alexandre Spangaro      <alexandre@inovea-conseil.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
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
 * \file       accountancytoolbox/audit/audit_customer.php
 * \ingroup    accountancytoolbox
 * \brief      Audit des factures clients : doublons, avoirs à émettre, expéditions non facturées, avoirs dormants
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
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
if (isModEnabled('expedition')) {
	require_once DOL_DOCUMENT_ROOT.'/expedition/class/expedition.class.php';
}
dol_include_once('/accountancytoolbox/class/auditcustomer.class.php');

$langs->loadLangs(array('bills', 'companies', 'compta', 'sendings', 'accountancytoolbox@accountancytoolbox', 'audit@accountancytoolbox'));

if (!isModEnabled('accountancytoolbox') || !isModEnabled('invoice')) {
	accessforbidden();
}
if (!$user->hasRight('accountancytoolbox', 'agedbalance', 'read') || $user->socid > 0) {
	accessforbidden();
}

$filtersocid    = GETPOSTINT('socid');
$filterSeverity = GETPOST('severity', 'aZ09');
$dateFromTs     = dol_mktime(0, 0, 0, GETPOSTINT('dfmonth'), GETPOSTINT('dfday'), GETPOSTINT('dfyear'));
$dateToTs       = dol_mktime(0, 0, 0, GETPOSTINT('dtmonth'), GETPOSTINT('dtday'), GETPOSTINT('dtyear'));
$dateFrom       = $dateFromTs ? dol_print_date($dateFromTs, '%Y-%m-%d') : '';
$dateTo         = $dateToTs ? dol_print_date($dateToTs, '%Y-%m-%d') : '';
$export         = GETPOST('export', 'alpha');

if (empty($dateFromTs) || $dateFromTs < 0) {
	$durationMonths = max(1, (int) (getDolGlobalString('ACCOUNTANCYTOOLBOX_AUDIT_CUSTOMER_DURATION') ?: 12));
	$dateFromTs = dol_time_plus_duree(dol_now(), -$durationMonths, 'm');
	$dateFrom = dol_print_date($dateFromTs, '%Y-%m-%d');
}

$audit = new AuditCustomer($db);
$audit->run($filtersocid, $dateFrom, $dateTo);

/*
 * Export CSV
 */
if ($export === 'csv') {
	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename="audit_clients_'.dol_print_date(dol_now(), '%Y%m%d').'.csv"');
	$out = fopen('php://output', 'w');
	fwrite($out, "\xEF\xBB\xBF");
	fputcsv($out, array(
		$langs->transnoentities('ATB_CusAudit_ColRule'),
		$langs->transnoentities('ATB_CusAudit_ColSeverity'),
		$langs->transnoentities('Customer'),
		$langs->transnoentities('ATB_CusAudit_ColRefs'),
		$langs->transnoentities('ATB_CusAudit_ColDetail'),
		$langs->transnoentities('ATB_CusAudit_ColAmountImpact'),
	), ';');

	foreach ($audit->rules as $rule) {
		foreach ($rule['rows'] as $row) {
			fputcsv($out, array(
				$rule['label'],
				strtoupper($rule['severity']),
				$row['socname'],
				$row['ref_label'],
				$row['detail'],
				price2num($row['amount'], 'MT'),
			), ';');
		}
	}
	fclose($out);
	exit;
}

/*
 * View
 */
$title = $langs->trans('ATB_CustomerAuditTitle');
$form = new Form($db);
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-accountancytoolbox page-audit-customer');

$exportUrl = $_SERVER['PHP_SELF'].'?export=csv'.($filtersocid ? '&socid='.$filtersocid : '');
$newcardbutton = dolGetButtonTitle($langs->trans('ExportToCSV'), '', 'fa fa-file-csv paddingleft', $exportUrl);

print_barre_liste($title, 0, $_SERVER['PHP_SELF'], '', '', '', '', 0, 0, 'bill', 0, $newcardbutton, '', 0, 0, 0, 1);

// Cartes KPI de synthèse
print $audit->renderKpiCards($_SERVER['PHP_SELF']);

// Barre de filtres
print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" class="marginbottomonly">';
print '<div class="fichecenter" style="background:#f8fafc; border:1px solid #cbd5e1; border-radius:6px; padding:10px 14px; margin-bottom:18px;">';
print $langs->trans('Customer').' '.$form->select_company($filtersocid, 'socid', '(s.client:IN:1,3)', 1);
print ' &nbsp; '.$langs->trans('From').' '.$form->selectDate($dateFromTs ?: -1, 'df', 0, 0, 1, '', 1, 0);
print ' &nbsp; '.$langs->trans('To').' '.$form->selectDate($dateToTs ?: -1, 'dt', 0, 0, 1, '', 1, 0);
print ' &nbsp; '.$langs->trans('Status').' ';
print $form->selectarray('severity', array(
	''        => $langs->trans('All'),
	'error'   => $langs->trans('ATB_CusAudit_FilterErrorOnly'),
	'warning' => $langs->trans('ATB_CusAudit_FilterWarningOnly'),
), $filterSeverity, 0);
print ' &nbsp; <input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Refresh')).'">';
print '</div>';
print '</form>';

$sections = array(
	'duplicates'        => array('id' => 'sec-duplicates', 'title' => $langs->trans('ATB_CusAudit_Sec_Duplicates')),
	'credits_billing'   => array('id' => 'sec-credits-billing', 'title' => $langs->trans('ATB_CusAudit_Sec_CreditsBilling')),
	'dormant_recurring' => array('id' => 'sec-dormant-recurring', 'title' => $langs->trans('ATB_CusAudit_Sec_DormantRecurring')),
);

$facstatic = new Facture($db);
$socstatic = new Societe($db);
$expstatic = isModEnabled('expedition') ? new Expedition($db) : null;

foreach ($sections as $catKey => $sec) {
	print '<div id="'.$sec['id'].'" style="margin-top:22px;">';
	print load_fiche_titre($sec['title'], '', 'bill');

	foreach ($audit->rules as $rule) {
		if ($rule['category'] !== $catKey) {
			continue;
		}
		if ($filterSeverity !== '' && $rule['severity'] !== $filterSeverity) {
			continue;
		}

		$isOk = ((int) $rule['count'] === 0);
		$badgeType = $isOk ? 'success' : ($rule['severity'] === 'error' ? 'danger' : 'warning');
		$badgeText = $isOk
			? $langs->trans('ATB_CusAudit_BadgeOk')
			: $langs->trans('ATB_CusAudit_BadgeIssue', (int) $rule['count'], price($rule['impact']));

		print '<div class="div-table-responsive-no-min" style="margin-bottom:16px;">';
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td colspan="4"><strong>'.dol_escape_htmltag($rule['label']).'</strong><br><span class="opacitymedium small">'.dol_escape_htmltag($rule['description']).'</span></td>';
		print '<td class="right nowrap">'.dolGetBadge($badgeText, '', $badgeType).'</td>';
		print '</tr>';

		if ($isOk) {
			print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans('ATB_CusAudit_NoAnomaly').'</td></tr>';
		} else {
			print '<tr class="liste_titre">';
			print '<td>'.$langs->trans('Customer').'</td>';
			print '<td>'.$langs->trans('ATB_CusAudit_ColDocuments').'</td>';
			print '<td>'.$langs->trans('ATB_CusAudit_ColAnalysis').'</td>';
			print '<td class="right">'.$langs->trans('ATB_CusAudit_ColAmountImpact').'</td>';
			print '<td class="right">'.$langs->trans('Action').'</td>';
			print '</tr>';

			foreach ($rule['rows'] as $row) {
				$socstatic->id = $row['socid'];
				$socstatic->name = $row['socname'];

				$docLinks = array();
				foreach ($row['invoices'] as $inv) {
					$facstatic->id = $inv['id'];
					$facstatic->ref = $inv['ref'];
					$lbl = $facstatic->getNomUrl(1, '', 0, 0, '', 0, 0, -1, '_blank');
					if (!empty($inv['ref_client'])) {
						$lbl .= ' <span class="opacitymedium small">('.dol_escape_htmltag($inv['ref_client']).')</span>';
					}
					$docLinks[] = $lbl;
				}
				if (!empty($row['shipment_id']) && is_object($expstatic)) {
					$expstatic->id = (int) $row['shipment_id'];
					$expstatic->ref = $row['shipment_ref'];
					$docLinks[] = $expstatic->getNomUrl(1, '', 0, 0, '', 0, '_blank');
				}

				print '<tr class="oddeven">';
				print '<td class="tdoverflowmax200">'.$socstatic->getNomUrl(1).'</td>';
				print '<td class="nowraponall">'.implode('<br>', $docLinks).'</td>';
				print '<td class="small">'.dol_escape_htmltag($row['detail']).'</td>';
				print '<td class="right nowraponall"><strong>'.price($row['amount']).'</strong></td>';
				print '<td class="right nowraponall">';

				if ($row['action_type'] === 'create_credit' && !empty($row['invoices'][0]['id'])) {
					$createCreditUrl = DOL_URL_ROOT.'/compta/facture/card.php?action=create&type=2&fac_avoir='.((int) $row['invoices'][0]['id']).'&socid='.((int) $row['socid']);
					print '<a class="button small" target="_blank" href="'.dol_escape_htmltag($createCreditUrl).'">'.$langs->trans('ATB_CusAudit_BtnCreateCredit').'</a>';
				} elseif ($row['action_type'] === 'bill_shipment' && !empty($row['shipment_id'])) {
					$billShipUrl = DOL_URL_ROOT.'/compta/facture/card.php?action=create&origin=shipping&originid='.((int) $row['shipment_id']).'&socid='.((int) $row['socid']);
					print '<a class="button small" target="_blank" href="'.dol_escape_htmltag($billShipUrl).'">'.$langs->trans('ATB_CusAudit_BtnBillShipment').'</a>';
				} elseif ($row['action_type'] === 'apply_credit' && !empty($row['invoices'][0]['id'])) {
					print '<a class="button small" target="_blank" href="'.DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $row['invoices'][0]['id']).'">'.$langs->trans('ATB_CusAudit_BtnApplyCredit').'</a>';
				} elseif (!empty($row['invoices'][0]['id'])) {
					print '<a class="button small" target="_blank" href="'.DOL_URL_ROOT.'/compta/facture/card.php?facid='.((int) $row['invoices'][0]['id']).'">'.$langs->trans('ATB_CusAudit_BtnInspect').'</a>';
				}

				print '</td>';
				print '</tr>';
			}
		}

		print '</table></div>';
	}

	print '</div>';
}

llxFooter();
$db->close();
