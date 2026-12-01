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
require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';
require_once dol_buildpath('/accountancytoolbox/class/portalaudit.class.php', 0);

/**
 * Records invoice lifecycle events for traceability.
 */
class InterfaceAccountancyToolboxPortalTriggers extends DolibarrTriggers
{
    /** @var DoliDB */
    public $db;
    public $name = 'AccountancyToolboxPortalTriggers';
    public $family = 'interface';
    public $description = 'Accountancy toolbox portal invoice lifecycle audit';
    public $version = '1.0.0';
    public $picto = 'file-invoice-dollar';

    /** @param DoliDB $db Database handler */
    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Execute trigger.
     *
     * @param string $action Event code
     * @param CommonObject $object Object
     * @param User $user User
     * @param Translate $langs Langs
     * @param Conf $conf Conf
     * @return int
     */
    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
    {
        if (empty($conf->accountancytoolbox->enabled)) {
            return 0;
        }
        $events = array(
            'BILL_VALIDATE', 'BILL_MODIFY', 'BILL_CANCEL', 'BILL_DELETE',
            'BILL_SUPPLIER_VALIDATE', 'BILL_SUPPLIER_MODIFY', 'BILL_SUPPLIER_CANCEL', 'BILL_SUPPLIER_DELETE',
        );
        if (!in_array($action, $events, true)) {
            return 0;
        }
        $audit = new PortalAudit($this->db);
        $audit->logEvent(null, 'dolibarr_'.$action, 'success', array(
            'object_id' => isset($object->id) ? (int) $object->id : 0,
            'object_ref' => isset($object->ref) ? (string) $object->ref : '',
            'element' => isset($object->element) ? (string) $object->element : '',
            'internal_user_id' => (int) $user->id,
        ));
        return 0;
    }
}
