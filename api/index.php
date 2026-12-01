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
/* ATBPortal REST-like API v1. */
define('NOLOGIN', 1);
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
define('NOREQUIRESOC', 1);
define('NOCSRFCHECK', 1);

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
    $res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
    $i--;
    $j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
    $res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
    $res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../main.inc.php")) {
    $res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
    $res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
    $res = @include "../../../main.inc.php";
}
if (!$res && file_exists("../../../../main.inc.php")) {
    $res = @include "../../../../main.inc.php";
}
if (!$res) {
    die("Include of main fails");
}

require_once __DIR__.'/../lib/accountancytoolbox.lib.php';
require_once __DIR__.'/../class/portalapitoken.class.php';
require_once __DIR__.'/../class/portaldocumentservice.class.php';
require_once __DIR__.'/../class/portalaudit.class.php';

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

/** @param int $status HTTP status @param array<string,mixed> $payload Payload */
function cpApiJson($status, $payload)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    print json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

if (!isModEnabled('accountancytoolbox') || !getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED', 1)) {
    cpApiJson(503, array('error' => 'portal_unavailable'));
}

$authorization = isset($_SERVER['HTTP_AUTHORIZATION']) ? trim((string) $_SERVER['HTTP_AUTHORIZATION']) : '';
if ($authorization === '' && function_exists('getallheaders')) {
    $headers = getallheaders();
    $authorization = isset($headers['Authorization']) ? trim((string) $headers['Authorization']) : '';
}
if (!preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
    cpApiJson(401, array('error' => 'missing_bearer_token'));
}

$action = GETPOST('action', 'aZ09') ?: 'list';
$scope = $action === 'download' ? 'documents:download' : 'documents:read';
$tokenService = new PortalApiToken($db);
$account = $tokenService->authenticate($matches[1], $scope);
if (!$account) {
    cpApiJson(401, array('error' => 'invalid_token_or_rate_limit'));
}

$service = new PortalDocumentService($db);
if ($action === 'list') {
    $filters = array(
        'source' => GETPOST('source', 'aZ09') ?: 'all',
        'type' => GETPOST('type', 'aZ09') ?: 'all',
        'date_start' => GETPOST('date_start', 'alphanohtml'),
        'date_end' => GETPOST('date_end', 'alphanohtml'),
        'thirdparty_id' => GETPOSTINT('thirdparty_id'),
        'employee_id' => GETPOSTINT('employee_id'),
        'transmission' => GETPOST('transmission', 'aZ09') ?: 'all',
        'updated_since' => GETPOST('updated_since', 'alphanohtml'),
    );
    $limit = GETPOSTINT('limit') ?: 100;
    $offset = GETPOSTINT('offset');
    $rows = $service->search($filters, $account, $limit, $offset);
    // Absolute URL so the accountant software can call it directly without rebuilding the base.
    $apiBaseUrl = dol_buildpath('/accountancytoolbox/api/index.php', 2);
    foreach ($rows as &$row) {
        $row['download_url'] = $apiBaseUrl.'?action=download&source='.rawurlencode($row['source']).'&id='.$row['id'];
        // One URL per attachment (receipts of an expense report, vouchers of an invoice).
        $row['attachment_urls'] = array();
        for ($n = 1; $n <= (int) (isset($row['attachments']) ? $row['attachments'] : 0); $n++) {
            $row['attachment_urls'][] = $row['download_url'].'&attachment='.$n;
        }
    }
    unset($row);
    cpApiJson(200, array('api_version' => '1.0', 'count' => count($rows), 'limit' => $limit, 'offset' => $offset, 'documents' => $rows));
}

if ($action === 'download') {
    $source = GETPOST('source', 'aZ09');
    $id = GETPOSTINT('id');
    $attachment = GETPOSTINT('attachment');
    $doc = $service->fetchOne($source, $id, $account);
    $file = false;
    if ($doc) {
        $file = $attachment > 0 ? $service->resolveAttachment($doc, $attachment) : $service->resolveFile($doc);
    }
    if (!$doc || !$file) cpApiJson(404, array('error' => 'document_not_found'));
    $audit = new PortalAudit($db);
    $audit->logTransmission((int) $account['id'], $doc, 'api', 'token:'.((int) $account['token_id']), 'success', $file['path'], portalUuidV4());
    header('Content-Type: '.$file['mime']);
    header('Content-Length: '.filesize($file['path']));
    header('Content-Disposition: attachment; filename="'.rawurlencode($file['name']).'"');
    readfile($file['path']);
    exit;
}

cpApiJson(404, array('error' => 'unknown_action'));
