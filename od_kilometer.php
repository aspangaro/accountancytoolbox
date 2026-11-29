<?php
/* Copyright (C) 2026       Alexandre Spangaro      <alexandre@inovea-conseil.com>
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
 * \file       accountancytoolbox/od_kilometer.php
 * \ingroup    accountancytoolbox
 * \brief      Saisie en masse d'écritures comptables équilibrées (lot comptable)
 */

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
if (!$res) {
    die("Include of main fails");
}

/**
 * @var Conf      $conf
 * @var DoliDB    $db
 * @var Translate $langs
 * @var User      $user
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formaccounting.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingjournal.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/accountingaccount.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';
dol_include_once('/accountancytoolbox/lib/accountancytoolbox.lib.php');

$langs->loadLangs(array('accountancy', 'compta', 'main', 'accountancytoolbox@accountancytoolbox'));

if (!$user->hasRight('accounting', 'mouvements', 'creer') && !$user->admin) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');

// Récupération des journaux comptables actifs
$journals = array();
$journalsByCode = array();
$sqlJ = "SELECT rowid, code, label FROM ".MAIN_DB_PREFIX."accounting_journal WHERE entity IN (".getEntity('accounting_journal').") AND active = 1 ORDER BY code ASC";
$resJ = $db->query($sqlJ);
if ($resJ) {
    while ($objJ = $db->fetch_object($resJ)) {
        $item = array(
                'code'   => $objJ->code,
                'label'  => $objJ->code.' - '.$objJ->label,
                'jlabel' => $objJ->label,
        );
        $journals[] = $item;
        $journalsByCode[$objJ->code] = $item;
    }
}
if (empty($journals)) {
    $fallback = array('code' => 'OD', 'label' => 'OD - Opérations diverses', 'jlabel' => 'Opérations diverses');
    $journals[] = $fallback;
    $journalsByCode['OD'] = $fallback;
}
$defaultJournalCode = isset($journalsByCode['OD']) ? 'OD' : $journals[0]['code'];

// Comptes centralisateurs actifs (seuls ceux-ci acceptent un compte auxiliaire)
$centralizedAccounts = array();
$sqlC = "SELECT account_number FROM ".MAIN_DB_PREFIX."accounting_account";
$sqlC .= " WHERE entity IN (".getEntity('accounting_account').") AND centralized = 1 AND active = 1";
$resC = $db->query($sqlC);
if ($resC) {
    while ($objC = $db->fetch_object($resC)) {
        $centralizedAccounts[$objC->account_number] = 1;
    }
}

/*
 * Actions
 */
