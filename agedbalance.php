<?php
/* Copyright (C) 2026       Alexandre Spangaro      <alexandre@inovea-conseil.com>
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
 *	\file    deferred.php
 *  \brief   Management page for deferred charges/revenues (PCA/CCA)
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME']; $tmp2 = realpath(__FILE__); $i = strlen($tmp) - 1; $j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--; $j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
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
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
dol_include_once('/accountancytoolbox/class/agedbalance.class.php');

/** @var Conf $conf @var DoliDB $db @var Translate $langs @var User $user */
$langs->loadLangs(array('bills', 'compta', 'accountancytoolbox@accountancytoolbox'));

// Security
if (!isModEnabled('accountancytoolbox')) accessforbidden();
if (!$user->hasRight('accountancytoolbox', 'agedbalance', 'read') || $user->socid > 0) accessforbidden();

$dateref = dol_mktime(0, 0, 0, GETPOSTINT('month'), GETPOSTINT('day'), GETPOSTINT('year'));
if (empty($dateref)) {
    $dateref = dol_mktime(0, 0, 0, (int) idate('m'), (int) idate('d'), (int) idate('Y'));
}
$filtersocid = GETPOSTINT('socid');
$excludeNotDue = GETPOSTINT('excludenotdue');

$exportParams = '&day='.dol_print_date($dateref, '%d').'&month='.dol_print_date($dateref, '%m').'&year='.dol_print_date($dateref, '%Y').($filtersocid ? '&socid='.$filtersocid : '').($excludeNotDue ? '&excludenotdue=1' : '');
$export = GETPOST('export', 'alpha');

$aged = new AgedBalance($db);
$hookmanager->initHooks(array('agedbalancelist'));

$aged->load($dateref, $filtersocid);
$visible = $aged->getVisibleBuckets();

if ($excludeNotDue) {
	$newTotals = array_fill_keys(array_keys($aged->totals), 0);
	foreach ($aged->thirdparties as $tid => &$t) {
		$t['subtotal'] = array_fill_keys(array_keys($aged->totals), 0);
		$t['total'] = 0;
		foreach ($t['invoices'] as $i => $inv) {
			if ($inv['duedate'] >= $dateref) {
				unset($t['invoices'][$i]);
				continue;
			}
			$t['subtotal'][$inv['bucket']] += $inv['amount'];
			$t['total'] += $inv['amount'];
			$newTotals[$inv['bucket']] += $inv['amount'];
			$newTotals['total'] += $inv['amount'];
		}
		if (empty($t['invoices'])) {
			unset($aged->thirdparties[$tid]);
		}
	}
	unset($t);
	$aged->totals = $newTotals;

	// Masquer aussi la colonne "Non échu" (adapte la clé si besoin)
	unset($visible['notdue']);
}

/*
 * Action
 */
if ($export == 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="agedbalance_'.dol_print_date($dateref, '%Y%m%d').'.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $head = array($langs->transnoentities('ThirdParty'), $langs->transnoentities('Invoice'), $langs->transnoentities('DateDue'));
    foreach ($visible as $b) $head[] = $b['label'];
    $head[] = $langs->transnoentities('Total');
    fputcsv($out, $head, ';');
    foreach ($aged->thirdparties as $t) {
        foreach ($t['invoices'] as $inv) {
            $row = array($t['name'], $inv['ref'], dol_print_date($inv['duedate'], 'day'));
            foreach ($visible as $k => $b) $row[] = ($inv['bucket'] == $k) ? price2num($inv['amount'], 'MT') : '';
            $row[] = price2num($inv['amount'], 'MT');
            fputcsv($out, $row, ';');
        }
    }
    $row = array($langs->transnoentities('Total'), '', '');
    foreach ($visible as $k => $b) $row[] = price2num($aged->totals[$k], 'MT');
    $row[] = price2num($aged->totals['total'], 'MT');
    fputcsv($out, $row, ';');
    fclose($out);
    exit;
}

