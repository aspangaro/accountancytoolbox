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
require_once __DIR__.'/_bootstrap.php';
$portalAccount = $portalAuth->requireAccount();

portalPublicHeader($langs->trans('WorkflowMenu'), $portalAccount);
print '<h1>'.$langs->trans('WorkflowTitle').'</h1>';
print '<section class="cp-card"><p>'.$langs->trans('WorkflowIntro').'</p>';
print '<ol>';
print '<li>'.$langs->trans('WorkflowStep1').'</li>';
print '<li>'.$langs->trans('WorkflowStep2').'</li>';
print '<li>'.$langs->trans('WorkflowStep3').'</li>';
print '<li>'.$langs->trans('WorkflowStep4').'</li>';
print '</ol>';
print '<div class="cp-actions"><a class="cp-button" href="documents.php">'.$langs->trans('SearchDocuments').'</a>';
if (portalCsvHas($portalAccount['permissions'], 'api')) {
    print '<a class="cp-button cp-button-secondary" href="api_tokens.php">'.$langs->trans('ManageApiTokens').'</a>';
}
print '</div></section>';

// Mention éditeur (non configurable).
print '<section class="cp-card"><p class="cp-muted">'.$langs->transnoentities('ATBPortalCredit').'</p></section>';
portalPublicFooter();
