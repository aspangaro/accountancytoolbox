<?php
/* Copyright (C) 2026 KSI 30 (KSIDol.io) <support@ksidol.io>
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
/**
 * Build admin tabs.
 *
 * @return array<int,array<int,string>>
 */
function portalAdminPrepareHead()
{
	global $langs, $conf, $user;

	$langs->load('accountancytoolbox@accountancytoolbox');
	$head = array();
	$h = 0;
	$head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal.php', 1);
	$head[$h][1] = $langs->trans('Settings');
	$head[$h][2] = 'settings';
	$h++;
	$head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal_invitations.php', 1);
	$head[$h][1] = $langs->trans('Invitations');
	$head[$h][2] = 'invitations';
	$h++;
	$head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal_accounts.php', 1);
	$head[$h][1] = $langs->trans('PortalAccounts');
	$head[$h][2] = 'accounts';
	$h++;
	$head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal_transmissions.php', 1);
	$head[$h][1] = $langs->trans('Transmissions');
	$head[$h][2] = 'transmissions';
	$h++;
	$head[$h][0] = dol_buildpath('/accountancytoolbox/admin/portal_journal.php', 1);
	$head[$h][1] = $langs->trans('ComptaPortalJournalTab');
	$head[$h][2] = 'journal';
	$h++;

	return $head;
}

/**
 * Libellé lisible d'un type d'événement d'audit (source unique des libellés).
 *
 * @param Translate $langs Traducteur
 * @param string    $type  Code de l'événement
 * @return string
 */
function portalEventLabel($langs, $type)
{
	$type = (string) $type;
	$key = 'ComptaPortalEvent_'.$type;
	$label = $langs->trans($key);
	if ($label !== $key) {
		return $label;
	}
	// Événements natifs Dolibarr journalisés avec le préfixe dolibarr_ (ex. dolibarr_BILL_VALIDATE)
	if (strpos($type, 'dolibarr_') === 0) {
		return substr($type, strlen('dolibarr_'));
	}
	return $type;
}

/**
 * Classe CSS du badge de résultat d'un événement d'audit.
 *
 * @param string $result success|failure|blocked
 * @return string
 */
function portalEventResultCss($result)
{
	switch ((string) $result) {
		case 'failure':
			return 'cp-badge cp-badge--ko';
		case 'blocked':
			return 'cp-badge cp-badge--warn';
		default:
			return 'cp-badge cp-badge--ok';
	}
}

/**
 * Return public portal base URL.
 *
 * @return string
 */
function portalPublicBaseUrl()
{
	$custom = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_BASE_URL');
	if ($custom !== '') {
		return rtrim($custom, '/');
	}

	return rtrim(dol_buildpath('/accountancytoolbox/public', 2), '/');
}

/**
 * Return a stable hash for an IP without storing the raw IP.
 *
 * @param string $ip IP address
 * @return string
 */
function portalHashIp($ip)
{
	$salt = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_AUDIT_SALT');
	if ($salt === '') {
		$salt = getDolGlobalString('MAIN_SECURITY_SALT');
	}
	return hash('sha256', $salt.'|'.$ip);
}

/**
 * Check a comma-separated permission/scopes list.
 *
 * @param string $csv CSV list
 * @param string $permission Permission to check
 * @return bool
 */
function portalCsvHas($csv, $permission)
{
	$items = array_filter(array_map('trim', explode(',', (string) $csv)));
	return in_array($permission, $items, true) || in_array('*', $items, true);
}

/**
 * Return supported portal languages.
 *
 * @return array<string,string>
 */
function portalSupportedLanguages()
{
	return array(
		'fr_FR' => 'Français',
		'en_US' => 'English',
		'de_DE' => 'Deutsch',
		'es_ES' => 'Español',
		'it_IT' => 'Italiano',
	);
}

/**
 * Generate UUID v4.
 *
 * @return string
 */
