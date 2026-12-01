<?php
/* Copyright (C) 2026       Lemon                   <hello@hellolemon.fr>  (code d'origine : module LemonPulse, GPL v3+)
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

/**
 *  \file       htdocs/accountancytoolbox/core/boxes/box_accountancytoolbox_ca.php
 *  \ingroup    accountancytoolbox
 *  \brief      Widget tableau de bord - chiffre d'affaires de l'exercice (basé sur les factures clients)
 */

include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';

/**
 *  Widget : CA de l'exercice en cours, comparaison N-1 même période, objectif optionnel.
 */
class box_accountancytoolbox_ca extends ModeleBoxes
{
	public $boxcode = "accountancytoolbox_ca";
	public $boximg = "fa-chart-line";
	public $boxlabel;
	public $depends = array("facture");

	public $info_box_head = array();
	public $info_box_contents = array();

	/**
	 *  Constructeur.
	 */
	public function __construct($db, $param = '')
	{
		global $user, $langs;
		$this->db = $db;
		$langs->load("accountancytoolbox@accountancytoolbox");
		$this->boxlabel = $langs->transnoentitiesnoconv("BoxCaTitle");
		$this->hidden = !$user->hasRight('facture', 'lire');
	}

	/**
	 *  Charge les données et compose le HTML du widget.
	 */
	public function loadBox($max = 5)
	{
		global $conf, $langs;

		$langs->load("accountancytoolbox@accountancytoolbox");
		$langs->load("main");

		require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
		$form = new Form($this->db);

		$mois_start = self::resolveFiscalMonthStart();
		$objectif = (float) getDolGlobalString('ACCOUNTANCYTOOLBOX_OBJECTIF_ANNUEL', '0');

		$today = dol_now();
		$cur_year = (int) dol_print_date($today, '%Y');
		$cur_month = (int) dol_print_date($today, '%m');

		// Calcul de l'exercice courant
		$fy_start_year = $cur_year - ($cur_month >= $mois_start ? 0 : 1);
		$fy_start = dol_mktime(0, 0, 0, $mois_start, 1, $fy_start_year);
		$prev_fy_start = dol_time_plus_duree($fy_start, -1, 'y');
		$prev_fy_end_full = $fy_start - 1;
		$prev_fy_same_period_end = dol_time_plus_duree($today, -1, 'y');

		$ca_courant = $this->sumTotalHT($fy_start, $today);
		$ca_n1_meme_periode = $this->sumTotalHT($prev_fy_start, $prev_fy_same_period_end);
		$ca_n1_complet = $this->sumTotalHT($prev_fy_start, $prev_fy_end_full);

		$evol_ca = $this->evolution($ca_courant, $ca_n1_meme_periode);

		// Chargement des données mensuelles sur 12 mois glissants
		$monthlyData = $this->getMonthlyComparisonData($today);

		$this->info_box_head = array(
			'text' => $langs->trans('BoxCaTitle').' '.$form->textwithpicto('', $langs->trans('CaNote')),
			'limit' => 4000,
			'subtext' => dol_print_date($fy_start, 'day').' → '.dol_print_date($today, 'day'),
			'subpicto' => '',
		);

		// Section héro & kpi globaux
		$html = $this->renderHero($ca_courant, $evol_ca, $langs->trans('CaEnCours'), $langs, $conf);
		$html .= $this->renderRefRows(array(
			array($langs->trans('CaN1MemePeriode'), $ca_n1_meme_periode),
			array($langs->trans('CaN1Complet'), $ca_n1_complet),
		), $langs, $conf);

		if ($objectif > 0) {
			$html .= $this->renderObjectif($objectif, $ca_courant, $langs, $conf);
		}

		// Options de bascule "Voir graphique" et "Voir les chiffres" (JavaScript local)
		$html .= $this->renderOptionsToggle($monthlyData, $langs, $conf);

		$this->info_box_contents[0][] = array(
			'td' => 'colspan="3" class="nohover" style="padding:0;"',
			'text' => $html,
			'asis' => 1,
		);
	}

	/**
	 *  Affichage de la box (méthode standard Dolibarr).
	 */
	public function showBox($head = null, $contents = null, $nooutput = 0)
	{
		return parent::showBox($this->info_box_head, $this->info_box_contents, $nooutput);
	}