if ($action === 'save_batch' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = GETPOST('token', 'alphanohtml');
    if (empty($token) || (!hash_equals(newToken(), $token) && !hash_equals(currentToken(), $token))) {
        accessforbidden('SecurityTokenHasExpiredSoActionHasBeenCanceledPleaseRetry');
    }

    $pieceDateStr = GETPOST('piece_date', 'alphanohtml');
    $pieceRef = trim(GETPOST('piece_ref', 'alphanohtml'));

    $lineJournals = GETPOST('journal_code', 'array');
    $accounts = GETPOST('account', 'array');
    $subaccounts = GETPOST('subaccount', 'array');
    $labels = GETPOST('label', 'array');
    $debits = GETPOST('debit', 'array');
    $credits = GETPOST('credit', 'array');

    $pieceTs = $pieceDateStr ? dol_stringtotime($pieceDateStr) : dol_now();
    $lines = array();
    $accountLabels = array();
    $totalDebit = 0.0;
    $totalCredit = 0.0;
    $journalTotals = array();

    $nbLines = max(count($accounts), count($debits), count($credits));
    for ($idx = 0; $idx < $nbLines; $idx++) {
        $rawJournal = trim((string) ($lineJournals[$idx] ?? $defaultJournalCode));
        $jCode = isset($journalsByCode[$rawJournal]) ? $rawJournal : $defaultJournalCode;

        $rawAcc = trim((string) ($accounts[$idx] ?? ''));
        $rawSub = trim((string) ($subaccounts[$idx] ?? ''));
        if ($rawAcc === '-1') {
            $rawAcc = '';
        }
        if ($rawSub === '-1') {
            $rawSub = '';
        }
        $acc = preg_replace('/[^0-9A-Za-z]/', '', $rawAcc);
        $sub = preg_replace('/[^0-9A-Za-z]/', '', $rawSub);
        $lbl = trim((string) ($labels[$idx] ?? ''));
        $deb = (float) price2num((string) ($debits[$idx] ?? '0'));
        $crd = (float) price2num((string) ($credits[$idx] ?? '0'));

        if ($acc === '' && abs($deb) < 0.005 && abs($crd) < 0.005) {
            continue;
        }
        if (!isset($accountLabels[$acc])) {
            $tmpAccount = new AccountingAccount($db);
            $resAccount = ($acc !== '') ? $tmpAccount->fetch(0, $acc, 1) : -1;
            if ($resAccount > 0) {
                $accountLabels[$acc] = !empty($tmpAccount->labelshort) ? $tmpAccount->labelshort : ($tmpAccount->label ?: '');
            } else {
                $accountLabels[$acc] = null;
            }
        }
        if ($acc === '') {
            setEventMessages('Ligne '.($idx + 1).' : le numéro de compte est obligatoire.', null, 'errors');
            $lines = array();
            break;
        }
        if ($accountLabels[$acc] === null) {
            setEventMessages('Ligne '.($idx + 1).' : le compte \''.$acc.'\' est introuvable dans le plan comptable actif.', null, 'errors');
            $lines = array();
            break;
        }
        if (abs($deb) < 0.005 && abs($crd) < 0.005) {
            setEventMessages('Ligne '.($idx + 1).' : saisissez un montant au débit ou au crédit.', null, 'errors');
            $lines = array();
            break;
        }

        $totalDebit += $deb;
        $totalCredit += $crd;
        if (!isset($journalTotals[$jCode])) {
            $journalTotals[$jCode] = array('debit' => 0.0, 'credit' => 0.0);
        }
        $journalTotals[$jCode]['debit'] += $deb;
        $journalTotals[$jCode]['credit'] += $crd;

        $lines[] = array(
                'journal_code' => $jCode,
                'account'      => $acc,
                'subaccount'   => $sub,
                'label'        => $lbl !== '' ? $lbl : ($pieceRef !== '' ? $pieceRef : 'Saisie en masse'),
                'label_compte' => $accountLabels[$acc],
                'debit'        => $deb,
                'credit'       => $crd,
        );
    }

    $diff = round($totalDebit - $totalCredit, 2);
    if (!empty($lines)) {
        $unbalancedJournal = '';
        foreach ($journalTotals as $jCode => $jt) {
            if (abs(round($jt['debit'] - $jt['credit'], 2)) >= 0.01) {
                $unbalancedJournal = $jCode;
                break;
            }
        }

        if (abs($diff) >= 0.01) {
            setEventMessages('Validation impossible : le lot n\'est pas équilibré (écart : '.price($diff).').', null, 'errors');
        } elseif ($unbalancedJournal !== '') {
            setEventMessages('Validation impossible : les écritures du journal '.$unbalancedJournal.' ne sont pas équilibrées.', null, 'errors');
        } else {
            $bookkeepingStatic = new BookKeeping($db);
            $basePieceNum = (int) $bookkeepingStatic->getNextNumMvt();
            if ($basePieceNum < 1) {
                setEventMessages($langs->trans('Error').' : '.$bookkeepingStatic->error, null, 'errors');
            } else {
                $db->begin();
                $error = 0;
                $pieceNumByJournal = array();
                $nextPieceOffset = 0;
                $dateSql = $db->idate($pieceTs);
                $nowSql = $db->idate(dol_now());

                foreach ($lines as $ln) {
                    $jCode = $ln['journal_code'];
                    if (!isset($pieceNumByJournal[$jCode])) {
                        $pieceNumByJournal[$jCode] = $basePieceNum + $nextPieceOffset;
                        $nextPieceOffset++;
                    }
                    $pieceNum = $pieceNumByJournal[$jCode];
                    $docRef = $pieceRef !== '' ? $pieceRef : $jCode.dol_print_date($pieceTs, '%Y%m%d');
                    $journalLabel = isset($journalsByCode[$jCode]) ? $journalsByCode[$jCode]['jlabel'] : '';
                    $sens = ($ln['debit'] > 0) ? 'D' : 'C';
                    $montant = ($ln['debit'] > 0) ? $ln['debit'] : $ln['credit'];

                    $sql = "INSERT INTO ".MAIN_DB_PREFIX."accounting_bookkeeping (";
                    $sql .= "doc_date, doc_type, doc_ref, fk_doc, fk_docdet, code_journal, journal_label, piece_num, numero_compte, label_compte, subledger_account, subledger_label, label_operation, debit, credit, montant, sens, fk_user_author, date_creation, entity";
                    $sql .= ") VALUES (";
                    $sql .= "'".$dateSql."',";
                    $sql .= "'od_km',";
                    $sql .= "'".$db->escape($docRef)."',";
                    $sql .= "0,";
                    $sql .= "0,";
                    $sql .= "'".$db->escape($jCode)."',";
                    $sql .= ($journalLabel !== '' ? "'".$db->escape($journalLabel)."'," : "NULL,");
                    $sql .= ((int) $pieceNum).",";
                    $sql .= "'".$db->escape($ln['account'])."',";
                    $sql .= "'".$db->escape($ln['label_compte'])."',";
                    $sql .= ($ln['subaccount'] !== '' ? "'".$db->escape($ln['subaccount'])."'," : "NULL,");
                    $sql .= ($ln['subaccount'] !== '' ? "'".$db->escape($ln['label'])."'," : "NULL,");
                    $sql .= "'".$db->escape($ln['label'])."',";
                    $sql .= ((float) $ln['debit']).",";
                    $sql .= ((float) $ln['credit']).",";
                    $sql .= ((float) $montant).",";
                    $sql .= "'".$sens."',";
                    $sql .= ((int) $user->id).",";
                    $sql .= "'".$nowSql."',";
                    $sql .= ((int) $conf->entity);
                    $sql .= ")";

                    if (!$db->query($sql)) {
                        $error++;
                        dol_syslog(__METHOD__.' '.$db->lasterror(), LOG_ERR);
                        break;
                    }
                }

                if (!$error) {
                    $db->commit();
                    setEventMessages('Lot d\'écritures enregistré ('.count($lines).' ligne(s), '.price($totalDebit).' '.$langs->getCurrencySymbol($conf->currency).').', null, 'mesgs');
                    header('Location: '.$_SERVER['PHP_SELF']);
                    exit;
                } else {
                    $db->rollback();
                    setEventMessages($langs->trans('Error').' : '.$db->lasterror(), null, 'errors');
                }
            }
        }
    }
}

/*
 * View
 */
$form = new Form($db);
$formaccounting = new FormAccounting($db);
$title = 'Saisie en masse';

