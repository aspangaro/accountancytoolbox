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
 * \file    accountancytoolbox/agedbalancesupplier.php
 * \ingroup accountancytoolbox
 * \brief   Supplier aged balance page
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
 * @var Conf        $conf
 * @var DoliDB      $db
 * @var HookManager $hookmanager
 * @var Translate   $langs
 * @var User        $user
 */
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';

$langs->loadLangs(array('bills', 'suppliers', 'compta', 'accountancytoolbox@accountancytoolbox'));

// Security
if (!isModEnabled('accountancytoolbox') || !isModEnabled('supplier_invoice')) {
	accessforbidden();
}
if (!$user->hasRight('accountancytoolbox', 'agedbalance', 'read') || $user->socid > 0) {
	accessforbidden();
}

$dateref = dol_mktime(0, 0, 0, GETPOSTINT('month'), GETPOSTINT('day'), GETPOSTINT('year'));
if (empty($dateref)) {
	$dateref = dol_mktime(0, 0, 0, (int) idate('m'), (int) idate('d'), (int) idate('Y'));
}
$filtersocid = GETPOSTINT('socid');
$excludeNotDue = GETPOSTINT('excludenotdue');

$exportParams = '&day='.dol_print_date($dateref, '%d').'&month='.dol_print_date($dateref, '%m').'&year='.dol_print_date($dateref, '%Y').($filtersocid ? '&socid='.$filtersocid : '').($excludeNotDue ? '&excludenotdue=1' : '');
$export = GETPOST('export', 'alpha');

$hookmanager->initHooks(array('supplieragedbalancelist'));

// Définition des tranches d'ancienneté
$visible = array(
	'notdue' => array('label' => $langs->transnoentities('AgedNotDue')),
	'0_30'   => array('label' => '1 - 30 '.$langs->transnoentities('Days')),
	'31_60'  => array('label' => '31 - 60 '.$langs->transnoentities('Days')),
	'61_90'  => array('label' => '61 - 90 '.$langs->transnoentities('Days')),
	'90plus' => array('label' => '> 90 '.$langs->transnoentities('Days')),
);
if ($excludeNotDue) {
	unset($visible['notdue']);
}

$bucketKeys = array_keys($visible);
$totals = array_fill_keys($bucketKeys, 0.0);
$totals['total'] = 0.0;
$thirdparties = array();

$dateRefSql = dol_print_date($dateref, '%Y-%m-%d');

// Chargement des factures fournisseurs validées non soldées à la date de référence
$sql = "SELECT f.rowid, f.ref, f.ref_supplier, f.type, f.datef, f.date_lim_reglement, f.total_ttc,";
$sql .= " s.rowid as socid, s.nom as socname, s.code_fournisseur,";
$sql .= " COALESCE((SELECT SUM(pf.amount) FROM ".$db->prefix()."paiementfourn_facturefourn as pf";
$sql .= "   INNER JOIN ".$db->prefix()."paiementfourn as p ON p.rowid = pf.fk_paiementfourn";
$sql .= "   WHERE pf.fk_facturefourn = f.rowid AND p.datep <= '".$db->escape($dateRefSql)."'), 0) as paid_amount,";
$sql .= " COALESCE((SELECT SUM(rem.amount_ttc) FROM ".$db->prefix()."societe_remise_except as rem";
$sql .= "   WHERE rem.fk_invoice_supplier = f.rowid), 0) as discount_used,";
$sql .= " COALESCE((SELECT SUM(rem2.amount_ttc) FROM ".$db->prefix()."societe_remise_except as rem2";
$sql .= "   WHERE rem2.fk_invoice_supplier_source = f.rowid), 0) as credit_converted";
$sql .= " FROM ".$db->prefix()."facture_fourn as f";
$sql .= " INNER JOIN ".$db->prefix()."societe as s ON s.rowid = f.fk_soc";
$sql .= " WHERE f.entity IN (".getEntity('facture_fourn').")";
$sql .= " AND f.fk_statut IN (1, 2)";
$sql .= " AND f.datef <= '".$db->escape($dateRefSql)."'";
if ($filtersocid > 0) {
	$sql .= " AND f.fk_soc = ".((int) $filtersocid);
}
$sql .= " ORDER BY s.nom ASC, COALESCE(f.date_lim_reglement, f.datef) ASC, f.rowid ASC";