	private function renderHero($value, $evol, $label, $langs, $conf)
	{
		$h = '<div style="padding:10px 16px 6px;">';
		$h .= '<div style="display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;">';
		$h .= '<div style="font-size:26px;font-weight:600;letter-spacing:-0.02em;line-height:1;">';
		$h .= price($value, 0, $langs, 1, 0, 0, $conf->currency);
		$h .= '</div>';
		$h .= $this->renderPill($evol, $langs);
		$h .= '</div>';
		$h .= '<div style="font-size:11px;color:#888;text-transform:uppercase;letter-spacing:0.05em;margin-top:4px;font-weight:500;">'.$label.'</div>';
		$h .= '</div>';
		return $h;
	}

	private function renderPill($evol, $langs)
	{
		if ($evol['pct'] === null) {
			return '<span style="display:inline-block;padding:3px 8px;border-radius:10px;background:#f4f4f4;color:#888;font-size:12px;font-weight:600;">—</span>';
		}
		$pct = $evol['pct'];
		$is_positive = $pct >= 0;
		$bg = $is_positive ? '#e8f5e9' : '#fdecea';
		$fg = $is_positive ? '#2e7d32' : '#c62828';
		$arrow = $is_positive ? '↑' : '↓';
		$sign = $pct > 0 ? '+' : '';
		return '<span style="display:inline-block;padding:3px 8px;border-radius:10px;background:'.$bg.';color:'.$fg.';font-size:12px;font-weight:600;line-height:1.4;">'.$arrow.' '.$sign.$this->formatDecimal($pct, $langs).'&nbsp;% sur un an</span>';
	}

	private function renderRefRows($rows, $langs, $conf)
	{
		$h = '<div style="padding:0 16px 8px;display:flex;flex-direction:column;gap:2px;">';
		foreach ($rows as $row) {
			list($label, $value) = $row;
			$h .= '<div style="display:flex;justify-content:space-between;font-size:12px;color:#999;">';
			$h .= '<span>'.$label.'</span>';
			$h .= '<span style="font-variant-numeric:tabular-nums;">'.price($value, 0, $langs, 1, 0, 0, $conf->currency).'</span>';
			$h .= '</div>';
		}
		$h .= '</div>';
		return $h;
	}

	private function renderObjectif($objectif, $ca, $langs, $conf)
	{
		$pct = $ca > 0 ? round(($ca / $objectif) * 100, 1) : 0;
		$bar_width = min(100, max(0, $pct));
		$color = $this->objectifColor($pct);

		$h = '<div style="padding:2px 16px 10px;">';
		$h .= '<div style="display:flex;justify-content:space-between;font-size:11px;color:#666;margin-bottom:4px;">';
		$h .= '<span style="text-transform:uppercase;letter-spacing:0.05em;font-weight:500;">'.$langs->trans('ATBCaObjectif').' · '.price($objectif, 0, $langs, 0, 0, 0, $conf->currency).'</span>';
		$h .= '<span style="font-weight:600;">'.$this->formatDecimal($pct, $langs).'&nbsp;%</span>';
		$h .= '</div>';
		$h .= '<div style="background:#f0f0f0;border-radius:99px;height:4px;overflow:hidden;">';
		$h .= '<div style="background:'.$color.';height:100%;width:'.$bar_width.'%;border-radius:99px;"></div>';
		$h .= '</div>';
		$h .= '</div>';
		return $h;
	}

	private function objectiveColor($pct)
	{
		if ($pct >= 100) {
			return '#2e7d32';
		}
		if ($pct >= 75) {
			return '#0288d1';
		}
		if ($pct >= 50) {
			return '#f57c00';
		}
		return '#c62828';
	}

