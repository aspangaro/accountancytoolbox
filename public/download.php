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
if (!portalCsvHas($portalAccount['permissions'], 'download')) {
    header('HTTP/1.1 403 Forbidden'); exit;
}
$source = GETPOST('source', 'aZ09');
$id = GETPOSTINT('id');
// Normalisé : une valeur négative ou non numérique vaut « pas de justificatif demandé ».
$attachment = max(0, GETPOSTINT('attachment'));
$service = new PortalDocumentService($db);
$doc = $service->fetchOne($source, $id, $portalAccount);
// fetchOne() applique déjà entité + permissions du compte : un justificatif n'est
// atteignable que par un compte autorisé sur le document qui le porte.
$file = false;
if ($doc) {
    $file = $attachment > 0 ? $service->resolveAttachment($doc, $attachment) : $service->resolveFile($doc);
}
if (!$doc || !$file) {
    header('HTTP/1.1 404 Not Found'); exit;
}

// Téléchargement d'une pièce qui porte des justificatifs : on livre l'ENSEMBLE (pièce +
// justificatifs + manifeste) dans une archive, sinon le comptable repart avec le seul PDF
// et doit réclamer les pièces jointes une par une. La consultation (inline) et la demande
// d'un justificatif précis restent servies fichier par fichier.
$wantsInline = GETPOSTINT('inline') ? true : false;
if (!$wantsInline && $attachment === 0) {
    $bundle = $service->listAttachments($doc);
    if (!empty($bundle)) {
        $export = new PortalExportService($db);
        try {
            $archive = $export->buildZip(array($doc['source'].':'.((int) $doc['id'])), $portalAccount);
            $export->logArchive($archive, $portalAccount, 'download', (string) $portalAccount['email']);
            header('Content-Type: application/zip');
            header('Content-Length: '.filesize($archive['path']));
            header('Content-Disposition: attachment; filename="'.dol_sanitizeFileName((string) $doc['ref']).'.zip"');
            header('X-Content-Type-Options: nosniff');
            readfile($archive['path']);
            @unlink($archive['path']);
            exit;
        } catch (Exception $e) {
            // Archive impossible (quota d'export, extension ZIP absente) : on ne laisse pas
            // l'utilisateur sans rien, la pièce principale est servie telle quelle.
            dol_syslog('comptaportal download bundle failed: '.$e->getMessage(), LOG_WARNING);
        }
    }
}

$audit = new PortalAudit($db);
$audit->logTransmission((int) $portalAccount['id'], $doc, 'download', (string) $portalAccount['email'], 'success', $file['path'], portalUuidV4());
header('Content-Type: '.$file['mime']);
header('Content-Length: '.filesize($file['path']));
// « inline » affiche la pièce dans le navigateur (consultation), comme le fait le cœur
// Dolibarr avec document.php : le type servi vient toujours de la liste blanche du module
// (PDF et images seulement) et nosniff interdit au navigateur de réinterpréter le contenu.
$disposition = $wantsInline ? 'inline' : 'attachment';
header('Content-Disposition: '.$disposition.'; filename="'.rawurlencode($file['name']).'"');
header('X-Content-Type-Options: nosniff');
readfile($file['path']);
exit;
