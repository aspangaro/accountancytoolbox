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
}require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
require_once __DIR__.'/../lib/accountancytoolbox.lib.php';
require_once __DIR__.'/../class/portalauth.class.php';
$langs->loadLangs(array('accountancytoolbox@accountancytoolbox', 'portal@accountancytoolbox'));
if (empty($user->rights->accountancytoolbox->portal->write)) accessforbidden();
$auth = new PortalAuth($db);
$generatedUrl = '';

if (GETPOST('action','aZ09')==='create' && $_SERVER['REQUEST_METHOD']==='POST') {
    portalRequirePostToken();
    $permissions = array();
    foreach (array('customer','supplier','expense','download','email','api') as $permission) if (GETPOSTINT('perm_'.$permission)) $permissions[]=$permission;
    $data = array('email'=>GETPOST('email','email'),'firstname'=>GETPOST('firstname','alphanohtml'),'lastname'=>GETPOST('lastname','alphanohtml'),'cabinet'=>GETPOST('cabinet','restricthtml'),'lang'=>GETPOST('lang','aZ09'),'permissions'=>implode(',',$permissions));
    $raw = $auth->createInvitation($data, (int)$user->id);
    if ($raw) {
        $generatedUrl = portalPublicBaseUrl().'/register.php?token='.$raw;
        setEventMessages($langs->trans('InvitationCreated'), null, 'mesgs');
        if (GETPOSTINT('send_email')) {
            $from = portalEmailFrom();
            $subject = $langs->transnoentities('InvitationEmailSubject', $mysoc->name);
            // Corps HTML (le message type est édité en WYSIWYG natif Dolibarr).
            $message = '<p>'.dol_escape_htmltag($langs->transnoentities('InvitationEmailIntro', $mysoc->name)).'</p>';
                $message .= portalHtmlButton($generatedUrl, $langs->transnoentities('ATBPortalCreateAccountButton'));
            $explain = portalEmailBody();
            if ($explain !== '') { $message .= $explain; }
            $message .= '<p>----<br>'.dol_escape_htmltag($langs->transnoentities('KsidolCredit')).'</p>';
            // Destinataires supplémentaires (copie) : liste séparée par , ou ;
            $ccList = array();
            foreach (preg_split('/[;,]+/', (string) GETPOST('email_cc', 'restricthtml')) as $addr) {
                $addr = trim($addr);
                if ($addr !== '' && filter_var($addr, FILTER_VALIDATE_EMAIL)) { $ccList[] = $addr; }
            }
            $cc = implode(',', $ccList);
            // Accusé de réception (demande de notification de lecture/distribution).
            $deliveryreceipt = GETPOSTINT('ack_receipt') ? 1 : 0;
            $mail = new CMailFile($subject, $data['email'], $from, $message, array(), array(), array(), $cc, '', $deliveryreceipt, 1, '', '', 'accountancytoolbox-portal-invitation', '', 'standard', $from);
            if (!$mail->sendfile()) setEventMessages($mail->error, $mail->errors, 'warnings');
        }
    } else setEventMessages($langs->trans('OperationFailed'), null, 'errors');
}

if (GETPOST('action','aZ09')==='delete' && GETPOSTINT('id')) {
    // Suppression = ecriture : POST + jeton verifie ici, pas un simple lien.
    portalRequirePostToken();
    $did = GETPOSTINT('id');
    $db->query("DELETE FROM ".$db->prefix()."accountancytoolbox_portal_invitation WHERE rowid=".$did." AND entity=".((int)$conf->entity));
    setEventMessages($langs->trans('ATBPortalInvitationDeleted'), null, 'mesgs');
}