if ($export == 'pdf') {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';

	$pdf = pdf_getInstance('A4', 'mm', 'L'); // paysage
	$pdf->SetCreator('Dolibarr');
	$pdf->SetTitle($langs->transnoentities('AgedBalance'));
	$pdf->SetMargins(10, 10, 10);
	$pdf->SetAutoPageBreak(true, 10);
	$pdf->AddPage();
	$font = pdf_getPDFFont($langs);

	// Largeurs : tiers, facture, échéance, tranches, total
	$wTiers = 60; $wRef = 35; $wDate = 25;
	$nb = count($visible) + 1;
	$wNum = (277 - $wTiers - $wRef - $wDate) / $nb;

	$printHeader = function () use ($pdf, $font, $langs, $visible, $wTiers, $wRef, $wDate, $wNum) {
		$pdf->SetFont($font, 'B', 8);
		$pdf->SetFillColor(230, 230, 230);
		$pdf->Cell($wTiers, 7, $langs->transnoentities('ThirdParty'), 1, 0, 'L', true);
		$pdf->Cell($wRef, 7, $langs->transnoentities('Invoice'), 1, 0, 'L', true);
		$pdf->Cell($wDate, 7, $langs->transnoentities('DateDue'), 1, 0, 'C', true);
		foreach ($visible as $b) {
			$pdf->Cell($wNum, 7, $b['label'], 1, 0, 'R', true);
		}
		$pdf->Cell($wNum, 7, $langs->transnoentities('Total'), 1, 1, 'R', true);
		$pdf->SetFont($font, '', 8);
	};

	$pdf->SetFont($font, 'B', 12);
	$pdf->Cell(0, 8, $langs->transnoentities('AgedBalance').' - '.dol_print_date($dateref, 'day'), 0, 1, 'L');
	$printHeader();

	foreach ($aged->thirdparties as $t) {
		foreach ($t['invoices'] as $inv) {
			if ($pdf->GetY() > 190) {
				$pdf->AddPage();
				$printHeader();
			}
			$pdf->Cell($wTiers, 6, dol_trunc($t['name'], 35), 1, 0, 'L');
			$pdf->Cell($wRef, 6, $inv['ref'], 1, 0, 'L');
			$pdf->Cell($wDate, 6, dol_print_date($inv['duedate'], 'day'), 1, 0, 'C');
			foreach ($visible as $k => $b) {
				$pdf->Cell($wNum, 6, ($inv['bucket'] == $k ? price($inv['amount']) : ''), 1, 0, 'R');
			}
			$pdf->Cell($wNum, 6, price($inv['amount']), 1, 1, 'R');
		}
	}

	// Ligne de total général
	$pdf->SetFont($font, 'B', 8);
	$pdf->Cell($wTiers + $wRef + $wDate, 7, $langs->transnoentities('Total'), 1, 0, 'R', true);
	foreach ($visible as $k => $b) {
		$pdf->Cell($wNum, 7, price($aged->totals[$k]), 1, 0, 'R', true);
	}
	$pdf->Cell($wNum, 7, price($aged->totals['total']), 1, 1, 'R', true);

	$pdf->Output('agedbalance.'.dol_print_date($dateref, '%Y%m%d').'.pdf', 'D');
	exit;
}

/*
 * View
 */
$title = $langs->trans('AgedBalance');
$form = new Form($db);
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-accountancytoolbox page-agedbalance');

$nbInvoices = 0;
foreach ($aged->thirdparties as $t) {
	$nbInvoices += count($t['invoices']);
}

print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" id="action" value="list">';

$parameters = array();
$reshook = $hookmanager->executeHooks('addMoreActionsButtons', $parameters, $object, $action); // Note that $action and $object may have been modified by hook

if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

$newcardbutton = empty($hookmanager->resPrint) ? '' : $hookmanager->resPrint;

if (empty($reshook)) {
	$newcardbutton .= dolGetButtonTitle($langs->trans('ExportToCSV'), '', 'fa fa-file-csv paddingleft', $_SERVER['PHP_SELF'].'?export=csv'.$exportParams);
	$newcardbutton .= dolGetButtonTitle($langs->trans('ExportToPdf'), '', 'fa fa-file-pdf paddingleft', $_SERVER['PHP_SELF'].'?export=pdf'.$exportParams);
}

print_barre_liste($title, 0, $_SERVER['PHP_SELF'], '', '', '', '', 0, $nbInvoices, 'bill', 0, $newcardbutton, '', 0, 0, 0, 1);

dol_include_once('/accountancytoolbox/class/auditcustomer.class.php');
$cusAudit = new AuditCustomer($db);
$cusAudit->run();
print $cusAudit->renderKpiCards(dol_buildpath('/accountancytoolbox/audit/audit_customer.php', 1));

