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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && GETPOST('action', 'aZ09') === 'login') {
    if (!PortalAuth::checkCsrf(GETPOST('csrf', 'alphanohtml'))) {
        portalFlash($langs->trans('InvalidSecurityToken'), 'error');
    } else {
        if (portalOtpEnabled()) {
            $verified = $portalAuth->verifyCredentials(GETPOST('email', 'email'), GETPOST('password', 'none'));
            if ($verified) {
                if ($portalAuth->beginOtpChallenge($verified, portalHashIp(getUserRemoteIP()))) {
                    header('Location: otp.php');
                    exit;
                }
                portalFlash($langs->trans('ATBPortalOtpSendFailed'), 'error');
            } else {
                portalFlash($langs->trans('LoginFailed'), 'error');
            }
        } else {
            $account = $portalAuth->login(GETPOST('email', 'email'), GETPOST('password', 'none'));
            if ($account) {
                header('Location: index.php');
                exit;
            }
            portalFlash($langs->trans('LoginFailed'), 'error');
        }
    }
}

$portalAccount = $portalAuth->currentAccount();
if (!$portalAccount) {
    portalPublicHeader($langs->trans('Login'));
    // Mode démo : si des identifiants de démo sont configurés (constantes posées UNIQUEMENT sur les
    // instances de démonstration), on affiche un bandeau et on pré-remplit le formulaire. Les vrais
    // tenants n'ont pas ces constantes → comportement inchangé, zéro impact.
    $cpDemoLogin = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_DEMO_LOGIN');
    $cpDemoPass = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_DEMO_PASSWORD');
    $cpDemo = ($cpDemoLogin !== '' && $cpDemoPass !== '');
    print '<section class="cp-card cp-login"><h1>'.$langs->trans('AccountantPortalLogin').'</h1>';
    print '<p class="cp-muted">'.$langs->trans('AccountantPortalLoginHelp').'</p>';
    if ($cpDemo) {
        print '<div class="cp-alert cp-alert-info"><strong>'.dol_escape_htmltag($langs->trans('ATBPortalDemoBannerTitle')).'</strong><br>'.dol_escape_htmltag($langs->trans('ATBPortalDemoBannerHelp')).'</div>';
    }
    print '<form method="post"><input type="hidden" name="action" value="login"><input type="hidden" name="csrf" value="'.dol_escape_htmltag(PortalAuth::csrfToken()).'">';
    print '<div class="cp-field"><label>'.$langs->trans('Email').'</label><input type="email" name="email" required autocomplete="username" value="'.($cpDemo ? dol_escape_htmltag($cpDemoLogin) : '').'"></div><br>';
    print '<div class="cp-field"><label>'.$langs->trans('Password').'</label><input type="password" name="password" required autocomplete="current-password" value="'.($cpDemo ? dol_escape_htmltag($cpDemoPass) : '').'"></div>';
    print '<div class="cp-actions"><button class="cp-button" type="submit">'.$langs->trans('ATBPortalConnectButton').'</button></div></form></section>';
    portalPublicFooter();
    exit;
}

$service = new PortalDocumentService($db);
// Compteurs établis en base : une vignette calculée sur une page de résultats annoncerait
// « 100 documents » quel que soit le volume réel.
$counts = $service->countBySource($portalAccount);
$expenseEnabled = portalCsvHas($portalAccount['permissions'], 'expense') && isModEnabled('expensereport');

portalPublicHeader($langs->trans('Dashboard'), $portalAccount);
print '<h1>'.$langs->trans('ATBPortalWelcome').' '.dol_escape_htmltag($portalAccount['firstname']).'</h1>';
print '<div class="cp-grid">';
// Vignettes cliquables vers la vue documents filtrée (comme kschantier)
print '<a class="cp-card cp-card-link" href="documents.php"><div class="cp-metric">'.((int) $counts['total']).'</div><div>'.$langs->trans('RecentDocuments').'</div></a>';
print '<a class="cp-card cp-card-link" href="documents.php?source=customer"><div class="cp-metric">'.((int) $counts['customer']).'</div><div>'.$langs->trans('CustomerInvoices').'</div></a>';
print '<a class="cp-card cp-card-link" href="documents.php?source=supplier"><div class="cp-metric">'.((int) $counts['supplier']).'</div><div>'.$langs->trans('SupplierInvoices').'</div></a>';
if ($expenseEnabled) {
    print '<a class="cp-card cp-card-link" href="documents.php?source=expense"><div class="cp-metric">'.((int) $counts['expense']).'</div><div>'.$langs->trans('ATBPortalExpenseReports').'</div></a>';
}
print '<a class="cp-card cp-card-link" href="documents.php?transmission=never" title="'.dol_escape_htmltag($langs->trans('NeverTransmittedTooltip')).'"><div class="cp-metric">'.((int) $counts['never']).'</div><div>'.$langs->trans('NeverTransmitted').'</div></a>';
print '</div>';
print '<section class="cp-card"><h2>'.$langs->trans('QuickActions').'</h2><div class="cp-actions"><a class="cp-button" href="documents.php">'.$langs->trans('SearchDocuments').'</a>';
if (portalCsvHas($portalAccount['permissions'], 'api')) print '<a class="cp-button cp-button-secondary" href="api_tokens.php">'.$langs->trans('ManageApiTokens').'</a>';
print '</div></section>';

// Historique des dernières actions du cabinet connecté : relu depuis les journaux déjà tenus
// par le module, borné à CE compte (jamais l'activité d'un autre cabinet).
$audit = new PortalAudit($db);
$activity = $audit->recentActivity((int) $portalAccount['id'], 10);
print '<section class="cp-card"><h2>'.$langs->trans('ATBPortalRecentActivity').'</h2>';
print '<div class="cp-table-wrap"><table class="cp-table"><thead><tr><th>'.$langs->trans('Date').'</th><th>'.$langs->trans('Action').'</th><th>'.$langs->trans('ATBPortalActivityDocument').'</th><th>'.$langs->trans('Status').'</th></tr></thead><tbody>';
$sourceLabels = array('customer' => 'Customers', 'supplier' => 'Suppliers', 'expense' => 'ATBPortalExpenseReports');
foreach ($activity as $line) {
    if ($line['kind'] === 'transmission') {
        $channelKey = 'ATBPortalActivity_'.($line['channel'] !== '' ? $line['channel'] : 'download');
        $label = $langs->trans($channelKey);
        if ($label === $channelKey) {
            $label = $langs->trans('Download');
        }
        $document = $line['file_name'] !== '' ? $line['file_name'] : '#'.$line['document_id'];
        if (isset($sourceLabels[$line['source']])) {
            $document .= ' ('.$langs->trans($sourceLabels[$line['source']]).')';
        }
    } else {
        $label = portalEventLabel($langs, $line['event_type']);
        $document = '';
    }
    print '<tr><td>'.dol_escape_htmltag($line['date']).'</td><td>'.dol_escape_htmltag($label).'</td><td>'.dol_escape_htmltag($document).'</td>';
    print '<td><span class="'.portalEventResultCss($line['result']).'">'.dol_escape_htmltag($langs->trans('ATBPortalResult_'.($line['result'] !== '' ? $line['result'] : 'success'))).'</span></td></tr>';
}
if (empty($activity)) {
    print '<tr><td colspan="4">'.$langs->trans('ATBPortalNoActivity').'</td></tr>';
}
print '</tbody></table></div></section>';
portalPublicFooter();
