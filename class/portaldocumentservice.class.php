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
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once __DIR__.'/../lib/accountancytoolbox.lib.php';

/**
 * Read-only service exposing validated customer and supplier invoices.
 */
class PortalDocumentService
{
    /** @var DoliDB */
    private $db;

    /**
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Search documents using portal filters.
     *
     * @param array<string,mixed> $filters Filters
     * @param array<string,mixed> $account Portal account
     * @param int $limit Maximum rows
     * @param int $offset Offset
     * @return array<int,array<string,mixed>>
     */
    public function search($filters, $account, $limit = 250, $offset = 0)
    {
        $limit = max(1, min(1000, (int) $limit));
        $offset = max(0, (int) $offset);
        $source = isset($filters['source']) ? (string) $filters['source'] : 'all';
        $rows = array();

        if (($source === 'all' || $source === 'customer') && portalCsvHas($account['permissions'], 'customer')) {
            $rows = array_merge($rows, $this->searchCustomer($filters, $account, $limit + $offset));
        }
        if (($source === 'all' || $source === 'supplier') && portalCsvHas($account['permissions'], 'supplier')) {
            $rows = array_merge($rows, $this->searchSupplier($filters, $account, $limit + $offset));
        }
        // Expense reports: requires both the native Dolibarr module and the dedicated
        // portal permission. Without the permission no row, no count and no file is returned.
        if (($source === 'all' || $source === 'expense') && portalCsvHas($account['permissions'], 'expense') && isModEnabled('expensereport')) {
            $rows = array_merge($rows, $this->searchExpense($filters, $account, $limit + $offset));
        }

        usort($rows, function ($a, $b) {
            $dateCompare = strcmp((string) $b['date'], (string) $a['date']);
            return $dateCompare !== 0 ? $dateCompare : strcmp((string) $b['ref'], (string) $a['ref']);
        });

        return array_slice($rows, $offset, $limit);
    }

    /**
     * Fetch one authorized document.
     *
     * @param string $source customer|supplier|expense
     * @param int $id Document ID
     * @param array<string,mixed> $account Portal account
     * @return array<string,mixed>|false
     */
    public function fetchOne($source, $id, $account)
    {
        // Un identifiant absent, nul ou négatif doit être REFUSÉ. Sans cette garde, le
        // filtre "id" était ignoré (0 est "empty") et la recherche renvoyait la première
        // pièce accessible : l'appelant croyait servir le document demandé.
        $id = (int) $id;
        if ($id <= 0) {
            return false;
        }
        $rows = $this->search(array('source' => $source, 'id' => $id), $account, 1, 0);
        return !empty($rows) ? $rows[0] : false;
    }

    /**
     * List third parties present in accessible invoices.
     *
     * @param array<string,mixed> $account Portal account
     * @return array<int,array<string,mixed>>
     */
    public function listThirdParties($account)
    {
        global $conf;
        $parts = array();
        if (portalCsvHas($account['permissions'], 'customer')) {
            $sql = "SELECT DISTINCT s.rowid, s.nom FROM ".$this->db->prefix()."societe s";
            $sql .= " INNER JOIN ".$this->db->prefix()."facture f ON f.fk_soc = s.rowid";
            $sql .= " WHERE f.entity = ".((int) $conf->entity)." AND f.fk_statut > 0";
            $resql = $this->db->query($sql);
            while ($resql && ($obj = $this->db->fetch_object($resql))) {
                $parts[(int) $obj->rowid] = array('id' => (int) $obj->rowid, 'name' => (string) $obj->nom);
            }
        }
        if (portalCsvHas($account['permissions'], 'supplier')) {
            $sql = "SELECT DISTINCT s.rowid, s.nom FROM ".$this->db->prefix()."societe s";
            $sql .= " INNER JOIN ".$this->db->prefix()."facture_fourn f ON f.fk_soc = s.rowid";
            $sql .= " WHERE f.entity = ".((int) $conf->entity)." AND f.fk_statut > 0";
            $resql = $this->db->query($sql);
            while ($resql && ($obj = $this->db->fetch_object($resql))) {
                $parts[(int) $obj->rowid] = array('id' => (int) $obj->rowid, 'name' => (string) $obj->nom);
            }
        }
        usort($parts, function ($a, $b) {
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });
        return array_values($parts);
    }