$accountSelectHtml = '';
$tmpAccountSelect = $formaccounting->select_account('', 'kmTplAccount', 1, array(), 1, 1, 'km-cell km-select');
if (is_string($tmpAccountSelect)) {
    $accountSelectHtml = preg_replace('/\s*<script\b[^>]*>[\s\S]*?<\/script>/i', '', $tmpAccountSelect);
}

$auxSelectHtml = '';
$tmpAuxSelect = $formaccounting->select_auxaccount('', 'kmTplAux', 1, 'km-cell km-select', 'odkm');
if (is_string($tmpAuxSelect)) {
    $auxSelectHtml = preg_replace('/\s*<script\b[^>]*>[\s\S]*?<\/script>/i', '', $tmpAuxSelect);
}

$journalSelectHtml = '<select name="journal_code[]" class="km-cell km-journal-select">';
foreach ($journals as $j) {
    $sel = ($j['code'] === $defaultJournalCode) ? ' selected' : '';
    $journalSelectHtml .= '<option value="'.dol_escape_htmltag($j['code']).'" title="'.dol_escape_htmltag($j['label']).'"'.$sel.'>'.dol_escape_htmltag($j['code']).'</option>';
}
$journalSelectHtml .= '</select>';

llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-accountancytoolbox page-od-kilometer');

$morehtmlright = '<div class="km-title-actions">';
$morehtmlright .= '<button type="button" id="btnImportFec" class="btn-km btn-import-fec" title="Importer un fichier FEC dans la grille (sans valider le lot)"><span class="fas fa-file-import"></span> Importer FEC</button>';
$morehtmlright .= '<input type="file" id="kmFecFile" accept=".txt,.csv,text/plain" style="display:none;">';
$morehtmlright .= '<button type="submit" form="kmForm" id="btnValidateLot" class="btn-km btn-validate-lot" disabled><span class="fas fa-check"></span> Valider le lot</button>';
$morehtmlright .= '<button type="button" id="btnClearDraft" class="btn-km btn-clear-lot"><span class="fas fa-eraser"></span> Vider</button>';
$morehtmlright .= '<button type="button" id="btnShortcutsKm" class="btn-km btn-clear-lot" title="Afficher les raccourcis clavier (F1)"><span class="fas fa-keyboard"></span> Raccourcis <span class="km-kbd">F1</span></button>';
$morehtmlright .= '<button type="button" id="btnFullscreen" class="btn-km btn-clear-lot" title="Plein écran"><span class="fas fa-expand"></span></button>';
$morehtmlright .= '<div id="kmShortcutsPopover" class="km-shortcuts-popover">';
$morehtmlright .= '<h4>Raccourcis clavier</h4>';
$morehtmlright .= '<div class="km-sc-row"><span>Afficher / masquer cette aide</span><span class="km-kbd">F1</span></div>';
$morehtmlright .= '<div class="km-sc-row"><span>Journal suivant (ligne active)</span><span class="km-kbd">F2</span></div>';
$morehtmlright .= '<div class="km-sc-row"><span>Ajouter une ligne</span><span class="km-kbd">F7</span></div>';
$morehtmlright .= '<div class="km-sc-row"><span>Dupliquer la ligne</span><span class="km-kbd">Ctrl+D</span></div>';
$morehtmlright .= '<div class="km-sc-row"><span>Supprimer la ligne</span><span class="km-kbd">Ctrl+Suppr</span></div>';
$morehtmlright .= '<div class="km-sc-row"><span>Ligne suivante</span><span class="km-kbd">Entrée</span></div>';
$morehtmlright .= '<div class="km-sc-row"><span>Valider le lot</span><span class="km-kbd">Ctrl+S</span></div>';
$morehtmlright .= '<div class="km-sc-row"><span>Quitter la cellule</span><span class="km-kbd">Échap</span></div>';
$morehtmlright .= '</div></div>';

