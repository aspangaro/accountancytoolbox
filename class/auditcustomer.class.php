<?php
/* Copyright (C) 2026       Alexandre Spangaro      <alexandre@inovea-conseil.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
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
 * \file       accountancytoolbox/class/auditcustomer.class.php
 * \ingroup    accountancytoolbox
 * \brief      Moteur d'audit des factures clients (doublons, avoirs à émettre, expéditions non facturées, avoirs dormants)
 */

dol_include_once('/accountancytoolbox/class/auditconfig.class.php');

class AuditCustomer
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var array<string,array<string,mixed>> Liste des règles évaluées */
	public $rules = array();

	/** @var array<string,array{title:string,icon:string,bg:string,anchor:string,error:int,warning:int,ok:int}> */
	public $kpis = array();

	/**
	 * @param DoliDB $db
	 */
	public function __construct($db)
	{
		global $langs;

		$this->db = $db;
		if (is_object($langs)) {
			$langs->loadLangs(array('audit@accountancytoolbox', 'bills', 'companies', 'compta', 'sendings'));
		}
	}

	/**
	 * Exécute l'ensemble des contrôles d'audit clients actifs
	 *
	 * @param  int    $socid    Filtre optionnel sur un client
	 * @param  string $dateFrom Date début SQL (YYYY-MM-DD) optionnelle
	 * @param  string $dateTo   Date fin SQL (YYYY-MM-DD) optionnelle
	 * @return int              1 si OK, <0 si erreur
	 */
	public function run($socid = 0, $dateFrom = '', $dateTo = '')
	{
		$this->rules = array();

		if (empty($dateFrom)) {
			$durationMonths = (int) (getDolGlobalString('ACCOUNTANCYTOOLBOX_AUDIT_CUSTOMER_DURATION') ?: 12);
			if ($durationMonths > 0) {
				$dateFrom = dol_print_date(dol_time_plus_duree(dol_now(), -$durationMonths, 'm'), '%Y-%m-%d');
			}
		}

		if (AuditConfig::isRuleEnabled('CUS_DUP_EXACT_REF')) {
			$this->checkExactRefDuplicates($socid, $dateFrom, $dateTo);
		}
		if (AuditConfig::isRuleEnabled('CUS_DUP_AMOUNT_DATE')) {
			$this->checkAmountDateDuplicates($socid, $dateFrom, $dateTo);
		}
		if (AuditConfig::isRuleEnabled('CUS_DUP_CROSS_SOC')) {
			$this->checkCrossThirdpartyDuplicates($socid, $dateFrom, $dateTo);
		}
		if (AuditConfig::isRuleEnabled('CUS_DOUBLE_PAY_RISK')) {
			$this->checkDoublePaymentRisk($socid, $dateFrom, $dateTo);
		}
		if (AuditConfig::isRuleEnabled('CUS_CREDIT_ORDER_DIFF')) {
			$this->checkOrderDiscrepancies($socid, $dateFrom, $dateTo);
		}
		if (AuditConfig::isRuleEnabled('CUS_CREDIT_OVERPAID')) {
			$this->checkCustomerOverpayments($socid, $dateFrom, $dateTo);
		}
		if (AuditConfig::isRuleEnabled('CUS_UNBILLED_SHIPMENT')) {
			$this->checkUnbilledShipments($socid, $dateFrom, $dateTo);
		}
		if (AuditConfig::isRuleEnabled('CUS_DORMANT_CREDITS')) {
			$this->checkUnappliedCreditNotes($socid);
		}
		if (AuditConfig::isRuleEnabled('CUS_RECURRING_DOUBLE')) {
			$this->checkRecurringMonthlyDuplicates($socid, $dateFrom, $dateTo);
		}

		$this->buildKpis();

		return 1;
	}

	/**
	 * Clause SQL commune de filtre sur facture alias f
	 */
	private function buildInvoiceFilterSql($alias, $socid, $dateFrom, $dateTo)
	{
		$sql = '';
		if ($socid > 0) {
			$sql .= " AND ".$alias.".fk_soc = ".((int) $socid);
		}
		if (!empty($dateFrom)) {
			$sql .= " AND ".$alias.".datef >= '".$this->db->escape($dateFrom)."'";
		}
		if (!empty($dateTo)) {
			$sql .= " AND ".$alias.".datef <= '".$this->db->escape($dateTo)."'";
		}
		return $sql;
	}

	/**
	 * Règle 1 : Doublon exact de référence commande/client (ref_client normalisée)
	 */
	private function checkExactRefDuplicates($socid, $dateFrom, $dateTo)
	{
		global $langs;

		$normExpr = "LOWER(TRIM(REPLACE(REPLACE(REPLACE(f.ref_client, ' ', ''), '-', ''), '/', '')))";
		$sql = "SELECT f.fk_soc, s.nom as socname, s.email as socemail, ".$normExpr." as norm_ref,";
		$sql .= " COUNT(*) as nb, SUM(f.total_ttc) as sum_ttc,";
		$sql .= " GROUP_CONCAT(CONCAT(f.rowid, ':', f.ref, ':', COALESCE(f.ref_client,''), ':', f.datef, ':', ROUND(f.total_ttc,2), ':', f.paye) ORDER BY f.datef ASC SEPARATOR '||') as items";
		$sql .= " FROM ".$this->db->prefix()."facture as f";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = f.fk_soc";
		$sql .= " WHERE f.entity IN (".getEntity('invoice').")";
		$sql .= " AND f.fk_statut IN (1, 2)";
		$sql .= " AND f.ref_client IS NOT NULL AND TRIM(f.ref_client) != ''";
		$sql .= " AND f.type NOT IN (2, 3)";
		$sql .= $this->buildInvoiceFilterSql('f', $socid, $dateFrom, $dateTo);
		$sql .= " GROUP BY f.fk_soc, s.nom, s.email, ".$normExpr;
		$sql .= " HAVING COUNT(*) > 1";
		$sql .= " ORDER BY sum_ttc DESC";

		$rows = array();
		$totalImpact = 0.0;
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$parsed = $this->parseConcatInvoices($obj->items);
				$duplicateAmount = 0.0;
				foreach ($parsed as $idx => $inv) {
					if ($idx > 0) {
						$duplicateAmount += $inv['total_ttc'];
					}
				}
				if (price2num($duplicateAmount, 'MT') == 0) {
					continue;
				}
				$totalImpact += $duplicateAmount;
				$rows[] = array(
					'socid'       => (int) $obj->fk_soc,
					'socname'     => $obj->socname,
					'socemail'    => $obj->socemail,
					'ref_label'   => $obj->norm_ref,
					'invoices'    => $parsed,
					'amount'      => $duplicateAmount,
					'detail'      => $langs->transnoentities('ATB_CusAudit_Detail_DupExactRef', (int) $obj->nb, $obj->norm_ref),
					'action_type' => 'inspect',
				);
			}
			$this->db->free($resql);
		}

		$this->rules['CUS_DUP_EXACT_REF'] = array(
			'code'        => 'CUS_DUP_EXACT_REF',
			'category'    => 'duplicates',
			'severity'    => 'error',
			'label'       => $langs->transnoentities('ATB_CusAudit_Rule_DupExactRef_Title'),
			'description' => $langs->transnoentities('ATB_CusAudit_Rule_DupExactRef_Desc'),
			'count'       => count($rows),
			'impact'      => $totalImpact,
			'rows'        => $rows,
		);
	}

	/**
	 * Règle 2 : Doublon probable (même client, même montant TTC à 0.01€, dates <= 15 jours)
	 */
	private function checkAmountDateDuplicates($socid, $dateFrom, $dateTo)
	{
		global $langs;

		$sql = "SELECT f1.rowid as id1, f1.ref as ref1, f1.ref_client as rcli1, f1.datef as date1, f1.total_ttc as ttc1, f1.paye as paye1,";
		$sql .= " f2.rowid as id2, f2.ref as ref2, f2.ref_client as rcli2, f2.datef as date2, f2.total_ttc as ttc2, f2.paye as paye2,";
		$sql .= " s.rowid as socid, s.nom as socname, s.email as socemail";
		$sql .= " FROM ".$this->db->prefix()."facture as f1";
		$sql .= " INNER JOIN ".$this->db->prefix()."facture as f2 ON f1.fk_soc = f2.fk_soc AND f1.rowid < f2.rowid";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = f1.fk_soc";
		$sql .= " WHERE f1.entity IN (".getEntity('invoice').")";
		$sql .= " AND f1.fk_statut IN (1, 2) AND f2.fk_statut IN (1, 2)";
		$sql .= " AND f1.type = 0 AND f2.type = 0";
		$sql .= " AND ABS(f1.total_ttc) > 0.01";
		$sql .= " AND ABS(f1.total_ttc - f2.total_ttc) < 0.01";
		$sql .= " AND ABS(DATEDIFF(f1.datef, f2.datef)) <= 15";
		$sql .= " AND LOWER(TRIM(COALESCE(f1.ref_client,''))) != LOWER(TRIM(COALESCE(f2.ref_client,'')))";
		$sql .= $this->buildInvoiceFilterSql('f1', $socid, $dateFrom, $dateTo);
		$sql .= " ORDER BY f1.datef DESC";

		$rows = array();
		$totalImpact = 0.0;
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$amt = (float) $obj->ttc2;
				$totalImpact += $amt;
				$rows[] = array(
					'socid'       => (int) $obj->socid,
					'socname'     => $obj->socname,
					'socemail'    => $obj->socemail,
					'ref_label'   => trim($obj->ref1.' / '.$obj->ref2),
					'invoices'    => array(
						array('id' => (int) $obj->id1, 'ref' => $obj->ref1, 'ref_client' => $obj->rcli1, 'datef' => $obj->date1, 'total_ttc' => (float) $obj->ttc1, 'paye' => (int) $obj->paye1),
						array('id' => (int) $obj->id2, 'ref' => $obj->ref2, 'ref_client' => $obj->rcli2, 'datef' => $obj->date2, 'total_ttc' => (float) $obj->ttc2, 'paye' => (int) $obj->paye2),
					),
					'amount'      => $amt,
					'detail'      => $langs->transnoentities('ATB_CusAudit_Detail_DupAmountDate', price($amt)),
					'action_type' => 'inspect',
				);
			}
			$this->db->free($resql);
		}

		$this->rules['CUS_DUP_AMOUNT_DATE'] = array(
			'code'        => 'CUS_DUP_AMOUNT_DATE',
			'category'    => 'duplicates',
			'severity'    => 'warning',
			'label'       => $langs->transnoentities('ATB_CusAudit_Rule_DupAmountDate_Title'),
			'description' => $langs->transnoentities('ATB_CusAudit_Rule_DupAmountDate_Desc'),
			'count'       => count($rows),
			'impact'      => $totalImpact,
			'rows'        => $rows,
		);
	}

	/**
	 * Règle 3 : Doublon inter-fiches clients (même SIREN)
	 */
	private function checkCrossThirdpartyDuplicates($socid, $dateFrom, $dateTo)
	{
		global $langs;

		$sql = "SELECT f1.rowid as id1, f1.ref as ref1, f1.ref_client as rcli1, f1.datef as date1, f1.total_ttc as ttc1, f1.paye as paye1,";
		$sql .= " f2.rowid as id2, f2.ref as ref2, f2.ref_client as rcli2, f2.datef as date2, f2.total_ttc as ttc2, f2.paye as paye2,";
		$sql .= " s1.rowid as socid1, s1.nom as socname1, s2.rowid as socid2, s2.nom as socname2, s1.siren";
		$sql .= " FROM ".$this->db->prefix()."facture as f1";
		$sql .= " INNER JOIN ".$this->db->prefix()."facture as f2 ON f1.fk_soc < f2.fk_soc AND f1.rowid < f2.rowid";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s1 ON s1.rowid = f1.fk_soc";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s2 ON s2.rowid = f2.fk_soc";
		$sql .= " WHERE f1.entity IN (".getEntity('invoice').")";
		$sql .= " AND f1.fk_statut IN (1, 2) AND f2.fk_statut IN (1, 2)";
		$sql .= " AND f1.type = 0 AND f2.type = 0";
		$sql .= " AND s1.siren IS NOT NULL AND TRIM(s1.siren) != '' AND TRIM(s1.siren) = TRIM(s2.siren)";
		$sql .= " AND ABS(f1.total_ttc) > 0.01 AND ABS(f1.total_ttc - f2.total_ttc) < 0.01";
		$sql .= " AND ABS(DATEDIFF(f1.datef, f2.datef)) <= 15";
		if ($socid > 0) {
			$sql .= " AND (f1.fk_soc = ".((int) $socid)." OR f2.fk_soc = ".((int) $socid).")";
		}
		if (!empty($dateFrom)) {
			$sql .= " AND f1.datef >= '".$this->db->escape($dateFrom)."'";
		}
		if (!empty($dateTo)) {
			$sql .= " AND f1.datef <= '".$this->db->escape($dateTo)."'";
		}
		$sql .= " ORDER BY f1.datef DESC";

		$rows = array();
		$totalImpact = 0.0;
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$amt = (float) $obj->ttc2;
				$totalImpact += $amt;
				$rows[] = array(
					'socid'       => (int) $obj->socid1,
					'socname'     => $obj->socname1.' - '.$obj->socname2,
					'socemail'    => '',
					'ref_label'   => $langs->transnoentities('ProfId1Short').' '.$obj->siren,
					'invoices'    => array(
						array('id' => (int) $obj->id1, 'ref' => $obj->ref1, 'ref_client' => $obj->rcli1, 'datef' => $obj->date1, 'total_ttc' => (float) $obj->ttc1, 'paye' => (int) $obj->paye1),
						array('id' => (int) $obj->id2, 'ref' => $obj->ref2, 'ref_client' => $obj->rcli2, 'datef' => $obj->date2, 'total_ttc' => (float) $obj->ttc2, 'paye' => (int) $obj->paye2),
					),
					'amount'      => $amt,
					'detail'      => $langs->transnoentities('ATB_CusAudit_Detail_DupCrossSoc', $obj->siren),
					'action_type' => 'inspect',
				);
			}
			$this->db->free($resql);
		}

		$this->rules['CUS_DUP_CROSS_SOC'] = array(
			'code'        => 'CUS_DUP_CROSS_SOC',
			'category'    => 'duplicates',
			'severity'    => 'warning',
			'label'       => $langs->transnoentities('ATB_CusAudit_Rule_DupCrossSoc_Title'),
			'description' => $langs->transnoentities('ATB_CusAudit_Rule_DupCrossSoc_Desc'),
			'count'       => count($rows),
			'impact'      => $totalImpact,
			'rows'        => $rows,
		);
	}

	/**
	 * Règle 4 : Risque de double relance / double encaissement (encaissement bancaire non lettré)
	 */
	private function checkDoublePaymentRisk($socid, $dateFrom, $dateTo)
	{
		global $langs;

		$sql = "SELECT f.rowid, f.ref, f.ref_client, f.datef, f.total_ttc, f.paye,";
		$sql .= " s.rowid as socid, s.nom as socname, s.email as socemail,";
		$sql .= " b.rowid as bank_id, b.dateo as bank_date, b.label as bank_label, b.amount as bank_amount";
		$sql .= " FROM ".$this->db->prefix()."facture as f";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = f.fk_soc";
		$sql .= " INNER JOIN ".$this->db->prefix()."bank_url as bu ON bu.type = 'company' AND bu.url_id = f.fk_soc";
		$sql .= " INNER JOIN ".$this->db->prefix()."bank as b ON b.rowid = bu.fk_bank";
		$sql .= " WHERE f.entity IN (".getEntity('invoice').")";
		$sql .= " AND f.type = 0 AND f.fk_statut = 1 AND f.paye = 0";
		$sql .= " AND b.amount > 0";
		$sql .= " AND ABS(b.amount - f.total_ttc) < 0.01";
		$sql .= " AND ABS(DATEDIFF(b.dateo, f.datef)) <= 45";
		$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$this->db->prefix()."paiement_facture as pf WHERE pf.fk_facture = f.rowid)";
		$sql .= $this->buildInvoiceFilterSql('f', $socid, $dateFrom, $dateTo);
		$sql .= " ORDER BY f.datef DESC";

		$rows = array();
		$totalImpact = 0.0;
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$amt = (float) $obj->total_ttc;
				$totalImpact += $amt;
				$rows[] = array(
					'socid'       => (int) $obj->socid,
					'socname'     => $obj->socname,
					'socemail'    => $obj->socemail,
					'ref_label'   => $obj->ref,
					'invoices'    => array(
						array('id' => (int) $obj->rowid, 'ref' => $obj->ref, 'ref_client' => $obj->ref_client, 'datef' => $obj->datef, 'total_ttc' => $amt, 'paye' => 0),
					),
					'amount'      => $amt,
					'detail'      => $langs->transnoentities('ATB_CusAudit_Detail_DoublePayRisk', price($amt), dol_print_date($this->db->jdate($obj->bank_date), 'day'), dol_trunc($obj->bank_label, 40)),
					'action_type' => 'inspect',
				);
			}
			$this->db->free($resql);
		}

		$this->rules['CUS_DOUBLE_PAY_RISK'] = array(
			'code'        => 'CUS_DOUBLE_PAY_RISK',
			'category'    => 'duplicates',
			'severity'    => 'error',
			'label'       => $langs->transnoentities('ATB_CusAudit_Rule_DoublePayRisk_Title'),
			'description' => $langs->transnoentities('ATB_CusAudit_Rule_DoublePayRisk_Desc'),
			'count'       => count($rows),
			'impact'      => $totalImpact,
			'rows'        => $rows,
		);
	}

	/**
	 * Règle 5 : Écart Commande client vs Facture client -> Avoir à émettre
	 */
	private function checkOrderDiscrepancies($socid, $dateFrom, $dateTo)
	{
		global $langs;

		$rows = array();
		$totalImpact = 0.0;

		if (isModEnabled('order')) {
			$sql = "SELECT f.rowid, f.ref, f.ref_client, f.datef, f.total_ht as inv_ht, f.total_ttc as inv_ttc, f.paye,";
			$sql .= " c.rowid as order_id, c.ref as order_ref, c.total_ht as ord_ht, c.total_ttc as ord_ttc,";
			$sql .= " s.rowid as socid, s.nom as socname, s.email as socemail";
			$sql .= " FROM ".$this->db->prefix()."facture as f";
			$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = f.fk_soc";
			$sql .= " INNER JOIN ".$this->db->prefix()."element_element as ee ON ee.fk_target = f.rowid AND ee.targettype = 'facture' AND ee.sourcetype = 'commande'";
			$sql .= " INNER JOIN ".$this->db->prefix()."commande as c ON c.rowid = ee.fk_source";
			$sql .= " WHERE f.entity IN (".getEntity('invoice').")";
			$sql .= " AND f.type = 0 AND f.fk_statut IN (1, 2)";
			$sql .= " AND f.total_ttc > (c.total_ttc + 0.05)";
			$sql .= " AND (SELECT COUNT(*) FROM ".$this->db->prefix()."element_element as ee2 WHERE ee2.fk_source = c.rowid AND ee2.sourcetype = 'commande' AND ee2.targettype = 'facture') = 1";
			$sql .= $this->buildInvoiceFilterSql('f', $socid, $dateFrom, $dateTo);
			$sql .= " ORDER BY (f.total_ttc - c.total_ttc) DESC";

			$resql = $this->db->query($sql);
			if ($resql) {
				while ($obj = $this->db->fetch_object($resql)) {
					$diffTtc = (float) $obj->inv_ttc - (float) $obj->ord_ttc;
					$totalImpact += $diffTtc;
					$rows[] = array(
						'socid'       => (int) $obj->socid,
						'socname'     => $obj->socname,
						'socemail'    => $obj->socemail,
						'ref_label'   => $obj->ref.' / '.$obj->order_ref,
						'invoices'    => array(
							array('id' => (int) $obj->rowid, 'ref' => $obj->ref, 'ref_client' => $obj->ref_client, 'datef' => $obj->datef, 'total_ttc' => (float) $obj->inv_ttc, 'paye' => (int) $obj->paye),
						),
						'amount'      => $diffTtc,
						'detail'      => $langs->transnoentities('ATB_CusAudit_Detail_CreditOrderDiff', price($obj->inv_ttc), price($obj->ord_ttc), $obj->order_ref, price($diffTtc)),
						'action_type' => 'create_credit',
					);
				}
				$this->db->free($resql);
			}
		}

		$this->rules['CUS_CREDIT_ORDER_DIFF'] = array(
			'code'        => 'CUS_CREDIT_ORDER_DIFF',
			'category'    => 'credits_billing',
			'severity'    => 'error',
			'label'       => $langs->transnoentities('ATB_CusAudit_Rule_CreditOrderDiff_Title'),
			'description' => $langs->transnoentities('ATB_CusAudit_Rule_CreditOrderDiff_Desc'),
			'count'       => count($rows),
			'impact'      => $totalImpact,
			'rows'        => $rows,
		);
	}

	/**
	 * Règle 6 : Trop-perçus clients (paiements > total_ttc)
	 */
	private function checkCustomerOverpayments($socid, $dateFrom, $dateTo)
	{
		global $langs;

		$sql = "SELECT f.rowid, f.ref, f.ref_client, f.datef, f.total_ttc, f.paye,";
		$sql .= " s.rowid as socid, s.nom as socname, s.email as socemail,";
		$sql .= " COALESCE(SUM(pf.amount), 0) as total_paid";
		$sql .= " FROM ".$this->db->prefix()."facture as f";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = f.fk_soc";
		$sql .= " INNER JOIN ".$this->db->prefix()."paiement_facture as pf ON pf.fk_facture = f.rowid";
		$sql .= " WHERE f.entity IN (".getEntity('invoice').")";
		$sql .= " AND f.type = 0 AND f.fk_statut IN (1, 2)";
		$sql .= $this->buildInvoiceFilterSql('f', $socid, $dateFrom, $dateTo);
		$sql .= " GROUP BY f.rowid, f.ref, f.ref_client, f.datef, f.total_ttc, f.paye, s.rowid, s.nom, s.email";
		$sql .= " HAVING COALESCE(SUM(pf.amount), 0) > (f.total_ttc + 0.01)";
		$sql .= " ORDER BY (COALESCE(SUM(pf.amount), 0) - f.total_ttc) DESC";

		$rows = array();
		$totalImpact = 0.0;
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$overpaid = (float) $obj->total_paid - (float) $obj->total_ttc;
				$totalImpact += $overpaid;
				$rows[] = array(
					'socid'       => (int) $obj->socid,
					'socname'     => $obj->socname,
					'socemail'    => $obj->socemail,
					'ref_label'   => $obj->ref,
					'invoices'    => array(
						array('id' => (int) $obj->rowid, 'ref' => $obj->ref, 'ref_client' => $obj->ref_client, 'datef' => $obj->datef, 'total_ttc' => (float) $obj->total_ttc, 'paye' => (int) $obj->paye),
					),
					'amount'      => $overpaid,
					'detail'      => $langs->transnoentities('ATB_CusAudit_Detail_CreditOverpaid', price($obj->total_paid), price($obj->total_ttc), price($overpaid)),
					'action_type' => 'create_credit',
				);
			}
			$this->db->free($resql);
		}

		$this->rules['CUS_CREDIT_OVERPAID'] = array(
			'code'        => 'CUS_CREDIT_OVERPAID',
			'category'    => 'credits_billing',
			'severity'    => 'error',
			'label'       => $langs->transnoentities('ATB_CusAudit_Rule_CreditOverpaid_Title'),
			'description' => $langs->transnoentities('ATB_CusAudit_Rule_CreditOverpaid_Desc'),
			'count'       => count($rows),
			'impact'      => $totalImpact,
			'rows'        => $rows,
		);
	}

	/**
	 * Règle 7 : Expéditions validées/livrées sans facture client rattachée
	 */
	private function checkUnbilledShipments($socid, $dateFrom, $dateTo)
	{
		global $langs;

		$rows = array();
		$totalImpact = 0.0;

		if (isModEnabled('expedition')) {
			$sql = "SELECT e.rowid, e.ref, e.date_delivery, e.date_creation,";
			$sql .= " s.rowid as socid, s.nom as socname, s.email as socemail,";
			$sql .= " COALESCE((SELECT SUM(ed.qty * cd.subprice * (1 + cd.tva_tx / 100)) FROM ".$this->db->prefix()."expeditiondet as ed";
			$sql .= "   INNER JOIN ".$this->db->prefix()."commandedet as cd ON cd.rowid = ed.fk_elementdet";
			$sql .= "   WHERE ed.fk_expedition = e.rowid), 0) as est_ttc";
			$sql .= " FROM ".$this->db->prefix()."expedition as e";
			$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = e.fk_soc";
			$sql .= " WHERE e.entity IN (".getEntity('expedition').")";
			$sql .= " AND e.fk_statut IN (1, 2)";
			$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$this->db->prefix()."element_element as ee WHERE ee.fk_source = e.rowid AND ee.sourcetype = 'shipping' AND ee.targettype = 'facture')";
			if ($socid > 0) {
				$sql .= " AND e.fk_soc = ".((int) $socid);
			}
			if (!empty($dateFrom)) {
				$sql .= " AND DATE(COALESCE(e.date_delivery, e.date_creation)) >= '".$this->db->escape($dateFrom)."'";
			}
			if (!empty($dateTo)) {
				$sql .= " AND DATE(COALESCE(e.date_delivery, e.date_creation)) <= '".$this->db->escape($dateTo)."'";
			}
			$sql .= " ORDER BY e.date_creation DESC";

			$resql = $this->db->query($sql);
			if ($resql) {
				while ($obj = $this->db->fetch_object($resql)) {
					$amt = (float) $obj->est_ttc;
					$totalImpact += $amt;
					$dateRef = $obj->date_delivery ?: $obj->date_creation;
					$rows[] = array(
						'socid'        => (int) $obj->socid,
						'socname'      => $obj->socname,
						'socemail'     => $obj->socemail,
						'ref_label'    => $obj->ref,
						'invoices'     => array(),
						'shipment_id'  => (int) $obj->rowid,
						'shipment_ref' => $obj->ref,
						'amount'       => $amt,
						'detail'       => $langs->transnoentities('ATB_CusAudit_Detail_UnbilledShipment', $obj->ref, dol_print_date($this->db->jdate($dateRef), 'day')),
						'action_type'  => 'bill_shipment',
					);
				}
				$this->db->free($resql);
			}
		}

		$this->rules['CUS_UNBILLED_SHIPMENT'] = array(
			'code'        => 'CUS_UNBILLED_SHIPMENT',
			'category'    => 'credits_billing',
			'severity'    => 'warning',
			'label'       => $langs->transnoentities('ATB_CusAudit_Rule_UnbilledShipment_Title'),
			'description' => $langs->transnoentities('ATB_CusAudit_Rule_UnbilledShipment_Desc'),
			'count'       => count($rows),
			'impact'      => $totalImpact,
			'rows'        => $rows,
		);
	}

	/**
	 * Règle 8 : Avoirs clients émis mais non convertis ni imputés (« avoirs dormants »)
	 */
	private function checkUnappliedCreditNotes($socid)
	{
		global $langs;

		$sql = "SELECT f.rowid, f.ref, f.ref_client, f.datef, ABS(f.total_ttc) as credit_ttc, f.paye,";
		$sql .= " s.rowid as socid, s.nom as socname, s.email as socemail,";
		$sql .= " (SELECT COUNT(*) FROM ".$this->db->prefix()."facture as f_open WHERE f_open.fk_soc = f.fk_soc AND f_open.entity IN (".getEntity('invoice').") AND f_open.type = 0 AND f_open.fk_statut = 1 AND f_open.paye = 0) as open_invoices_count";
		$sql .= " FROM ".$this->db->prefix()."facture as f";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = f.fk_soc";
		$sql .= " WHERE f.entity IN (".getEntity('invoice').")";
		$sql .= " AND f.type = 2 AND f.fk_statut = 1 AND f.paye = 0";
		$sql .= " AND NOT EXISTS (SELECT 1 FROM ".$this->db->prefix()."societe_remise_except as rem WHERE rem.fk_facture_source = f.rowid)";
		if ($socid > 0) {
			$sql .= " AND f.fk_soc = ".((int) $socid);
		}
		$sql .= " ORDER BY f.datef ASC";

		$rows = array();
		$totalImpact = 0.0;
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$amt = (float) $obj->credit_ttc;
				$totalImpact += $amt;
				$openNb = (int) $obj->open_invoices_count;
				$detail = $langs->transnoentities('ATB_CusAudit_Detail_DormantCredits', price($amt));
				if ($openNb > 0) {
					$detail .= ' '.$langs->transnoentities('ATB_CusAudit_Detail_DormantCreditsOpen', $openNb);
				}
				$rows[] = array(
					'socid'       => (int) $obj->socid,
					'socname'     => $obj->socname,
					'socemail'    => $obj->socemail,
					'ref_label'   => $obj->ref,
					'invoices'    => array(
						array('id' => (int) $obj->rowid, 'ref' => $obj->ref, 'ref_client' => $obj->ref_client, 'datef' => $obj->datef, 'total_ttc' => -$amt, 'paye' => 0),
					),
					'amount'      => $amt,
					'detail'      => $detail,
					'action_type' => 'apply_credit',
				);
			}
			$this->db->free($resql);
		}

		$this->rules['CUS_DORMANT_CREDITS'] = array(
			'code'        => 'CUS_DORMANT_CREDITS',
			'category'    => 'dormant_recurring',
			'severity'    => 'warning',
			'label'       => $langs->transnoentities('ATB_CusAudit_Rule_DormantCredits_Title'),
			'description' => $langs->transnoentities('ATB_CusAudit_Rule_DormantCredits_Desc'),
			'count'       => count($rows),
			'impact'      => $totalImpact,
			'rows'        => $rows,
		);
	}

	/**
	 * Règle 9 : Facturation récurrente anormalement doublée sur un même mois civil
	 */
	private function checkRecurringMonthlyDuplicates($socid, $dateFrom, $dateTo)
	{
		global $langs;

		$sql = "SELECT f.fk_soc, s.nom as socname, s.email as socemail,";
		$sql .= " DATE_FORMAT(f.datef, '%Y-%m') as ym, ROUND(f.total_ttc, 2) as amount_ttc, COUNT(*) as nb_in_month,";
		$sql .= " GROUP_CONCAT(CONCAT(f.rowid, ':', f.ref, ':', COALESCE(f.ref_client,''), ':', f.datef, ':', ROUND(f.total_ttc,2), ':', f.paye) ORDER BY f.datef ASC SEPARATOR '||') as items";
		$sql .= " FROM ".$this->db->prefix()."facture as f";
		$sql .= " INNER JOIN ".$this->db->prefix()."societe as s ON s.rowid = f.fk_soc";
		$sql .= " WHERE f.entity IN (".getEntity('invoice').")";
		$sql .= " AND f.type = 0 AND f.fk_statut IN (1, 2) AND ABS(f.total_ttc) > 0.01";
		$sql .= " AND (SELECT COUNT(DISTINCT DATE_FORMAT(f_hist.datef, '%Y-%m')) FROM ".$this->db->prefix()."facture as f_hist";
		$sql .= "      WHERE f_hist.fk_soc = f.fk_soc AND f_hist.entity IN (".getEntity('invoice').") AND f_hist.type = 0 AND f_hist.fk_statut IN (1, 2)";
		$sql .= "      AND ABS(f_hist.total_ttc - f.total_ttc) < 0.01) >= 3";
		$sql .= $this->buildInvoiceFilterSql('f', $socid, $dateFrom, $dateTo);
		$sql .= " GROUP BY f.fk_soc, s.nom, s.email, DATE_FORMAT(f.datef, '%Y-%m'), ROUND(f.total_ttc, 2)";
		$sql .= " HAVING COUNT(*) > 1";
		$sql .= " ORDER BY ym DESC";

		$rows = array();
		$totalImpact = 0.0;
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$amt = (float) $obj->amount_ttc * ((int) $obj->nb_in_month - 1);
				$totalImpact += $amt;
				$rows[] = array(
					'socid'       => (int) $obj->fk_soc,
					'socname'     => $obj->socname,
					'socemail'    => $obj->socemail,
					'ref_label'   => $langs->transnoentities('ATB_CusAudit_MonthRef', $obj->ym),
					'invoices'    => $this->parseConcatInvoices($obj->items),
					'amount'      => $amt,
					'detail'      => $langs->transnoentities('ATB_CusAudit_Detail_RecurringDouble', (int) $obj->nb_in_month, price($obj->amount_ttc), $obj->ym),
					'action_type' => 'inspect',
				);
			}
			$this->db->free($resql);
		}

		$this->rules['CUS_RECURRING_DOUBLE'] = array(
			'code'        => 'CUS_RECURRING_DOUBLE',
			'category'    => 'dormant_recurring',
			'severity'    => 'warning',
			'label'       => $langs->transnoentities('ATB_CusAudit_Rule_RecurringDouble_Title'),
			'description' => $langs->transnoentities('ATB_CusAudit_Rule_RecurringDouble_Desc'),
			'count'       => count($rows),
			'impact'      => $totalImpact,
			'rows'        => $rows,
		);
	}

	/**
	 * Construit les 3 indicateurs KPI de synthèse
	 */
	private function buildKpis()
	{
		global $langs;

		$this->kpis = array(
			'duplicates' => array(
				'title'   => $langs->transnoentities('ATB_CusAudit_Kpi_Duplicates'),
				'icon'    => 'fa-copy',
				'bg'      => '#4b459b',
				'anchor'  => 'sec-duplicates',
				'error'   => 0,
				'warning' => 0,
				'ok'      => 0,
			),
			'credits_billing' => array(
				'title'   => $langs->transnoentities('ATB_CusAudit_Kpi_CreditsBilling'),
				'icon'    => 'fa-sliders-h',
				'bg'      => '#6b6a82',
				'anchor'  => 'sec-credits-billing',
				'error'   => 0,
				'warning' => 0,
				'ok'      => 0,
			),
			'dormant_recurring' => array(
				'title'   => $langs->transnoentities('ATB_CusAudit_Kpi_DormantRecurring'),
				'icon'    => 'fa-clipboard-check',
				'bg'      => '#3b6e8c',
				'anchor'  => 'sec-dormant-recurring',
				'error'   => 0,
				'warning' => 0,
				'ok'      => 0,
			),
		);

		foreach ($this->rules as $r) {
			$cat = $r['category'];
			if (!isset($this->kpis[$cat])) {
				continue;
			}
			if ((int) $r['count'] === 0) {
				$this->kpis[$cat]['ok']++;
			} elseif ($r['severity'] === 'error') {
				$this->kpis[$cat]['error'] += (int) $r['count'];
			} else {
				$this->kpis[$cat]['warning'] += (int) $r['count'];
			}
		}
	}

	/**
	 * Helper pour décoder le GROUP_CONCAT de factures
	 */
	private function parseConcatInvoices($concatStr)
	{
		$res = array();
		if (empty($concatStr)) {
			return $res;
		}
		foreach (explode('||', $concatStr) as $chunk) {
			$parts = explode(':', $chunk);
			if (count($parts) >= 6) {
				$res[] = array(
					'id'         => (int) $parts[0],
					'ref'        => $parts[1],
					'ref_client' => $parts[2],
					'datef'      => $parts[3],
					'total_ttc'  => (float) $parts[4],
					'paye'       => (int) $parts[5],
				);
			}
		}
		return $res;
	}

	/**
	 * Rendu HTML des 3 cartes indicateurs KPI
	 *
	 * @param  string $baseUrl URL cible au clic sur une carte
	 * @return string
	 */
	public function renderKpiCards($baseUrl)
	{
		global $langs;

		$lblError   = $langs->trans('ATB_CusAudit_Status_Error');
		$lblWarning = $langs->trans('ATB_CusAudit_Status_Warning');
		$lblOk      = $langs->trans('ATB_CusAudit_Status_Ok');

		$out = '<style>
		.atb-kpi-grid{display:flex;flex-wrap:wrap;gap:16px;margin:12px 0 18px 0}
		.atb-kpi-card{flex:1 1 300px;display:flex;align-items:stretch;background:#fff;border:1px solid #e2e8f0;border-radius:6px;box-shadow:0 1px 3px rgba(0,0,0,0.06);overflow:hidden;text-decoration:none !important;color:inherit !important;transition:transform .12s,box-shadow .12s}
		.atb-kpi-card:hover{transform:translateY(-1px);box-shadow:0 4px 10px rgba(0,0,0,0.09)}
		.atb-kpi-icon{width:76px;min-height:86px;display:flex;align-items:center;justify-content:center;color:#fff;font-size:26px;flex-shrink:0}
		.atb-kpi-body{flex:1;padding:10px 14px;display:flex;flex-direction:column;justify-content:center;min-width:0}
		.atb-kpi-title{font-size:11px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:.03em;margin-bottom:6px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
		.atb-kpi-row{display:flex;justify-content:space-between;align-items:center;font-size:13px;line-height:1.5;color:#1e293b}
		.atb-kpi-badge{display:inline-block;min-width:22px;padding:1px 7px;border-radius:4px;font-size:11px;font-weight:700;text-align:center;color:#fff}
		.atb-kpi-badge.err{background:#991b1b}
		.atb-kpi-badge.warn{background:#b45309}
		.atb-kpi-badge.ok{background:#3b9c68}
		.atb-kpi-zero{color:#94a3b8;font-size:12px;padding:0 6px}
		</style>';

		$out .= '<div class="atb-kpi-grid">';
		foreach ($this->kpis as $kpi) {
			$href = dol_escape_htmltag($baseUrl.'#'.$kpi['anchor']);
			$out .= '<a class="atb-kpi-card" href="'.$href.'">';
			$out .= '<div class="atb-kpi-icon" style="background:'.dol_escape_htmltag($kpi['bg']).';"><span class="fas '.dol_escape_htmltag($kpi['icon']).'"></span></div>';
			$out .= '<div class="atb-kpi-body">';
			$out .= '<div class="atb-kpi-title" title="'.dol_escape_htmltag($kpi['title']).'">'.dol_escape_htmltag($kpi['title']).'</div>';

			$out .= '<div class="atb-kpi-row"><span>'.$lblError.'</span>';
			$out .= ($kpi['error'] > 0 ? '<span class="atb-kpi-badge err">'.((int) $kpi['error']).'</span>' : '<span class="atb-kpi-zero">0</span>');
			$out .= '</div>';

			$out .= '<div class="atb-kpi-row"><span>'.$lblWarning.'</span>';
			$out .= ($kpi['warning'] > 0 ? '<span class="atb-kpi-badge warn">'.((int) $kpi['warning']).'</span>' : '<span class="atb-kpi-zero">0</span>');
			$out .= '</div>';

			$out .= '<div class="atb-kpi-row"><span>'.$lblOk.'</span>';
			$out .= ($kpi['ok'] > 0 ? '<span class="atb-kpi-badge ok">'.((int) $kpi['ok']).'</span>' : '<span class="atb-kpi-zero">0</span>');
			$out .= '</div>';

			$out .= '</div></a>';
		}
		$out .= '</div>';

		return $out;
	}
}