    /**
     * Count accessible documents per source, for the dashboard tiles.
     *
     * Counted in SQL rather than by walking a page of results: a tile built from a
     * capped search() tells the firm "100 documents" whatever the real volume.
     *
     * @param array<string,mixed> $account Portal account
     * @return array<string,int> customer, supplier, expense, never, total
     */
    public function countBySource($account)
    {
        global $conf;

        $entity = (int) $conf->entity;
        $counts = array('customer' => 0, 'supplier' => 0, 'expense' => 0, 'never' => 0, 'total' => 0);

        if (portalCsvHas($account['permissions'], 'customer')) {
            $from = " FROM ".$this->db->prefix()."facture f WHERE f.entity = ".$entity." AND f.fk_statut > 0";
            $counts['customer'] = $this->countRows("SELECT COUNT(*) as nb".$from);
            $counts['never'] += $this->countRows("SELECT COUNT(*) as nb".$from.$this->buildWhere(array('transmission' => 'never'), 'f', 'customer'));
        }
        if (portalCsvHas($account['permissions'], 'supplier')) {
            $from = " FROM ".$this->db->prefix()."facture_fourn f WHERE f.entity = ".$entity." AND f.fk_statut > 0";
            $counts['supplier'] = $this->countRows("SELECT COUNT(*) as nb".$from);
            $counts['never'] += $this->countRows("SELECT COUNT(*) as nb".$from.$this->buildWhere(array('transmission' => 'never'), 'f', 'supplier'));
        }
        if (portalCsvHas($account['permissions'], 'expense') && isModEnabled('expensereport')) {
            $statuses = implode(',', array_map('intval', portalExpenseStatuses()));
            $from = " FROM ".$this->db->prefix()."expensereport e WHERE e.entity = ".$entity." AND e.fk_statut IN (".$statuses.")";
            $counts['expense'] = $this->countRows("SELECT COUNT(*) as nb".$from);
            $counts['never'] += $this->countRows("SELECT COUNT(*) as nb".$from.$this->buildWhereExpense(array('transmission' => 'never'), 'e'));
        }
        $counts['total'] = $counts['customer'] + $counts['supplier'] + $counts['expense'];

        return $counts;
    }

    /**
     * @param string $sql Counting query returning a "nb" column
     * @return int
     */
    private function countRows($sql)
    {
        $resql = $this->db->query($sql);
        if (!$resql) {
            return 0;
        }
        $obj = $this->db->fetch_object($resql);
        return $obj ? (int) $obj->nb : 0;
    }