function portalUuidV4()
{
	$data = random_bytes(16);
	$data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
	$data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
	return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/**
 * Resolve the portal sender e-mail address.
 *
 * Order: configured value, then the Dolibarr company e-mail, then the global
 * Dolibarr sender. The value stays editable in the module setup page.
 *
 * @return string
 */
function portalEmailFrom()
{
	global $mysoc;

	$from = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_FROM');
	if ($from === '') {
		$from = (is_object($mysoc) && !empty($mysoc->email)) ? $mysoc->email : getDolGlobalString('MAIN_MAIL_EMAIL_FROM');
	}
	return $from;
}

/**
 * Build the company signature block from the Dolibarr company (mysoc).
 *
 * @return string Plain-text signature, "\n" separated (no trailing newline)
 */
function portalCompanySignature()
{
	global $mysoc;

	if (!is_object($mysoc)) {
		return '';
	}
	$lines = array();
	if (!empty($mysoc->name)) {
		$lines[] = $mysoc->name;
	}
	$address = trim((string) ($mysoc->address ?? ''));
	if ($address !== '') {
		$lines[] = str_replace(array("\r\n", "\r", "\n"), ' ', $address);
	}
	$cityLine = trim(((string) ($mysoc->zip ?? '')).' '.((string) ($mysoc->town ?? '')));
	if ($cityLine !== '') {
		$lines[] = $cityLine;
	}
	if (!empty($mysoc->phone)) {
		$lines[] = $mysoc->phone;
	}
	if (!empty($mysoc->email)) {
		$lines[] = $mysoc->email;
	}
	if (!empty($mysoc->url)) {
		$lines[] = $mysoc->url;
	}
	return implode("\n", $lines);
}

/**
 * Build the default explanatory message sent to the accountant.
 *
 * Used to pre-fill ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY. Returns HTML (the field is edited
 * with the native Dolibarr WYSIWYG editor and the e-mails are sent as HTML).
 * The KSIDol.io credit stays appended by the mailer and is not part of this text.
 *
 * @return string HTML
 */
function portalDefaultEmailBody()
{
	global $langs, $mysoc;

	if (is_object($langs)) {
		$langs->load('accountancytoolbox@accountancytoolbox');
	}
	$companyName = (is_object($mysoc) && !empty($mysoc->name)) ? $mysoc->name : '';
	$t = function ($key, $arg = null) use ($langs) {
		if (!is_object($langs)) {
			return $key;
		}
		return $arg === null ? $langs->transnoentities($key) : $langs->transnoentities($key, $arg);
	};
	$esc = function ($s) {
		return dol_escape_htmltag((string) $s);
	};

	// Corps sobre : ce mail accompagne l'ENVOI DE DOCUMENTS (pas une invitation/présentation).
	$parts = array();
	$parts[] = '<p>'.$esc($t('ComptaportalMsgGreeting')).'</p>';
	$parts[] = '<p>'.$esc($t('ComptaportalDocMailIntro', $companyName)).'</p>';
	$parts[] = '<p>'.$esc($t('ComptaportalMsgClosing')).'</p>';
	$signature = portalCompanySignature();
	if ($signature !== '') {
		// $keepn=1 pour conserver les \n, puis nl2br -> vrais retours à la ligne (corrige les « n » parasites).
		$parts[] = '<p>'.nl2br(dol_escape_htmltag($signature, 0, 1)).'</p>';
	}
	return implode("\n", $parts);
}

/**
 * Return the accountant e-mail message body actually used at send time.
 *
 * The configured value (ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY) when set, otherwise the
 * default explanatory template with the company signature.
 *
 * @return string
 */
function portalEmailBody()
{
	$body = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_EMAIL_BODY');
	return $body !== '' ? $body : portalDefaultEmailBody();
}

/**
 * Build an e-mail-friendly HTML call-to-action button.
 *
 * @param string $url Target URL
 * @param string $label Button label
 * @return string HTML
 */
function portalHtmlButton($url, $label)
{
	return '<p style="text-align:center;margin:24px 0;">'
		.'<a href="'.dol_escape_htmltag($url).'" style="background:#2f6db3;color:#ffffff;padding:12px 24px;'
		.'border-radius:6px;text-decoration:none;font-weight:bold;display:inline-block;">'
		.dol_escape_htmltag($label).'</a></p>';
}

/**
 * Whether the e-mail OTP second factor is enabled for the portal.
 *
 * @return bool
 */
function portalOtpEnabled()
{
	return getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_OTP_ENABLED', 1) ? true : false;
}

/**
 * OTP validity in minutes (minimum 2).
 *
 * @return int
 */
function portalOtpTtlMinutes()
{
	return max(2, (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_OTP_TTL_MINUTES', 10));
}

/**
 * Require a POST request carrying a valid anti-CSRF token, or stop the page.
 *
 * The check is done here and not left to the core: MAIN_SECURITY_CSRF_WITH_TOKEN can be
 * set to 0 on an instance, and the absence of a core error would then mean "no check at
 * all" rather than "check passed". Same comparison as main.inc.php ($_SESSION['token']).
 *
 * @return void
 */
function portalRequirePostToken()
{
	global $langs;

	if (empty($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
		accessforbidden(is_object($langs) ? $langs->trans('ErrorBadValueForCode') : 'Bad request');
	}
	$expected = empty($_SESSION['token']) ? '' : (string) $_SESSION['token'];
	$provided = (string) GETPOST('token', 'alpha');
	if ($expected === '' || !hash_equals($expected, $provided)) {
		accessforbidden(is_object($langs) ? $langs->trans('ErrorBadValueForCode') : 'Invalid token');
	}
}

/**
 * Expense report statuses exposed to the accountant.
 *
 * Dolibarr statuses: 0 draft, 2 validated (waiting approval), 4 canceled,
 * 5 approved, 6 paid, 99 refused. Only 2, 5 and 6 may ever be exposed: a draft,
 * canceled or refused expense report is not an accounting document.
 *
 * @return array<int,int> Sorted list of allowed statuses (never empty)
 */
function portalExpenseStatuses()
{
	$allowed = array(2, 5, 6);
	$configured = getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_EXPENSE_STATUSES', '5,6');
	$statuses = array();
	foreach (explode(',', (string) $configured) as $one) {
		$one = (int) trim($one);
		if (in_array($one, $allowed, true) && !in_array($one, $statuses, true)) {
			$statuses[] = $one;
		}
	}
	if (empty($statuses)) {
		$statuses = array(5, 6);
	}
	sort($statuses);
	return $statuses;
}

/**
 * Supported presets for the expense report status setting.
 *
 * @return array<string,string> Stored value => translation key
 */
function portalExpenseStatusPresets()
{
	return array(
		'5,6' => 'ComptaportalExpenseStatusesApprovedPaid',
		'2,5,6' => 'ComptaportalExpenseStatusesWithValidated',
		'6' => 'ComptaportalExpenseStatusesPaidOnly',
	);
}

/**
 * Attachment exposure mode.
 *
 * 0 = no attachment at all, 1 = expense reports only (default), 2 = every source.
 * The default is 1 so that updating the module never opens invoice attachments
 * that were not reachable before.
 *
 * @return int
 */
function portalAttachmentsMode()
{
	$mode = (int) getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_ATTACHMENTS_MODE', 1);
	return ($mode >= 0 && $mode <= 2) ? $mode : 1;
}

/**
 * Supported values for the attachment mode setting.
 *
 * @return array<int,string> Stored value => translation key
 */
function portalAttachmentsModes()
{
	return array(
		0 => 'ComptaportalAttachmentsNone',
		1 => 'ComptaportalAttachmentsExpenseOnly',
		2 => 'ComptaportalAttachmentsAllSources',
	);
}

/**
 * Whether attachments may be listed and served for a given document source.
 *
 * @param string $source customer|supplier|expense
 * @return bool
 */
function portalAttachmentsAllowed($source)
{
	$mode = portalAttachmentsMode();
	if ($mode === 0) {
		return false;
	}
	if ($mode === 1) {
		return (string) $source === 'expense';
	}
	return true;
}

/**
 * Whitelist of attachment extensions and their served MIME type.
 *
 * Nothing outside this list is ever listed nor served, and the content type
 * always comes from this map, never from the stored file name.
 *
 * @return array<string,string>
 */
function portalAttachmentMimes()
{
	return array(
		'pdf' => 'application/pdf',
		'jpg' => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png' => 'image/png',
		'webp' => 'image/webp',
		'heic' => 'image/heic',
	);
}

/**
 * Served MIME type of an attachment, or an empty string when not allowed.
 *
 * @param string $filename File name
 * @return string
 */
function portalAttachmentMime($filename)
{
	$ext = strtolower((string) pathinfo((string) $filename, PATHINFO_EXTENSION));
	$mimes = portalAttachmentMimes();
	return isset($mimes[$ext]) ? $mimes[$ext] : '';
}

/**
 * Display name of an employee (expense report owner).
 *
 * @param string $firstname First name
 * @param string $lastname Last name
 * @param string $login Fallback when both names are empty
 * @return string
 */
function portalEmployeeName($firstname, $lastname, $login = '')
{
	$name = trim(trim((string) $firstname).' '.trim((string) $lastname));
	return $name !== '' ? $name : (string) $login;
}

/**
 * Ensure the OTP table exists (lazy, idempotent, per-entity database).
 *
 * The table also ships in sql/ for fresh installs; this guarantees availability
 * on already-installed instances without a module disable/enable cycle.
 *
 * @param DoliDB $db Database handler
 * @return void
 */
function portalEnsureOtpTable($db)
{
	static $done = false;
	if ($done) {
		return;
	}
	$done = true;
	if ($db->type == 'pgsql') {
		// PostgreSQL: no inline index in CREATE TABLE, indexes created once with the table.
		$found = $db->DDLListTables($db->database_name, $db->prefix().'accountancytoolbox_portal_otp');
		if (is_array($found) && count($found) > 0) {
			return;
		}
		$sql = "CREATE TABLE ".$db->prefix()."accountancytoolbox_portal_otp (";
		$sql .= "rowid integer AUTO_INCREMENT PRIMARY KEY,";
		$sql .= "entity integer NOT NULL DEFAULT 1,";
		$sql .= "fk_account integer NOT NULL,";
		$sql .= "code_hash char(64) NOT NULL,";
		$sql .= "attempts smallint NOT NULL DEFAULT 0,";
		$sql .= "status smallint NOT NULL DEFAULT 0,";
		$sql .= "datec datetime NOT NULL,";
		$sql .= "expires_at datetime NOT NULL,";
		$sql .= "consumed_at datetime DEFAULT NULL,";
		$sql .= "ip_hash char(64) DEFAULT NULL";
		$sql .= ") ENGINE=innodb;";
		if ($db->query($sql)) {
			$db->query("ALTER TABLE ".$db->prefix()."accountancytoolbox_portal_otp ADD INDEX idx_accountancytoolbox_portal_otp_account (entity, fk_account)");
			$db->query("ALTER TABLE ".$db->prefix()."accountancytoolbox_portal_otp ADD INDEX idx_accountancytoolbox_portal_otp_expires (expires_at)");
		}
		return;
	}
	$sql = "CREATE TABLE IF NOT EXISTS ".$db->prefix()."accountancytoolbox_portal_otp (";
	$sql .= "rowid integer AUTO_INCREMENT PRIMARY KEY,";
	$sql .= "entity integer NOT NULL DEFAULT 1,";
	$sql .= "fk_account integer NOT NULL,";
	$sql .= "code_hash char(64) NOT NULL,";
	$sql .= "attempts smallint NOT NULL DEFAULT 0,";
	$sql .= "status smallint NOT NULL DEFAULT 0,";
	$sql .= "datec datetime NOT NULL,";
	$sql .= "expires_at datetime NOT NULL,";
	$sql .= "consumed_at datetime DEFAULT NULL,";
	$sql .= "ip_hash char(64) DEFAULT NULL,";
	$sql .= "INDEX idx_accountancytoolbox_portal_otp_account (entity, fk_account),";
	$sql .= "INDEX idx_accountancytoolbox_portal_otp_expires (expires_at)";
	$sql .= ") ENGINE=innodb";
	$db->query($sql);
}