$sql = "SELECT rowid,email,firstname,lastname,cabinet,permissions,lang,status,datec,expires_at,used_at FROM ".$db->prefix()."accountancytoolbox_portal_invitation WHERE entity=".((int)$conf->entity)." ORDER BY rowid DESC LIMIT 200";
$resql = $db->query($sql);
llxHeader('', $langs->trans('Invitations'));
portalAdminLayoutStart('invitations', $langs->trans('Invitations'));
if ($generatedUrl) print '<div class="info"><b>'.$langs->trans('CopyInvitationUrl').'</b><br><input class="centpercent" readonly value="'.dol_escape_htmltag($generatedUrl).'"></div><br>';
print '<form method="post"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="create"><table class="border centpercent">';
print '<tr><td>'.$langs->trans('Email').'</td><td><input class="minwidth300" type="email" name="email" required></td><td>'.$langs->trans('Cabinet').'</td><td><input name="cabinet" required></td></tr>';
print '<tr><td>'.$langs->trans('Firstname').'</td><td><input name="firstname"></td><td>'.$langs->trans('Lastname').'</td><td><input name="lastname"></td></tr>';
print '<tr><td>'.$langs->trans('Language').'</td><td><select name="lang">'; foreach(portalSupportedLanguages() as $code=>$label) print '<option value="'.$code.'">'.dol_escape_htmltag($label).'</option>'; print '</select></td><td>'.$langs->trans('Permissions').'</td><td>'; foreach(array('customer','supplier','download','email','api') as $p) print '<label><input type="checkbox" name="perm_'.$p.'" value="1" checked> '.$langs->trans('Perm_'.$p).'</label> ';
// « Notes de frais » n'est JAMAIS cochée par défaut (données de salariés) et n'apparaît
// que si le module natif Notes de frais est actif sur l'instance.
$cpExpenseOn = isModEnabled('expensereport');
print '<label><input type="checkbox" name="perm_expense" value="1"'.($cpExpenseOn?'':' disabled').'> '.$langs->trans('Perm_expense').'</label> ';
if (!$cpExpenseOn) print '<span class="opacitymedium small">'.$langs->trans('ATBPortalExpenseModuleOff').'</span> ';
print '</td></tr>';
print '<tr><td>'.$langs->trans('ATBPortalInvitationCc').'</td><td colspan="3"><input class="minwidth500" type="text" name="email_cc" placeholder="'.dol_escape_htmltag($langs->trans('ATBPortalInvitationCcHelp')).'"></td></tr>';
print '<tr><td>'.$langs->trans('SendEmail').'</td><td colspan="3"><input type="checkbox" name="send_email" value="1" checked> &nbsp; <label><input type="checkbox" name="ack_receipt" value="1"> '.$langs->trans('ATBPortalInvitationAck').'</label></td></tr></table><div class="center"><button class="button button-save">'.$langs->trans('CreateInvitation').'</button></div></form><br>';
print '<table class="noborder centpercent"><tr class="liste_titre"><td>'.$langs->trans('Email').'</td><td>'.$langs->trans('Cabinet').'</td><td>'.$langs->trans('Permissions').'</td><td>'.$langs->trans('DateCreation').'</td><td>'.$langs->trans('Expiration').'</td><td>'.$langs->trans('Status').'</td><td>'.$langs->trans('Action').'</td></tr>';
while($resql && ($obj=$db->fetch_object($resql))) { $status=(int)$obj->status===1?$langs->trans('Used'):($db->jdate($obj->expires_at)<dol_now()?$langs->trans('Expired'):$langs->trans('Pending')); print '<tr class="oddeven"><td>'.dol_escape_htmltag($obj->email).'</td><td>'.dol_escape_htmltag($obj->cabinet).'</td><td>'.dol_escape_htmltag($obj->permissions).'</td><td>'.dol_escape_htmltag($obj->datec).'</td><td>'.dol_escape_htmltag($obj->expires_at).'</td><td>'.$status.'</td><td>';
    print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" style="display:inline" onsubmit="return confirm(\''.dol_escape_js($langs->trans('ATBPortalConfirmDeleteInvitation')).'\')"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="'.((int)$obj->rowid).'">';
    print '<button type="submit" class="button small">'.img_picto($langs->trans('Delete'),'delete').'</button></form>';
    print '</td></tr>'; }
print '</table>'; portalAdminLayoutEnd(); llxFooter(); $db->close();