print load_fiche_titre($title, $morehtmlright, 'title_accountancy');
?>
    <style>
        body.page-od-kilometer,
        body.page-od-kilometer #id-right {
            background-color: var(--colorbackbody, #f4f5f7);
        }
        .km-title-actions {
            display: inline-flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
            position: relative;
            font-weight: normal;
        }
        #kmWrapper {
            background: #ffffff;
            border: 1px solid #d8dce3;
            border-radius: 4px;
            overflow: visible;
            position: relative;
        }
        #kmWrapper:fullscreen, #kmWrapper:-webkit-full-screen {
            width: 100%; height: 100%; overflow: auto; border-radius: 0; padding: 18px; box-sizing: border-box;
            background: #f4f5f7;
        }

        .km-shortcuts-popover {
            display: none; position: absolute; right: 0; top: calc(100% + 8px); z-index: 30;
            width: 310px; background: #ffffff; border: 1px solid #d8dce3; border-radius: 8px;
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.12); padding: 14px 16px; text-align: left;
        }
        .km-shortcuts-popover.open { display: block; }
        .km-shortcuts-popover h4 { margin: 0 0 10px; font-size: .9em; font-weight: 700; color: #0f172a; }
        .km-sc-row { display: flex; justify-content: space-between; align-items: center; padding: 6px 0; font-size: .84em; color: #475569; border-bottom: 1px solid #f1f5f9; }
        .km-sc-row:last-child { border-bottom: 0; }
        .km-kbd {
            display: inline-block; padding: 2px 6px; border: 1px solid #e2e8f0;
            border-radius: 4px; background: #f1f5f9; font-family: inherit; font-size: .82em; font-weight: 600; color: #475569;
        }

        .km-meta {
            display: flex; gap: 18px; align-items: flex-end; flex-wrap: wrap;
            padding: 12px 18px;
            background: #f8fafb;
            border-bottom: 1px solid #e2e8f0;
        }
        .km-field { display: flex; flex-direction: column; gap: 4px; }
        .km-field label { font-size: .76em; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #64748b; }
        .km-field input {
            padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 6px;
            background: #ffffff; color: #0f172a; font-size: .9em; transition: border-color .15s ease;
        }
        .km-field input:focus {
            outline: none; border-color: #002D5D;
            box-shadow: 0 0 0 2px rgba(0, 45, 93, 0.14);
        }
        .km-meta-hint {
            margin-left: auto; font-size: .82em; color: #475569;
            background: #ffffff; border: 1px solid #e2e8f0; padding: 6px 12px; border-radius: 6px;
        }

        .km-grid-wrap { min-height: 320px; max-height: 60vh; overflow: auto; background: #ffffff; }
        .km-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .km-table th {
            position: sticky; top: 0; z-index: 2;
            background: #f8fafb; color: #475569;
            border-bottom: 1px solid #d8dce3; border-right: 1px solid #f1f5f9;
            padding: 9px 10px; text-align: left; font-size: .76em; font-weight: 700;
            text-transform: uppercase; letter-spacing: .04em;
        }
        .km-table th.num, .km-table td.num { text-align: right; }
        .km-table tbody tr { transition: background .12s ease; }
        .km-table tbody tr:hover { background: #f8fafb; }
        .km-table td {
            border-bottom: 1px solid #f1f5f9; border-right: 1px solid #f8fafc;
            padding: 0; height: 38px; vertical-align: middle;
        }
        .km-rownum { text-align: center; font-size: .8em; color: #94a3b8; font-weight: 600; user-select: none; }
        .km-journal-select { font-weight: 700; color: #002D5D; text-align: center; cursor: pointer; }
        .km-row-del {
            background: transparent; border: 0; color: #94a3b8; cursor: pointer;
            width: 100%; height: 100%; display: flex; align-items: center; justify-content: center;
            transition: color .15s ease;
        }
        .km-row-del:hover { color: #dc2626; background: #fef2f2; }
        .km-cell {
            width: 100%; height: 100%; min-height: 38px; border: 0; background: transparent;
            padding: 7px 10px; font-size: .9em; color: #0f172a; box-sizing: border-box; outline: none;
        }
        .km-cell.num { text-align: right; font-variant-numeric: tabular-nums; font-weight: 500; }
        .km-cell:focus { box-shadow: inset 0 0 0 2px #002D5D; background: #ffffff; }
        .km-aux-locked { background: #eef2f7 !important; color: #94a3b8 !important; cursor: not-allowed; opacity: .75; }
        .km-table tfoot td {
            position: sticky; bottom: 0; z-index: 2;
            background: #ffffff; border-top: 2px solid #002D5D; border-bottom: 0;
            padding: 9px 10px; font-size: .84em; font-weight: 600; color: #475569;
        }
        .km-foot-left { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; }
        .km-foot-info { color: #4CAF50; font-weight: 700; white-space: nowrap; }
        .km-foot-info strong { font-variant-numeric: tabular-nums; font-size: 1.05em; }
        .km-foot-total { text-align: right; color: #002D5D; }
        .km-foot-total strong { font-variant-numeric: tabular-nums; font-size: 1.1em; margin-left: 6px; }

        .km-add-bar {
            padding: 10px 18px; background: #ffffff; border-top: 1px solid #f1f5f9;
            display: flex; justify-content: flex-start;
        }
        .btn-add-row {
            padding: 6px 12px; border-radius: 6px; border: 1px dashed #cbd5e1;
            background: #ffffff; color: #334155; font-size: .85em; font-weight: 600;
            cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: all .15s ease;
        }
        .btn-add-row:hover { border-color: #002D5D; color: #002D5D; background: #f2f6fb; }

        .km-summary {
            display: flex; justify-content: space-between; align-items: center; gap: 14px;
            padding: 12px 18px; border-top: 1px solid #d8dce3; background: #f8fafb;
            flex-wrap: wrap;
        }
        .km-status-pill {
            display: inline-flex; align-items: center; gap: 7px;
            padding: 5px 14px; border-radius: 999px; font-size: .85em; font-weight: 600;
        }
        .km-status-pill.is-error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .km-status-pill.is-ok { background: #ffffff; color: #4CAF50; border: 1px solid #4CAF50; }

        .btn-km {
            padding: 6px 12px; border-radius: 6px; font-weight: 600; font-size: .85em;
            cursor: pointer; display: inline-flex; align-items: center; gap: 7px; transition: all .15s ease;
        }
        .btn-validate-lot { border: 1px solid #002D5D; background: #002D5D; color: #ffffff; }
        .btn-validate-lot:hover:not(:disabled) { background: #0a4a94; border-color: #0a4a94; }
        .btn-validate-lot:disabled { opacity: .45; cursor: not-allowed; }
        .btn-clear-lot { border: 1px solid #cbd5e1; background: #ffffff; color: #1e293b; }
        .btn-clear-lot:hover, .btn-clear-lot.active { background: #f8fafc; border-color: #94a3b8; }
        .btn-import-fec { border: 1px solid #FF6B35; background: #FF6B35; color: #ffffff; }
        .btn-import-fec:hover { background: #e4561f; border-color: #e4561f; }

        .km-fec-overlay { display: none; position: fixed; inset: 0; z-index: 5000; background: rgba(2, 13, 26, 0.55); align-items: center; justify-content: center; }
        .km-fec-overlay.open { display: flex; }
        .km-fec-progress {
            background: #ffffff; border-radius: 10px; box-shadow: 0 12px 30px rgba(0, 45, 93, 0.25);
            padding: 24px 34px; min-width: 340px; text-align: center;
        }
        .km-fec-progress-title { font-size: .95em; font-weight: 700; color: #002D5D; margin-bottom: 14px; }
        .km-fec-progress-title .fas { color: #FF6B35; margin-right: 6px; }
        .km-fec-bar { width: 100%; height: 10px; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
        .km-fec-bar-fill { height: 100%; width: 0; background: #FF6B35; border-radius: 999px; transition: width .1s linear; }
        .km-fec-percent { margin-top: 10px; font-size: 1.1em; font-weight: 700; color: #002D5D; font-variant-numeric: tabular-nums; }
    </style>

    <div id="kmWrapper">
        <form id="kmForm" method="POST" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>">
            <input type="hidden" name="token" value="<?php echo newToken(); ?>">
            <input type="hidden" name="action" value="save_batch">

            <div class="km-meta">
                <div class="km-field">
                    <label for="piece_date">Date de pièce</label>
                    <input type="date" name="piece_date" id="piece_date" value="<?php echo dol_print_date(dol_now(), '%Y-%m-%d'); ?>">
                </div>
                <div class="km-field">
                    <label for="piece_ref">N° / Référence pièce</label>
                    <input type="text" name="piece_ref" id="piece_ref" placeholder="Ex. OD-2026-11">
                </div>
                <div class="km-meta-hint">
                    <span class="fas fa-info-circle" style="color:#002D5D;margin-right:4px;"></span>
                    Le journal est modifiable directement sur chaque ligne (<span class="km-kbd">F2</span> pour basculer)
                </div>
            </div>

            <div class="km-grid-wrap">
                <table class="km-table" id="kmTable">
                    <thead>
                    <tr>
                        <th style="width:4%;text-align:center;">#</th>
                        <th style="width:9%">Journal</th>
                        <th style="width:17%">Compte</th>
                        <th style="width:15%">Auxiliaire</th>
                        <th style="width:27%">Libellé</th>
                        <th class="num" style="width:12%">Débit</th>
                        <th class="num" style="width:12%">Crédit</th>
                        <th style="width:4%"></th>
                    </tr>
                    </thead>
                    <tbody id="kmTbody"></tbody>
                    <tfoot>
                    <tr>
                        <td colspan="5" class="km-foot-left">
                            <span class="km-foot-info"><span class="fas fa-list-ol"></span> Nb lignes : <strong id="kmLineCount">0</strong></span>
                            <span class="km-foot-info"><span class="fas fa-balance-scale"></span> Écart : <strong id="kmDiff">0,00</strong></span>
                        </td>
                        <td class="km-foot-total">Total débit<strong id="kmSumDebit">0,00</strong></td>
                        <td class="km-foot-total">Total crédit<strong id="kmSumCredit">0,00</strong></td>
                        <td></td>
                    </tr>
                    </tfoot>
                </table>

                <template id="kmTplJournal"><?php echo $journalSelectHtml; ?></template>
                <template id="kmTplAccount"><?php echo $accountSelectHtml; ?></template>
                <template id="kmTplAux"><?php echo $auxSelectHtml; ?></template>
            </div>

            <div class="km-add-bar">
                <button type="button" id="btnAddRow" class="btn-add-row">
                    <span class="fas fa-plus"></span> Ajouter une ligne <span class="km-kbd">F7</span>
                </button>
            </div>

            <div class="km-summary">
                <div id="kmStatusPill" class="km-status-pill is-error">
                    <span class="fas fa-exclamation-circle" id="kmStatusIcon"></span>
                    <span id="kmStatusText">Validation impossible : le lot n'a aucun montant</span>
                </div>
            </div>
        </form>
    </div>

    <div id="kmFecOverlay" class="km-fec-overlay">
        <div class="km-fec-progress">
            <div class="km-fec-progress-title"><span class="fas fa-file-import"></span> Import du FEC en cours…</div>
            <div class="km-fec-bar"><div id="kmFecBarFill" class="km-fec-bar-fill"></div></div>
            <div id="kmFecPercent" class="km-fec-percent">0 %</div>
        </div>
    </div>

    <script>
        (function() {
            var tbody = document.getElementById('kmTbody');
            var btnValidate = document.getElementById('btnValidateLot');
            var btnClear = document.getElementById('btnClearDraft');
            var btnAddRow = document.getElementById('btnAddRow');
            var btnFullscreen = document.getElementById('btnFullscreen');
            var btnShortcuts = document.getElementById('btnShortcutsKm');
            var btnImportFec = document.getElementById('btnImportFec');
            var fecFileInput = document.getElementById('kmFecFile');
            var popoverShortcuts = document.getElementById('kmShortcutsPopover');
            var wrapper = document.getElementById('kmWrapper');
            var tplJournal = document.getElementById('kmTplJournal');
            var tplAccount = document.getElementById('kmTplAccount');
            var tplAux = document.getElementById('kmTplAux');
            var defaultJournal = <?php echo json_encode($defaultJournalCode); ?>;
            var centralizedAccounts = <?php echo json_encode(empty($centralizedAccounts) ? new stdClass() : $centralizedAccounts); ?>;
            var fecOverlay = document.getElementById('kmFecOverlay');
            var fecBarFill = document.getElementById('kmFecBarFill');
            var fecPercentEl = document.getElementById('kmFecPercent');

            function buildField(colIdx, c) {
                var tpl = colIdx === 0 ? tplJournal : (colIdx === 1 ? tplAccount : (colIdx === 2 ? tplAux : null));
                var field = null;
                if (tpl && tpl.content && tpl.content.firstElementChild) {
                    field = tpl.content.firstElementChild.cloneNode(true);
                    field.removeAttribute('id');
                }
                if (!field) {
                    field = document.createElement('input');
                    field.type = 'text';
                    field.placeholder = c.ph;
                }
                field.name = c.name;
                field.className = c.cls;
                field.dataset.col = colIdx;
                if (field.tagName === 'SELECT') {
                    if (colIdx === 0) {
                        field.value = c.val || defaultJournal;
                    } else {
                        field.value = (c.val !== undefined && c.val !== '' && c.val !== null) ? c.val : '-1';
                    }
                    if (field.selectedIndex < 0) field.selectedIndex = 0;
                } else {
                    field.value = c.val || '';
                }
                field.addEventListener('input', recompute);
                field.addEventListener('change', recompute);
                field.addEventListener('keydown', onCellKeydown);
                if (colIdx === 1) {
                    field.addEventListener('change', function() {
                        var tr = field.closest('tr');
                        if (tr) updateAuxState(tr);
                    });
                }
                return field;
            }

            function getLastRowDefaults(rows) {
                if (!rows.length) return { journal: defaultJournal, label: '' };
                var fields = rows[rows.length - 1].querySelectorAll('input, select');
                return {
                    journal: fields[0] ? fields[0].value : defaultJournal,
                    label: fields[3] ? fields[3].value : ''
                };
            }

            function parseAmt(val) {
                if (!val) return 0;
                var n = parseFloat(String(val).replace(/\s+/g, '').replace(',', '.'));
                return isNaN(n) ? 0 : n;
            }

            function fmtFr(n) {
                return n.toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function refreshRowNumbers() {
                getRows().forEach(function(tr, idx) {
                    var numCell = tr.querySelector('.km-rownum');
                    if (numCell) numCell.textContent = idx + 1;
                });
            }

            function createRow(values) {
                values = values || { journal: defaultJournal, account: '', subaccount: '', label: '', debit: '', credit: '' };
                var tr = document.createElement('tr');

                var tdNum = document.createElement('td');
                tdNum.className = 'km-rownum';
                tr.appendChild(tdNum);

                var cols = [
                    { name: 'journal_code[]', cls: 'km-cell km-journal-select', val: values.journal || defaultJournal, ph: 'OD' },
                    { name: 'account[]', cls: 'km-cell', val: values.account, ph: '401 / 606...' },
                    { name: 'subaccount[]', cls: 'km-cell', val: values.subaccount, ph: '' },
                    { name: 'label[]', cls: 'km-cell', val: values.label, ph: 'Libellé de la ligne' },
                    { name: 'debit[]', cls: 'km-cell num', val: values.debit, ph: '0,00' },
                    { name: 'credit[]', cls: 'km-cell num', val: values.credit, ph: '0,00' }
                ];
                cols.forEach(function(c, colIdx) {
                    var td = document.createElement('td');
                    if (c.cls.indexOf('num') !== -1) td.className = 'num';
                    td.appendChild(buildField(colIdx, c));
                    tr.appendChild(td);
                });

                var tdDel = document.createElement('td');
                var btnDel = document.createElement('button');
                btnDel.type = 'button';
                btnDel.className = 'km-row-del';
                btnDel.title = 'Supprimer la ligne';
                btnDel.innerHTML = '<span class="fas fa-times"></span>';
                btnDel.addEventListener('click', function() {
                    var rows = getRows();
                    if (rows.length > 1) {
                        tr.remove();
                    } else {
                        var fields = tr.querySelectorAll('input, select');
                        fields.forEach(function(i, idx) {
                            if (idx === 0) i.value = defaultJournal;
                            else i.value = (i.tagName === 'SELECT' ? '-1' : '');
                        });
                    }
                    refreshRowNumbers();
                    recompute();
                });
                tdDel.appendChild(btnDel);
                tr.appendChild(tdDel);

                tbody.appendChild(tr);
                refreshRowNumbers();
                updateAuxState(tr);
                recompute();
                return tr;
            }

            function updateAuxState(tr) {
                var fields = tr.querySelectorAll('input, select');
                var accField = fields[1], auxField = fields[2];
                if (!accField || !auxField) return;
                var acc = (accField.value === '-1' || accField.value === null) ? '' : String(accField.value).trim();
                var isCentralized = !!centralizedAccounts[acc];
                auxField.disabled = !isCentralized;
                if (!isCentralized) {
                    auxField.value = (auxField.tagName === 'SELECT') ? '-1' : '';
                    auxField.classList.add('km-aux-locked');
                    auxField.title = 'Compte auxiliaire réservé aux comptes centralisateurs';
                } else {
                    auxField.classList.remove('km-aux-locked');
                    auxField.title = '';
                }
            }

            function getRows() {
                return Array.prototype.slice.call(tbody.querySelectorAll('tr'));
            }

            function recompute() {
                var rows = getRows();
                var sumD = 0, sumC = 0, activeLines = 0;

                rows.forEach(function(tr) {
                    var inputs = tr.querySelectorAll('input, select');
                    var acc = (inputs[1].value === '-1') ? '' : inputs[1].value.trim();
                    var d = parseAmt(inputs[4].value);
                    var c = parseAmt(inputs[5].value);
                    sumD += d;
                    sumC += c;
                    if (acc !== '' || d !== 0 || c !== 0) activeLines++;
                });

                var diff = Math.round((sumD - sumC) * 100) / 100;
                if (!diff) diff = 0;
                var hasAmount = (Math.abs(sumD) > 0.001 || Math.abs(sumC) > 0.001);
                var isBalanced = hasAmount && Math.abs(diff) < 0.01;

                document.getElementById('kmLineCount').textContent = activeLines;
                document.getElementById('kmSumDebit').textContent = fmtFr(sumD);
                document.getElementById('kmSumCredit').textContent = fmtFr(sumC);
                document.getElementById('kmDiff').textContent = fmtFr(diff);

                var diffColor = isBalanced ? '#4CAF50' : '#dc2626';
                document.getElementById('kmDiff').style.color = diffColor;

                var statusPill = document.getElementById('kmStatusPill');
                var statusIcon = document.getElementById('kmStatusIcon');
                var statusEl = document.getElementById('kmStatusText');

                if (!hasAmount) {
                    statusEl.textContent = "Validation impossible : le lot n'a aucun montant";
                    statusPill.className = 'km-status-pill is-error';
                    statusIcon.className = 'fas fa-exclamation-circle';
                } else if (!isBalanced) {
                    statusEl.textContent = "Validation impossible : le lot n'est pas équilibré";
                    statusPill.className = 'km-status-pill is-error';
                    statusIcon.className = 'fas fa-exclamation-triangle';
                } else {
                    statusEl.textContent = "Lot équilibré, prêt à être validé";
                    statusPill.className = 'km-status-pill is-ok';
                    statusIcon.className = 'fas fa-check-circle';
                }
                btnValidate.disabled = !isBalanced;
            }

            function focusCell(rowIdx, colIdx) {
                var rows = getRows();
                if (!rows[rowIdx]) return;
                var inputs = rows[rowIdx].querySelectorAll('input, select');
                var target = inputs[Math.max(0, Math.min(inputs.length - 1, colIdx))];
                if (target) target.focus();
            }

            function onCellKeydown(e) {
                var inp = e.target;
                var tr = inp.closest('tr');
                var rows = getRows();
                var rowIdx = rows.indexOf(tr);
                var colIdx = parseInt(inp.dataset.col, 10);

                if (e.key === 'F2') {
                    e.preventDefault();
                    var jSel = tr.querySelector('.km-journal-select');
                    if (jSel && jSel.options.length > 0) {
                        jSel.selectedIndex = (jSel.selectedIndex + 1) % jSel.options.length;
                    }
                } else if (e.key === 'F7') {
                    e.preventDefault();
                    var defs = getLastRowDefaults(rows);
                    createRow({ journal: defs.journal, label: defs.label });
                    focusCell(rows.length, 1);
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    if (rowIdx === rows.length - 1) {
                        var defsEnt = getLastRowDefaults(rows);
                        createRow({ journal: defsEnt.journal, label: defsEnt.label });
                    }
                    focusCell(rowIdx + 1, 1);
                } else if (e.ctrlKey && (e.key === 'd' || e.key === 'D')) {
                    e.preventDefault();
                    var srcIdx = rowIdx > 0 ? rowIdx - 1 : rowIdx;
                    var srcInputs = rows[srcIdx].querySelectorAll('input, select');
                    var vals = {
                        journal: srcInputs[0].value,
                        account: srcInputs[1].value,
                        subaccount: srcInputs[2].value,
                        label: srcInputs[3].value,
                        debit: srcInputs[4].value,
                        credit: srcInputs[5].value
                    };
                    createRow(vals);
                    focusCell(getRows().length - 1, colIdx);
                } else if (e.ctrlKey && (e.key === 'Delete' || e.key === 'Backspace')) {
                    e.preventDefault();
                    if (rows.length > 1) {
                        tr.remove();
                        refreshRowNumbers();
                        recompute();
                        focusCell(Math.max(0, rowIdx - 1), colIdx);
                    } else {
                        tr.querySelectorAll('input, select').forEach(function(i, idx) {
                            if (idx === 0) i.value = defaultJournal;
                            else i.value = (i.tagName === 'SELECT' ? '-1' : '');
                        });
                        recompute();
                    }
                } else if (e.key === 'Escape') {
                    inp.blur();
                }
            }

            function setFieldOrText(field, val) {
                if (!field || val === '' || val === null) return;
                if (field.tagName !== 'SELECT') { field.value = val; return; }
                for (var oi = 0; oi < field.options.length; oi++) {
                    if (field.options[oi].value === val) { field.selectedIndex = oi; return; }
                }
                if (field.classList.contains('km-journal-select')) return;
                var input = document.createElement('input');
                input.type = 'text';
                input.name = field.name;
                input.className = field.className;
                input.dataset.col = field.dataset.col;
                input.value = val;
                input.addEventListener('input', recompute);
                input.addEventListener('change', recompute);
                input.addEventListener('keydown', onCellKeydown);
                if (field.name === 'account[]') {
                    input.addEventListener('change', function() {
                        var tr = input.closest('tr');
                        if (tr) updateAuxState(tr);
                    });
                }
                field.parentNode.replaceChild(input, field);
            }

            function importFecText(text) {
                var lines = text.split(/\r?\n/).filter(function(l) { return l.trim() !== ''; });
                if (!lines.length) { alert('Fichier FEC vide ou illisible.'); return; }

                var sep = (lines[0].split('\t').length >= lines[0].split(';').length) ? '\t' : ';';
                var header = lines[0].split(sep).map(function(h) { return h.trim().toLowerCase(); });
                var knownCols = ['journalcode', 'ecrituredate', 'comptenum', 'compauxnum', 'ecriturelib', 'debit', 'credit'];
                var map = {};
                knownCols.forEach(function(c) { map[c] = header.indexOf(c); });
                var startIdx = 1;
                if (map['comptenum'] < 0) {
                    map = { journalcode: 0, ecrituredate: 3, comptenum: 4, compauxnum: 6, ecriturelib: 10, debit: 11, credit: 12 };
                    startIdx = 0;
                }

                var existingRows = getRows();
                var gridHasData = existingRows.some(function(tr) {
                    var f = tr.querySelectorAll('input, select');
                    return (f[1] && f[1].value !== '' && f[1].value !== '-1') || parseAmt(f[4].value) !== 0 || parseAmt(f[5].value) !== 0;
                });
                if (gridHasData && !confirm('La grille contient déjà des lignes.\nOK = remplacer par le contenu du FEC, Annuler = ajouter à la suite.')) {
                    // append below
                } else if (gridHasData) {
                    tbody.innerHTML = '';
                }

                var count = 0;
                var li = startIdx;
                var total = Math.max(1, lines.length - startIdx);

                function closeFecOverlay() {
                    fecBarFill.style.width = '0';
                    fecPercentEl.textContent = '0 %';
                    fecOverlay.classList.remove('open');
                }

                function step() {
                    var t0 = (typeof performance !== 'undefined' && performance.now) ? performance.now() : Date.now();
                    while (li < lines.length) {
                        var cols = lines[li].split(sep);
                        var getCol = function(idx) { return (idx >= 0 && idx < cols.length) ? cols[idx].trim() : ''; };
                        var deb = parseAmt(getCol(map.debit));
                        var crd = parseAmt(getCol(map.credit));
                        var acc = getCol(map.comptenum);
                        li++;
                        if (acc === '' && deb === 0 && crd === 0) continue;

                        var tr = createRow({
                            journal: defaultJournal,
                            account: '',
                            subaccount: '',
                            label: getCol(map.ecriturelib),
                            debit: deb !== 0 ? deb.toFixed(2) : '',
                            credit: crd !== 0 ? crd.toFixed(2) : ''
                        });
                        var fields = tr.querySelectorAll('input, select');
                        setFieldOrText(fields[0], getCol(map.journalcode));
                        setFieldOrText(fields[1], acc);
                        setFieldOrText(fields[2], getCol(map.compauxnum));
                        updateAuxState(tr);
                        count++;

                        var now = (typeof performance !== 'undefined' && performance.now) ? performance.now() : Date.now();
                        if (now - t0 > 30) break;
                    }
                    var pct = Math.min(100, Math.round((li - startIdx) / total * 100));
                    fecBarFill.style.width = pct + '%';
                    fecPercentEl.textContent = pct + ' %';
                    if (li < lines.length) {
                        setTimeout(step, 0);
                    } else {
                        closeFecOverlay();
                        if (count === 0) { alert('Aucune ligne exploitable trouvée dans le fichier FEC.'); }
                        recompute();
                    }
                }

                fecBarFill.style.width = '0';
                fecPercentEl.textContent = '0 %';
                fecOverlay.classList.add('open');
                setTimeout(step, 0);
            }

            if (btnImportFec && fecFileInput) {
                btnImportFec.addEventListener('click', function() { fecFileInput.click(); });
                fecFileInput.addEventListener('change', function() {
                    var file = fecFileInput.files && fecFileInput.files[0];
                    fecFileInput.value = '';
                    if (!file) return;
                    var reader = new FileReader();
                    reader.onload = function(e) { importFecText(String(e.target.result)); };
                    reader.onerror = function() { alert('Impossible de lire le fichier.'); };
                    reader.readAsText(file, 'UTF-8');
                });
            }

            function toggleShortcuts() {
                if (!popoverShortcuts) return;
                var open = popoverShortcuts.classList.toggle('open');
                if (btnShortcuts) btnShortcuts.classList.toggle('active', open);
            }

            if (btnShortcuts) {
                btnShortcuts.addEventListener('click', function(e) {
                    e.stopPropagation();
                    toggleShortcuts();
                });
            }
            document.addEventListener('click', function(e) {
                if (popoverShortcuts && popoverShortcuts.classList.contains('open')) {
                    if (!popoverShortcuts.contains(e.target) && e.target !== btnShortcuts) {
                        popoverShortcuts.classList.remove('open');
                        if (btnShortcuts) btnShortcuts.classList.remove('active');
                    }
                }
            });

            document.addEventListener('keydown', function(e) {
                if (e.key === 'F1') {
                    e.preventDefault();
                    toggleShortcuts();
                } else if (e.ctrlKey && (e.key === 's' || e.key === 'S')) {
                    e.preventDefault();
                    if (!btnValidate.disabled) {
                        document.getElementById('kmForm').submit();
                    }
                }
            });

            btnAddRow.addEventListener('click', function() {
                var rows = getRows();
                var defs = getLastRowDefaults(rows);
                createRow({ journal: defs.journal, label: defs.label });
                focusCell(rows.length, 1);
            });

            btnClear.addEventListener('click', function() {
                tbody.innerHTML = '';
                createRow();
                createRow();
                focusCell(0, 1);
            });

            btnFullscreen.addEventListener('click', function() {
                if (!document.fullscreenElement) {
                    if (wrapper.requestFullscreen) wrapper.requestFullscreen();
                } else {
                    if (document.exitFullscreen) document.exitFullscreen();
                }
            });

            createRow();
            createRow();
            focusCell(0, 1);
        })();
    </script>
<?php
if (function_exists('accountancytoolboxPrepareHead')) {
    print dol_get_fiche_end();
}
llxFooter();
$db->close();