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
/* Public portal UI helpers. */

/** @param string $title Page title @param array<string,mixed>|false $account Account */
function portalPublicHeader($title, $account = false)
{
    global $langs, $mysoc;
    if (!is_object($mysoc)) {
        $mysoc = new stdClass();
    }
    $socName = isset($mysoc->name) ? (string) $mysoc->name : '';
    $portalTitle = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_PORTAL_TITLE', $langs->trans('ATBPortal'));
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    // frame-src/object-src sont déclarés EXPLICITEMENT (même valeur que default-src) : la
    // prévisualisation place la pièce dans une iframe de même origine, et certains
    // navigateurs refusent un document embarqué quand seule default-src est fournie.
    // base-uri verrouille la réécriture des URL relatives de la page.
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-src 'self'; object-src 'self'; form-action 'self'; base-uri 'self'; frame-ancestors 'none'");
    print '<!doctype html><html lang="'.dol_escape_htmltag(substr($langs->defaultlang, 0, 2)).'"><head><meta charset="utf-8">';
    print '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">';
    print '<title>'.dol_escape_htmltag($title).' - '.dol_escape_htmltag($portalTitle).'</title>';
    print '<link rel="stylesheet" href="../css/public.css?v=1.2.0"><script src="../js/public.js?v=1.2.0" defer></script></head>';
    // Libellés de la prévisualisation portés par le body : le script reste un asset
    // statique sans chaîne en dur, et les textes restent traduits par Dolibarr.
    print '<body data-cp-label-newtab="'.dol_escape_htmltag($langs->trans('ATBPortalOpenInNewTab')).'"';
    print ' data-cp-label-download="'.dol_escape_htmltag($langs->trans('Download')).'"';
    print ' data-cp-label-close="'.dol_escape_htmltag($langs->trans('Close')).'"';
    print ' data-cp-label-copied="'.dol_escape_htmltag($langs->trans('ATBPortalCopied')).'">';
    print '<header class="cp-header"><div class="cp-brand"><strong>'.dol_escape_htmltag($portalTitle).'</strong>';
    print '<span>'.dol_escape_htmltag($socName).'</span></div>';
    if ($account) {
        print '<nav><a href="index.php">'.$langs->trans('Dashboard').'</a><a href="documents.php">'.$langs->trans('Documents').'</a>';
        print '<a href="workflow.php">'.$langs->trans('WorkflowMenu').'</a>';
        if (portalCsvHas($account['permissions'], 'api')) {
            print '<a href="api_tokens.php">API</a>';
        }
        print '<a href="logout.php">'.$langs->trans('Logout').'</a></nav>';
    }
    print '</header>';
    print '<div class="cp-company"><span><b>'.dol_escape_htmltag($socName).'</b></span>';
    // Mentions légales (SIREN/SIRET/TVA) et adresse : visibles UNIQUEMENT après authentification
    // (pas d'exposition d'identifiants légaux de l'entreprise sur la page de connexion publique).
    if ($account) {
        if (!empty($mysoc->idprof1)) print '<span>SIREN: '.dol_escape_htmltag($mysoc->idprof1).'</span>';
        if (!empty($mysoc->idprof2)) print '<span>SIRET: '.dol_escape_htmltag($mysoc->idprof2).'</span>';
        if (!empty($mysoc->tva_intra)) print '<span>TVA: '.dol_escape_htmltag($mysoc->tva_intra).'</span>';
        if (!empty($mysoc->address)) print '<span>'.dol_escape_htmltag($mysoc->address.' '.$mysoc->zip.' '.$mysoc->town).'</span>';
    }
    print '</div><main class="cp-main">';
    if (!empty($_SESSION['accountancytoolbox_portal_flash'])) {
        $flash = $_SESSION['accountancytoolbox_portal_flash'];
        unset($_SESSION['accountancytoolbox_portal_flash']);
        print '<div class="cp-alert cp-alert-'.dol_escape_htmltag($flash['type']).'">'.dol_escape_htmltag($flash['message']).'</div>';
    }
}

function portalPublicFooter()
{
    global $langs;
    // Signature de l'éditeur, en simple lien cliquable : aucune ressource distante n'est
    // chargée par la page (ni image, ni script, ni police externe).
    print '</main><footer class="cp-footer">'.$langs->trans('ATBPortalSecurityFooter');
    print '<div class="cp-credit">'.$langs->trans('ATBPortalMadeBy').' <a href="https://ksidol.io" target="_blank" rel="noopener">ksidol.io</a></div>';
    print '</footer></body></html>';
}

/** @param string $message Message @param string $type success|error|info */
function portalFlash($message, $type = 'success')
{
    $_SESSION['accountancytoolbox_portal_flash'] = array('message' => $message, 'type' => $type);
}
