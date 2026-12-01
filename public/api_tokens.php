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
if (!portalCsvHas($portalAccount['permissions'], 'api')) { header('HTTP/1.1 403 Forbidden'); exit; }
$tokens = new PortalApiToken($db);
$rawToken = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && PortalAuth::checkCsrf(GETPOST('csrf', 'alphanohtml'))) {
    $action = GETPOST('action', 'aZ09');
    if ($action === 'create') {
        $rawToken = $tokens->create((int) $portalAccount['id'], GETPOST('label', 'restricthtml'), 'documents:read,documents:download', GETPOSTINT('expires_days'));
        if (!$rawToken) portalFlash($langs->trans('OperationFailed'), 'error');
    } elseif ($action === 'revoke') {
        $tokens->revoke(GETPOSTINT('token_id'), (int) $portalAccount['id']);
        portalFlash($langs->trans('TokenRevoked'), 'success');
        header('Location: api_tokens.php'); exit;
    }
}
$list = $tokens->listForAccount((int) $portalAccount['id']);
portalPublicHeader($langs->trans('ManageApiTokens'), $portalAccount);
print '<h1>'.$langs->trans('ManageApiTokens').'</h1>';
$apiUrl = dol_buildpath('/accountancytoolbox/api/index.php', 2);
if ($rawToken) {
    // Le jeton n'est stocké qu'en empreinte : il ne pourra JAMAIS être réaffiché.
    // Il est donc présenté une seule fois dans un champ sélectionnable et copiable,
    // accompagné des deux valeurs à reporter dans le logiciel comptable.
    print '<div class="cp-alert cp-alert-info"><b>'.$langs->trans('CopyTokenNow').'</b>';
    print '<div class="cp-token-box"><input class="cp-token-value" type="text" readonly value="'.dol_escape_htmltag($rawToken).'" onclick="this.select()">';
    print '<button type="button" class="cp-button cp-button-small" data-cp-copy=".cp-token-value">'.$langs->trans('ATBPortalCopyButton').'</button></div>';
    print '<div class="cp-token-config"><b>'.$langs->trans('ATBPortalTokenReadyToUse').'</b>';
    print '<div class="cp-token-box"><input class="cp-token-url" type="text" readonly value="'.dol_escape_htmltag($apiUrl).'" onclick="this.select()">';
    print '<button type="button" class="cp-button cp-button-secondary cp-button-small" data-cp-copy=".cp-token-url">'.$langs->trans('ATBPortalCopyButton').'</button></div>';
    print '<div class="cp-token-box"><input class="cp-token-header" type="text" readonly value="Authorization: Bearer '.dol_escape_htmltag($rawToken).'" onclick="this.select()">';
    print '<button type="button" class="cp-button cp-button-secondary cp-button-small" data-cp-copy=".cp-token-header">'.$langs->trans('ATBPortalCopyButton').'</button></div></div>';
    print '</div>';
}
print '<section class="cp-card"><h2>'.$langs->trans('CreateApiToken').'</h2><form method="post"><input type="hidden" name="csrf" value="'.dol_escape_htmltag(PortalAuth::csrfToken()).'"><input type="hidden" name="action" value="create"><div class="cp-form-grid"><div class="cp-field"><label>'.$langs->trans('Label').'</label><input name="label" required></div><div class="cp-field"><label>'.$langs->trans('ValidityDays').'</label><input type="number" name="expires_days" value="365" min="1" max="3650"></div></div><div class="cp-actions"><button class="cp-button">'.$langs->trans('Create').'</button></div></form></section>';
print '<section class="cp-card"><h2>'.$langs->trans('ExistingTokens').'</h2><div class="cp-table-wrap"><table class="cp-table"><tr><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('Prefix').'</th><th>'.$langs->trans('Scopes').'</th><th>'.$langs->trans('DateCreation').'</th><th>'.$langs->trans('Expiration').'</th><th>'.$langs->trans('LastUse').'</th><th>'.$langs->trans('Status').'</th><th>'.$langs->trans('Action').'</th></tr>';
foreach ($list as $token) {
    // Préfixe et portées sur plusieurs lignes : avec huit colonnes en une seule ligne,
    // la colonne du préfixe sortait de l'écran et devenait inutilisable.
    print '<tr><td>'.dol_escape_htmltag($token['label']).'</td><td class="cp-cell-wrap"><code>'.dol_escape_htmltag($token['token_prefix']).'…</code></td><td class="cp-cell-wrap">'.dol_escape_htmltag($token['scopes']).'</td><td>'.dol_escape_htmltag($token['datec']).'</td><td>'.dol_escape_htmltag($token['expires_at']).'</td><td>'.dol_escape_htmltag($token['last_used']).'</td><td>'.((int)$token['status']===1?$langs->trans('Active'):$langs->trans('Disabled')).'</td><td>';
    if ((int)$token['status']===1) print '<form method="post"><input type="hidden" name="csrf" value="'.dol_escape_htmltag(PortalAuth::csrfToken()).'"><input type="hidden" name="action" value="revoke"><input type="hidden" name="token_id" value="'.((int)$token['rowid']).'"><button class="cp-button cp-button-danger">'.$langs->trans('Revoke').'</button></form>';
    print '</td></tr>';
}
print '</table>';
print '<p class="cp-muted">'.$langs->trans('ATBPortalTokenPrefixHelp').'</p>';
print '</div></section>';
print '<section class="cp-card"><h2>'.$langs->trans('ApiIntegrationTitle').'</h2>';
print '<p class="cp-muted">'.$langs->trans('ApiIntegrationIntro').'</p>';
print '<p><b>'.$langs->trans('ApiBaseUrlLabel').'</b><br><code>'.dol_escape_htmltag($apiUrl).'</code></p>';
print '<p><b>'.$langs->trans('ApiAuthLabel').'</b><br><code>Authorization: Bearer cp_…</code><br><span class="cp-muted">'.$langs->trans('ApiAuthDesc').'</span></p>';
print '<p><b>'.$langs->trans('ApiEndpointListLabel').'</b><br><code>GET '.dol_escape_htmltag($apiUrl).'?action=list</code><br><span class="cp-muted">'.$langs->trans('ApiEndpointListDesc').'</span></p>';
print '<p><b>'.$langs->trans('ApiEndpointDownloadLabel').'</b><br><code>GET '.dol_escape_htmltag($apiUrl).'?action=download&amp;source=customer&amp;id=123</code><br><span class="cp-muted">'.$langs->trans('ApiEndpointDownloadDesc').'</span></p>';
print '<p class="cp-muted">'.$langs->trans('ApiIntegrationNote').'</p>';
print '</section>';
portalPublicFooter();
