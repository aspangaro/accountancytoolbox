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
require_once __DIR__.'/../lib/accountancytoolbox.lib.php';

/**
 * Security and transmission audit helper.
 */
class PortalAudit
{
    /** @var DoliDB */
    private $db;

    /**
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Add a security event.
     *
     * @param int|null $accountId Portal account ID
     * @param string $eventType Event code
     * @param string $result success|failure|blocked
     * @param array<string,mixed> $details Safe metadata
     * @param int|null $entity Entity ID
     * @return int
     */
    public function logEvent($accountId, $eventType, $result = 'success', $details = array(), $entity = null)
    {
        global $conf;

        if ($entity === null) {
            $entity = (int) $conf->entity;
        }
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        $sql = "INSERT INTO ".$this->db->prefix()."accountancytoolbox_portal_eventlog(";
        $sql .= "entity, fk_account, event_type, result, details, ip_hash, user_agent_hash, datec";
        $sql .= ") VALUES (";
        $sql .= ((int) $entity).", ".($accountId ? ((int) $accountId) : 'NULL').", ";
        $sql .= "'".$this->db->escape($eventType)."', '".$this->db->escape($result)."', ";
        $sql .= "'".$this->db->escape(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))."', ";
        $sql .= "'".$this->db->escape(portalHashIp($ip))."', '".$this->db->escape(hash('sha256', $ua))."', ";
        $sql .= "'".$this->db->idate(dol_now())."')";
        $resql = $this->db->query($sql);
        return $resql ? (int) $this->db->last_insert_id($this->db->prefix().'accountancytoolbox_portal_eventlog') : -1;
    }

    /**
     * Add one document transmission entry.
     *
     * @param int|null $accountId Account ID
     * @param array<string,mixed> $document Document row
     * @param string $channel download|email|api
     * @param string $recipient Recipient or caller label
     * @param string $status success|failure
     * @param string $filePath Full file path, used only for hash/name
     * @param string $batchUuid Batch identifier
     * @param array<string,mixed> $details Metadata
     * @return int
     */
    public function logTransmission($accountId, $document, $channel, $recipient, $status, $filePath, $batchUuid, $details = array())
    {
        global $conf;

        $fileName = $filePath !== '' ? basename($filePath) : '';
        $fileHash = ($filePath !== '' && is_file($filePath)) ? hash_file('sha256', $filePath) : '';
        $sql = "INSERT INTO ".$this->db->prefix()."accountancytoolbox_portal_transmission(";
        $sql .= "entity, fk_account, doc_source, fk_document, doc_type, channel, recipient, status, file_name, file_hash, batch_uuid, details, datec";
        $sql .= ") VALUES (";
        $sql .= ((int) $conf->entity).", ".($accountId ? ((int) $accountId) : 'NULL').", ";
        $sql .= "'".$this->db->escape((string) $document['source'])."', ".((int) $document['id']).", ".((int) $document['type']).", ";
        $sql .= "'".$this->db->escape($channel)."', '".$this->db->escape($recipient)."', '".$this->db->escape($status)."', ";
        $sql .= "'".$this->db->escape($fileName)."', '".$this->db->escape($fileHash)."', '".$this->db->escape($batchUuid)."', ";
        $sql .= "'".$this->db->escape(json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))."', ";
        $sql .= "'".$this->db->idate(dol_now())."')";
        $resql = $this->db->query($sql);
        return $resql ? (int) $this->db->last_insert_id($this->db->prefix().'accountancytoolbox_portal_transmission') : -1;
    }

    /**
     * Last actions of ONE portal account, for display in its own dashboard.
     *
     * Reads the two journals the module already writes (document remittances and security
     * events) and merges them by date. Strictly limited to the given account and entity:
     * a firm never sees another firm's activity. No raw IP is returned (only hashes are
     * stored) and no technical detail is exposed.
     *
     * @param int $accountId Portal account ID
     * @param int $limit Maximum rows (1 to 50)
     * @return array<int,array<string,mixed>>
     */
    public function recentActivity($accountId, $limit = 10)
    {
        global $conf;

        $accountId = (int) $accountId;
        $limit = max(1, min(50, (int) $limit));
        if ($accountId <= 0) {
            return array();
        }
        $entity = (int) $conf->entity;
        $rows = array();

        $sql = "SELECT datec, doc_source, fk_document, channel, status, file_name";
        $sql .= " FROM ".$this->db->prefix()."accountancytoolbox_portal_transmission";
        $sql .= " WHERE entity = ".$entity." AND fk_account = ".$accountId;
        $sql .= " ORDER BY datec DESC, rowid DESC LIMIT ".$limit;
        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $rows[] = array(
                'date' => (string) $obj->datec,
                'kind' => 'transmission',
                'channel' => (string) $obj->channel,
                'source' => (string) $obj->doc_source,
                'document_id' => (int) $obj->fk_document,
                'file_name' => (string) $obj->file_name,
                'result' => (string) $obj->status,
                'event_type' => '',
            );
        }

        $sql = "SELECT datec, event_type, result";
        $sql .= " FROM ".$this->db->prefix()."accountancytoolbox_portal_eventlog";
        $sql .= " WHERE entity = ".$entity." AND fk_account = ".$accountId;
        $sql .= " ORDER BY datec DESC, rowid DESC LIMIT ".$limit;
        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $rows[] = array(
                'date' => (string) $obj->datec,
                'kind' => 'event',
                'channel' => '',
                'source' => '',
                'document_id' => 0,
                'file_name' => '',
                'result' => (string) $obj->result,
                'event_type' => (string) $obj->event_type,
            );
        }

        usort($rows, function ($a, $b) {
            return strcmp((string) $b['date'], (string) $a['date']);
        });

        return array_slice($rows, 0, $limit);
    }
}
