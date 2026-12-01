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
}require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once __DIR__.'/../lib/accountancytoolbox.lib.php';
$langs->loadLangs(array('accountancytoolbox@accountancytoolbox', 'portal@accountancytoolbox'));
if (empty($user->rights->accountancytoolbox->portalsetup->write)) accessforbidden();

$action = GETPOST('action', 'aZ09');
if ($action === 'save_public' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Bascule d'activation du portail public (repli sans JavaScript de la bascule AJAX).
    portalRequirePostToken();
    $value = GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED') ? '1' : '0';
    if (dolibarr_set_const($db, 'ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED', $value, 'yesno', 0, '', $conf->entity) > 0) {
        setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
    } else {
        setEventMessages($langs->trans('Error'), null, 'errors');
    }
}
if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    portalRequirePostToken();
    $settings = array(
        'ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_BASE_URL' => trim(GETPOST('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_BASE_URL', 'url')),
        'ACCOUNTANCYTOOLBOX_PORTAL_PORTAL_TITLE' => trim(GETPOST('ACCOUNTANCYTOOLBOX_PORTAL_PORTAL_TITLE', 'restricthtml')),
        'ACCOUNTANCYTOOLBOX_PORTAL_DEFAULT_LANGUAGE' => GETPOST('ACCOUNTANCYTOOLBOX_PORTAL_DEFAULT_LANGUAGE', 'aZ09'),
        'ACCOUNTANCYTOOLBOX_PORTAL_INVITATION_TTL_HOURS' => (string) max(1, GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_INVITATION_TTL_HOURS')),
        'ACCOUNTANCYTOOLBOX_PORTAL_SESSION_TTL_MINUTES' => (string) max(5, GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_SESSION_TTL_MINUTES')),
        'ACCOUNTANCYTOOLBOX_PORTAL_MAX_EXPORT_DOCS' => (string) max(1, GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_MAX_EXPORT_DOCS')),
        'ACCOUNTANCYTOOLBOX_PORTAL_MAX_EXPORT_MB' => (string) max(1, GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_MAX_EXPORT_MB')),
        'ACCOUNTANCYTOOLBOX_PORTAL_API_RATE_LIMIT_HOUR' => (string) max(10, GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_API_RATE_LIMIT_HOUR')),
        'ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_FROM' => trim(GETPOST('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_FROM', 'email')),
        'ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY' => str_replace(array("\r\n", "\r"), "\n", trim(GETPOST('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY', 'restricthtml'))),
        'ACCOUNTANCYTOOLBOX_PORTAL_OTP_ENABLED' => GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_OTP_ENABLED') ? '1' : '0',
        'ACCOUNTANCYTOOLBOX_PORTAL_OTP_TTL_MINUTES' => (string) max(2, GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_OTP_TTL_MINUTES')),
        // Valeurs contrôlées par liste blanche : une saisie inattendue retombe sur le défaut.
        // Listes contrôlées par liste blanche. Un champ absent du POST (liste rendue inopérante
        // parce que le module natif est inactif) CONSERVE la valeur enregistrée : retomber sur
        // le défaut effacerait silencieusement le choix de l'administrateur.
        'ACCOUNTANCYTOOLBOX_PORTAL_EXPENSE_STATUSES' => array_key_exists(GETPOST('ACCOUNTANCYTOOLBOX_PORTAL_EXPENSE_STATUSES', 'alphanohtml'), portalExpenseStatusPresets()) ? GETPOST('ACCOUNTANCYTOOLBOX_PORTAL_EXPENSE_STATUSES', 'alphanohtml') : getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_EXPENSE_STATUSES', '5,6'),
        'ACCOUNTANCYTOOLBOX_PORTAL_ATTACHMENTS_MODE' => array_key_exists(GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_ATTACHMENTS_MODE'), portalAttachmentsModes()) ? (string) GETPOSTINT('ACCOUNTANCYTOOLBOX_PORTAL_ATTACHMENTS_MODE') : (string) portalAttachmentsMode(),
    );
    $error = 0;
    foreach ($settings as $key => $value) {
        if (dolibarr_set_const($db, $key, $value, 'chaine', 0, '', $conf->entity) <= 0) $error++;
    }
    if (!$error) setEventMessages($langs->trans('SetupSaved'), null, 'mesgs'); else setEventMessages($langs->trans('Error'), null, 'errors');
}

llxHeader('', $langs->trans('ATBPortalSetup'));
portalAdminLayoutStart('settings', $langs->trans('ATBPortalSetup'));

// Activation du portail public : première question, tout en haut (bascule AJAX).
print '<table class="noborder centpercent"><tr class="liste_titre"><td class="titlefield">'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED').'</td><td>';
if (!empty($conf->use_javascript_ajax)) {
    print ajax_constantonoff('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED');
} else {
    print '<form method="post" style="display:inline"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="save_public">';
    print $form->selectyesno('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED', getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED'), 1);
    print ' <button class="button small" type="submit">'.$langs->trans('Save').'</button></form>';
}
print '</td></tr></table><br>';

// Étapes à suivre pour transmettre les documents au comptable.
print '<div class="info">';
print '<strong>'.$langs->trans('SetupWorkflowTitle').'</strong><br>';
print '<span class="opacitymedium">'.$langs->trans('SetupWorkflowIntro').'</span>';
print '<ol>';
print '<li>'.$langs->trans('SetupWorkflowStep1').'</li>';
print '<li>'.$langs->trans('SetupWorkflowStep2').'</li>';
print '<li>'.$langs->trans('SetupWorkflowStep3').'</li>';
print '<li>'.$langs->trans('SetupWorkflowStep4').'</li>';
print '<li>'.$langs->trans('SetupWorkflowStep5').'</li>';
print '</ol></div><br>';

print '<form method="post"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="save">';
print '<table class="noborder centpercent"><tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
$rows = array(
    array('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_BASE_URL','text'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_PORTAL_TITLE','text'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_DEFAULT_LANGUAGE','language'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_INVITATION_TTL_HOURS','number'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_SESSION_TTL_MINUTES','number'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_OTP_ENABLED','yesno'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_OTP_TTL_MINUTES','number'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_MAX_EXPORT_DOCS','number'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_MAX_EXPORT_MB','number'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_API_RATE_LIMIT_HOUR','number'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_FROM','email'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_EXPENSE_STATUSES','expensestatuses'),
    array('ACCOUNTANCYTOOLBOX_PORTAL_ATTACHMENTS_MODE','attachmentsmode'),
);
foreach ($rows as $row) {
    $key=$row[0]; $type=$row[1]; $value=getDolGlobalString($key);
    // Champs auto-générés : proposés pré-remplis quand vides, restent modifiables.
    if ($value==='') {
        if ($key==='ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_BASE_URL') $value=portalPublicBaseUrl();
        elseif ($key==='ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_FROM') $value=portalEmailFrom();
        elseif ($key==='ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY') $value=portalDefaultEmailBody();
    }
    // Réglages des notes de frais : masqués si le module natif n'est pas actif (aucun menu mort).
    // Réglage des notes de frais : TOUJOURS affiché, mais inopérant et EXPLIQUÉ quand le module
    // natif de Dolibarr n'est pas activé. Le masquer laissait l'administrateur sans réponse à
    // « pourquoi les notes de frais n'apparaissent-elles pas dans le portail ? ».
    $expenseOff = ($key==='ACCOUNTANCYTOOLBOX_PORTAL_EXPENSE_STATUSES') && !isModEnabled('expensereport');
    print '<tr class="oddeven"><td>'.$langs->trans($key);
    if ($key==='ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_BASE_URL') print '<br><span class="opacitymedium small">'.$langs->trans('ATBPortalPublicBaseUrlHelp').'</span>';
    if ($key==='ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_FROM') print '<br><span class="opacitymedium small">'.$langs->trans('ATBPortalEmailFromHelp').'</span>';
    if ($key==='ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY') print '<br><span class="opacitymedium small">'.$langs->trans('ATBPortalEmailBodyHelp').'</span>';
    if ($key==='ACCOUNTANCYTOOLBOX_PORTAL_EXPENSE_STATUSES') print '<br><span class="opacitymedium small">'.$langs->trans('ATBPortalExpenseStatusesHelp').'</span>';
    // État réellement détecté en base (htdocs/custom est mutualisé : la présence du dossier
    // ne prouverait rien) et marche à suivre, à l'endroit même où la question se pose.
    if ($expenseOff) print '<br><span class="warning">'.$langs->trans('ATBPortalExpenseModuleOff').'</span>';
    if ($key==='ACCOUNTANCYTOOLBOX_PORTAL_ATTACHMENTS_MODE') print '<br><span class="opacitymedium small">'.$langs->trans('ATBPortalAttachmentsModeHelp').'</span>';
    print '</td><td>';
    if ($type==='expensestatuses') { $current=getDolGlobalString($key,'5,6'); print '<select name="'.$key.'"'.($expenseOff?' disabled':'').'>'; foreach(portalExpenseStatusPresets() as $preset=>$label) print '<option value="'.dol_escape_htmltag($preset).'"'.($current===$preset?' selected':'').'>'.dol_escape_htmltag($langs->trans($label)).'</option>'; print '</select>'; }
    elseif ($type==='attachmentsmode') { $current=portalAttachmentsMode(); print '<select name="'.$key.'">'; foreach(portalAttachmentsModes() as $mode=>$label) print '<option value="'.((int) $mode).'"'.($current===(int) $mode?' selected':'').'>'.dol_escape_htmltag($langs->trans($label)).'</option>'; print '</select>'; }
    elseif ($type==='yesno') print $form->selectyesno($key, getDolGlobalInt($key), 1);
    elseif ($type==='language') { print '<select name="'.$key.'">'; foreach(portalSupportedLanguages() as $code=>$label) print '<option value="'.$code.'"'.($value===$code?' selected':'').'>'.dol_escape_htmltag($label).'</option>'; print '</select>'; }
    elseif ($type==='textarea') print '<textarea class="quatrevingtpercent" name="'.$key.'" rows="12">'.dol_escape_htmltag($value).'</textarea>';
    else print '<input class="minwidth300" type="'.$type.'" name="'.$key.'" value="'.dol_escape_htmltag($value).'">';
    print '</td></tr>';
}
print '</table>';

// Message type au comptable : bloc pleine largeur SOUS son libellé, éditeur WYSIWYG natif Dolibarr.
require_once DOL_DOCUMENT_ROOT.'/core/class/doleditor.class.php';
$emailBodyValue = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY');
if ($emailBodyValue === '') { $emailBodyValue = portalDefaultEmailBody(); }
print '<div class="clearboth" style="margin-top:16px"></div>';
print '<div><strong>'.$langs->trans('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY').'</strong>';
print '<br><span class="opacitymedium small">'.$langs->trans('ATBPortalEmailBodyHelp').'</span></div>';
$doleditor = new DolEditor('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY', $emailBodyValue, '', 280, 'dolibarr_notes', 'In', true, true, true, 12, '90%');
$doleditor->Create();

print '<div class="center" style="margin-top:14px"><button class="button button-save" type="submit">'.$langs->trans('Save').'</button></div></form>';
print '<br><div class="info">'.$langs->trans('PortalUrl').': <a target="_blank" rel="noopener" href="'.portalPublicBaseUrl().'/index.php">'.dol_escape_htmltag(portalPublicBaseUrl().'/index.php').'</a></div>';
portalAdminLayoutEnd();
llxFooter();
$db->close();
