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
// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
    $res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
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
if (!$res && file_exists("../../../../main.inc.php")) {
    $res = @include "../../../../main.inc.php";
}
if (!$res) {
    die("Include of main fails");
}require_once __DIR__.'/../lib/accountancytoolbox.lib.php'; $langs->loadLangs(array('accountancytoolbox@accountancytoolbox', 'portal@accountancytoolbox')); if(empty($user->rights->accountancytoolbox->portalaudit->read))accessforbidden();
$sql="SELECT t.rowid,t.doc_source,t.fk_document,t.doc_type,t.channel,t.recipient,t.status,t.file_name,t.file_hash,t.batch_uuid,t.datec,a.email,a.cabinet FROM ".$db->prefix()."accountancytoolbox_portal_transmission t LEFT JOIN ".$db->prefix()."accountancytoolbox_portal_account a ON a.rowid=t.fk_account WHERE t.entity=".((int)$conf->entity)." ORDER BY t.rowid DESC LIMIT 1000"; $resql=$db->query($sql);
llxHeader('',$langs->trans('Transmissions')); portalAdminLayoutStart('transmissions', $langs->trans('Transmissions'));
print '<table class="noborder centpercent"><tr class="liste_titre"><td>'.$langs->trans('Date').'</td><td>'.$langs->trans('Account').'</td><td>'.$langs->trans('Source').'</td><td>'.$langs->trans('DocumentId').'</td><td>'.$langs->trans('Channel').'</td><td>'.$langs->trans('Recipient').'</td><td>'.$langs->trans('File').'</td><td>'.$langs->trans('Batch').'</td><td>'.$langs->trans('Status').'</td></tr>';
while($resql&&($o=$db->fetch_object($resql))){print '<tr class="oddeven"><td>'.dol_escape_htmltag($o->datec).'</td><td>'.dol_escape_htmltag($o->cabinet.' / '.$o->email).'</td><td>'.dol_escape_htmltag($o->doc_source).'</td><td>'.((int)$o->fk_document).'</td><td>'.dol_escape_htmltag($o->channel).'</td><td>'.dol_escape_htmltag($o->recipient).'</td><td>'.dol_escape_htmltag($o->file_name).'</td><td><code>'.dol_escape_htmltag($o->batch_uuid).'</code></td><td>'.dol_escape_htmltag($o->status).'</td></tr>';}
print '</table>'; portalAdminLayoutEnd(); llxFooter(); $db->close();
