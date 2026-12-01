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
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !PortalAuth::checkCsrf(GETPOST('csrf', 'alphanohtml'))) {
    header('HTTP/1.1 400 Bad Request'); exit;
}
$documents = GETPOST('documents', 'array');
$action = GETPOST('action', 'aZ09');
$service = new PortalExportService($db);
try {
    $archive = $service->buildZip(is_array($documents) ? $documents : array(), $portalAccount);
    if ($action === 'email' && portalCsvHas($portalAccount['permissions'], 'email')) {
        // Sécurité : le destinataire est TOUJOURS l'e-mail du compte connecté.
        // On ignore toute saisie cliente (anti-exfiltration des documents vers une adresse arbitraire).
        $recipient = (string) $portalAccount['email'];
        if ($service->sendByEmail($archive, $portalAccount, $recipient)) {
            @unlink($archive['path']);
            portalFlash($langs->trans('EmailSent'), 'success');
            header('Location: documents.php'); exit;
        }
        throw new Exception($langs->trans('EmailSendingFailed'));
    }
    if (!portalCsvHas($portalAccount['permissions'], 'download')) throw new Exception('Forbidden');
    $service->logArchive($archive, $portalAccount, 'download', (string) $portalAccount['email']);
    header('Content-Type: application/zip');
    header('Content-Length: '.filesize($archive['path']));
    header('Content-Disposition: attachment; filename="'.$archive['name'].'"');
    readfile($archive['path']);
    @unlink($archive['path']);
    exit;
} catch (Exception $e) {
    portalFlash($e->getMessage(), 'error');
    header('Location: documents.php'); exit;
}
