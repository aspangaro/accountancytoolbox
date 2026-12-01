<?php
/* Copyright (C) 2026       KSI 30 (KSIDol.io)      <support@ksidol.io>
 * Copyright (C) 2026       Alexandre Spangaro      <alexandre@inovea-conseil.com>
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
require_once __DIR__.'/_bootstrap.php';
$portalAccount = $portalAuth->requireAccount();
$service = new PortalDocumentService($db);

$filters = array(
    'source' => GETPOST('source', 'aZ09') ?: 'all',
    'type' => GETPOST('type', 'aZ09') ?: 'all',
    'date_start' => GETPOST('date_start', 'alphanohtml'),
    'date_end' => GETPOST('date_end', 'alphanohtml'),
    'thirdparty_id' => GETPOSTINT('thirdparty_id'),
    'employee_id' => GETPOSTINT('employee_id'),
    'transmission' => GETPOST('transmission', 'aZ09') ?: 'all',
);
$rows = $service->search($filters, $portalAccount, 500, 0);
$thirdparties = $service->listThirdParties($portalAccount);
// Notes de frais : visibles si le module natif est actif ET si le compte porte la permission.
$expenseEnabled = portalCsvHas($portalAccount['permissions'], 'expense') && isModEnabled('expensereport');
$employees = $expenseEnabled ? $service->listEmployees($portalAccount) : array();

portalPublicHeader($langs->trans('Documents'), $portalAccount);
print '<h1>'.$langs->trans('Documents').'</h1>';
print '<section class="cp-card"><form method="get"><div class="cp-form-grid">';
print '<div class="cp-field"><label>'.$langs->trans('DateStart').'</label><input type="date" name="date_start" value="'.dol_escape_htmltag($filters['date_start']).'"></div>';
print '<div class="cp-field"><label>'.$langs->trans('DateEnd').'</label><input type="date" name="date_end" value="'.dol_escape_htmltag($filters['date_end']).'"></div>';
print '<div class="cp-field"><label>'.$langs->trans('Source').'</label><select name="source"><option value="all">'.$langs->trans('All').'</option><option value="customer"'.($filters['source']==='customer'?' selected':'').'>'.$langs->trans('Customers').'</option><option value="supplier"'.($filters['source']==='supplier'?' selected':'').'>'.$langs->trans('Suppliers').'</option>';
if ($expenseEnabled) print '<option value="expense"'.($filters['source']==='expense'?' selected':'').'>'.$langs->trans('ATBPortalExpenseReports').'</option>';
print '</select></div>';
print '<div class="cp-field"><label>'.$langs->trans('DocumentType').'</label><select name="type"><option value="all">'.$langs->trans('All').'</option><option value="invoice"'.($filters['type']==='invoice'?' selected':'').'>'.$langs->trans('Invoice').'</option><option value="credit"'.($filters['type']==='credit'?' selected':'').'>'.$langs->trans('CreditNote').'</option><option value="deposit"'.($filters['type']==='deposit'?' selected':'').'>'.$langs->trans('DepositInvoice').'</option><option value="situation"'.($filters['type']==='situation'?' selected':'').'>'.$langs->trans('SituationInvoice').'</option></select></div>';
print '<div class="cp-field"><label>'.$langs->trans('ThirdParty').'</label><select name="thirdparty_id"><option value="0">'.$langs->trans('All').'</option>';
foreach ($thirdparties as $thirdparty) print '<option value="'.$thirdparty['id'].'"'.($filters['thirdparty_id']==$thirdparty['id']?' selected':'').'>'.dol_escape_htmltag($thirdparty['name']).'</option>';
print '</select></div>';
// Une note de frais appartient à un salarié, pas à un tiers : filtre dédié, sans effet sur les factures.
if ($expenseEnabled) {
    print '<div class="cp-field"><label>'.$langs->trans('ATBPortalEmployee').'</label><select name="employee_id"><option value="0">'.$langs->trans('All').'</option>';
    foreach ($employees as $employee) print '<option value="'.$employee['id'].'"'.($filters['employee_id']==$employee['id']?' selected':'').'>'.dol_escape_htmltag($employee['name']).'</option>';
    print '</select></div>';
}
print '<div class="cp-field"><label>'.$langs->trans('Transmission').'</label><select name="transmission"><option value="all">'.$langs->trans('All').'</option><option value="never"'.($filters['transmission']==='never'?' selected':'').'>'.$langs->trans('NeverTransmitted').'</option><option value="sent"'.($filters['transmission']==='sent'?' selected':'').'>'.$langs->trans('AlreadyTransmitted').'</option></select></div>';
print '</div><div class="cp-actions"><button class="cp-button" type="submit">'.$langs->trans('ApplyFilters').'</button></div></form></section>';

print '<form method="post" action="export.php"><input type="hidden" name="csrf" value="'.dol_escape_htmltag(PortalAuth::csrfToken()).'">';
$sourceLabels = array('customer' => 'Customers', 'supplier' => 'Suppliers', 'expense' => 'ATBPortalExpenseReports');
print '<section class="cp-card"><div class="cp-table-wrap"><table class="cp-table"><thead><tr><th><input type="checkbox" id="cp-select-all"></th><th>'.$langs->trans('Reference').'</th><th>'.$langs->trans('Source').'</th><th>'.$langs->trans('Type').'</th><th>'.$langs->trans('Date').'</th><th>'.$langs->trans('ThirdParty').' / '.$langs->trans('ATBPortalEmployee').'</th><th>'.$langs->trans('AmountHT').'</th><th>'.$langs->trans('AmountVAT').'</th><th>'.$langs->trans('AmountTTC').'</th><th>'.$langs->trans('Format').'</th><th>'.$langs->trans('ATBPortalAttachments').'</th><th>'.$langs->trans('Transmission').'</th><th>'.$langs->trans('Action').'</th></tr></thead><tbody>';
foreach ($rows as $row) {
    $key = $row['source'].':'.$row['id'];
    $party = $row['source'] === 'expense' ? $row['employee'] : $row['thirdparty'];
    // Une note de frais couvre une période : on affiche les deux bornes, pas une date unique.
    $dateLabel = ($row['source'] === 'expense' && !empty($row['period_start'])) ? $row['period_start'].' → '.$row['period_end'] : $row['date'];
    print '<tr><td><input type="checkbox" name="documents[]" value="'.dol_escape_htmltag($key).'"'.(!$row['file_available']?' disabled':'').'></td>';
    print '<td>'.dol_escape_htmltag($row['ref']).'</td><td>'.$langs->trans(isset($sourceLabels[$row['source']]) ? $sourceLabels[$row['source']] : 'Suppliers').'</td><td>'.dol_escape_htmltag($langs->trans('DocType_'.$row['type_code'])).'</td>';
    print '<td>'.dol_escape_htmltag($dateLabel).'</td><td>'.dol_escape_htmltag($party).'</td><td>'.price($row['total_ht']).'</td><td>'.price($row['total_vat']).'</td><td>'.price($row['total_ttc']).'</td>';
    // Format : la pastille ouvre la pièce dans le navigateur (consultation), comme le picto
    // document de Dolibarr. Le téléchargement reste proposé dans la colonne Action.
    $canOpen = $row['file_available'] && portalCsvHas($portalAccount['permissions'], 'download');
    $baseUrl = 'download.php?source='.$row['source'].'&id='.$row['id'];
    print '<td>';
    if ($canOpen) {
        print '<a class="cp-badge" target="_blank" rel="noopener" data-cp-preview="1" data-cp-mime="application/pdf"';
        print ' data-cp-title="'.dol_escape_htmltag($row['ref']).'" data-cp-download="'.dol_escape_htmltag($baseUrl).'"';
        print ' title="'.dol_escape_htmltag($langs->trans('ATBPortalOpenDocument')).'" href="'.dol_escape_htmltag($baseUrl.'&inline=1').'">'.dol_escape_htmltag($row['format']).'</a>';
    } else {
        print '<span class="cp-badge">'.dol_escape_htmltag($row['format'] ?: $langs->trans('FileUnavailable')).'</span>';
    }
    print '</td>';
    print '<td>';
    $attachments = (int) (isset($row['attachments']) ? $row['attachments'] : 0);
    if ($attachments > 0 && portalCsvHas($portalAccount['permissions'], 'download')) {
        // Le type réel de chaque justificatif pilote le mode d'affichage de la
        // prévisualisation : une image s'affiche telle quelle, un PDF dans une iframe.
        foreach ($service->listAttachments($row) as $attachmentFile) {
            $attachmentUrl = $baseUrl.'&attachment='.((int) $attachmentFile['index']);
            print '<a class="cp-badge" target="_blank" rel="noopener" data-cp-preview="1" data-cp-mime="'.dol_escape_htmltag($attachmentFile['mime']).'"';
            print ' data-cp-title="'.dol_escape_htmltag($attachmentFile['name']).'" data-cp-download="'.dol_escape_htmltag($attachmentUrl).'"';
            print ' title="'.dol_escape_htmltag($attachmentFile['name']).'" href="'.dol_escape_htmltag($attachmentUrl.'&inline=1').'">'.((int) $attachmentFile['index']).'</a> ';
        }
    } else {
        print $attachments > 0 ? dol_escape_htmltag((string) $attachments) : '-';
    }
    print '</td><td>'.dol_escape_htmltag($row['last_transmission'] ?: $langs->trans('Never')).'</td>';
    // Un document porteur de justificatifs se télécharge en archive complète : le libellé
    // le dit, pour que personne ne croie repartir avec la seule pièce principale.
    $downloadTitle = $attachments > 0 ? $langs->trans('ATBPortalDownloadBundleHelp') : $langs->trans('Download');
    print '<td>'.($row['file_available'] ? '<a title="'.dol_escape_htmltag($downloadTitle).'" href="'.dol_escape_htmltag($baseUrl).'">'.$langs->trans('Download').($attachments > 0 ? ' ('.((int) $attachments + 1).')' : '').'</a>' : '-').'</td></tr>';
}
if (empty($rows)) print '<tr><td colspan="13">'.$langs->trans('NoRecordFound').'</td></tr>';
print '</tbody></table></div>';
if (portalCsvHas($portalAccount['permissions'], 'email')) {
    print '<div class="cp-field"><label>'.$langs->trans('RecipientEmailsLabel').'</label>';
    print '<div><span class="cp-badge">'.dol_escape_htmltag($portalAccount['email']).'</span></div>';
    print '<br><span class="cp-muted">'.$langs->trans('RecipientFixedHelp').'</span></div>';
}
print '<div class="cp-actions">';
if (portalCsvHas($portalAccount['permissions'], 'download')) print '<button class="cp-button" type="submit" name="action" value="download">'.$langs->trans('ExportZip').'</button>';
if (portalCsvHas($portalAccount['permissions'], 'email')) print '<button class="cp-button cp-button-secondary" type="submit" name="action" value="email">'.$langs->trans('SendByEmail').'</button>';
print '</div></section></form>';
portalPublicFooter();