    /**
     * List employees owning at least one accessible expense report.
     *
     * @param array<string,mixed> $account Portal account
     * @return array<int,array<string,mixed>>
     */
    public function listEmployees($account)
    {
        global $conf;
        $employees = array();
        if (!portalCsvHas($account['permissions'], 'expense') || !isModEnabled('expensereport')) {
            return $employees;
        }
        $statuses = portalExpenseStatuses();
        $sql = "SELECT DISTINCT u.rowid, u.firstname, u.lastname, u.login FROM ".$this->db->prefix()."user u";
        $sql .= " INNER JOIN ".$this->db->prefix()."expensereport e ON e.fk_user_author = u.rowid";
        $sql .= " WHERE e.entity = ".((int) $conf->entity);
        $sql .= " AND e.fk_statut IN (".implode(',', array_map('intval', $statuses)).")";
        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $employees[(int) $obj->rowid] = array(
                'id' => (int) $obj->rowid,
                'name' => portalEmployeeName($obj->firstname, $obj->lastname, $obj->login),
            );
        }
        usort($employees, function ($a, $b) {
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });
        return array_values($employees);
    }

    /**
     * Directory holding the files of a document, or false when unavailable.
     *
     * @param array<string,mixed> $document Document row
     * @return array<string,string>|false array('base' => ..., 'dir' => ..., 'ref' => ...)
     */
    private function documentDir($document)
    {
        global $conf;

        $entity = isset($document['entity']) ? (int) $document['entity'] : (int) $conf->entity;
        $source = (string) $document['source'];
        if ($source === 'customer') {
            $base = !empty($conf->facture->multidir_output[$entity]) ? $conf->facture->multidir_output[$entity] : $conf->facture->dir_output;
        } elseif ($source === 'expense') {
            $base = !empty($conf->expensereport->multidir_output[$entity]) ? $conf->expensereport->multidir_output[$entity] : (!empty($conf->expensereport->dir_output) ? $conf->expensereport->dir_output : '');
        } else {
            $base = !empty($conf->fournisseur->facture->multidir_output[$entity]) ? $conf->fournisseur->facture->multidir_output[$entity] : $conf->fournisseur->facture->dir_output;
        }
        if (empty($base) || !is_dir($base)) {
            return false;
        }

        $ref = dol_sanitizeFileName((string) $document['ref']);
        // Supplier invoices are stored under get_exdir() subdirectories (e.g. "1/0/<ref>"),
        // unlike customer invoices and expense reports stored flat as "<ref>"
        // ($conf->expensereport->multidir_output[entity]."/".$ref in the Dolibarr core,
        // identical in V18 and V24). Build the right path for each source.
        if ($source === 'supplier') {
            $subdir = get_exdir((int) $document['id'], 2, 0, 0, null, 'invoice_supplier');
            $dir = rtrim($base, '/').'/'.$subdir.$ref;
        } else {
            $dir = rtrim($base, '/').'/'.$ref;
        }

        return array('base' => $base, 'dir' => $dir, 'ref' => $ref);
    }

    /**
     * Check that a path really sits inside the authorized base directory.
     *
     * @param string $base Base directory
     * @param string $path Candidate path
     * @return string|false Real path or false
     */
    private function boundedRealPath($base, $path)
    {
        $realBase = realpath($base);
        $realPath = realpath($path);
        if ($realBase === false || $realPath === false || strpos($realPath, $realBase.DIRECTORY_SEPARATOR) !== 0) {
            return false;
        }
        return $realPath;
    }

    /**
     * List the attachments of a document (supporting receipts, scanned vouchers).
     *
     * The main document resolved by resolveFile() is excluded: it is served on its
     * own. Only whitelisted extensions are listed, sorted by name so that the
     * index used by the download URL stays stable between two calls.
     *
     * @param array<string,mixed> $document Document row
     * @return array<int,array<string,mixed>>
     */
    public function listAttachments($document)
    {
        if (!portalAttachmentsAllowed((string) $document['source'])) {
            return array();
        }
        $place = $this->documentDir($document);
        if ($place === false || !is_dir($place['dir'])) {
            return array();
        }
        $main = $this->resolveFile($document);
        $mainPath = $main !== false ? $main['path'] : '';
        $entries = scandir($place['dir']);
        if ($entries === false) {
            return array();
        }
        sort($entries);
        $files = array();
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $candidate = rtrim($place['dir'], '/').'/'.$entry;
            if (!is_file($candidate)) {
                continue;
            }
            $mime = portalAttachmentMime($entry);
            if ($mime === '') {
                continue;
            }
            $realPath = $this->boundedRealPath($place['base'], $candidate);
            if ($realPath === false || $realPath === $mainPath) {
                continue;
            }
            $size = filesize($realPath);
            $files[] = array(
                'index' => count($files) + 1,
                'path' => $realPath,
                'name' => basename($realPath),
                'mime' => $mime,
                'size' => $size !== false ? (int) $size : 0,
            );
        }
        return $files;
    }

    /**
     * Resolve one attachment by its stable index.
     *
     * @param array<string,mixed> $document Document row
     * @param int $index 1-based index returned by listAttachments()
     * @return array<string,mixed>|false
     */
    public function resolveAttachment($document, $index)
    {
        $index = (int) $index;
        foreach ($this->listAttachments($document) as $attachment) {
            if ((int) $attachment['index'] === $index) {
                return $attachment;
            }
        }
        return false;
    }

    /**
     * Resolve the best available PDF for a document.
     *
     * @param array<string,mixed> $document Document row
     * @return array<string,string>|false
     */
    public function resolveFile($document)
    {
        $place = $this->documentDir($document);
        if ($place === false) {
            return false;
        }
        $base = $place['base'];
        $dir = $place['dir'];
        $ref = $place['ref'];
        $candidates = array();
        $exact = $dir.'/'.$ref.'.pdf';
        if (is_file($exact)) {
            $candidates[] = $exact;
        }
        if (is_dir($dir)) {
            $glob = glob($dir.'/*.pdf');
            if (is_array($glob)) {
                $candidates = array_merge($candidates, $glob);
            }
        }
        $candidates = array_values(array_unique($candidates));
        if (empty($candidates)) {
            return false;
        }
        if ((string) $document['source'] === 'expense') {
            // An expense report folder also holds the receipts uploaded by the employee:
            // picking "the most recent PDF" would serve a receipt instead of the document.
            // The main document is the one Dolibarr recorded (last_main_doc), then <ref>.pdf.
            $path = '';
            if (!empty($document['last_main_doc'])) {
                // last_main_doc is stored relative to the documents root ("expensereport/<ref>/<file>"):
                // only its file name is used here, resolved inside the already bounded folder.
                $recorded = rtrim($dir, '/').'/'.basename((string) $document['last_main_doc']);
                // L'extension est contrôlée : le fichier est servi avec le type application/pdf,
                // il ne doit donc pas pouvoir être autre chose (un modèle ODT, par exemple).
                if (is_file($recorded) && strtolower((string) pathinfo($recorded, PATHINFO_EXTENSION)) === 'pdf') {
                    $path = $recorded;
                }
            }
            if ($path === '' && is_file($exact)) {
                $path = $exact;
            }
            if ($path === '') {
                usort($candidates, function ($a, $b) {
                    return filemtime($b) <=> filemtime($a);
                });
                $path = $candidates[0];
            }
            $realPath = $this->boundedRealPath($base, $path);
            if ($realPath === false) {
                return false;
            }
            return array(
                'path' => $realPath,
                'name' => basename($realPath),
                'mime' => 'application/pdf',
                'format' => 'PDF',
            );
        }
        usort($candidates, function ($a, $b) {
            return filemtime($b) <=> filemtime($a);
        });
        // Prefer a structured Factur-X/ZUGFeRD variant when present: the accountant wants the
        // file carrying the embedded XML, even if a plain PDF was regenerated more recently.
        $path = $candidates[0];
        foreach ($candidates as $candidate) {
            if ($this->detectFacturX($candidate)) {
                $path = $candidate;
                break;
            }
        }
        $realPath = $this->boundedRealPath($base, $path);
        if ($realPath === false) {
            return false;
        }

        return array(
            'path' => $realPath,
            'name' => basename($realPath),
            'mime' => 'application/pdf',
            'format' => $this->detectFacturX($realPath) ? 'Factur-X' : 'PDF',
        );
    }

    /**
     * Best-effort detection of an embedded Factur-X/ZUGFeRD payload.
     *
     * @param string $path PDF path
     * @return bool
     */
    public function detectFacturX($path)
    {
        $size = filesize($path);
        if ($size === false || $size <= 0) {
            return false;
        }
        $handle = fopen($path, 'rb');
        if (!$handle) {
            return false;
        }
        $head = fread($handle, min($size, 2097152));
        $tail = '';
        if ($size > 2097152) {
            fseek($handle, max(0, $size - 2097152));
            $tail = fread($handle, 2097152);
        }
        fclose($handle);
        $sample = strtolower((string) $head.(string) $tail);
        return strpos($sample, 'factur-x.xml') !== false || strpos($sample, 'zugferd-invoice.xml') !== false || strpos($sample, 'crossindustryinvoice') !== false;
    }

    /**
     * @param array<string,mixed> $filters Filters
     * @param array<string,mixed> $account Account
     * @param int $limit Limit
     * @return array<int,array<string,mixed>>
     */
    private function searchCustomer($filters, $account, $limit)
    {
        global $conf;
        $sql = "SELECT f.rowid, f.entity, f.ref, f.type, f.datef, f.total_ht, f.total_tva, f.total_ttc, f.fk_statut, f.tms, s.rowid as thirdparty_id, s.nom as thirdparty,";
        $sql .= " (SELECT MAX(tr.datec) FROM ".$this->db->prefix()."accountancytoolbox_portal_transmission tr WHERE tr.entity = f.entity AND tr.doc_source = 'customer' AND tr.fk_document = f.rowid AND tr.status = 'success') as last_transmission";
        $sql .= " FROM ".$this->db->prefix()."facture f INNER JOIN ".$this->db->prefix()."societe s ON s.rowid = f.fk_soc";
        $sql .= " WHERE f.entity = ".((int) $conf->entity)." AND f.fk_statut > 0";
        $sql .= $this->buildWhere($filters, 'f', 'customer');
        $sql .= " ORDER BY f.datef DESC, f.rowid DESC LIMIT ".((int) $limit);
        return $this->queryRows($sql, 'customer');
    }

    /**
     * @param array<string,mixed> $filters Filters
     * @param array<string,mixed> $account Account
     * @param int $limit Limit
     * @return array<int,array<string,mixed>>
     */
    private function searchSupplier($filters, $account, $limit)
    {
        global $conf;
        $sql = "SELECT f.rowid, f.entity, f.ref, f.type, f.datef, f.total_ht, f.total_tva, f.total_ttc, f.fk_statut, f.tms, s.rowid as thirdparty_id, s.nom as thirdparty,";
        $sql .= " (SELECT MAX(tr.datec) FROM ".$this->db->prefix()."accountancytoolbox_portal_transmission tr WHERE tr.entity = f.entity AND tr.doc_source = 'supplier' AND tr.fk_document = f.rowid AND tr.status = 'success') as last_transmission";
        $sql .= " FROM ".$this->db->prefix()."facture_fourn f INNER JOIN ".$this->db->prefix()."societe s ON s.rowid = f.fk_soc";
        $sql .= " WHERE f.entity = ".((int) $conf->entity)." AND f.fk_statut > 0";
        $sql .= $this->buildWhere($filters, 'f', 'supplier');
        $sql .= " ORDER BY f.datef DESC, f.rowid DESC LIMIT ".((int) $limit);
        return $this->queryRows($sql, 'supplier');
    }

    /**
     * Expense reports of the current entity, restricted to the exposed statuses.
     *
     * An expense report belongs to an employee (fk_user_author), not to a third
     * party: the third party filter does not apply, the employee filter does.
     *
     * @param array<string,mixed> $filters Filters
     * @param array<string,mixed> $account Account
     * @param int $limit Limit
     * @return array<int,array<string,mixed>>
     */
    private function searchExpense($filters, $account, $limit)
    {
        global $conf;
        $statuses = portalExpenseStatuses();
        $sql = "SELECT e.rowid, e.entity, e.ref, e.date_debut, e.date_fin, e.total_ht, e.total_tva, e.total_ttc, e.fk_statut, e.tms, e.last_main_doc,";
        $sql .= " u.rowid as employee_id, u.firstname, u.lastname, u.login,";
        $sql .= " (SELECT MAX(tr.datec) FROM ".$this->db->prefix()."accountancytoolbox_portal_transmission tr WHERE tr.entity = e.entity AND tr.doc_source = 'expense' AND tr.fk_document = e.rowid AND tr.status = 'success') as last_transmission";
        $sql .= " FROM ".$this->db->prefix()."expensereport e INNER JOIN ".$this->db->prefix()."user u ON u.rowid = e.fk_user_author";
        $sql .= " WHERE e.entity = ".((int) $conf->entity);
        $sql .= " AND e.fk_statut IN (".implode(',', array_map('intval', $statuses)).")";
        $sql .= $this->buildWhereExpense($filters, 'e');
        $sql .= " ORDER BY e.date_fin DESC, e.rowid DESC LIMIT ".((int) $limit);
        return $this->queryExpenseRows($sql);
    }

    /**
     * Filters applicable to expense reports.
     *
     * Dates apply to date_fin (end of the expense period), which is the date the
     * accountant books the document on.
     *
     * @param array<string,mixed> $filters Filters
     * @param string $alias SQL alias
     * @return string
     */
    private function buildWhereExpense($filters, $alias)
    {
        $sql = '';
        // Le filtre s'applique dès que la clé est fournie : un "0" transmis ne doit pas
        // faire disparaître la restriction et élargir la recherche.
        if (isset($filters['id'])) {
            $sql .= " AND ".$alias.".rowid = ".((int) $filters['id']);
        }
        if (!empty($filters['date_start']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_start'])) {
            $sql .= " AND ".$alias.".date_fin >= '".$this->db->escape($filters['date_start'])."'";
        }
        if (!empty($filters['date_end']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_end'])) {
            $sql .= " AND ".$alias.".date_fin <= '".$this->db->escape($filters['date_end'])."'";
        }
        if (!empty($filters['employee_id'])) {
            $sql .= " AND ".$alias.".fk_user_author = ".((int) $filters['employee_id']);
        }
        $transmission = isset($filters['transmission']) ? (string) $filters['transmission'] : 'all';
        if ($transmission === 'never') {
            $sql .= " AND NOT EXISTS (SELECT 1 FROM ".$this->db->prefix()."accountancytoolbox_portal_transmission tx WHERE tx.entity = ".$alias.".entity AND tx.doc_source = 'expense' AND tx.fk_document = ".$alias.".rowid AND tx.status = 'success')";
        } elseif ($transmission === 'sent') {
            $sql .= " AND EXISTS (SELECT 1 FROM ".$this->db->prefix()."accountancytoolbox_portal_transmission tx WHERE tx.entity = ".$alias.".entity AND tx.doc_source = 'expense' AND tx.fk_document = ".$alias.".rowid AND tx.status = 'success')";
        }
        if (!empty($filters['updated_since']) && preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2})?$/', $filters['updated_since'])) {
            $sql .= " AND ".$alias.".tms >= '".$this->db->escape(str_replace('T', ' ', $filters['updated_since']))."'";
        }
        return $sql;
    }

    /**
     * @param array<string,mixed> $filters Filters
     * @param string $alias SQL alias
     * @return string
     */
    private function buildWhere($filters, $alias, $source)
    {
        $sql = '';
        // Idem sources facture : la restriction tient dès que la clé est présente.
        if (isset($filters['id'])) {
            $sql .= " AND ".$alias.".rowid = ".((int) $filters['id']);
        }
        if (!empty($filters['date_start']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_start'])) {
            $sql .= " AND ".$alias.".datef >= '".$this->db->escape($filters['date_start'])."'";
        }
        if (!empty($filters['date_end']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_end'])) {
            $sql .= " AND ".$alias.".datef <= '".$this->db->escape($filters['date_end'])."'";
        }
        if (!empty($filters['thirdparty_id'])) {
            $sql .= " AND ".$alias.".fk_soc = ".((int) $filters['thirdparty_id']);
        }
        $type = isset($filters['type']) ? (string) $filters['type'] : 'all';
        $typeMap = array('invoice' => 0, 'credit' => 2, 'deposit' => 3, 'situation' => 5);
        if (isset($typeMap[$type])) {
            $sql .= " AND ".$alias.".type = ".$typeMap[$type];
        }
        $transmission = isset($filters['transmission']) ? (string) $filters['transmission'] : 'all';
        if ($transmission === 'never') {
            $sql .= " AND NOT EXISTS (SELECT 1 FROM ".$this->db->prefix()."accountancytoolbox_portal_transmission tx WHERE tx.entity = ".$alias.".entity AND tx.doc_source = '".$this->db->escape($source)."' AND tx.fk_document = ".$alias.".rowid AND tx.status = 'success')";
        } elseif ($transmission === 'sent') {
            $sql .= " AND EXISTS (SELECT 1 FROM ".$this->db->prefix()."accountancytoolbox_portal_transmission tx WHERE tx.entity = ".$alias.".entity AND tx.doc_source = '".$this->db->escape($source)."' AND tx.fk_document = ".$alias.".rowid AND tx.status = 'success')";
        }
        if (!empty($filters['updated_since']) && preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2})?$/', $filters['updated_since'])) {
            $sql .= " AND ".$alias.".tms >= '".$this->db->escape(str_replace('T', ' ', $filters['updated_since']))."'";
        }
        return $sql;
    }

    /**
     * @param string $sql SQL query
     * @param string $source Source
     * @return array<int,array<string,mixed>>
     */
    private function queryRows($sql, $source)
    {
        $rows = array();
        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $row = array(
                'id' => (int) $obj->rowid,
                'entity' => (int) $obj->entity,
                'source' => $source,
                'ref' => (string) $obj->ref,
                'type' => (int) $obj->type,
                'type_code' => $this->typeCode((int) $obj->type),
                'date' => (string) $obj->datef,
                'total_ht' => (float) $obj->total_ht,
                'total_vat' => (float) $obj->total_tva,
                'total_ttc' => (float) $obj->total_ttc,
                'status' => (int) $obj->fk_statut,
                'updated_at' => (string) $obj->tms,
                'thirdparty_id' => (int) $obj->thirdparty_id,
                'thirdparty' => (string) $obj->thirdparty,
                'last_transmission' => (string) $obj->last_transmission,
            );
            $file = $this->resolveFile($row);
            $row['file_available'] = $file !== false;
            $row['format'] = $file ? $file['format'] : '';
            $row['employee_id'] = 0;
            $row['employee'] = '';
            $row['period_start'] = '';
            $row['period_end'] = '';
            $row['attachments'] = count($this->listAttachments($row));
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Build portal rows from an expense report query.
     *
     * Keeps the very same keys as invoice rows so that the portal, the export and
     * the API handle a single row shape; the fields that make no sense for an
     * expense report stay present and empty.
     *
     * @param string $sql SQL query
     * @return array<int,array<string,mixed>>
     */
    private function queryExpenseRows($sql)
    {
        $rows = array();
        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $row = array(
                'id' => (int) $obj->rowid,
                'entity' => (int) $obj->entity,
                'source' => 'expense',
                'ref' => (string) $obj->ref,
                'type' => 0,
                'type_code' => 'expense',
                'date' => (string) $obj->date_fin,
                'period_start' => (string) $obj->date_debut,
                'period_end' => (string) $obj->date_fin,
                'total_ht' => (float) $obj->total_ht,
                'total_vat' => (float) $obj->total_tva,
                'total_ttc' => (float) $obj->total_ttc,
                'status' => (int) $obj->fk_statut,
                'updated_at' => (string) $obj->tms,
                'thirdparty_id' => 0,
                'thirdparty' => '',
                'employee_id' => (int) $obj->employee_id,
                'employee' => portalEmployeeName($obj->firstname, $obj->lastname, $obj->login),
                'last_main_doc' => (string) $obj->last_main_doc,
                'last_transmission' => (string) $obj->last_transmission,
            );
            $file = $this->resolveFile($row);
            $row['file_available'] = $file !== false;
            $row['format'] = $file ? $file['format'] : '';
            $row['attachments'] = count($this->listAttachments($row));
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @param int $type Dolibarr invoice type
     * @return string
     */
    private function typeCode($type)
    {
        $map = array(0 => 'invoice', 1 => 'replacement', 2 => 'credit', 3 => 'deposit', 4 => 'proforma', 5 => 'situation');
        return isset($map[$type]) ? $map[$type] : 'other';
    }
}
