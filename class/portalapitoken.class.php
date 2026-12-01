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
require_once __DIR__.'/portalaudit.class.php';

/** API token management and Bearer authentication. */
class PortalApiToken
{
    /** @var DoliDB */
    private $db;
    /** @var PortalAudit */
    private $audit;

    /** @param DoliDB $db Database handler */
    public function __construct($db)
    {
        $this->db = $db;
        $this->audit = new PortalAudit($db);
    }

    /**
     * Create a token and return the raw value once.
     *
     * @param int $accountId Account ID
     * @param string $label Label
     * @param string $scopes CSV scopes
     * @param int $expiresDays 0 for no expiry
     * @return string|false
     */
    public function create($accountId, $label, $scopes, $expiresDays = 365)
    {
        global $conf;
        $raw = 'cp_'.bin2hex(random_bytes(32));
        $hash = hash('sha256', $raw);
        $prefix = substr($raw, 0, 15);
        $expiresSql = $expiresDays > 0 ? "'".$this->db->idate(dol_now() + ((int) $expiresDays * 86400))."'" : 'NULL';
        $sql = "INSERT INTO ".$this->db->prefix()."accountancytoolbox_portal_apitoken(entity, fk_account, label, token_hash, token_prefix, scopes, status, datec, expires_at) VALUES (";
        $sql .= ((int) $conf->entity).", ".((int) $accountId).", '".$this->db->escape($label)."', '".$this->db->escape($hash)."', '".$this->db->escape($prefix)."', '".$this->db->escape($scopes)."', 1, '".$this->db->idate(dol_now())."', ".$expiresSql.")";
        if (!$this->db->query($sql)) {
            return false;
        }
        $this->audit->logEvent($accountId, 'api_token_created', 'success', array('prefix' => $prefix));
        return $raw;
    }

    /** @param int $accountId Account ID @return array<int,array<string,mixed>> */
    public function listForAccount($accountId)
    {
        global $conf;
        $rows = array();
        $sql = "SELECT rowid, label, token_prefix, scopes, status, datec, expires_at, last_used FROM ".$this->db->prefix()."accountancytoolbox_portal_apitoken";
        $sql .= " WHERE entity = ".((int) $conf->entity)." AND fk_account = ".((int) $accountId)." ORDER BY rowid DESC";
        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $rows[] = (array) $obj;
        }
        return $rows;
    }

    /** @param int $tokenId Token ID @param int $accountId Account ID @return bool */
    public function revoke($tokenId, $accountId)
    {
        global $conf;
        $sql = "UPDATE ".$this->db->prefix()."accountancytoolbox_portal_apitoken SET status = 0 WHERE rowid = ".((int) $tokenId)." AND fk_account = ".((int) $accountId)." AND entity = ".((int) $conf->entity);
        $res = $this->db->query($sql);
        if ($res) {
            $this->audit->logEvent($accountId, 'api_token_revoked', 'success', array('token_id' => (int) $tokenId));
        }
        return (bool) $res;
    }

    /**
     * Authenticate raw token.
     *
     * @param string $raw Raw Bearer token
     * @param string $requiredScope Required scope
     * @return array<string,mixed>|false
     */
    public function authenticate($raw, $requiredScope)
    {
        global $conf;
        if (strpos($raw, 'cp_') !== 0 || strlen($raw) < 40) {
            return false;
        }
        $hash = hash('sha256', $raw);
        $sql = "SELECT t.rowid as token_id, t.fk_account, t.scopes, t.expires_at, a.rowid, a.entity, a.email, a.firstname, a.lastname, a.cabinet, a.lang, a.status, a.permissions";
        $sql .= " FROM ".$this->db->prefix()."accountancytoolbox_portal_apitoken t INNER JOIN ".$this->db->prefix()."accountancytoolbox_portal_account a ON a.rowid = t.fk_account";
        $sql .= " WHERE t.entity = ".((int) $conf->entity)." AND t.token_hash = '".$this->db->escape($hash)."' AND t.status = 1 AND a.status = 1 LIMIT 1";
        $resql = $this->db->query($sql);
        $obj = $resql ? $this->db->fetch_object($resql) : false;
        if (!$obj || (!empty($obj->expires_at) && $this->db->jdate($obj->expires_at) < dol_now()) || !portalCsvHas((string) $obj->scopes, $requiredScope)) {
            return false;
        }
        $hourAgo = dol_now() - 3600;
        $sql = "SELECT COUNT(rowid) as nb FROM ".$this->db->prefix()."accountancytoolbox_portal_eventlog WHERE entity = ".((int) $conf->entity)." AND fk_account = ".((int) $obj->fk_account)." AND event_type = 'api_request' AND datec >= '".$this->db->idate($hourAgo)."'";
        $resRate = $this->db->query($sql);
        $rateObj = $resRate ? $this->db->fetch_object($resRate) : false;
        $limit = max(10, (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_API_RATE_LIMIT_HOUR', 1000));
        if ($rateObj && (int) $rateObj->nb >= $limit) {
            $this->audit->logEvent((int) $obj->fk_account, 'api_rate_limit', 'blocked');
            return false;
        }
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        $this->db->query("UPDATE ".$this->db->prefix()."accountancytoolbox_portal_apitoken SET last_used = '".$this->db->idate(dol_now())."', last_ip_hash = '".$this->db->escape(portalHashIp($ip))."' WHERE rowid = ".((int) $obj->token_id));
        $this->audit->logEvent((int) $obj->fk_account, 'api_request', 'success', array('scope' => $requiredScope, 'token_id' => (int) $obj->token_id));
        return array(
            'id' => (int) $obj->fk_account,
            'entity' => (int) $obj->entity,
            'email' => (string) $obj->email,
            'firstname' => (string) $obj->firstname,
            'lastname' => (string) $obj->lastname,
            'cabinet' => (string) $obj->cabinet,
            'lang' => (string) $obj->lang,
            'status' => (int) $obj->status,
            'permissions' => (string) $obj->permissions,
            'token_id' => (int) $obj->token_id,
            'scopes' => (string) $obj->scopes,
        );
    }
}