$resql = $db->query($sql);
if ($resql) {
	while ($obj = $db->fetch_object($resql)) {
		$totalTtc = (float) $obj->total_ttc;
		$paid = (float) $obj->paid_amount;
		$discUsed = (float) $obj->discount_used;
		$creditConv = (float) $obj->credit_converted;

		// Calcul du reste à payer (gestion des avoirs type=2 négatifs ou convertis en remise)
		if ((int) $obj->type === 2) {
			$remaining = $totalTtc + $paid + $creditConv;
			if ($remaining >= -0.005) {
				continue;
			}
		} else {
			$remaining = $totalTtc - $paid - $discUsed;
			if ($remaining <= 0.005) {
				continue;
			}
		}

		$duedate = !empty($obj->date_lim_reglement) ? $db->jdate($obj->date_lim_reglement) : $db->jdate($obj->datef);

		if ($excludeNotDue && $duedate >= $dateref) {
			continue;
		}

		if ($duedate >= $dateref) {
			$bucket = 'notdue';
		} else {
			$daysLate = (int) floor(($dateref - $duedate) / 86400);
			if ($daysLate <= 30) {
				$bucket = '0_30';
			} elseif ($daysLate <= 60) {
				$bucket = '31_60';
			} elseif ($daysLate <= 90) {
				$bucket = '61_90';
			} else {
				$bucket = '90plus';
			}
		}

		$tid = (int) $obj->socid;
		if (!isset($thirdparties[$tid])) {
			$thirdparties[$tid] = array(
				'socid'    => $tid,
				'name'     => $obj->socname,
				'code'     => $obj->code_fournisseur,
				'invoices' => array(),
				'subtotal' => array_fill_keys($bucketKeys, 0.0),
				'total'    => 0.0,
			);
		}

		$thirdparties[$tid]['invoices'][] = array(
			'id'           => (int) $obj->rowid,
			'ref'          => $obj->ref,
			'ref_supplier' => $obj->ref_supplier,
			'duedate'      => $duedate,
			'bucket'       => $bucket,
			'amount'       => $remaining,
		);

		$thirdparties[$tid]['subtotal'][$bucket] += $remaining;
		$thirdparties[$tid]['total'] += $remaining;
		$totals[$bucket] += $remaining;
		$totals['total'] += $remaining;
	}
	$db->free($resql);
} else {
	dol_print_error($db);
}

/**
 * Style visuel par tranche de retard
 *
 * @param  string $bucket
 * @param  float  $amount
 * @return string
 */
function atb_supplier_aged_cell_style($bucket, $amount)
{
	if (abs((float) $amount) < 0.005) {
		return '';
	}
	if ($bucket === '90plus') {
		return ' style="color:#b91c1c; font-weight:600;"';
	}
	if ($bucket === '61_90') {
		return ' style="color:#c2410c;"';
	}
	return '';
}

/*
 * Action : Export CSV
 */
if ($export == 'csv') {
	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename="agedbalance_supplier_'.dol_print_date($dateref, '%Y%m%d').'.csv"');
	$out = fopen('php://output', 'w');
	fwrite($out, "\xEF\xBB\xBF");
	$head = array($langs->transnoentities('Supplier'), $langs->transnoentities('Ref'), $langs->transnoentities('RefSupplier'), $langs->transnoentities('DateDue'));
	foreach ($visible as $b) {
		$head[] = $b['label'];
	}
	$head[] = $langs->transnoentities('Total');
	fputcsv($out, $head, ';');

	foreach ($thirdparties as $t) {
		foreach ($t['invoices'] as $inv) {
			$row = array($t['name'], $inv['ref'], $inv['ref_supplier'], dol_print_date($inv['duedate'], 'day'));
			foreach ($visible as $k => $b) {
				$row[] = ($inv['bucket'] == $k) ? price2num($inv['amount'], 'MT') : '';
			}
			$row[] = price2num($inv['amount'], 'MT');
			fputcsv($out, $row, ';');
		}
	}
	$row = array($langs->transnoentities('Total'), '', '', '');
	foreach ($visible as $k => $b) {
		$row[] = price2num($totals[$k], 'MT');
	}
	$row[] = price2num($totals['total'], 'MT');
	fputcsv($out, $row, ';');
	fclose($out);
	exit;
}

/*
 * Action : Export PDF
 */
