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
/* Public bootstrap. Dolibarr native CSRF is disabled because the portal uses its own session-bound CSRF token. */
define('NOLOGIN', 1);
define('NOREQUIREMENU', 1);
define('NOREQUIREHTML', 1);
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
require_once __DIR__.'/../class/portalauth.class.php';
require_once __DIR__.'/../class/portaldocumentservice.class.php';
require_once __DIR__.'/../class/portalapitoken.class.php';
require_once __DIR__.'/../class/portalexportservice.class.php';
require_once __DIR__.'/../class/portalaudit.class.php';
require_once __DIR__.'/ui.inc.php';

if (!isModEnabled('accountancytoolbox') || !getDolGlobalInt('ACCOUNTANCYTOOLBOX_PORTAL_PUBLIC_ENABLED', 1)) {
    header('HTTP/1.1 503 Service Unavailable');
    die('Portal unavailable');
}

$portalAuth = new PortalAuth($db);
$portalAccount = $portalAuth->currentAccount();
$portalLang = !empty($portalAccount['lang']) ? $portalAccount['lang'] : (!empty($_SESSION['accountancytoolbox_portal_lang']) ? $_SESSION['accountancytoolbox_portal_lang'] : getDolGlobalString('ACCOUNTANCYTOOLBOX_PORTAL_DEFAULT_LANGUAGE', 'fr_FR'));
if (!array_key_exists($portalLang, portalSupportedLanguages())) {
    $portalLang = 'fr_FR';
}
// Traducteur NEUF pour le portail. Changer la langue d'un traducteur déjà utilisé ne suffit
// pas : Translate::load() ignore un domaine déjà chargé, et « main » l'a été au démarrage
// dans la langue de l'instance. Les libellés du module étaient donc bien dans la langue du
// cabinet, mais tout ce qui vient de « main » restait dans celle de l'instance — y compris
// les séparateurs de nombres employés par price() (« 58,000.00 » sur un portail français).
require_once DOL_DOCUMENT_ROOT.'/core/class/translate.class.php';
$langs = new Translate('', $conf);
$langs->setDefaultLang($portalLang);
$langs->load('main');
$langs->loadLangs(array('accountancytoolbox@accountancytoolbox', 'portal@accountancytoolbox'));
