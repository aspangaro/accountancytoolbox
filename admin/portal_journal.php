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

// Load Dolibarr environment (bootstrap robuste DoliStore : custom OU module à la racine)
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
    $res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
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

$langs->loadLangs(array('accountancytoolbox@accountancytoolbox', 'portal@accountancytoolbox', 'admin'));

// Droits : lecture de l'audit (même droit que les transmissions)
if (empty($user->rights->accountancytoolbox->portalaudit->read)) {
    accessforbidden();
}

// Entrées filtrées (GETPOST typé)
$search_type   = GETPOST('search_type', 'aZ09');
$search_result = GETPOST('search_result', 'aZ09');

$table = $db->prefix().'accountancytoolbox_portal_eventlog';

// Garde d'auto-migration (P1) : ne jamais requêter une table absente
$tableExists = false;
if ($db->type == 'pgsql') {
    $tableExists = (count($db->DDLListTables($db->database_name, $table)) > 0);
} else {
    $resExist = $db->query("SHOW TABLES LIKE '".$db->escape($table)."'");
    if ($resExist) {
        $tableExists = ($db->num_rows($resExist) > 0);
    }
}

// --- Statistiques (P8 : cockpit) ---
$stats = array('total' => 0, 'failures' => 0, 'accounts' => 0, 'last' => '');
if ($tableExists) {
    $where = " WHERE entity = ".((int) $conf->entity);
    $sqlStat = "SELECT COUNT(*) AS total,";
    $sqlStat .= " SUM(CASE WHEN result IN ('failure','blocked') THEN 1 ELSE 0 END) AS failures,";
    $sqlStat .= " COUNT(DISTINCT fk_account) AS accounts,";
    $sqlStat .= " MAX(datec) AS last_date";
    $sqlStat .= " FROM ".$table.$where;
    $rStat = $db->query($sqlStat);
    if ($rStat && ($o = $db->fetch_object($rStat))) {
        $stats['total']    = (int) $o->total;
        $stats['failures'] = (int) $o->failures;
        $stats['accounts'] = (int) $o->accounts;
        $stats['last']     = $o->last_date ? dol_print_date($db->jdate($o->last_date), 'dayhour') : '';
    }
}

// --- Liste filtrée ---
$rows = array();
if ($tableExists) {
    // Tri natif (colonnes en liste blanche)
    $allowedSort = array('e.datec', 'e.event_type', 'e.result', 'a.email');
    $sortfield = GETPOST('sortfield', 'aZ09comma');
    $sortorder = strtoupper(GETPOST('sortorder', 'aZ09comma'));
    if (!in_array($sortfield, $allowedSort, true)) {
        $sortfield = 'e.rowid';
    }
    if (!in_array($sortorder, array('ASC', 'DESC'), true)) {
        $sortorder = 'DESC';
    }
    $sql = "SELECT e.rowid, e.event_type, e.result, e.details, e.datec, e.ip_hash,";
    $sql .= " a.rowid as account_id, a.email, a.cabinet";
    $sql .= " FROM ".$table." e";
    $sql .= " LEFT JOIN ".$db->prefix()."accountancytoolbox_portal_account a ON a.rowid = e.fk_account";
    $sql .= " WHERE e.entity = ".((int) $conf->entity);
    if ($search_type !== '') {
        $sql .= " AND e.event_type = '".$db->escape($search_type)."'";
    }
    if ($search_result !== '') {
        $sql .= " AND e.result = '".$db->escape($search_result)."'";
    }
    $sql .= " ORDER BY ".$sortfield." ".$sortorder." LIMIT 300";
    $resql = $db->query($sql);
    while ($resql && ($o = $db->fetch_object($resql))) {
        $rows[] = $o;
    }
}

// Types distincts pour le filtre
$typeOptions = array();
if ($tableExists) {
    $rt = $db->query("SELECT DISTINCT event_type FROM ".$table." WHERE entity = ".((int) $conf->entity)." ORDER BY event_type");
    while ($rt && ($o = $db->fetch_object($rt))) {
        $typeOptions[$o->event_type] = portalEventLabel($langs, $o->event_type);
    }
}

/*
 * Vue
 */
llxHeader('', $langs->trans('ATBPortalJournalTab'));

portalAdminLayoutStart('journal', $langs->trans('ATBPortalJournalTab'));

print '<span class="opacitymedium">'.$langs->trans('ATBPortalJournalDesc').'</span><br><br>';

if (!$tableExists) {
    print info_admin($langs->trans('ATBPortalJournalNoTable'));
    portalAdminLayoutEnd();
    llxFooter();
    $db->close();
    return;
}

print '<div class="cp-ui">';

