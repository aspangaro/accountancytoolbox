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

$token = GETPOST('token', 'alphanohtml');
$invitation = $portalAuth->getInvitation($token);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && GETPOST('action', 'aZ09') === 'register') {
    if (!PortalAuth::checkCsrf(GETPOST('csrf', 'alphanohtml'))) {
        portalFlash($langs->trans('InvalidSecurityToken'), 'error');
    } else {
        $result = $portalAuth->registerFromInvitation($token, GETPOST('password', 'none'), GETPOST('password_confirm', 'none'));
        if ($result > 0) {
            // Mail de confirmation : login + bouton de connexion (jamais le mot de passe).
            if (is_array($invitation)) {
                $portalAuth->sendAccountConfirmation((string) $invitation['email'], (string) $invitation['firstname'], (string) $invitation['lang']);
            }
            portalFlash($langs->trans('AccountCreated'), 'success');
            header('Location: index.php');
            exit;
        }
        portalFlash($result === -2 ? $langs->trans('PasswordPolicyError') : $langs->trans('RegistrationFailed'), 'error');
    }
    $invitation = $portalAuth->getInvitation($token);
}

portalPublicHeader($langs->trans('CreateAccount'));
if (!$invitation) {
    print '<section class="cp-card cp-login"><h1>'.$langs->trans('InvalidOrExpiredInvitation').'</h1></section>';
} else {
    print '<section class="cp-card cp-login"><h1>'.$langs->trans('CreateAccount').'</h1>';
    print '<p>'.dol_escape_htmltag($invitation['email']).' - '.dol_escape_htmltag($invitation['cabinet']).'</p>';
    print '<form method="post"><input type="hidden" name="action" value="register"><input type="hidden" name="token" value="'.dol_escape_htmltag($token).'"><input type="hidden" name="csrf" value="'.dol_escape_htmltag(PortalAuth::csrfToken()).'">';
    print '<div class="cp-field"><label>'.$langs->trans('Password').'</label><input type="password" name="password" minlength="12" required autocomplete="new-password"></div><br>';
    print '<div class="cp-field"><label>'.$langs->trans('ConfirmPassword').'</label><input type="password" name="password_confirm" minlength="12" required autocomplete="new-password"></div>';
    print '<p class="cp-muted">'.$langs->trans('PasswordPolicy').'</p><div class="cp-actions"><button class="cp-button" type="submit">'.$langs->trans('CreateAccount').'</button></div></form></section>';
}
portalPublicFooter();
