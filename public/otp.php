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

// Already authenticated: nothing to do here.
if ($portalAuth->currentAccount()) {
    header('Location: index.php');
    exit;
}

$pending = $portalAuth->otpPending();
if (!$pending) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!PortalAuth::checkCsrf(GETPOST('csrf', 'alphanohtml'))) {
        portalFlash($langs->trans('InvalidSecurityToken'), 'error');
    } else {
        $subaction = GETPOST('action', 'aZ09');
        if ($subaction === 'cancel') {
            $portalAuth->cancelOtp();
            header('Location: index.php');
            exit;
        } elseif ($subaction === 'resend') {
            if ($portalAuth->resendOtp()) {
                portalFlash($langs->trans('ATBPortalOtpResent'), 'success');
            } else {
                portalFlash($langs->trans('ATBPortalOtpResendWait'), 'info');
            }
        } elseif ($subaction === 'otp') {
            $result = $portalAuth->verifyOtp(GETPOST('code', 'alphanohtml'));
            if ($result === 1) {
                header('Location: index.php');
                exit;
            }
            if ($result === -3) {
                portalFlash($langs->trans('ATBPortalOtpExpired'), 'error');
            } elseif ($result === -4 || $result === -2) {
                // Too many attempts or challenge no longer valid: restart from login.
                $portalAuth->cancelOtp();
                portalFlash($langs->trans('ATBPortalOtpTooManyAttempts'), 'error');
                header('Location: index.php');
                exit;
            } elseif ($result === -1) {
                header('Location: index.php');
                exit;
            } else {
                portalFlash($langs->trans('ATBPortalOtpInvalid'), 'error');
            }
        }
    }
    // Refresh pending state after a POST (it may have been cancelled/expired).
    $pending = $portalAuth->otpPending();
    if (!$pending) {
        header('Location: index.php');
        exit;
    }
}

// Mask the destination e-mail for display (privacy).
$maskedEmail = '';
if (!empty($pending['email'])) {
    $parts = explode('@', (string) $pending['email']);
    $local = $parts[0];
    $domain = isset($parts[1]) ? $parts[1] : '';
    $visible = function_exists('mb_substr') ? mb_substr($local, 0, 1) : substr($local, 0, 1);
    $maskedEmail = $visible.str_repeat('*', max(1, (function_exists('mb_strlen') ? mb_strlen($local) : strlen($local)) - 1)).'@'.$domain;
}

portalPublicHeader($langs->trans('ATBPortalOtpTitle'));
print '<section class="cp-card cp-login"><h1>'.$langs->trans('ATBPortalOtpTitle').'</h1>';
print '<p class="cp-muted">'.$langs->trans('ATBPortalOtpHelp', dol_escape_htmltag($maskedEmail)).'</p>';
print '<form method="post"><input type="hidden" name="action" value="otp"><input type="hidden" name="csrf" value="'.dol_escape_htmltag(PortalAuth::csrfToken()).'">';
print '<div class="cp-field"><label>'.$langs->trans('ATBPortalOtpCodeLabel').'</label>';
print '<input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus></div>';
print '<div class="cp-actions"><button class="cp-button" type="submit">'.$langs->trans('ATBPortalOtpValidate').'</button></div></form>';
print '<form method="post" class="cp-otp-secondary"><input type="hidden" name="csrf" value="'.dol_escape_htmltag(PortalAuth::csrfToken()).'">';
print '<button class="cp-button cp-button-secondary" type="submit" name="action" value="resend">'.$langs->trans('ATBPortalOtpResend').'</button> ';
print '<button class="cp-button cp-button-secondary" type="submit" name="action" value="cancel">'.$langs->trans('ATBPortalOtpBackToLogin').'</button></form>';
print '</section>';
portalPublicFooter();
