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

/**
 *  \file    accountancytoolbox/core/boxes/box_accountancytoolbox_portal.php
 *  \ingroup accountancytoolbox
 *  \brief   Widget tableau de bord - portail comptable du cabinet
 */

include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';

/**
 *  Widget : vue d'ensemble du portail comptable (comptes, invitations, transmissions).
 */
class box_accountancytoolbox_portal extends ModeleBoxes
{
    public $boxcode = "accountancytoolbox_portal";
    public $boximg = "fa-file-invoice-dollar";
    public $boxlabel;
    public $depends = array("accountancytoolbox");

    public $info_box_head = array();
    public $info_box_contents = array();

    /**
     *  Constructor.
     */
    public function __construct($db, $param = '')
    {
        global $user, $langs;
        $this->db = $db;
        $langs->loadLangs(array("accountancytoolbox@accountancytoolbox", "portal@accountancytoolbox"));
        $this->boxlabel = $langs->transnoentitiesnoconv("BoxPortalTitle");
        $this->hidden = !$user->hasRight('accountancytoolbox', 'portal', 'read');
    }

    /**
     *  Load data and build the widget HTML.
     */
    public function loadBox($max = 5)
    {
        global $conf, $langs, $user;

        $langs->loadLangs(array("accountancytoolbox@accountancytoolbox", "portal@accountancytoolbox"));
        dol_include_once('/accountancytoolbox/lib/accountancytoolbox.lib.php');

        $sql = "SELECT (SELECT COUNT(*) FROM ".$this->db->prefix()."accountancytoolbox_portal_account WHERE entity = ".((int) $conf->entity)." AND status = 1) as accounts,";
        $sql .= " (SELECT COUNT(*) FROM ".$this->db->prefix()."accountancytoolbox_portal_invitation WHERE entity = ".((int) $conf->entity)." AND status = 0 AND expires_at >= '".$this->db->idate(dol_now())."') as invitations,";
        $sql .= " (SELECT COUNT(*) FROM ".$this->db->prefix()."accountancytoolbox_portal_transmission WHERE entity = ".((int) $conf->entity)." AND datec >= '".$this->db->idate(dol_now() - 2592000)."') as transmissions";
        $resql = $this->db->query($sql);
        $stats = $resql ? $this->db->fetch_object($resql) : (object) array('accounts' => 0, 'invitations' => 0, 'transmissions' => 0);

        $this->info_box_head = array(
            'text' => $langs->trans('BoxPortalTitle'),
            'limit' => 4000,
            'subtext' => '',
        );

        $html = '<div style="padding:10px 16px 6px;">';
        $html .= '<div class="fichecenter">';
        $html .= '<div class="atb-portal-kpi"><strong>'.((int) $stats->accounts).'</strong>'.$langs->trans('ActivePortalAccounts').'</div>';
        $html .= '<div class="atb-portal-kpi"><strong>'.((int) $stats->invitations).'</strong>'.$langs->trans('PendingInvitations').'</div>';
        $html .= '<div class="atb-portal-kpi"><strong>'.((int) $stats->transmissions).'</strong>'.$langs->trans('TransmissionsLast30Days').'</div>';
        $html .= '</div>';
        $html .= '<br><div class="info">'.$langs->trans('ATBPortalDashboardHelp').'</div>';
        $html .= '<br>';
        if ($user->hasRight('accountancytoolbox', 'portal', 'write')) {
            $html .= '<a class="butActionSmall" href="'.dol_buildpath('/accountancytoolbox/admin/portal_invitations.php', 1).'">'.$langs->trans('CreateInvitation').'</a> ';
        }
        $html .= '<a class="butActionSmall" target="_blank" rel="noopener" href="'.portalPublicBaseUrl().'/index.php">'.$langs->trans('OpenPublicPortal').'</a>';
        $html .= '</div>';

        $this->info_box_contents[0][] = array(
            'td' => 'colspan="3" class="nohover" style="padding:0;"',
            'text' => $html,
            'asis' => 1,
        );
    }

    /**
     *  Show the box (standard Dolibarr method).
     */
    public function showBox($head = null, $contents = null, $nooutput = 0)
    {
        return parent::showBox($this->info_box_head, $this->info_box_contents, $nooutput);
    }
}