print $langs->trans('Date').' '.$form->selectDate($dateref, '', 0, 0, 0, '', 1, 1);
print ' &nbsp; '.$langs->trans('ThirdParty').' '.$form->select_company($filtersocid, 'socid', '(s.client:IN:1,2,3)', 1);
print ' &nbsp;<label><input type="checkbox" name="excludenotdue" value="1"'.($excludeNotDue ? ' checked' : '').'> '.$langs->trans('ExcludeNotDue').'</label>';
print ' &nbsp; <input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Refresh')).'">';


$ncols = 3 + count($visible) + 2; // tiers+facture+échéance, tranches, total, actions

print '<div class="div-table-responsive">';
print '<table class="liste centpercent">';
print '<tr class="liste_titre">';
print '<th>'.$langs->trans('ThirdParty').'</th>';
print '<th>'.$langs->trans('Invoice').'</th>';
print '<th>'.$langs->trans('DateDue').'</th>';
foreach ($visible as $b) {
	print '<th class="right nowraponall">'.dol_escape_htmltag($b['label']).'</th>';
}
print '<th class="right nowraponall">'.$langs->trans('Total').'</th>';
//print '<th class="center">'.$langs->trans('Actions').'</th></tr>';

if (empty($aged->thirdparties)) {
    print '<tr class="oddeven"><td colspan="'.$ncols.'"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}

$facstatic = new Facture($db);
$socstatic = new Societe($db);

print '<style>
tr.atb-first > td { border-top: 2px solid #6c6c6c !important; }
tr.atb-subtotal > td { font-weight: bold; background: rgba(128,128,128,0.08); }
tr.liste_total > td { background-color: #fff; }
</style>';

$facstatic = new Facture($db);
$socstatic = new Societe($db);

foreach ($aged->thirdparties as $t) {
	$socstatic->id = $t['socid'];
	$socstatic->name = $t['name'];
	$first = true;

	foreach ($t['invoices'] as $inv) {
		$facstatic->id = $inv['id'];
		$facstatic->ref = $inv['ref'];
		print '<tr class="oddeven'.($first ? ' atb-first' : '').'">';
		print '<td class="tdoverflowmax200">'.($first ? $socstatic->getNomUrl(1) : '').'</td>';
		print '<td>'.$facstatic->getNomUrl(1, '', 0, 0, '', 0, 0, -1, '_blank').'</td>';
		print '<td>'.dol_print_date($inv['duedate'], 'day').'</td>';
		foreach ($visible as $k => $b) {
			if ($inv['bucket'] == $k) {
				print '<td class="right nowraponall"'.$aged->getCellStyle($k, $inv['amount']).'>'.price($inv['amount']).'</td>';
			} else {
				print '<td></td>';
			}
		}
		print '<td class="right nowraponall">'.price($inv['amount']).'</td>';
		//print '<td class="center"><a href="'.DOL_URL_ROOT.'/compta/facture/card.php?id='.((int) $inv['id']).'">'.img_picto($langs->trans('Show'), 'eye').'</a></td>';
		print '</tr>';
		$first = false;
	}

	if (count($t['invoices']) > 1) {
		print '<tr class="atb-subtotal"><td colspan="3" class="right"><strong>'.$langs->trans('AgedSubtotal', dol_escape_htmltag($t['name'])).'</strong></td>';
		foreach ($visible as $k => $b) {
			print '<td class="right nowraponall"'.$aged->getCellStyle($k, $t['subtotal'][$k]).'><strong>'.price($t['subtotal'][$k]).'</strong></td>';
		}
		print '<td class="right nowraponall"><strong>'.price($t['total']).'</strong></td></tr>';
	}
}

print '<tr class="liste_total atb-first"><td colspan="3"><strong>'.$langs->trans('Total').'</strong></td>';
foreach ($visible as $k => $b) {
	print '<td class="right nowraponall"'.$aged->getCellStyle($k, $aged->totals[$k]).'><strong>'.price($aged->totals[$k]).'</strong></td>';
}
print '<td class="right nowraponall"><strong>'.price($aged->totals['total']).'</strong></td></tr>';

print '</table></div>';
print '</form>';

llxFooter();
$db->close();