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
}require_once __DIR__.'/../lib/accountancytoolbox.lib.php'; require_once __DIR__.'/../class/portalaudit.class.php'; $langs->loadLangs(array('accountancytoolbox@accountancytoolbox', 'portal@accountancytoolbox')); if(empty($user->rights->accountancytoolbox->portal->write))accessforbidden();
// Activer/desactiver et supprimer sont des ECRITURES : POST obligatoire et jeton verifie ici
// (le controle du coeur peut etre desactive par MAIN_SECURITY_CSRF_WITH_TOKEN=0).
if(GETPOST('action','aZ09')==='toggle'&&GETPOSTINT('id')){ portalRequirePostToken(); $id=GETPOSTINT('id'); $status=GETPOSTINT('status')?1:0; $db->query("UPDATE ".$db->prefix()."accountancytoolbox_portal_account SET status=".$status.", tms='".$db->idate(dol_now())."' WHERE rowid=".$id." AND entity=".((int)$conf->entity)); setEventMessages($langs->trans('SetupSaved'),null,'mesgs'); }
if(GETPOST('action','aZ09')==='delete'&&GETPOSTINT('id')){ portalRequirePostToken(); $id=GETPOSTINT('id'); portalEnsureOtpTable($db); $db->query("DELETE FROM ".$db->prefix()."accountancytoolbox_portal_otp WHERE fk_account=".$id." AND entity=".((int)$conf->entity)); $db->query("DELETE FROM ".$db->prefix()."accountancytoolbox_portal_account WHERE rowid=".$id." AND entity=".((int)$conf->entity)); setEventMessages($langs->trans('ATBPortalAccountDeleted'),null,'mesgs'); }
// Modification des permissions d'un compte existant : POST uniquement, et le jeton est
// vérifié ICI (MAIN_SECURITY_CSRF_WITH_TOKEN peut valoir 0 sur l'instance : l'absence
// d'erreur du cœur ne prouve pas qu'un contrôle a eu lieu).
if(GETPOST('action','aZ09')==='permissions'&&$_SERVER['REQUEST_METHOD']==='POST'&&GETPOSTINT('id')){
    $sessiontoken=empty($_SESSION['token'])?'':$_SESSION['token'];
    if($sessiontoken===''||!hash_equals((string)$sessiontoken,(string)GETPOST('token','alpha'))){ accessforbidden($langs->trans('ErrorBadValueForCode')); }
    $id=GETPOSTINT('id'); $granted=array();
    foreach(array('customer','supplier','expense','download','email','api') as $p) if(GETPOSTINT('perm_'.$p)) $granted[]=$p;
    // Une case rendue inopérante n'est pas postée : sans cette reprise, enregistrer la ligne
    // RETIRERAIT en silence une permission « notes de frais » déjà accordée, simplement parce
    // que le module natif a été désactivé entre-temps.
    if(!isModEnabled('expensereport')){
        $resold=$db->query("SELECT permissions FROM ".$db->prefix()."accountancytoolbox_portal_account WHERE rowid=".((int)$id)." AND entity=".((int)$conf->entity));
        $objold=$resold?$db->fetch_object($resold):null;
        if($objold&&portalCsvHas($objold->permissions,'expense')&&!in_array('expense',$granted,true)) $granted[]='expense';
    }
    $db->query("UPDATE ".$db->prefix()."accountancytoolbox_portal_account SET permissions='".$db->escape(implode(',',$granted))."', tms='".$db->idate(dol_now())."' WHERE rowid=".((int)$id)." AND entity=".((int)$conf->entity));
    $audit=new PortalAudit($db); $audit->logEvent($id,'account_permissions','success',array('permissions'=>implode(',',$granted)));
    setEventMessages($langs->trans('SetupSaved'),null,'mesgs');
}
$sql="SELECT rowid,email,firstname,lastname,cabinet,lang,status,permissions,datec,last_login,locked_until FROM ".$db->prefix()."accountancytoolbox_portal_account WHERE entity=".((int)$conf->entity)." ORDER BY cabinet,email"; $resql=$db->query($sql);
llxHeader('',$langs->trans('PortalAccounts')); portalAdminLayoutStart('accounts', $langs->trans('PortalAccounts'));
print '<table class="noborder centpercent"><tr class="liste_titre"><td>'.$langs->trans('Account').'</td><td>'.$langs->trans('Cabinet').'</td><td>'.$langs->trans('Language').'</td><td>'.$langs->trans('Permissions').'</td><td>'.$langs->trans('LastLogin').'</td><td>'.$langs->trans('Status').'</td><td>'.$langs->trans('Action').'</td></tr>';
while($resql&&($o=$db->fetch_object($resql))){print '<tr class="oddeven"><td>'.dol_escape_htmltag(trim($o->firstname.' '.$o->lastname)).'<br><span class="opacitymedium">'.dol_escape_htmltag($o->email).'</span></td><td>'.dol_escape_htmltag($o->cabinet).'</td><td>'.dol_escape_htmltag($o->lang).'</td><td>';
    // Permissions modifiables : indispensable pour accorder « notes de frais » à un cabinet déjà créé.
    print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="permissions"><input type="hidden" name="id" value="'.((int)$o->rowid).'">';
    foreach(array('customer','supplier','expense','download','email','api') as $p){
        // « Notes de frais » reste visible même si le module natif est inactif : la case est
        // alors inopérante et l'état est dit, au lieu de disparaître sans explication.
        $cpOff=($p==='expense'&&!isModEnabled('expensereport'));
        print '<label class="marginrightonly"'.($cpOff?' title="'.dol_escape_htmltag($langs->trans('ATBPortalExpenseModuleOff')).'"':'').'><input type="checkbox" name="perm_'.$p.'" value="1"'.(portalCsvHas($o->permissions,$p)?' checked':'').($cpOff?' disabled':'').'> '.$langs->trans('Perm_'.$p).'</label> ';
    }
    print '<button class="button button-save small" type="submit">'.$langs->trans('Save').'</button></form>';
    print '</td><td>'.dol_escape_htmltag($o->last_login).'</td><td>'.((int)$o->status===1?$langs->trans('Active'):$langs->trans('Disabled')).'</td><td>';
    // Activer/desactiver et supprimer : formulaires POST (une ecriture ne doit pas tenir
    // dans un lien, qu'un simple chargement d'URL suffirait a declencher).
    print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" style="display:inline"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="'.((int)$o->rowid).'"><input type="hidden" name="status" value="'.((int)$o->status===1?0:1).'">';
    print '<button type="submit" class="button small">'.((int)$o->status===1?$langs->trans('Disable'):$langs->trans('Enable')).'</button></form> &nbsp; ';
    print '<form method="post" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'" style="display:inline" onsubmit="return confirm(\''.dol_escape_js($langs->trans('ATBPortalConfirmDeleteAccount')).'\')"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="'.((int)$o->rowid).'">';
    print '<button type="submit" class="button small">'.img_picto($langs->trans('Delete'),'delete').'</button></form>';
    print '</td></tr>';}
print '</table>'; portalAdminLayoutEnd(); llxFooter(); $db->close();
