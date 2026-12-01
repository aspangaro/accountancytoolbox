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
require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
require_once __DIR__.'/../lib/accountancytoolbox.lib.php';
require_once __DIR__.'/portaldocumentservice.class.php';
require_once __DIR__.'/portalaudit.class.php';

/** ZIP and email export service. */
class PortalExportService
{
    /** @var DoliDB */ private $db;
    /** @var PortalDocumentService */ private $documents;
    /** @var PortalAudit */ private $audit;

    /** @param DoliDB $db Database handler */
    public function __construct($db)
    {
        $this->db = $db;
        $this->documents = new PortalDocumentService($db);
        $this->audit = new PortalAudit($db);
    }

    /**
     * Build ZIP and return metadata.
     *
     * @param array<int,string> $keys Keys source:id
     * @param array<string,mixed> $account Portal account
     * @return array<string,mixed>
     * @throws Exception On validation or archive error
     */
    public function buildZip($keys, $account)
    {
        global $conf;
        if (!class_exists('ZipArchive')) {
            throw new Exception('ZipArchive extension is required');
        }
        $maxDocs = max(1, (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_MAX_EXPORT_DOCS', 250));
        if (count($keys) < 1 || count($keys) > $maxDocs) {
            throw new Exception('Invalid document count');
        }
        $tempDir = !empty($conf->accountancytoolbox->dir_temp) ? $conf->accountancytoolbox->dir_temp : $conf->file->dol_data_root.'/accountancytoolbox/temp';
        dol_mkdir($tempDir);
        $batch = portalUuidV4();
        $zipPath = rtrim($tempDir, '/').'/accountancytoolbox_portal_'.$batch.'.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('Cannot create ZIP archive');
        }
        $manifest = array(array('source', 'id', 'reference', 'type', 'date', 'thirdparty', 'employee', 'period_start', 'period_end', 'total_ht', 'total_vat', 'total_ttc', 'format', 'attachments', 'last_transmission'));
        $included = array();
        $totalSize = 0;
        $maxBytes = max(1, (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_MAX_EXPORT_MB', 100)) * 1024 * 1024;
        foreach ($keys as $key) {
            if (!preg_match('/^(customer|supplier|expense):(\d+)$/', (string) $key, $matches)) {
                continue;
            }
            $doc = $this->documents->fetchOne($matches[1], (int) $matches[2], $account);
            if (!$doc) {
                continue;
            }
            $file = $this->documents->resolveFile($doc);
            if (!$file) {
                continue;
            }
            $size = filesize($file['path']);
            $totalSize += $size !== false ? (int) $size : 0;
            if ($totalSize > $maxBytes) {
                $zip->close();
                @unlink($zipPath);
                throw new Exception('Export size limit exceeded');
            }
            $folder = $doc['source'].'/'.dol_sanitizeFileName($doc['ref']);
            $zip->addFile($file['path'], $folder.'/'.$file['name']);
            // Justificatifs (tickets, pièces scannées) remis dans le même sous-dossier :
            // le comptable reçoit la pièce ET ses preuves, et la taille reste plafonnée.
            $attachments = $this->documents->listAttachments($doc);
            $attached = 0;
            foreach ($attachments as $attachmentFile) {
                $totalSize += (int) $attachmentFile['size'];
                if ($totalSize > $maxBytes) {
                    $zip->close();
                    @unlink($zipPath);
                    throw new Exception('Export size limit exceeded');
                }
                $zip->addFile($attachmentFile['path'], $folder.'/'.$attachmentFile['name']);
                $attached++;
            }
            $manifest[] = array($doc['source'], $doc['id'], $doc['ref'], $doc['type_code'], $doc['date'], $doc['thirdparty'], (isset($doc['employee']) ? $doc['employee'] : ''), (isset($doc['period_start']) ? $doc['period_start'] : ''), (isset($doc['period_end']) ? $doc['period_end'] : ''), $doc['total_ht'], $doc['total_vat'], $doc['total_ttc'], $file['format'], $attached, $doc['last_transmission']);
            $included[] = array('document' => $doc, 'file' => $file);
        }
        if (empty($included)) {
            $zip->close();
            @unlink($zipPath);
            throw new Exception('No accessible document with PDF file');
        }
        $stream = fopen('php://temp', 'r+');
        foreach ($manifest as $line) {
            fputcsv($stream, $line, ';');
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        $zip->addFromString('manifest.csv', "\xEF\xBB\xBF".$csv);
        $zip->addFromString('README.txt', "AccountancyToolbox portal export\nBatch: ".$batch."\nGenerated: ".date('c')."\n");
        $zip->close();
        return array('path' => $zipPath, 'name' => 'accountancytoolbox_portal_'.$batch.'.zip', 'batch' => $batch, 'included' => $included);
    }

    /** @param array<string,mixed> $archive Archive data @param array<string,mixed> $account Account @param string $channel Channel @param string $recipient Recipient @return void */
    public function logArchive($archive, $account, $channel, $recipient)
    {
        foreach ($archive['included'] as $item) {
            $this->audit->logTransmission((int) $account['id'], $item['document'], $channel, $recipient, 'success', $item['file']['path'], (string) $archive['batch']);
        }
    }

    /**
     * Send ZIP by email.
     *
     * @param array<string,mixed> $archive Archive data
     * @param array<string,mixed> $account Account
     * @param string $recipient Recipient email
     * @param string $message Optional message
     * @return bool
     */
    public function sendByEmail($archive, $account, $recipient, $message = '')
    {
        global $conf, $mysoc, $langs;
        // Plusieurs destinataires possibles, séparés par une virgule ou un point-virgule.
        $valid = array();
        foreach (preg_split('/[;,]/', (string) $recipient) as $one) {
            $one = trim($one);
            if ($one !== '' && filter_var($one, FILTER_VALIDATE_EMAIL)) {
                $valid[] = $one;
            }
        }
        if (empty($valid)) {
            return false;
        }
        $recipient = implode(',', array_unique($valid));
        $from = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_FROM');
        if ($from === '') {
            $from = !empty($mysoc->email) ? $mysoc->email : getDolGlobalString('MAIN_MAIL_EMAIL_FROM');
        }
        $subject = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_PORTAL_TITLE', 'ATBPortal').' - export '.$archive['batch'];
        // Corps configurable dans la configuration du module, sinon message par défaut.
        if ($message !== '') {
            $body = '<p>'.dol_nl2br(dol_escape_htmltag($message)).'</p>';
        } else {
            $body = portalEmailBody();
            if ($body === '') {
                $body = is_object($langs) ? $langs->trans('DefaultExportEmailBody') : 'Veuillez trouver en pièce jointe les documents comptables sélectionnés.';
            }
        }
        // Signature DoliCompta+ ajoutée à chaque e-mail.
        $body .= '<p>----<br>'.(is_object($langs) ? $langs->transnoentities('ATBPortalCredit') : '<a href="https://www.dolicomptaplus.dolibiz.net/" target="_blank" rel="noopener">DoliCompta+</a> | Tout pour la comptabilité sur Dolibarr').'</p>';
        $mail = new CMailFile($subject, $recipient, $from, $body, array($archive['path']), array('application/zip'), array($archive['name']), '', '', 0, 1, '', '', 'accountancytoolbox-portal-'.$archive['batch'], '', 'standard', $from);
        $sent = $mail->sendfile();
        if ($sent) {
            $this->logArchive($archive, $account, 'email', $recipient);
        } else {
            $this->audit->logEvent((int) $account['id'], 'email_export', 'failure', array('error' => $mail->error));
        }
        return (bool) $sent;
    }
}