	private function renderOptionsToggle($monthlyData, $langs, $conf)
	{
		global $user;

		$uniqId = uniqid('ca_box_');
		$storageKey = 'atb_ca_box_prefs_u'.(int) $user->id;

		// 1. Boutons d'interrupteurs
		$h = '<div style="padding: 10px 16px; border-top: 1px solid #f0f0f0; display:flex; gap:10px; flex-wrap:wrap; background:#fafafa;">';
		$h .= '<button type="button" id="btn_chart_'.$uniqId.'" onclick="toggleCaView(\'chart\', \''.$uniqId.'\', \''.$storageKey.'\')" class="button" style="display:inline-flex; align-items:center; gap:5px; font-size:11px; padding:4px 10px; margin:0;"><span class="fa fa-chart-bar"></span> Voir graphique</button>';
		$h .= '<button type="button" id="btn_data_'.$uniqId.'" onclick="toggleCaView(\'data\', \''.$uniqId.'\', \''.$storageKey.'\')" class="button" style="display:inline-flex; align-items:center; gap:5px; font-size:11px; padding:4px 10px; margin:0;"><span class="fa fa-table"></span> Voir les chiffres</button>';
		$h .= '</div>';

		// 2. Vue Graphique (fermée par défaut)
		$h .= '<div id="view_chart_'.$uniqId.'" style="display:none; padding:12px 16px; background:#fff;">';
		$h .= $this->renderSvgChart($monthlyData, $langs, $conf);
		$h .= '</div>';

		// 3. Vue Chiffres (fermée par défaut)
		$h .= '<div id="view_data_'.$uniqId.'" style="display:none; padding:12px 16px; background:#fff; border-top: 1px solid #eee;">';
		$h .= '<table class="noborder" style="width:100%; font-size:11px; border-collapse:collapse;">';
		$h .= '<tr class="liste_titre" style="border-bottom:1.5px solid #ddd;">';
		$h .= '<th class="left">Mois</th>';
		$h .= '<th class="right">12 derniers mois</th>';
		$h .= '<th class="right">Un an avant</th>';
		$h .= '</tr>';
		foreach ($monthlyData as $data) {
			$h .= '<tr style="border-bottom:1px solid #f0f0f0; height:24px;">';
			$h .= '<td class="left" style="color:#555;">'.dol_escape_htmltag($data['label']).'</td>';
			$h .= '<td class="right" style="font-weight:600; color:#333;">'.price($data['current'], 0, $langs, 1, 0, 0, $conf->currency).'</td>';
			$h .= '<td class="right" style="color:#999;">'.price($data['previous'], 0, $langs, 1, 0, 0, $conf->currency).'</td>';
			$h .= '</tr>';
		}
		$h .= '</table>';
		$h .= '</div>';

		// 4. Javascript : restauration au chargement + sauvegarde au clic
		$h .= '<script>
			function applyCaView(id, prefs) {
				var viewChart = document.getElementById("view_chart_" + id);
				var viewData = document.getElementById("view_data_" + id);
				var btnChart = document.getElementById("btn_chart_" + id);
				var btnData = document.getElementById("btn_data_" + id);

				if (viewChart && btnChart) {
					viewChart.style.display = prefs.chart ? "block" : "none";
					btnChart.classList.toggle("button-active", !!prefs.chart);
				}
				if (viewData && btnData) {
					viewData.style.display = prefs.data ? "block" : "none";
					btnData.classList.toggle("button-active", !!prefs.data);
				}
			}

			function toggleCaView(target, id, storageKey) {
				var prefs = { chart: false, data: false };
				try {
					var saved = localStorage.getItem(storageKey);
					if (saved) prefs = JSON.parse(saved);
				} catch (e) {}

				prefs[target] = !prefs[target];

				try {
					localStorage.setItem(storageKey, JSON.stringify(prefs));
				} catch (e) {}

				applyCaView(id, prefs);
			}

			(function() {
				var prefs = { chart: false, data: false };
				try {
					var saved = localStorage.getItem("'.$storageKey.'");
					if (saved) prefs = JSON.parse(saved);
				} catch (e) {}
				applyCaView("'.$uniqId.'", prefs);
			})();
		</script>';

		return $h;
	}

