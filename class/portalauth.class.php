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

/**
 * Authentication service for the public accountant portal.
 */
class PortalAuth
{
    /** @var DoliDB */
    private $db;
    /** @var PortalAudit */
    private $audit;

    /**
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        $this->db = $db;
        $this->audit = new PortalAudit($db);
    }

    /**
     * Generate or return CSRF token.
     *
     * @return string
     */
    public static function csrfToken()
    {
        if (empty($_SESSION['accountancytoolbox_portal_csrf'])) {
            $_SESSION['accountancytoolbox_portal_csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['accountancytoolbox_portal_csrf'];
    }

    /**
     * Validate CSRF token.
     *
     * @param string $token Submitted token
     * @return bool
     */
    public static function checkCsrf($token)
    {
        return !empty($_SESSION['accountancytoolbox_portal_csrf']) && hash_equals((string) $_SESSION['accountancytoolbox_portal_csrf'], (string) $token);
    }

    /**
     * Authenticate portal user.
     *
     * @param string $email Email
     * @param string $password Password
     * @return array<string,mixed>|false
     */
    public function login($email, $password)
    {
        $obj = $this->verifyCredentials($email, $password);
        if (!$obj) {
            return false;
        }
        $this->establishSession((int) $obj->rowid, (int) $obj->entity, (string) $obj->lang);
        $this->audit->logEvent((int) $obj->rowid, 'login', 'success');
        return $this->accountToArray($obj);
    }

    /**
     * Verify e-mail/password without opening a session (first authentication factor).
     *
     * Handles inactive accounts, temporary lockout after repeated failures and
     * password rehash. On success the failure counter is cleared but the session
     * is NOT opened: the caller may still require an OTP second factor.
     *
     * @param string $email Email
     * @param string $password Password
     * @return object|false Account DB object on success, false otherwise
     */
    public function verifyCredentials($email, $password)
    {
        global $conf;

        $email = strtolower(trim($email));
        $sql = "SELECT rowid, entity, email, firstname, lastname, cabinet, password_hash, lang, status, permissions, failed_attempts, locked_until";
        $sql .= " FROM ".$this->db->prefix()."accountancytoolbox_portal_account";
        $sql .= " WHERE entity = ".((int) $conf->entity)." AND email = '".$this->db->escape($email)."' LIMIT 1";
        $resql = $this->db->query($sql);
        $obj = $resql ? $this->db->fetch_object($resql) : false;
        if (!$obj || (int) $obj->status !== 1) {
            $this->audit->logEvent(null, 'login', 'failure', array('reason' => 'unknown_or_inactive'));
            return false;
        }

        $now = dol_now();
        if (!empty($obj->locked_until) && $this->db->jdate($obj->locked_until) > $now) {
            $this->audit->logEvent((int) $obj->rowid, 'login', 'blocked', array('reason' => 'locked'));
            return false;
        }

        if (!password_verify($password, (string) $obj->password_hash)) {
            $attempts = ((int) $obj->failed_attempts) + 1;
            $lockedUntil = 'NULL';
            if ($attempts >= 5) {
                $lockedUntil = "'".$this->db->idate($now + 900)."'";
                $attempts = 0;
            }
            $sql = "UPDATE ".$this->db->prefix()."accountancytoolbox_portal_account SET failed_attempts = ".$attempts.", locked_until = ".$lockedUntil;
            $sql .= " WHERE rowid = ".((int) $obj->rowid);
            $this->db->query($sql);
            $this->audit->logEvent((int) $obj->rowid, 'login', 'failure', array('reason' => 'bad_password'));
            return false;
        }

        if (password_needs_rehash((string) $obj->password_hash, PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $this->db->query("UPDATE ".$this->db->prefix()."accountancytoolbox_portal_account SET password_hash = '".$this->db->escape($newHash)."' WHERE rowid = ".((int) $obj->rowid));
        }

        $this->db->query("UPDATE ".$this->db->prefix()."accountancytoolbox_portal_account SET failed_attempts = 0, locked_until = NULL WHERE rowid = ".((int) $obj->rowid));
        return $obj;
    }

    /**
     * Open the authenticated portal session for an account.
     *
     * @param int $accountId Account row id
     * @param int $entity Entity
     * @param string $lang Portal language
     * @return void
     */
    private function establishSession($accountId, $entity, $lang)
    {
        $now = dol_now();
        $this->db->query("UPDATE ".$this->db->prefix()."accountancytoolbox_portal_account SET last_login = '".$this->db->idate($now)."' WHERE rowid = ".((int) $accountId));
        session_regenerate_id(true);
        $_SESSION['accountancytoolbox_portal_account_id'] = (int) $accountId;
        $_SESSION['accountancytoolbox_portal_entity'] = (int) $entity;
        $_SESSION['accountancytoolbox_portal_last_activity'] = $now;
        $_SESSION['accountancytoolbox_portal_lang'] = (string) $lang;
    }

    /**
     * Start an e-mail OTP challenge for a verified account (second factor).
     *
     * Any previous pending OTP for the account is invalidated. A 6-digit code is
     * stored hashed with an expiry, kept in session as the pending challenge, and
     * e-mailed to the account. The session is not opened until the code is verified.
     *
     * @param object $obj Account DB object returned by verifyCredentials()
     * @param string $ipHash Optional hashed client IP
     * @return bool True if the code was generated and the e-mail sent
     */
    public function beginOtpChallenge($obj, $ipHash = '')
    {
        portalEnsureOtpTable($this->db);
        $accountId = (int) $obj->rowid;
        $entity = (int) $obj->entity;

        $this->db->query("UPDATE ".$this->db->prefix()."accountancytoolbox_portal_otp SET status = 2 WHERE entity = ".$entity." AND fk_account = ".$accountId." AND status = 0");

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = dol_now();
        $expires = $now + portalOtpTtlMinutes() * 60;
        $sql = "INSERT INTO ".$this->db->prefix()."accountancytoolbox_portal_otp(entity, fk_account, code_hash, attempts, status, datec, expires_at, ip_hash) VALUES (";
        $sql .= $entity.", ".$accountId.", '".$this->db->escape(hash('sha256', $code))."', 0, 0, '".$this->db->idate($now)."', '".$this->db->idate($expires)."', ".($ipHash !== '' ? "'".$this->db->escape($ipHash)."'" : "NULL").")";
        if (!$this->db->query($sql)) {
            return false;
        }
        $_SESSION['accountancytoolbox_portal_otp'] = array(
            'challenge_id' => (int) $this->db->last_insert_id($this->db->prefix().'accountancytoolbox_portal_otp'),
            'account_id' => $accountId,
            'entity' => $entity,
            'lang' => (string) $obj->lang,
            'email' => (string) $obj->email,
            'firstname' => (string) $obj->firstname,
            'lastname' => (string) $obj->lastname,
            'sent_at' => $now,
        );
        $sent = $this->sendOtpEmail((string) $obj->email, $code, (string) $obj->lang);
        $this->audit->logEvent($accountId, 'otp_sent', $sent ? 'success' : 'failure');
        return $sent;
    }

    /**
     * Return the pending OTP challenge stored in session, or false.
     *
     * @return array<string,mixed>|false
     */
    public function otpPending()
    {
        return !empty($_SESSION['accountancytoolbox_portal_otp']) ? $_SESSION['accountancytoolbox_portal_otp'] : false;
    }

    /**
     * Verify a submitted OTP code and open the session on success.
     *
     * @param string $code Submitted code
     * @return int 1 on success; negative code otherwise
     *             (-1 no challenge, -2 consumed/invalid, -3 expired, -4 locked, -5 bad code)
     */
    public function verifyOtp($code)
    {
        $pending = $this->otpPending();
        if (!$pending) {
            return -1;
        }
        portalEnsureOtpTable($this->db);
        $code = preg_replace('/\D/', '', (string) $code);

        $sql = "SELECT rowid, code_hash, attempts, status, expires_at FROM ".$this->db->prefix()."accountancytoolbox_portal_otp";
        $sql .= " WHERE rowid = ".((int) $pending['challenge_id'])." AND fk_account = ".((int) $pending['account_id'])." AND entity = ".((int) $pending['entity'])." LIMIT 1";
        $resql = $this->db->query($sql);
        $obj = $resql ? $this->db->fetch_object($resql) : false;
        if (!$obj || (int) $obj->status !== 0) {
            return -2;
        }
        if ($this->db->jdate($obj->expires_at) < dol_now()) {
            $this->db->query("UPDATE ".$this->db->prefix()."accountancytoolbox_portal_otp SET status = 2 WHERE rowid = ".((int) $obj->rowid));
            $this->audit->logEvent((int) $pending['account_id'], 'otp', 'failure', array('reason' => 'expired'));
            return -3;
        }
        if (!hash_equals((string) $obj->code_hash, hash('sha256', $code))) {
            $attempts = (int) $obj->attempts + 1;
            $status = $attempts >= 5 ? 2 : 0;
            $this->db->query("UPDATE ".$this->db->prefix()."accountancytoolbox_portal_otp SET attempts = ".$attempts.", status = ".$status." WHERE rowid = ".((int) $obj->rowid));
            $this->audit->logEvent((int) $pending['account_id'], 'otp', 'failure', array('reason' => 'bad_code'));
            return $attempts >= 5 ? -4 : -5;
        }

        $this->db->query("UPDATE ".$this->db->prefix()."accountancytoolbox_portal_otp SET status = 1, consumed_at = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $obj->rowid));
        $this->establishSession((int) $pending['account_id'], (int) $pending['entity'], (string) $pending['lang']);
        unset($_SESSION['accountancytoolbox_portal_otp']);
        $this->audit->logEvent((int) $pending['account_id'], 'otp', 'success');
        $this->audit->logEvent((int) $pending['account_id'], 'login', 'success');
        return 1;
    }

    /**
     * Resend the OTP code for the pending challenge (60s cooldown).
     *
     * @return bool True if a new code was sent
     */
    public function resendOtp()
    {
        $pending = $this->otpPending();
        if (!$pending) {
            return false;
        }
        if (dol_now() - (int) $pending['sent_at'] < 60) {
            return false;
        }
        $obj = (object) array(
            'rowid' => (int) $pending['account_id'],
            'entity' => (int) $pending['entity'],
            'lang' => (string) $pending['lang'],
            'email' => (string) $pending['email'],
            'firstname' => (string) $pending['firstname'],
            'lastname' => (string) $pending['lastname'],
        );
        return $this->beginOtpChallenge($obj);
    }

    /**
     * Cancel any pending OTP challenge (e.g. on "back to login").
     *
     * @return void
     */
    public function cancelOtp()
    {
        $pending = $this->otpPending();
        if ($pending) {
            $this->db->query("UPDATE ".$this->db->prefix()."accountancytoolbox_portal_otp SET status = 2 WHERE rowid = ".((int) $pending['challenge_id']));
            unset($_SESSION['accountancytoolbox_portal_otp']);
        }
    }

    /**
     * Send the OTP code by e-mail.
     *
     * @param string $email Recipient
     * @param string $code 6-digit code
     * @param string $lang Portal language
     * @return bool
     */
    private function sendOtpEmail($email, $code, $lang)
    {
        global $langs;

        require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
        $from = portalEmailFrom();
        $ttl = portalOtpTtlMinutes();
        $subject = $langs->transnoentities('ATBPortalOtpEmailSubject');
        $body = $langs->transnoentities('ATBPortalOtpEmailBody', $code, $ttl);
        $body .= "\n\n".$langs->transnoentities('ATBPortalOtpEmailFooter');
        $body .= "\n\n----\nDoliCompta+ | Tout pour la comptabilité sur Dolibarr - https://www.dolicomptaplus.dolibiz.net/";
        $mail = new CMailFile($subject, $email, $from, $body, array(), array(), array(), '', '', 0, 0, '', '', 'accountancytoolbox-portal-otp', '', 'standard', $from);
        return (bool) $mail->sendfile();
    }

    /**
     * Logout current user.
     *
     * @return void
     */
    public function logout()
    {
        $accountId = isset($_SESSION['accountancytoolbox_portal_account_id']) ? (int) $_SESSION['accountancytoolbox_portal_account_id'] : null;
        if ($accountId) {
            $this->audit->logEvent($accountId, 'logout', 'success');
        }
        unset($_SESSION['accountancytoolbox_portal_account_id'], $_SESSION['accountancytoolbox_portal_entity'], $_SESSION['accountancytoolbox_portal_last_activity'], $_SESSION['accountancytoolbox_portal_lang']);
        session_regenerate_id(true);
    }

    /**
     * Return current account or false.
     *
     * @return array<string,mixed>|false
     */
    public function currentAccount()
    {
        global $conf;

        if (empty($_SESSION['accountancytoolbox_portal_account_id'])) {
            return false;
        }
        $ttl = max(5, (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_SESSION_TTL_MINUTES', 60)) * 60;
        $last = isset($_SESSION['accountancytoolbox_portal_last_activity']) ? (int) $_SESSION['accountancytoolbox_portal_last_activity'] : 0;
        if ($last > 0 && dol_now() - $last > $ttl) {
            $this->logout();
            return false;
        }
        $_SESSION['accountancytoolbox_portal_last_activity'] = dol_now();

        $sql = "SELECT rowid, entity, email, firstname, lastname, cabinet, lang, status, permissions, last_login";
        $sql .= " FROM ".$this->db->prefix()."accountancytoolbox_portal_account";
        $sql .= " WHERE rowid = ".((int) $_SESSION['accountancytoolbox_portal_account_id'])." AND entity = ".((int) $conf->entity)." AND status = 1 LIMIT 1";
        $resql = $this->db->query($sql);
        $obj = $resql ? $this->db->fetch_object($resql) : false;
        return $obj ? $this->accountToArray($obj) : false;
    }

    /**
     * Require authenticated account or redirect.
     *
     * @return array<string,mixed>
     */
    public function requireAccount()
    {
        $account = $this->currentAccount();
        if (!$account) {
            header('Location: index.php');
            exit;
        }
        return $account;
    }

    /**
     * Create an invitation and return the raw token once.
     *
     * @param array<string,mixed> $data Invitation data
     * @param int $creatorUserId Internal Dolibarr user ID
     * @return string|false Raw invitation token
     */
    public function createInvitation($data, $creatorUserId)
    {
        global $conf;

        $email = strtolower(trim((string) $data['email']));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $ttl = max(1, (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_INVITATION_TTL_HOURS', 72));
        $now = dol_now();
        $permissions = isset($data['permissions']) ? (string) $data['permissions'] : 'customer,supplier,download,email,api';
        $lang = isset($data['lang']) && array_key_exists($data['lang'], portalSupportedLanguages()) ? $data['lang'] : 'fr_FR';

        $sql = "INSERT INTO ".$this->db->prefix()."accountancytoolbox_portal_invitation(entity, email, firstname, lastname, cabinet, token_hash, permissions, lang, status, datec, expires_at, fk_user_creat) VALUES (";
        $sql .= ((int) $conf->entity).", '".$this->db->escape($email)."', '".$this->db->escape((string) $data['firstname'])."', '".$this->db->escape((string) $data['lastname'])."', ";
        $sql .= "'".$this->db->escape((string) $data['cabinet'])."', '".$this->db->escape($hash)."', '".$this->db->escape($permissions)."', '".$this->db->escape($lang)."', 0, ";
        $sql .= "'".$this->db->idate($now)."', '".$this->db->idate($now + ($ttl * 3600))."', ".((int) $creatorUserId).")";
        if (!$this->db->query($sql)) {
            return false;
        }
        $this->audit->logEvent(null, 'invitation_created', 'success', array('email_hash' => hash('sha256', $email)));
        return $token;
    }

    /**
     * Get valid invitation by raw token.
     *
     * @param string $token Raw token
     * @return array<string,mixed>|false
     */
    public function getInvitation($token)
    {
        global $conf;

        $hash = hash('sha256', (string) $token);
        $sql = "SELECT rowid, entity, email, firstname, lastname, cabinet, permissions, lang, expires_at";
        $sql .= " FROM ".$this->db->prefix()."accountancytoolbox_portal_invitation";
        $sql .= " WHERE entity = ".((int) $conf->entity)." AND token_hash = '".$this->db->escape($hash)."' AND status = 0 LIMIT 1";
        $resql = $this->db->query($sql);
        $obj = $resql ? $this->db->fetch_object($resql) : false;
        if (!$obj || $this->db->jdate($obj->expires_at) < dol_now()) {
            return false;
        }
        return (array) $obj;
    }

    /**
     * Register an account from invitation.
     *
     * @param string $token Raw invitation token
     * @param string $password Password
     * @param string $passwordConfirm Password confirmation
     * @return int Account ID, negative on error
     */
    public function registerFromInvitation($token, $password, $passwordConfirm)
    {
        $invitation = $this->getInvitation($token);
        if (!$invitation) {
            return -1;
        }
        if ($password !== $passwordConfirm || strlen($password) < 12 || !preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return -2;
        }

        $this->db->begin();
        $sql = "INSERT INTO ".$this->db->prefix()."accountancytoolbox_portal_account(entity, email, firstname, lastname, cabinet, password_hash, lang, status, permissions, datec, tms, fk_user_creat) VALUES (";
        $sql .= ((int) $invitation['entity']).", '".$this->db->escape((string) $invitation['email'])."', '".$this->db->escape((string) $invitation['firstname'])."', ";
        $sql .= "'".$this->db->escape((string) $invitation['lastname'])."', '".$this->db->escape((string) $invitation['cabinet'])."', '".$this->db->escape(password_hash($password, PASSWORD_DEFAULT))."', ";
        $sql .= "'".$this->db->escape((string) $invitation['lang'])."', 1, '".$this->db->escape((string) $invitation['permissions'])."', '".$this->db->idate(dol_now())."', '".$this->db->idate(dol_now())."', NULL)";
        if (!$this->db->query($sql)) {
            $this->db->rollback();
            return -3;
        }
        $accountId = (int) $this->db->last_insert_id($this->db->prefix().'accountancytoolbox_portal_account');
        $sql = "UPDATE ".$this->db->prefix()."accountancytoolbox_portal_invitation SET status = 1, used_at = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $invitation['rowid'])." AND status = 0";
        if (!$this->db->query($sql)) {
            $this->db->rollback();
            return -4;
        }
        $this->db->commit();
        $this->audit->logEvent($accountId, 'account_registered', 'success');
        return $accountId;
    }

    /**
     * Send the account confirmation e-mail after registration.
     *
     * Contains the login (e-mail) and a "connect" button. The password is never
     * included: it is chosen by the accountant and only stored hashed.
     *
     * @param string $email Account e-mail (login)
     * @param string $firstname First name
     * @param string $lang Portal language
     * @return bool
     */
    public function sendAccountConfirmation($email, $firstname, $lang = 'fr_FR')
    {
        global $langs, $mysoc;

        require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
        $from = portalEmailFrom();
        $companyName = (is_object($mysoc) && !empty($mysoc->name)) ? $mysoc->name : '';
        $portalUrl = portalPublicBaseUrl().'/index.php';
        $subject = $langs->transnoentities('ConfirmationEmailSubject', $companyName);

        $body = '';
        if ((string) $firstname !== '') {
            $body .= '<p>'.dol_escape_htmltag($langs->transnoentities('ATBPortalMsgHello', $firstname)).'</p>';
        }
        $body .= '<p>'.dol_escape_htmltag($langs->transnoentities('ConfirmationEmailIntro', $companyName)).'</p>';
        $body .= '<p>'.dol_escape_htmltag($langs->transnoentities('ConfirmationEmailLogin', $email)).'<br>'
            .dol_escape_htmltag($langs->transnoentities('ConfirmationEmailPasswordNote')).'</p>';
        $body .= portalHtmlButton($portalUrl, $langs->transnoentities('ATBPortalConnectButton'));
        $body .= '<p>----<br>'.$langs->transnoentities('ATBPortalCredit').'</p>';

        $mail = new CMailFile($subject, $email, $from, $body, array(), array(), array(), '', '', 0, 1, '', '', 'accountancytoolbox-portal-account-confirm', '', 'standard', $from);
        return (bool) $mail->sendfile();
    }

    /**
     * Convert DB account object.
     *
     * @param object $obj DB object
     * @return array<string,mixed>
     */
    private function accountToArray($obj)
    {
        return array(
            'id' => (int) $obj->rowid,
            'entity' => (int) $obj->entity,
            'email' => (string) $obj->email,
            'firstname' => (string) $obj->firstname,
            'lastname' => (string) $obj->lastname,
            'cabinet' => (string) $obj->cabinet,
            'lang' => (string) $obj->lang,
            'status' => (int) $obj->status,
            'permissions' => (string) $obj->permissions,
            'last_login' => isset($obj->last_login) ? (string) $obj->last_login : '',
        );
    }
}
