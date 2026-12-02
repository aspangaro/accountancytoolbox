<?php
/* Copyright (C) 2026 Alexandre Spangaro <alexandre@inovea-conseil.com>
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
 * \file    accountancytoolbox/class/actions_accountancytoolbox.class.php
 * \ingroup accountancytoolbox
 * \brief   Hook overload
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/bookkeeping.class.php';
require_once DOL_DOCUMENT_ROOT.'/accountancy/class/lettering.class.php';

/**
 * Class ActionsAccountancyToolbox
 */
class ActionsAccountancyToolbox extends CommonHookActions
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var array Errors
	 */
	public $errors = array();

	/**
	 * @var array Hook results. Propagated to $hookmanager->resArray for later reuse
	 */
	public $results = array();

	/**
	 * @var string String displayed by executeHook() immediately after return
	 */
	public $resprints;

	/**
	 * @var int		Priority of hook (50 is used if value is not defined)
	 */
	public $priority;

	/**
	 * @var string String with name of icon for suspect. Must be a 'fa-xxx' fontawesome code (or 'fa-xxx_fa_color_size') or 'suspect@suspect' if picto is file 'img/object_suspect.png'.
	 */
	public $picto = 'fa-bullhorn';

	/**
	 * Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Retourne le numéro de version majeure de Dolibarr.
	 *
	 * @return int
	 */
	protected function getDolibarrMajorVersion()
	{
		if (!defined('DOL_VERSION')) {
			return 0;
		}
		return (int) DOL_VERSION;
	}

	/**
	 * Indique si Dolibarr est en version 25 ou supérieure.
	 *
	 * @return bool
	 */
	protected function isDolibarr25OrNewer()
	{
		return $this->getDolibarrMajorVersion() >= 25;
	}

	/**
	 * Hook formDolBanner
	 *
	 * @param array $parameters Hook parameters
	 * @param CommonObject $object Object
	 * @param string $action Action
	 * @return int <0 if KO, >=0 if OK
	 */
	public function formDolBanner($parameters, &$object, &$action)
	{
		dol_syslog("DEBUG formDolBanner called for element=".$object->element, LOG_ERR);
		if ($object->element == 'capitalshareholder') {
			// Exemple: ajouter un lien vers le tiers ou contact source dans le morehtmlref
			if (!empty($object->fk_soc)) {
				$soc = new Societe($this->db);
				$soc->fetch($object->fk_soc);
				$this->resPrint .= '<div class="refidno">'.$soc->getNomUrl(1).'</div>';
			} elseif (!empty($object->fk_socpeople)) {
				$contact = new Contact($this->db);
				$contact->fetch($object->fk_socpeople);
				$this->resPrint .= '<div class="refidno">'.$contact->getNomUrl(1).'</div>';
			}
		}
		$bannerAddress = $object->getBannerAddress('capitalshareholder', $object);
		if ($bannerAddress) {
			$this->resPrint .= '<div class="refidno refaddress">'.$bannerAddress.'</div>';
		}
		return 0;
	}

	/**
	 * Hook executed before HTML output (context "doActions").
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadata
	 * @param	CommonObject		$object			Current object
	 * @param	string				$action			Current action code
	 * @param	HookManager			$hookmanager	Hook manager instance
	 * @return	int									0 to continue, <0 on error
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs, $user;

		$contexts = explode(':', $parameters['context'] ?? '');
		$isLedgerContext = in_array('bookkeepingbyaccountlist', $contexts) || in_array('bookkeepingbysubaccountlist', $contexts);
		$isSub = in_array('bookkeepingbysubaccountlist', $contexts) || GETPOST('type', 'alpha') === 'sub';

		// Bypass des confirmations d'actions en masse (délettrage et suppression d'écritures)
		$massaction = GETPOST('massaction', 'aZ09');
		$bypassActions = array(
			'preunletteringmanual',
			'preunletteringauto',
			'pregeneralunmatchingmanual',
			'predeletebookkeepingwriting',
		);

		if ($isLedgerContext && in_array($massaction, $bypassActions, true)) {
			$langs->loadLangs(array('accountancy'));

			$token = GETPOST('token', 'alphanohtml');
			if (empty($token) || (!hash_equals(newToken(), $token) && !hash_equals(currentToken(), $token))) {
				setEventMessages('SecurityTokenHasExpiredSoActionHasBeenCanceledPleaseRetry', null, 'errors');
				return 0;
			}

			$toselect = GETPOST('toselect', 'array:int');
			if (empty($toselect)) {
				setEventMessages($langs->trans('NoRecordSelected'), null, 'warnings');
				return 0;
			}

			$redirectUrl = $this->buildLedgerRedirectUrl($isSub);

			if ($massaction === 'preunletteringmanual' || $massaction === 'preunletteringauto') {
				if (!$isSub || !getDolGlobalInt('ACCOUNTING_ENABLE_LETTERING') || !$user->hasRight('accounting', 'mouvements', 'creer')) {
					accessforbidden();
				}

				$lettering = new Lettering($this->db);
				if ($massaction === 'preunletteringmanual') {
					$res = $lettering->deleteLettering($toselect);
				} else {
					$res = $lettering->bookkeepingLetteringAll($toselect, true);
				}

				if ($res < 0) {
					setEventMessages('', $lettering->errors, 'errors');
					return 0;
				}

				$nb = ($massaction === 'preunletteringauto') ? max(0, (int) $res) : (int) $res;
				setEventMessages($langs->trans($nb == 0 ? 'AccountancyNoUnmatchingModified' : ($nb == 1 ? 'AccountancyOneUnmatchingModifiedSuccessfully' : 'AccountancyUnmatchingModifiedSuccessfully'), $nb), array(), 'mesgs');
				header('Location: '.$redirectUrl);
				exit;
			}

			if ($massaction === 'pregeneralunmatchingmanual') {
				if (!getDolGlobalInt('ACCOUNTING_ENABLE_LETTERING') || !$user->hasRight('accounting', 'mouvements', 'supprimer')) {
					accessforbidden();
				}

				$lettering = new Lettering($this->db);
				$res = $lettering->deleteGeneralMatching($toselect);
				if ($res < 0) {
					setEventMessages('', $lettering->errors, 'errors');
					return 0;
				}

				setEventMessages($langs->trans($res == 0 ? 'AccountancyNoUnmatchingModified' : 'AccountancyOneUnmatchingModifiedSuccessfully'), array(), 'mesgs');
				header('Location: '.$redirectUrl);
				exit;
			}

			if ($massaction === 'predeletebookkeepingwriting') {
				if (!$user->hasRight('accounting', 'mouvements', 'supprimer')) {
					accessforbidden();
				}

				$error = 0;
				$this->db->begin();

				if (getDolGlobalInt('ACCOUNTING_ENABLE_LETTERING')) {
					$lettering = new Lettering($this->db);
					$nbLettering = $lettering->bookkeepingLetteringAll($toselect, true);
					if ($nbLettering < 0) {
						setEventMessages('', $lettering->errors, 'errors');
						$error++;
					}
				}

				$nbok = 0;
				if (!$error) {
					$bk = new BookKeeping($this->db);
					foreach ($toselect as $toselectid) {
						$result = $bk->fetch($toselectid);
						if ($result > 0 && (!isset($bk->date_validation) || $bk->date_validation === '')) {
							$result = $bk->deleteMvtNum($bk->piece_num);
							if ($result > 0) {
								$nbok++;
							} elseif ($result == 0) {
								setEventMessages($langs->trans('ErrorBookkeepingDocDateNotOnActiveFiscalPeriod'), null, 'errors');
								$error++;
								break;
							} else {
								setEventMessages($bk->error, $bk->errors, 'errors');
								$error++;
								break;
							}
						} elseif ($result < 0) {
							setEventMessages($bk->error, $bk->errors, 'errors');
							$error++;
							break;
						} elseif (isset($bk->date_validation) && $bk->date_validation != '') {
							setEventMessages($langs->trans('ValidatedRecordWhereFound'), null, 'errors');
							$error++;
							break;
						}
					}
				}

				if (!$error) {
					$this->db->commit();
					if ($nbok > 1) {
						setEventMessages($langs->trans('RecordsDeleted', $nbok), null, 'mesgs');
					} elseif ($nbok > 0) {
						setEventMessages($langs->trans('RecordDeleted', $nbok), null, 'mesgs');
					} else {
						setEventMessages($langs->trans('NoRecordDeleted'), null, 'mesgs');
					}
					header('Location: '.$redirectUrl);
					exit;
				}

				$this->db->rollback();
				return 0;
			}
		}

		// Traitement de la validation de la modale "Lettrage avec écart"
		if (in_array('bookkeepingbysubaccountlist', $contexts) && GETPOST('atb_confirm_diff', 'alpha') === '1') {
			if (!getDolGlobalInt('ACCOUNTING_ENABLE_LETTERING') || !$user->hasRight('accounting', 'mouvements', 'creer')) {
				accessforbidden();
			}
			$token = GETPOST('token', 'alphanohtml');
			if (empty($token) || (!hash_equals(newToken(), $token) && !hash_equals(currentToken(), $token))) {
				setEventMessages('SecurityTokenHasExpiredSoActionHasBeenCanceledPleaseRetry', null, 'errors');
				return 0;
			}

			$selectedIds = GETPOST('atb_toselect', 'array:int');
			if (empty($selectedIds)) {
				$selectedIds = GETPOST('toselect', 'array:int');
			}
			$diffLabel = GETPOST('atb_od_label', 'restricthtml');

			$pieceNum = $this->applyLetteringWithDiff($user, $selectedIds, $diffLabel);
			if ($pieceNum < 0) {
				setEventMessages($this->error, null, 'errors');
				return 0;
			}

			setEventMessages($langs->trans('ATBLetteringDiffSuccess', $pieceNum), null, 'mesgs');
			$redirectUrl = $_SERVER['PHP_SELF'].'?noreset=1&type=sub';
			if (GETPOSTINT('socid') > 0) {
				$redirectUrl .= '&socid='.GETPOSTINT('socid');
			}
			if (GETPOSTINT('page') > 0) {
				$redirectUrl .= '&page='.GETPOSTINT('page');
			}
			header('Location: '.$redirectUrl);
			exit;
		}

		// Ouverture de la modale d'écart lorsqu'on choisit "letteringwithdiff" dans la liste déroulante
		if (in_array('bookkeepingbysubaccountlist', $contexts)
			&& GETPOST('massaction', 'aZ09') === 'letteringwithdiff'
			&& GETPOST('action', 'aZ09') === 'list'
			&& getDolGlobalInt('ACCOUNTING_ENABLE_LETTERING')
			&& $user->hasRight('accounting', 'mouvements', 'creer')) {
			$toselect = GETPOST('toselect', 'array:int');
			if (empty($toselect)) {
				setEventMessages($langs->trans('NoRecordSelected'), null, 'warnings');
				return 0;
			}
			$preview = $this->inspectSelectionForDiff($toselect);
			if (!$preview['ok']) {
				setEventMessages($preview['error'], null, 'errors');
				return 0;
			}
			$this->results['atb_diff_modal'] = array(
				'toselect' => $toselect,
				'preview'  => $preview,
			);
			return 0;
		}

		if (GETPOSTINT('noredirect')) {
			return 0;
		}

		// Redirection Balance (générale et auxiliaire) avant tout envoi HTML
		if ((in_array('balancelist', $contexts) || in_array('balancesubaccountlist', $contexts))
			&& strpos($_SERVER['PHP_SELF'], '/accountancytoolbox/accountancy/bookkeeping/balance.php') === false) {
			$url = dol_buildpath('/accountancytoolbox/accountancy/bookkeeping/balance.php', 1);
			if (!empty($_SERVER['QUERY_STRING'])) {
				$url .= '?'.$_SERVER['QUERY_STRING'];
			}
			header('Location: '.$url);
			exit;
		}

		return 0;
	}

	/**
	 * Construit l'URL de redirection après exécution directe d'une action en masse.
	 *
	 * @param  bool   $isSub
	 * @return string
	 */
	protected function buildLedgerRedirectUrl($isSub)
	{
		$url = $_SERVER['PHP_SELF'].'?noreset=1';
		if ($isSub) {
			$url .= '&type=sub';
		}
		if (GETPOSTINT('socid') > 0) {
			$url .= '&socid='.GETPOSTINT('socid');
		}
		if (GETPOSTINT('page') > 0) {
			$url .= '&page='.GETPOSTINT('page');
		}
		return $url;
	}

	/**
	 * Hook executed in the HTML <head> of every page (context "addHtmlHeader").
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadata (contains 'context', a colon-separated list of active contexts)
	 * @param	CommonObject		$object			The object being processed (unused here)
	 * @param	string				$action			Current action code (unused here)
	 * @param	HookManager			$hookmanager	Hook manager instance
	 * @return	int									0 to continue standard processing, >0 to replace it, <0 on error
	 */
	public function addHtmlHeader($parameters, &$object, &$action, $hookmanager)
	{
		if (GETPOSTINT('noredirect')) {
			return 0;
		}

		$contexts = explode(':', $parameters['context']);

		// Redirection de l'accueil comptabilité
		if (in_array('accountancyindex', $contexts)) {
			$url = dol_buildpath('/accountancytoolbox/accountancy/index.php', 1);
			$this->resprints = '<script>window.location.replace('.json_encode($url).');</script>'."\n";
			return 0;
		}
		// Redirection de l'administration du plan comptable
		if (in_array('accountancyadminaccount', $contexts)) {
			$url = dol_buildpath('/accountancytoolbox/accountancy/admin/chartofaccount_list.php', 1);
			$this->resprints = '<script>window.location.replace('.json_encode($url).');</script>'."\n";
			return 0;
		}

		return 0;
	}

	/**
	 * Hook executed at the end of the list table (before </table></form>).
	 * Adds a Pennylane-style floating mass-action bar, Fx keyboard shortcuts,
	 * scroll restoration, and the lettering-with-difference modal on auxiliary ledger.
	 *
	 * @param	array<string,mixed>	$parameters		Hook metadata
	 * @param	CommonObject		$object			Current object
	 * @param	string				$action			Current action code
	 * @param	HookManager			$hookmanager	Hook manager instance
	 * @return	int									0 to continue
	 */
	public function printFieldListFooter($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs, $user;

		$langs->loadLangs(array('accountancytoolbox@accountancytoolbox'));
		$diffOptionLabel = html_entity_decode($langs->trans('ATBLetteringDiffActionLabel'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$totalsLabels = array(
			'debit'  => html_entity_decode($langs->trans('ATBSelectedTotalsDebit'), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
			'credit' => html_entity_decode($langs->trans('ATBSelectedTotalsCredit'), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
			'diff'   => html_entity_decode($langs->trans('ATBSelectedTotalsDiff'), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
			'balanced' => html_entity_decode($langs->trans('ATBSelectedTotalsBalanced'), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
		);
		$currencySign = (is_object($conf) && !empty($conf->currency)) ? $conf->currency : '';

		$contexts = explode(':', $parameters['context'] ?? '');

		if (!in_array('bookkeepingbyaccountlist', $contexts) && !in_array('bookkeepingbysubaccountlist', $contexts)) {
			return 0;
		}

		$isSub = in_array('bookkeepingbysubaccountlist', $contexts);
		$isDol25Plus = $this->isDolibarr25OrNewer();
		$storageKey = 'atb_ledger_scroll_' . ($isSub ? 'sub' : 'gen');
		$canLetterDiff = ($isSub && getDolGlobalInt('ACCOUNTING_ENABLE_LETTERING') && $user->hasRight('accounting', 'mouvements', 'creer'));

		$modalHtml = '';
		if (!empty($this->results['atb_diff_modal'])) {
			$modalData = $this->results['atb_diff_modal'];
			$preview = $modalData['preview'];
			$ids = $modalData['toselect'];
			$odDateTs = !empty($preview['max_doc_date']) ? (int) $preview['max_doc_date'] : dol_now();

			$isDebitDiff = ($preview['diff'] > 0);
			$acc658 = getDolGlobalString('ACCOUNTANCYTOOLBOX_LETTERING_DIFF_DEBIT_ACC', '658');
			$acc758 = getDolGlobalString('ACCOUNTANCYTOOLBOX_LETTERING_DIFF_CREDIT_ACC', '758');
			$counterAcc = $isDebitDiff ? $acc658 : $acc758;
			$sensText = $isDebitDiff
				? $langs->trans('ATBLetteringDiffDebitSense', $preview['numero_compte'], $counterAcc)
				: $langs->trans('ATBLetteringDiffCreditSense', $preview['numero_compte'], $counterAcc);

			$modalHtml .= '<div id="atb-diff-modal-backdrop" style="position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10000;display:flex;align-items:center;justify-content:center;padding:16px;">';
			$modalHtml .= '<div style="background:#fff;border-radius:10px;max-width:520px;width:100%;padding:20px;box-shadow:0 20px 40px rgba(0,0,0,.25);border:1px solid #e2e8f0;">';
			$modalHtml .= '<h3 style="margin:0 0 10px;color:#0f3d36;">'.dol_escape_htmltag($langs->trans('ATBLetteringDiffSectionTitle')).'</h3>';
			$modalHtml .= '<p style="margin:0 0 12px;line-height:1.5;">';
			$modalHtml .= dol_escape_htmltag($langs->trans('ATBLetteringDiffSubledger')).' : <strong>'.dol_escape_htmltag($preview['subledger_account']).'</strong><br>';
			$modalHtml .= dol_escape_htmltag($langs->trans('ATBLetteringDiffAmountToClear')).' : <strong>'.price(price2num(abs($preview['diff']), 'MT')).'</strong><br>';
			$modalHtml .= '<span class="opacitymedium">'.dol_escape_htmltag($sensText).'</span>';
			$modalHtml .= '</p>';
			$modalHtml .= '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
			$modalHtml .= '<input type="hidden" name="token" value="'.newToken().'">';
			$modalHtml .= '<input type="hidden" name="type" value="sub">';
			if (GETPOSTINT('page') > 0) {
				$modalHtml .= '<input type="hidden" name="page" value="'.GETPOSTINT('page').'">';
			}
			if (GETPOSTINT('socid') > 0) {
				$modalHtml .= '<input type="hidden" name="socid" value="'.GETPOSTINT('socid').'">';
			}
			$modalHtml .= '<input type="hidden" name="atb_confirm_diff" value="1">';
			foreach ($ids as $idVal) {
				$modalHtml .= '<input type="hidden" name="atb_toselect[]" value="'.((int) $idVal).'">';
			}
			$modalHtml .= '<table class="border centpercent tableforfield" style="margin-bottom:14px;">';
			$modalHtml .= '<tr><td style="width:150px;">'.dol_escape_htmltag($langs->trans('ATBLetteringDiffOdDate')).'</td><td>'.dol_print_date($odDateTs, 'day').'<span class="opacitymedium"> - '.dol_escape_htmltag($langs->trans('ATBLetteringDiffOdDateInfo')).'</span></td></tr>';
			$modalHtml .= '<tr><td>'.dol_escape_htmltag($langs->trans('ATBLetteringDiffOdLabel')).'</td><td><input type="text" name="atb_od_label" class="minwidth300" placeholder="'.dol_escape_htmltag($langs->trans('ATBLetteringDiffOdLabelPlaceholder')).'"></td></tr>';
			$modalHtml .= '</table>';
			$modalHtml .= '<div class="right">';
			$modalHtml .= '<button type="button" class="button button-cancel" onclick="var el=document.getElementById(\'atb-diff-modal-backdrop\');if(el)el.remove();">'.$langs->trans('Cancel').'</button> ';
			$modalHtml .= '<button type="submit" class="button button-save">'.$langs->trans('Validate').'</button>';
			$modalHtml .= '</div>';
			$modalHtml .= '</form>';
			$modalHtml .= '</div></div>';
		}

		$this->resprints .= '
<style>
#atb-floating-wrap {
	position: fixed;
	bottom: 22px;
	right: 22px;
	z-index: 9999;
	display: none;
	flex-direction: column;
	align-items: flex-end;
	gap: 6px;
	max-width: 92vw;
	font-family: inherit;
}
#atb-totals-line {
	background: #0f3d36;
	color: #ffffff;
	border-radius: 10px;
	padding: 6px 14px;
	font-size: 0.85em;
	display: flex;
	align-items: center;
	gap: 16px;
	flex-wrap: wrap;
	box-shadow: 0 8px 24px rgba(15, 61, 54, 0.18), 0 2px 6px rgba(0, 0, 0, 0.05);
	white-space: nowrap;
}
#atb-totals-line .atb-totals-item {
	display: inline-flex;
	align-items: baseline;
	gap: 6px;
}
#atb-totals-line .atb-totals-label {
	opacity: 0.75;
	font-size: 0.92em;
}
#atb-totals-line .atb-totals-value {
	font-weight: 600;
	font-variant-numeric: tabular-nums;
}
#atb-totals-line .atb-totals-diff-ok {
	color: #7df0b6;
}
#atb-totals-line .atb-totals-diff-ko {
	color: #ffb454;
}
#atb-floating-massbar {
	background: #ffffff;
	border: 1px solid #e2e8f0;
	border-radius: 12px;
	box-shadow: 0 8px 24px rgba(15, 61, 54, 0.12), 0 2px 6px rgba(0, 0, 0, 0.04);
	padding: 8px 12px;
	display: flex;
	align-items: center;
	gap: 8px;
	flex-wrap: wrap;
	max-width: 92vw;
}
#atb-floating-massbar .atb-count {
	background: #1ee07f;
	color: #0b3b32;
	font-weight: 600;
	font-size: 0.85em;
	padding: 5px 12px;
	border-radius: 9999px;
	white-space: nowrap;
	letter-spacing: -0.01em;
}
#atb-floating-massbar .atb-btn {
	cursor: pointer;
	padding: 6px 10px;
	border-radius: 8px;
	border: 1px solid #cbd5e1;
	background: #ffffff;
	color: #1e293b;
	font-size: 0.85em;
	font-weight: 500;
	display: inline-flex;
	align-items: center;
	gap: 7px;
	transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.05s ease;
}
#atb-floating-massbar .atb-btn:hover {
	background: #f8fafc;
	border-color: #94a3b8;
}
#atb-floating-massbar .atb-btn:active {
	transform: translateY(1px);
}
#atb-floating-massbar .atb-btn-primary {
	background: #0f3d36;
	color: #ffffff;
	border-color: #0f3d36;
}
#atb-floating-massbar .atb-btn-primary:hover {
	background: #165249;
	border-color: #165249;
}
#atb-floating-massbar kbd.atb-kbd {
	font-family: inherit;
	font-size: 0.78em;
	font-weight: 600;
	line-height: 1.2;
	color: #475569;
	background: #f1f5f9;
	border: 1px solid #e2e8f0;
	border-radius: 4px;
	padding: 2px 6px;
	box-shadow: none;
}
#atb-floating-massbar .atb-btn-primary kbd.atb-kbd {
	color: #0f3d36;
	background: #e6f4f1;
	border-color: transparent;
}
</style>