// Vignettes indicateurs (P8 + P14, CSS module)
$cards = array(
    array((string) $stats['total'],    'ATBPortalEventsTotal',    'cp-card--blue',  'fa-list'),
    array((string) $stats['failures'], 'ATBPortalEventsFailures', 'cp-card--red',   'fa-exclamation-triangle'),
    array((string) $stats['accounts'], 'ATBPortalEventsAccounts', 'cp-card--green', 'fa-users'),
    array((string) $stats['last'],     'ATBPortalEventsLast',     'cp-card--amber', 'fa-clock'),
);
print '<div class="cp-cards">';
foreach ($cards as $c) {
    print '<div class="cp-card '.$c[2].'">';
    print '<span class="cp-card-ico fa '.$c[3].'"></span>';
    print '<div class="cp-card-val">'.dol_escape_htmltag($c[0] !== '' ? $c[0] : '-').'</div>';
    print '<div class="cp-card-lbl">'.$langs->trans($c[1]).'</div>';
    print '</div>';
}
print '</div>';

// Filtre (GET simple)
print '<form method="GET" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<div class="cp-filter">';
print $langs->trans('Type').' <select name="search_type" class="flat maxwidth200">';
print '<option value="">-</option>';
foreach ($typeOptions as $code => $label) {
    print '<option value="'.dol_escape_htmltag($code).'"'.($search_type === $code ? ' selected' : '').'>'.dol_escape_htmltag($label).'</option>';
}
print '</select> &nbsp; ';
print $langs->trans('Status').' <select name="search_result" class="flat maxwidth150">';
foreach (array('' => '-', 'success' => 'success', 'failure' => 'failure', 'blocked' => 'blocked') as $code => $label) {
    print '<option value="'.$code.'"'.($search_result === $code ? ' selected' : '').'>'.$label.'</option>';
}
print '</select> ';
print '<input type="submit" class="button small" value="'.$langs->trans('Search').'">';
print '</div></form>';

// Table des événements
print '<div class="div-table-responsive">';
print '<table class="noborder centpercent cp-table">';
$self = dol_escape_htmltag($_SERVER['PHP_SELF']);
$param = '';
if ($search_type !== '') {
    $param .= '&search_type='.urlencode($search_type);
}
if ($search_result !== '') {
    $param .= '&search_result='.urlencode($search_result);
}
print '<tr class="liste_titre">';
print_liste_field_titre('Date', $self, 'e.datec', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('Account', $self, 'a.email', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('Type', $self, 'e.event_type', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('Status', $self, 'e.result', '', $param, 'class="center"', $sortfield, $sortorder);
print_liste_field_titre('Details', $self, '', '', $param, '', $sortfield, $sortorder);
print_liste_field_titre('ATBPortalEventOrigin', $self, '', '', $param, 'class="right"', $sortfield, $sortorder);
print '</tr>';

if (empty($rows)) {
    print '<tr class="oddeven"><td colspan="6" class="opacitymedium center">'.$langs->trans('ATBPortalJournalEmpty').'</td></tr>';
}
foreach ($rows as $o) {
    $accountText = trim((string) $o->cabinet.' '.(string) $o->email);
    if ($accountText === '') {
        $account = '<span class="opacitymedium">'.$langs->trans('ATBPortalEventSystem').'</span>';
    } elseif (!empty($o->account_id)) {
        // Liaison cliquable vers la fiche compte du portail
        $account = img_picto('', 'user', 'class="paddingright"').'<a href="'.dol_buildpath('/accountancytoolbox/admin/portal_accounts.php', 1).'">'.dol_escape_htmltag($accountText).'</a>';
    } else {
        $account = dol_escape_htmltag($accountText);
    }
    // details : json compact, tronqué et échappé
    $details = (string) $o->details;
    if (strlen($details) > 120) {
        $details = dol_trunc($details, 120);
    }
    print '<tr class="oddeven">';
    print '<td class="nowraponall">'.dol_escape_htmltag(dol_print_date($db->jdate($o->datec), 'dayhour')).'</td>';
    print '<td>'.$account.'</td>';
    print '<td>'.dol_escape_htmltag(portalEventLabel($langs, $o->event_type)).'</td>';
    print '<td class="center"><span class="'.portalEventResultCss($o->result).'">'.dol_escape_htmltag($o->result).'</span></td>';
    print '<td><small class="opacitymedium">'.dol_escape_htmltag($details).'</small></td>';
    print '<td class="right"><small class="opacitymedium" title="'.$langs->trans('ATBPortalEventIpHashHelp').'">'.dol_escape_htmltag(substr((string) $o->ip_hash, 0, 8)).'…</small></td>';
    print '</tr>';
}
print '</table></div>';
print '</div>'; // .cp-ui

portalAdminLayoutEnd();

llxFooter();
$db->close();