	private function renderSvgChart($monthlyData, $langs, $conf)
	{
		// Détermine les échelles
		$maxVal = 1000.0;
		foreach ($monthlyData as $data) {
			if ($data['current'] > $maxVal) $maxVal = $data['current'];
			if ($data['previous'] > $maxVal) $maxVal = $data['previous'];
		}
		$maxValRounded = ceil($maxVal / 1000) * 1000;

		$width = 500;
		$height = 180;
		$paddingLeft = 35;
		$paddingRight = 10;
		$paddingTop = 15;
		$paddingBottom = 25;

		$chartWidth = $width - $paddingLeft - $paddingRight;
		$chartHeight = $height - $paddingTop - $paddingBottom;
		$nbPoints = count($monthlyData);
		$colWidth = $chartWidth / $nbPoints;

		$svg = '<svg viewBox="0 0 '.$width.' '.$height.'" style="width:100%; height:auto; overflow:visible;">';
		$svg .= '<style>'
			.'.ca-zone{fill:transparent}'
			.'.ca-curve{pointer-events:none}'
			.'.ca-tip{opacity:0;pointer-events:none;transition:opacity .1s ease}'
			.'.ca-zone:hover + .ca-tip{opacity:1}'
			.'</style>';

		// Légende
		$svg .= '<g transform="translate('.$paddingLeft.', 0)" style="font-size:9px; fill:#555;">';
		$svg .= '<rect x="0" y="0" width="10" height="6" fill="#a0522d" rx="1" />';
		$svg .= '<text x="14" y="6">'.dol_escape_htmltag($langs->transnoentitiesnoconv('CaLegend12LastMonths')).'</text>';
		$svg .= '<line x1="120" y1="3" x2="135" y2="3" stroke="#4682b4" stroke-width="1.5" stroke-dasharray="3,3" />';
		$svg .= '<circle cx="127" cy="3" r="2" fill="#4682b4" />';
		$svg .= '<text x="140" y="6">'.dol_escape_htmltag($langs->transnoentitiesnoconv('CaLegendOneYearBefore')).'</text>';
		$svg .= '</g>';

		// Lignes de guidage horizontales
		$steps = 4;
		for ($i = 0; $i <= $steps; $i++) {
			$yVal = ($maxValRounded / $steps) * $i;
			$yPos = $height - $paddingBottom - ($yVal / $maxValRounded) * $chartHeight;

			$svg .= '<line x1="'.$paddingLeft.'" y1="'.$yPos.'" x2="'.($width - $paddingRight).'" y2="'.$yPos.'" stroke="#f0f0f0" stroke-width="1" />';
			$svg .= '<text x="'.($paddingLeft - 5).'" y="'.($yPos + 3).'" text-anchor="end" style="font-size:8px; fill:#999;">'.($yVal >= 1000 ? ($yVal / 1000).' k' : $yVal).' €</text>';
		}

		// Colonnes (12 derniers mois) et tracés courbe (Un an avant)
		$points = array();
		foreach ($monthlyData as $idx => $data) {
			$xCenter = $paddingLeft + ($idx * $colWidth) + ($colWidth / 2);

			// Barre 12 derniers mois
			$barHeight = ($data['current'] / $maxValRounded) * $chartHeight;
			$barX = $paddingLeft + ($idx * $colWidth) + 4;
			$barY = $height - $paddingBottom - $barHeight;
			$barW = max(2, $colWidth - 8);

			$svg .= '<rect x="'.$barX.'" y="'.$barY.'" width="'.$barW.'" height="'.max(1, $barHeight).'" fill="#a0522d" rx="1.5" />';

			// Capture les coordonnées pour la courbe N-1
			$prevY = $height - $paddingBottom - ($data['previous'] / $maxValRounded) * $chartHeight;
			$points[] = $xCenter.','.$prevY;

			// Label des mois
			$svg .= '<text x="'.$xCenter.'" y="'.($height - 10).'" text-anchor="middle" style="font-size:8.5px; fill:#777;">'.dol_escape_htmltag($data['label']).'</text>';

			// Zone de survol + infobulle du mois (N et N-1)
			$colLeft = $paddingLeft + ($idx * $colWidth);
			$tipW = 122;
			$tipH = 42;
			$tipY = max($paddingTop, min($barY, $prevY) - $tipH - 6);
			$tipX = $xCenter - ($tipW / 2);
			if ($tipX < 0) {
				$tipX = 0;
			}
			if ($tipX + $tipW > $width) {
				$tipX = $width - $tipW;
			}

			$svg .= '<rect class="ca-zone" x="'.$colLeft.'" y="'.$paddingTop.'" width="'.$colWidth.'" height="'.$chartHeight.'" />';
			$svg .= '<g class="ca-tip">';
			$svg .= '<rect x="'.$tipX.'" y="'.$tipY.'" width="'.$tipW.'" height="'.$tipH.'" rx="4" fill="#ffffff" stroke="#d0d4da" stroke-width="1" />';
			$svg .= '<text x="'.$xCenter.'" y="'.($tipY + 13).'" text-anchor="middle" style="font-size:9px; font-weight:700; fill:#333;">'.dol_escape_htmltag(strtoupper($data['label'])).'</text>';
			$svg .= '<rect x="'.($tipX + 8).'" y="'.($tipY + 19).'" width="7" height="7" fill="#a0522d" rx="1" />';
			$svg .= '<text x="'.($tipX + 20).'" y="'.($tipY + 26).'" style="font-size:8.5px; fill:#555;">'.dol_escape_htmltag($langs->transnoentitiesnoconv('CaLegend12LastMonths').' : '.price($data['current'], 0, $langs, 1, 0, 0, $conf->currency)).'</text>';
			$svg .= '<line x1="'.($tipX + 7).'" y1="'.($tipY + 33).'" x2="'.($tipX + 15).'" y2="'.($tipY + 33).'" stroke="#4682b4" stroke-width="1.5" stroke-dasharray="2,2" />';
			$svg .= '<text x="'.($tipX + 20).'" y="'.($tipY + 36).'" style="font-size:8.5px; fill:#555;">'.dol_escape_htmltag($langs->transnoentitiesnoconv('CaLegendOneYearBefore').' : '.price($data['previous'], 0, $langs, 1, 0, 0, $conf->currency)).'</text>';
			$svg .= '</g>';
		}

		// Tracé de la courbe comparaison N-1
		$pathData = 'M ' . implode(' L ', $points);
		$svg .= '<path class="ca-curve" d="'.$pathData.'" fill="none" stroke="#4682b4" stroke-width="1.5" stroke-dasharray="3,3" />';
		foreach ($points as $pt) {
			list($px, $py) = explode(',', $pt);
			$svg .= '<circle class="ca-curve" cx="'.$px.'" cy="'.$py.'" r="2" fill="#4682b4" />';
		}

		$svg .= '</svg>';
		return $svg;
	}