<div id="atb-floating-wrap"><div id="atb-totals-line" style="display: none;" aria-live="polite"></div><div id="atb-floating-massbar" role="toolbar" aria-live="polite"></div></div>
' . $modalHtml . '
<script>
jQuery(document).ready(function($) {
	var storageKey = ' . json_encode($storageKey) . ';
	var isDol25Plus = ' . ($isDol25Plus ? 'true' : 'false') . ';
	var canLetterDiff = ' . ($canLetterDiff ? 'true' : 'false') . ';
	var diffOptionLabel = ' . json_encode($diffOptionLabel) . ';
	var $form = $("#searchFormList");
	var $massSelect = $("select[name=\'massaction\'], #massaction").first();
	var $bar = $("#atb-floating-massbar");
	var $wrap = $("#atb-floating-wrap");
	var $totalsLine = $("#atb-totals-line");
	var totalsLabels = ' . json_encode($totalsLabels) . ';
	var currencySign = ' . json_encode($currencySign) . ';

	// Injection de l\'action en masse "Lettrage avec écart" sur le grand livre auxiliaire
	if (canLetterDiff && $massSelect.length > 0 && $massSelect.find("option[value=\'letteringwithdiff\']").length === 0) {
		$massSelect.append($("<option></option>").attr("value", "letteringwithdiff").text(diffOptionLabel));
		if ($massSelect.hasClass("select2-hidden-accessible")) {
			$massSelect.trigger("change.select2");
		}
	}

	// 1. Restauration exacte de la position de défilement après action
	var savedScroll = sessionStorage.getItem(storageKey);
	if (savedScroll !== null) {
		sessionStorage.removeItem(storageKey);
		requestAnimationFrame(function() {
			setTimeout(function() {
				window.scrollTo(0, parseInt(savedScroll, 10) || 0);
			}, 40);
		});
	}

	function saveScroll() {
		sessionStorage.setItem(storageKey, String(window.scrollY));
	}

	$form.on("submit", saveScroll);
	$(document).on("submit", "form", function() {
		if ($(this).find("input[name=\'confirm\']").length > 0 || $(this).find("input[name=\'atb_confirm_diff\']").length > 0) {
			saveScroll();
		}
	});

	if ($massSelect.length === 0) {
		return;
	}

	// Correspondance actions en masse -> touches Fx
	var shortcutMap = {
		"letteringmanual":            { key: "F2",  primary: true,  icon: "fa-check" },
		"generalmatchingmanual":      { key: "F2",  primary: true,  icon: "fa-check" },
		"letteringpartial":           { key: "F4",  primary: false, icon: "fa-check-double" },
		"generalmatchingpartial":     { key: "F4",  primary: false, icon: "fa-check-double" },
		"letteringauto":              { key: "F8",  primary: false, icon: "fa-magic" },
		"preunletteringmanual":       { key: "F9",  primary: false, icon: "fa-unlink" },
		"pregeneralunmatchingmanual": { key: "F9",  primary: false, icon: "fa-unlink" },
		"preunletteringauto":         { key: "F10", primary: false, icon: "fa-undo" },
		"letteringwithdiff":          { key: "F7",  primary: false, icon: "fa-balance-scale-right" }
	};

	function submitMassActionValue(actionValue) {
		saveScroll();

		$massSelect.val(actionValue);
		if ($massSelect.hasClass("select2-hidden-accessible")) {
			$massSelect.trigger("change.select2");
			var selectedText = $massSelect.find("option:selected").text();
			if (selectedText) {
				$("#select2-massaction-container").text($.trim(selectedText)).attr("title", $.trim(selectedText));
			}
		}
		$massSelect.trigger("change");

		var $confirmBtn = $("input[name=\'confirmmassaction\'], button[name=\'confirmmassaction\'], input[name=\'confirmmassactioninvisible\'], button[name=\'confirmmassactioninvisible\']").filter(":visible").first();
		if ($confirmBtn.length === 0) {
			$confirmBtn = $("input[name=\'confirmmassaction\'], button[name=\'confirmmassaction\'], input[name=\'confirmmassactioninvisible\'], button[name=\'confirmmassactioninvisible\']").first();
		}

		if ($confirmBtn.length > 0) {
			$confirmBtn.trigger("click");
		} else {
			if ($form.find("input[name=\'confirmmassaction\']").length === 0) {
				$("<input>").attr({ type: "hidden", name: "confirmmassaction", value: "1" }).appendTo($form);
			}
			$form.trigger("submit");
		}
	}

	function triggerMassAction(actionValue) {
		if ($("input.checkforselect:checked").length === 0) {
			return;
		}
		submitMassActionValue(actionValue);
	}

	function collectAvailableActions() {
		var actions = [];
		var seen = {};

		$massSelect.find("option").each(function() {
			var val = $(this).val();
			if (!val || val === "0" || val === "-1" || !shortcutMap[val] || seen[val]) {
				return;
			}
			seen[val] = true;
			actions.push({
				value: val,
				label: $.trim($(this).text())
			});
		});

		return actions;
	}

	// 2. Construction de la barre flottante
	function buildFloatingBar() {
		var actions = collectAvailableActions();
		$bar.empty();
		$bar.append("<span class=\'atb-count\'></span>");

		$.each(actions, function(_, item) {
			var val = item.value;
			var cfg = shortcutMap[val];
			var label = item.label || val;
			var $btn = $("<button type=\'button\' class=\'atb-btn\'></button>");
			if (cfg.primary) {
				$btn.addClass("atb-btn-primary");
			}
			$btn.attr("data-massaction", val);
			$btn.html("<i class=\'fas " + cfg.icon + "\'></i><span>" + $("<div>").text(label).html() + "</span>");

			if (cfg.key) {
				$btn.attr("title", label + " (" + cfg.key + ")");
				$btn.append("<kbd class=\'atb-kbd\'>" + cfg.key + "</kbd>");
			}

			$btn.on("click", function() {
				triggerMassAction(val);
			});

			$bar.append($btn);
		});
	}

	function parseAmountText(text) {
		var cleaned = $.trim(String(text || "")).replace(/[^0-9,.+-]/g, "");
		if (cleaned === "") {
			return null;
		}
		var hasComma = cleaned.indexOf(",") !== -1;
		var hasDot = cleaned.indexOf(".") !== -1;
		if (hasComma && hasDot) {
			if (cleaned.lastIndexOf(",") > cleaned.lastIndexOf(".")) {
				cleaned = cleaned.replace(/\./g, "").replace(/,/g, ".");
			} else {
				cleaned = cleaned.replace(/,/g, "");
			}
		} else if (hasComma) {
			cleaned = cleaned.replace(/,/g, ".");
		}
		var val = parseFloat(cleaned);
		return isNaN(val) ? null : val;
	}

	function findDebitCreditColumnIndexes($table) {
		var cols = { debit: -1, credit: -1, cells: 0 };
		var $rows = $table.find("thead tr");
		if ($rows.length === 0) {
			$rows = $table.find("tr.liste_titre");
		}
		$rows.each(function() {
			var $cells = $(this).children("th,td");
			var rowDebit = -1;
			var rowCredit = -1;
			$cells.each(function(i) {
				var txt = $.trim($(this).text().toLowerCase());
				if (rowDebit === -1 && (txt.indexOf("débit") !== -1 || txt.indexOf("debit") !== -1)) {
					rowDebit = i;
				} else if (rowCredit === -1 && (txt.indexOf("crédit") !== -1 || txt.indexOf("credit") !== -1)) {
					rowCredit = i;
				}
			});
			if (rowDebit >= 0 && rowCredit >= 0) {
				cols.debit = rowDebit;
				cols.credit = rowCredit;
				cols.cells = $cells.length;
				return false;
			}
		});
		return cols;
	}

	function computeSelectionTotals() {
		var $first = $("input.checkforselect").first();
		if ($first.length === 0) {
			return null;
		}
		var $table = $first.closest("table");
		var cols = findDebitCreditColumnIndexes($table);
		if (cols.debit >= 0 && cols.credit >= 0) {
			var $firstRow = $table.find("tbody tr").has("input.checkforselect").first();
			var tdCount = $firstRow.find("td").length;
			var offset = tdCount - cols.cells;
			if (offset >= 0 && offset <= 3) {
				cols.debit += offset;
				cols.credit += offset;
			}
		}
		var sumDebit = 0.0;
		var sumCredit = 0.0;
		var nb = 0;
		$("input.checkforselect:checked").each(function() {
			var $tr = $(this).closest("tr");
			var d = null;
			var c = null;
			if (cols.debit >= 0 && cols.credit >= 0) {
				d = parseAmountText($tr.find("td").eq(cols.debit).text());
				c = parseAmountText($tr.find("td").eq(cols.credit).text());
				if (d === null) { d = 0.0; }
				if (c === null) { c = 0.0; }
			} else {
				var $numeric = $tr.find("td[class*=right]").filter(function() {
					return parseAmountText($(this).text()) !== null;
				});
				if ($numeric.length >= 3) {
					$numeric = $numeric.slice($numeric.length - 3, $numeric.length - 1);
				} else if ($numeric.length === 2) {
					$numeric = $numeric.slice(0, 2);
				} else {
					$numeric = $();
				}
				if ($numeric.length === 2) {
					d = parseAmountText($numeric.first().text());
					c = parseAmountText($numeric.last().text());
				}
			}
			if (d !== null) {
				sumDebit += d;
			}
			if (c !== null) {
				sumCredit += c;
			}
			nb++;
		});
		if (nb === 0) {
			return null;
		}
		return { debit: sumDebit, credit: sumCredit, diff: sumDebit - sumCredit };
	}

	function formatAmount(val) {
		var num = Number(val).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
		return currencySign ? num + " " + currencySign : num;
	}

	function updateTotalsLine() {
		var totals = computeSelectionTotals();
		if (totals === null) {
			$totalsLine.hide();
			return;
		}
		var balanced = Math.abs(totals.diff) < 0.005;
		var esc = function(v) { return $("<div>").text(v).html(); };
		var diffValue = balanced ? esc(totalsLabels.balanced) : ((totals.diff > 0 ? "+" : "") + esc(formatAmount(totals.diff)));
		var html = ""
			+ "<span class=\"atb-totals-item\"><span class=\"atb-totals-label\">" + esc(totalsLabels.debit) + "</span><span class=\"atb-totals-value\">" + esc(formatAmount(totals.debit)) + "</span></span>"
			+ "<span class=\"atb-totals-item\"><span class=\"atb-totals-label\">" + esc(totalsLabels.credit) + "</span><span class=\"atb-totals-value\">" + esc(formatAmount(totals.credit)) + "</span></span>"
			+ "<span class=\"atb-totals-item\"><span class=\"atb-totals-label\">" + esc(totalsLabels.diff) + "</span><span class=\"atb-totals-value " + (balanced ? "atb-totals-diff-ok" : "atb-totals-diff-ko") + "\">" + diffValue + "</span></span>";
		$totalsLine.html(html);
		$totalsLine.show();
	}

	function updateBarVisibility() {
		if ($bar.find(".atb-btn").length === 0) {
			buildFloatingBar();
		}
		var count = $("input.checkforselect:checked").length;
		if (count > 0) {
			$bar.find(".atb-count").text(count + " " + (count > 1 ? "sélectionnées" : "sélectionnée"));
			$wrap.css("display", "flex");
			updateTotalsLine();
		} else {
			$wrap.hide();
			$totalsLine.hide();
		}
	}


	buildFloatingBar();
	updateBarVisibility();

	if (isDol25Plus && window.MutationObserver) {
		var observer = new MutationObserver(function() {
			if ($bar.find(".atb-btn").length === 0 && collectAvailableActions().length > 0) {
				buildFloatingBar();
				updateBarVisibility();
			}
		});
		observer.observe(document.body, { childList: true, subtree: true });
	}

	$(document).on("change", "input.checkforselect, #checkallactions", function() {
		setTimeout(updateBarVisibility, 10);
	});

	// 3. Raccourcis clavier Fx (actifs uniquement si >= 1 ligne cochée)
	$(document).on("keydown", function(e) {
		if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) {
			return;
		}
		if ($("input.checkforselect:checked").length === 0) {
			return;
		}

		var pressed = e.key;
		var matchedAction = null;

		$.each(collectAvailableActions(), function(_, item) {
			var val = item.value;
			if (shortcutMap[val] && shortcutMap[val].key && shortcutMap[val].key === pressed) {
				matchedAction = val;
				return false;
			}
		});

		if (matchedAction) {
			e.preventDefault();
			e.stopPropagation();
			triggerMassAction(matchedAction);
		}
	});
});
</script>
';

		return 0;
	}

	/**
	 * Vérifie la sélection et calcule l'écart en appliquant le plafond configuré dans le setup.
	 *
	 * @param  int[] $ids
	 * @return array{ok:bool, error?:string, diff?:float, subledger_account?:string, numero_compte?:string, doc_ref?:string, doc_type?:string, fk_doc?:int, subledger_label?:string, max_doc_date?:int}
	 */
	protected function inspectSelectionForDiff(array $ids)
	{
		global $langs;

		$ids = array_values(array_filter(array_map('intval', $ids), function ($v) {
			return $v > 0;
		}));
		if (empty($ids)) {
			return array('ok' => false, 'error' => $langs->trans('ATBLetteringDiffErrNoSelection'));
		}

		$sql = "SELECT rowid, doc_date, doc_type, doc_ref, fk_doc, numero_compte, subledger_account, subledger_label, debit, credit, lettering_code, date_validated";
		$sql .= " FROM ".MAIN_DB_PREFIX."accounting_bookkeeping";
		$sql .= " WHERE rowid IN (".$this->db->sanitize(implode(',', $ids)).")";
		$sql .= " AND entity IN (".getEntity('accounting').")";

		$resql = $this->db->query($sql);
		if (!$resql) {
			return array('ok' => false, 'error' => $this->db->lasterror());
		}

		$sumDebit = 0.0;
		$sumCredit = 0.0;
		$subledger = null;
		$generalAcc = null;
		$docRef = '';
		$docType = '';
		$fkDoc = 0;
		$subledgerLabel = '';
		$nbRows = 0;
		$maxDocDate = 0;

		while ($obj = $this->db->fetch_object($resql)) {
			$rowDocDate = !empty($obj->doc_date) ? $this->db->jdate($obj->doc_date) : 0;
			if ($rowDocDate > $maxDocDate) {
				$maxDocDate = $rowDocDate;
			}
			$nbRows++;
			if (!empty($obj->lettering_code)) {
				return array('ok' => false, 'error' => $langs->trans('ATBLetteringDiffErrAlreadyLettered'));
			}
			if (!empty($obj->date_validated)) {
				return array('ok' => false, 'error' => $langs->trans('ATBLetteringDiffErrAlreadyValidated'));
			}
			if ($subledger === null) {
				$subledger = (string) $obj->subledger_account;
				$generalAcc = (string) $obj->numero_compte;
				$docRef = (string) $obj->doc_ref;
				$docType = (string) $obj->doc_type;
				$fkDoc = (int) $obj->fk_doc;
				$subledgerLabel = (string) $obj->subledger_label;
			} elseif ($subledger !== (string) $obj->subledger_account) {
				return array('ok' => false, 'error' => $langs->trans('ATBLetteringDiffErrDifferentSubledger'));
			}

			$allowedSubledgerPrefixes = array('411', '401', '421', '427');
			$prefixAllowed = false;
			foreach ($allowedSubledgerPrefixes as $allowedPrefix) {
				if (strpos($subledger, $allowedPrefix) === 0) {
					$prefixAllowed = true;
					break;
				}
			}
			if ($subledger === '' || !$prefixAllowed) {
				return array('ok' => false, 'error' => $langs->trans('ATBLetteringDiffErrNotAllowedSubledger'));
			}

			$sumDebit += (float) $obj->debit;
			$sumCredit += (float) $obj->credit;
		}

		if ($nbRows === 0) {
			return array('ok' => false, 'error' => $langs->trans('ATBLetteringDiffErrNotFound'));
		}

		$diff = (float) price2num($sumDebit - $sumCredit, 'MT');
		if (abs($diff) < 0.005) {
			return array('ok' => false, 'error' => $langs->trans('ATBLetteringDiffErrNoDiff'));
		}

		$rawMax = getDolGlobalString('ACCOUNTANCYTOOLBOX_LETTERING_DIFF_MAX_AMOUNT', getDolGlobalString('ACCOUNTANCYTOOLBOX_LETTERING_DIFF_MAX', '5.00'));
		$maxAllowed = (float) price2num((float) $rawMax, 'MT');
		if ($maxAllowed > 0 && abs($diff) > $maxAllowed) {
			return array(
				'ok' => false,
				'error' => $langs->trans('ATBLetteringDiffErrMaxExceeded', price(abs($diff)), price($maxAllowed)),
			);
		}

		return array(
			'ok'                => true,
			'diff'              => $diff,
			'subledger_account' => $subledger,
			'subledger_label'   => $subledgerLabel,
			'numero_compte'     => $generalAcc ?: '411',
			'doc_ref'           => $docRef,
			'doc_type'          => $docType,
			'fk_doc'            => $fkDoc,
			'max_doc_date'      => $maxDocDate,
		);
	}

	/**
	 * Génère l'OD d'écart (compte général 41x <-> 658 ou 758) et applique le lettrage sur les lignes sélectionnées + la ligne auxiliaire de l'OD.
	 *
	 * @param  User   $user
	 * @param  int[]  $ids
	 * @param  string $customLabel
	 * @return int    Numéro de pièce de l'OD (>0) ou <0 si erreur
	 */
	protected function applyLetteringWithDiff($user, array $ids, $customLabel = '')
	{
		global $conf, $langs;

		$info = $this->inspectSelectionForDiff($ids);
		if (!$info['ok']) {
			$this->error = $info['error'];
			return -1;
		}

		$diff = (float) $info['diff'];
		$absDiff = (float) price2num(abs($diff), 'MT');
		$subledger = (string) $info['subledger_account'];
		$acc411 = (string) $info['numero_compte'];
		$journalCode = getDolGlobalString('ACCOUNTANCYTOOLBOX_LETTERING_DIFF_JOURNAL', 'OD');
		$acc658 = getDolGlobalString('ACCOUNTANCYTOOLBOX_LETTERING_DIFF_DEBIT_ACC', '658');
		$acc758 = getDolGlobalString('ACCOUNTANCYTOOLBOX_LETTERING_DIFF_CREDIT_ACC', '758');

		$isDebitDiff = ($diff > 0);
		$counterAcc = $isDebitDiff ? $acc658 : $acc758;
		$label = trim($customLabel) !== ''
			? trim($customLabel)
			: ($isDebitDiff
				? $langs->trans('ATBLetteringDiffDefaultDebitLabel', $subledger)
				: $langs->trans('ATBLetteringDiffDefaultCreditLabel', $subledger));

		$this->db->begin();

		$sqlNum = "SELECT COALESCE(MAX(piece_num), 0) + 1 as next_piece_num FROM ".MAIN_DB_PREFIX."accounting_bookkeeping";
		$resNum = $this->db->query($sqlNum);
		$pieceNum = 1;
		if ($resNum && ($objNum = $this->db->fetch_object($resNum))) {
			$pieceNum = max(1, (int) $objNum->next_piece_num);
		}

		$now = dol_now();
		$docDate = !empty($info['max_doc_date']) ? (int) $info['max_doc_date'] : $now;

		// Ligne 1 : compte général (411/401/421/427) + auxiliaire
		$bk411 = new BookKeeping($this->db);
		$bk411->doc_date = $docDate;
		$bk411->doc_type = $info['doc_type'] ?: 'lettering_diff';
		$bk411->doc_ref = $info['doc_ref'] ?: ('LET-DIFF-'.$pieceNum);
		$bk411->fk_doc = (int) $info['fk_doc'];
		$bk411->fk_docdet = 0;
		$bk411->numero_compte = $acc411;
		$bk411->label_compte = $bk411->get_compte_desc($acc411);
		$bk411->subledger_account = $subledger;
		$bk411->subledger_label = (string) $info['subledger_label'];
		$bk411->code_journal = $journalCode;
		$bk411->piece_num = $pieceNum;
		$bk411->label_operation = $label;
		$bk411->debit = $isDebitDiff ? 0.0 : $absDiff;
		$bk411->credit = $isDebitDiff ? $absDiff : 0.0;
		$bk411->montant = $absDiff;
		$bk411->sens = $isDebitDiff ? 'C' : 'D';
		$bk411->fk_user_author = $user->id;
		$bk411->entity = $conf->entity;

		$id411 = $bk411->create($user);
		if ($id411 <= 0) {
			$this->error = $bk411->error ?: $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}

		// Ligne 2 : contrepartie 658 (si écart débiteur) ou 758 (si écart créditeur)
		$bkCounter = new BookKeeping($this->db);
		$bkCounter->doc_date = $docDate;
		$bkCounter->doc_type = $info['doc_type'] ?: 'lettering_diff';
		$bkCounter->doc_ref = $info['doc_ref'] ?: ('LET-DIFF-'.$pieceNum);
		$bkCounter->fk_doc = (int) $info['fk_doc'];
		$bkCounter->fk_docdet = 0;
		$bkCounter->numero_compte = $counterAcc;
		$bkCounter->label_compte = $bkCounter->get_compte_desc($counterAcc);
		$bkCounter->subledger_account = '';
		$bkCounter->subledger_label = '';
		$bkCounter->code_journal = $journalCode;
		$bkCounter->piece_num = $pieceNum;
		$bkCounter->label_operation = $label;
		$bkCounter->debit = $isDebitDiff ? $absDiff : 0.0;
		$bkCounter->credit = $isDebitDiff ? 0.0 : $absDiff;
		$bkCounter->montant = $absDiff;
		$bkCounter->sens = $isDebitDiff ? 'D' : 'C';
		$bkCounter->fk_user_author = $user->id;
		$bkCounter->entity = $conf->entity;

		$idCounter = $bkCounter->create($user);
		if ($idCounter <= 0) {
			$this->error = $bkCounter->error ?: $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}

		$idsToLetter = array_values(array_unique(array_merge(array_map('intval', $ids), array((int) $id411))));
		$lettering = new Lettering($this->db);
		$resLet = $lettering->updateLettering($idsToLetter);
		if ($resLet < 0) {
			$this->error = is_array($lettering->errors) ? implode(', ', $lettering->errors) : $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}

		$this->db->commit();
		return $pieceNum;
	}
}