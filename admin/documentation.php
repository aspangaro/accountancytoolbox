<?php
/* Copyright (C) 2024-2026  Inovea Conseil          <info@inovea-conseil.com>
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
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * \file		accountancytoolbox/admin/documentation.php
 * \ingroup		accountancytoolbox
 * \brief		Documentation page of module accountancytoolbox.
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
    $res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME']; $tmp2 = realpath(__FILE__); $i = strlen($tmp) - 1; $j = strlen($tmp2) - 1;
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
if (!$res && file_exists("../../main.inc.php")) {
    $res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
    $res = @include "../../../main.inc.php";
}
if (!$res) {
    die("Include of main fails");
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 */


// Libraries
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
dol_include_once('/accountancytoolbox/lib/accountancytoolbox.lib.php');

/** @var Translate $langs */
/** @var User $user */
$langs->loadLangs(array("admin", "object_inoveaconseil@accountancytoolbox"));

if (!$user->admin) {
	accessforbidden();
}

$title = $langs->trans("AccountancyToolboxSetup").' - '.$langs->trans("Documentation");

llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-accountancytoolbox page-admin-documentation');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans($title), $linkback, 'object_inoveaconseil@accountancytoolbox');

$head = accountancytoolboxAdminPrepareHead();
print dol_get_fiche_head($head, 'documentation', $langs->trans($title), -1, 'book');

// Sections : clé de traduction du titre => clé de traduction du contenu
$sections = array(
	'DocIntro' => 'DocIntroText',
	'DocAgedBalance' => 'DocAgedBalanceText',
	'DocCapital' => 'DocCapitalText',
	'DocDeadlines' => 'DocDeadlinesText',
	'DocDeferred' => 'DocDeferredText',
	'DocRenumbering' => 'DocRenumberingText',
	'DocPortal' => 'DocPortalText',
	'DocVatThresholds' => 'DocVatThresholdsText',
	'DocBoxes' => 'DocBoxesText',
	'DocCron' => 'DocCronText',
	'DocApi' => 'DocApiText',
	'DocPermissions' => 'DocPermissionsText',
);

// Sommaire
print '<div class="info">';
print '<strong>'.$langs->trans("DocSummary").'</strong><ul>';
foreach ($sections as $title => $text) {
	print '<li><a href="#'.dol_escape_htmltag($title).'">'.$langs->trans($title).'</a></li>';
}
print '</ul></div><br>';

// Contenu
foreach ($sections as $title => $text) {
	print '<div class="underbanner clearboth" id="'.dol_escape_htmltag($title).'"></div>';
	print load_fiche_titre($langs->trans($title), '', '');
	print '<div class="justify">'.$langs->trans($text).'</div><br>';
}

print dol_get_fiche_end();

llxFooter();
$db->close();