if ($export == 'pdf') {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';

	$pdf = pdf_getInstance('A4', 'mm', 'L');
	$pdf->SetCreator('Dolibarr');
	$pdf->SetTitle($langs->transnoentities('SupplierAgedBalance'));
	$pdf->SetMargins(10, 10, 10);
	$pdf->SetAutoPageBreak(true, 10);
	$pdf->AddPage();
	$font = pdf_getPDFFont($langs);

	$wTiers = 55;
	$wRef = 32;
	$wRefSup = 32;
	$wDate = 23;
	$nb = count($visible) + 1;
	$wNum = (277 - $wTiers - $wRef - $wRefSup - $wDate) / $nb;

	$printHeader = function () use ($pdf, $font, $langs, $visible, $wTiers, $wRef, $wRefSup, $wDate, $wNum) {
		$pdf->SetFont($font, 'B', 8);
		$pdf->SetFillColor(230, 230, 230);
		$pdf->Cell($wTiers, 7, $langs->transnoentities('Supplier'), 1, 0, 'L', true);
		$pdf->Cell($wRef, 7, $langs->transnoentities('Ref'), 1, 0, 'L', true);
		$pdf->Cell($wRefSup, 7, $langs->transnoentities('RefSupplier'), 1, 0, 'L', true);
		$pdf->Cell($wDate, 7, $langs->transnoentities('DateDue'), 1, 0, 'C', true);
		foreach ($visible as $b) {
			$pdf->Cell($wNum, 7, $b['label'], 1, 0, 'R', true);
		}
		$pdf->Cell($wNum, 7, $langs->transnoentities('Total'), 1, 1, 'R', true);
		$pdf->SetFont($font, '', 8);
	};

	$pdf->SetFont($font, 'B', 12);
	$pdf->Cell(0, 8, $langs->transnoentities('SupplierAgedBalance').' - '.dol_print_date($dateref, 'day'), 0, 1, 'L');
	$printHeader();

	foreach ($thirdparties as $t) {
		foreach ($t['invoices'] as $inv) {
			if ($pdf->GetY() > 190) {
				$pdf->AddPage();
				$printHeader();
			}
			$pdf->Cell($wTiers, 6, dol_trunc($t['name'], 32), 1, 0, 'L');
			$pdf->Cell($wRef, 6, $inv['ref'], 1, 0, 'L');
			$pdf->Cell($wRefSup, 6, dol_trunc((string) $inv['ref_supplier'], 18), 1, 0, 'L');
			$pdf->Cell($wDate, 6, dol_print_date($inv['duedate'], 'day'), 1, 0, 'C');
			foreach ($visible as $k => $b) {
				$pdf->Cell($wNum, 6, ($inv['bucket'] == $k ? price($inv['amount']) : ''), 1, 0, 'R');
			}
			$pdf->Cell($wNum, 6, price($inv['amount']), 1, 1, 'R');
		}
	}

	$pdf->SetFont($font, 'B', 8);
	$pdf->Cell($wTiers + $wRef + $wRefSup + $wDate, 7, $langs->transnoentities('Total'), 1, 0, 'R', true);
	foreach ($visible as $k => $b) {
		$pdf->Cell($wNum, 7, price($totals[$k]), 1, 0, 'R', true);
	}
	$pdf->Cell($wNum, 7, price($totals['total']), 1, 1, 'R', true);

	$pdf->Output('agedbalance_supplier.'.dol_print_date($dateref, '%Y%m%d').'.pdf', 'D');
	exit;
}

/*
 * View
 */
$title = $langs->trans('SupplierAgedBalance');
$form = new Form($db);
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-accountancytoolbox page-supplieragedbalance');

$nbInvoices = 0;
foreach ($thirdparties as $t) {
	$nbInvoices += count($t['invoices']);
}

print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" id="action" value="list">';

$parameters = array();
$reshook = $hookmanager->executeHooks('addMoreActionsButtons', $parameters, $object, $action);
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

$newcardbutton = empty($hookmanager->resPrint) ? '' : $hookmanager->resPrint;
if (empty($reshook)) {
	$newcardbutton .= dolGetButtonTitle($langs->trans('ExportToCSV'), '', 'fa fa-file-csv paddingleft', $_SERVER['PHP_SELF'].'?export=csv'.$exportParams);
	$newcardbutton .= dolGetButtonTitle($langs->trans('ExportToPdf'), '', 'fa fa-file-pdf paddingleft', $_SERVER['PHP_SELF'].'?export=pdf'.$exportParams);
}

print_barre_liste($title, 0, $_SERVER['PHP_SELF'], '', '', '', '', 0, $nbInvoices, 'supplier_invoice', 0, $newcardbutton, '', 0, 0, 0, 1);