	private function getMonthlyComparisonData($today)
	{
		$data = array();
		$cur_month = (int) dol_print_date($today, '%m');
		$cur_year = (int) dol_print_date($today, '%Y');

		// Démarre 11 mois en arrière
		$start_ts = dol_mktime(0, 0, 0, $cur_month, 1, $cur_year);
		$base = dol_time_plus_duree($start_ts, -11, 'm');

		for ($i = 0; $i < 12; $i++) {
			$m_ts = dol_time_plus_duree($base, $i, 'm');
			$m = (int) dol_print_date($m_ts, '%m');
			$y = (int) dol_print_date($m_ts, '%Y');

			// Mois courant (Année N)
			$start = dol_mktime(0, 0, 0, $m, 1, $y);
			$end = dol_mktime(23, 59, 59, $m, (int) date('t', $start), $y);

			// Même mois l'année passée (Année N-1)
			$prev_start = dol_time_plus_duree($start, -1, 'y');
			$prev_end = dol_mktime(23, 59, 59, $m, (int) date('t', $prev_start), $y - 1);

			$m_label = strtolower(dol_print_date($start, '%b %y'));

			$data[] = array(
				'label' => $m_label,
				'current' => $this->sumTotalHT($start, $end),
				'previous' => $this->sumTotalHT($prev_start, $prev_end),
			);
		}

		return $data;
	}

	/**
	 *  Mois de début d'exercice : config société, puis module Comptabilité, sinon janvier.
	 *
	 *  @return int  Mois 1-12
	 */
	public static function resolveFiscalMonthStart()
	{
		$societe = (int) getDolGlobalString('SOCIETE_FISCAL_MONTH_START', '0');
		if ($societe >= 1 && $societe <= 12) {
			return $societe;
		}
		$compta = (int) getDolGlobalString('ACCOUNTING_FISCAL_PERIOD_MONTH_START', '0');
		if ($compta >= 1 && $compta <= 12) {
			return $compta;
		}
		return 1;
	}

	/**
	 *  Somme du total HT des factures clients validées sur une période.
	 *  Exclut les factures remplacées (close_code = 'replaced') pour ne pas les compter en double.
	 *
	 *  @param  int     $date_start  Timestamp début
	 *  @param  int     $date_end    Timestamp fin
	 *  @return float
	 */
	private function sumTotalHT($date_start, $date_end)
	{
		$sql = "SELECT SUM(f.total_ht) as total";
		$sql .= " FROM ".MAIN_DB_PREFIX."facture as f";
		$sql .= " WHERE f.fk_statut > 0";
		$sql .= " AND (f.fk_statut <> 3 OR COALESCE(f.close_code, '') <> 'replaced')";
		$sql .= " AND f.entity IN (".getEntity('invoice').")";
		$sql .= " AND f.datef >= '".$this->db->idate($date_start)."'";
		$sql .= " AND f.datef <= '".$this->db->idate($date_end)."'";

		$resql = $this->db->query($sql);
		if (!$resql) {
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			return 0.0;
		}
		$obj = $this->db->fetch_object($resql);
		return (float) ($obj->total ?? 0);
	}

	private function evolution($current, $previous)
	{
		if (abs($previous) < 0.01) {
			return array('pct' => null, 'abs' => $current);
		}
		return array(
			'pct' => round((($current - $previous) / abs($previous)) * 100, 1),
			'abs' => $current - $previous,
		);
	}

	private function formatDecimal($value, $langs)
	{
		return price($value, 0, $langs, 1, 1, 1);
	}
}