dol_include_once('/accountancytoolbox/class/auditsupplier.class.php');
$auditSupplier = new AuditSupplier($db);
$auditSupplier->run($filtersocid);
$moduleWebBase = rtrim(dirname($_SERVER['PHP_SELF']), '/');
print $auditSupplier->renderKpiCards($moduleWebBase.'/audit/audit_supplier.php');

print $langs->trans('Date').' '.$form->selectDate($dateref, '', 0, 0, 0, '', 1, 1);
print ' &nbsp; '.$langs->trans('Supplier').' '.$form->select_company($filtersocid, 'socid', '(s.fournisseur:=:1)', 1);
print ' &nbsp;<label><input type="checkbox" name="excludenotdue" value="1"'.($excludeNotDue ? ' checked' : '').'> '.$langs->trans('ExcludeNotDue').'</label>';
print ' &nbsp; <input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Refresh')).'">';

$ncols = 4 + count($visible) + 1;

print '<div class="div-table-responsive">';
print '<table class="liste centpercent">';
print '<tr class="liste_titre">';
print '<th>'.$langs->trans('Supplier').'</th>';
print '<th>'.$langs->trans('Ref').'</th>';
print '<th>'.$langs->trans('RefSupplier').'</th>';
print '<th>'.$langs->trans('DateDue').'</th>';
foreach ($visible as $b) {
	print '<th class="right nowraponall">'.dol_escape_htmltag($b['label']).'</th>';
}
print '<th class="right nowraponall">'.$langs->trans('Total').'</th>';
print '</tr>';

if (empty($thirdparties)) {
	print '<tr class="oddeven"><td colspan="'.$ncols.'"><span class="opacitymedium">'.$langs->trans('NoRecordFound').'</span></td></tr>';
}

$facstatic = new FactureFournisseur($db);
$socstatic = new Societe($db);

print '<style>
tr.atb-first > td { border-top: 2px solid #6c6c6c !important; }
tr.atb-subtotal > td { font-weight: bold; background: rgba(128,128,128,0.08); }
tr.liste_total > td { background-color: #fff; }
</style>';

foreach ($thirdparties as $t) {
	$socstatic->id = $t['socid'];
	$socstatic->name = $t['name'];
	$first = true;

	foreach ($t['invoices'] as $inv) {
		$facstatic->id = $inv['id'];
		$facstatic->ref = $inv['ref'];
		print '<tr class="oddeven'.($first ? ' atb-first' : '').'">';
		print '<td class="tdoverflowmax200">'.($first ? $socstatic->getNomUrl(1) : '').'</td>';
		print '<td class="nowraponall">'.$facstatic->getNomUrl(1, '', 0, 0, '', 0, 0, -1, '_blank').'</td>';
		print '<td class="nowraponall">'.dol_escape_htmltag((string) $inv['ref_supplier']).'</td>';
		print '<td class="nowraponall">'.dol_print_date($inv['duedate'], 'day').'</td>';
		foreach ($visible as $k => $b) {
			if ($inv['bucket'] == $k) {
				print '<td class="right nowraponall"'.atb_supplier_aged_cell_style($k, $inv['amount']).'>'.price($inv['amount']).'</td>';
			} else {
				print '<td></td>';
			}
		}
		print '<td class="right nowraponall">'.price($inv['amount']).'</td>';
		print '</tr>';
		$first = false;
	}

	if (count($t['invoices']) > 1) {
		print '<tr class="atb-subtotal"><td colspan="4" class="right"><strong>'.$langs->trans('AgedSubtotal', dol_escape_htmltag($t['name'])).'</strong></td>';
		foreach ($visible as $k => $b) {
			print '<td class="right nowraponall"'.atb_supplier_aged_cell_style($k, $t['subtotal'][$k]).'><strong>'.price($t['subtotal'][$k]).'</strong></td>';
		}
		print '<td class="right nowraponall"><strong>'.price($t['total']).'</strong></td></tr>';
	}
}

print '<tr class="liste_total atb-first"><td colspan="4"><strong>'.$langs->trans('Total').'</strong></td>';
foreach ($visible as $k => $b) {
	print '<td class="right nowraponall"'.atb_supplier_aged_cell_style($k, $totals[$k]).'><strong>'.price($totals[$k]).'</strong></td>';
}
print '<td class="right nowraponall"><strong>'.price($totals['total']).'</strong></td></tr>';

print '</table></div>';
print '</form>';

llxFooter();
$db->close();