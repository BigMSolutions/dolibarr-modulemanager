<?php
/* Copyright (C) 2026  goonline.ma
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
 */

/**
 * \file    class/modulemanagertools.class.php
 * \ingroup modulemanager
 * \brief   Utility class for module management operations.
 */

class ModuleManagerTools
{
    /**
     * Cleanly uninstall a custom module: disable, clean DB, delete files.
     *
     * @param  string  $moduleName  Module name (e.g. 'MultiBrands')
     * @param  string  $modulePath  Absolute path to the module directory
     * @param  DoliDB  $db          Database handler
     * @param  Conf    $conf        Dolibarr config
     * @param  Translate $langs     Language handler
     * @param  User    $user        Current user
     * @return array   ['success' => bool, 'errors' => string[]]
     */
    public static function cleanUninstall($moduleName, $modulePath, $db, $conf, $langs, $user)
    {
        $errors = array();

        // ---- Step 1: Validate path is inside /custom/ ----
        $customRoot = realpath(DOL_DOCUMENT_ROOT . '/custom');
        $realModulePath = $modulePath ? realpath($modulePath) : '';

        if ($realModulePath && $customRoot) {
            // Normalize separators for Windows
            $customRoot = str_replace('\\', '/', $customRoot);
            $realModulePath = str_replace('\\', '/', $realModulePath);

            if (strpos($realModulePath, $customRoot . '/') !== 0) {
                $errors[] = 'Module path is outside the /custom/ directory. Aborting.';
                dol_syslog('ModuleManager: path traversal blocked for ' . $modulePath, LOG_ERR);
                return array('success' => false, 'errors' => $errors);
            }

            // Block deletion of /custom/ root itself
            if ($realModulePath === $customRoot) {
                $errors[] = 'Cannot delete the /custom/ directory itself.';
                return array('success' => false, 'errors' => $errors);
            }
        } elseif ($modulePath) {
            $errors[] = 'Could not resolve module path. Aborting file deletion.';
            $modulePath = ''; // Prevent file deletion but continue DB cleanup
        }

        // ---- Step 2: Disable the module ----
        $className = 'mod' . $moduleName;
        $res = unactivateModule($className);
        // unactivateModule: returns '' on success, error string on failure
        if (is_string($res) && $res !== '') {
            $errors[] = 'unactivateModule failed: ' . $res;
            dol_syslog('ModuleManager: unactivateModule error for ' . $moduleName . ': ' . $res, LOG_ERR);
            return array('success' => false, 'errors' => $errors);
        }

        // ---- Step 3: Extra DB cleanup ----
        $db->begin();

        // 3a. Drop module-specific tables (cross-DB compatible)
        $safeModName = strtolower($moduleName);
        // Escape LIKE wildcards in module name
        $likeEscaped = str_replace(array('_', '%'), array('\\_', '\\%'), $db->escape($safeModName));

        $tables = self::findModuleTables($db, $likeEscaped);
        $expectedPrefix = MAIN_DB_PREFIX . $safeModName . '_';

        foreach ($tables as $tableName) {
            // Validate table name starts with our exact prefix
            if (stripos($tableName, $expectedPrefix) !== 0) {
                dol_syslog('ModuleManager: skipping table ' . $tableName . ' — does not match prefix ' . $expectedPrefix, LOG_WARNING);
                continue;
            }
            // Table name comes from DB catalog — safe to use directly
            $resql = $db->query("DROP TABLE IF EXISTS " . $tableName);
            if (!$resql) {
                $errors[] = 'Failed to drop table: ' . $tableName;
                dol_syslog('ModuleManager: DROP TABLE failed for ' . $tableName . ': ' . $db->lasterror(), LOG_ERR);
            }
        }

        // 3b. Cron jobs — exact match on module_name
        $resql = $db->query("DELETE FROM " . MAIN_DB_PREFIX . "cronjob WHERE module_name = '" . $db->escape($safeModName) . "'");
        if (!$resql) {
            $errors[] = 'Failed to clean cron jobs: ' . $db->lasterror();
            dol_syslog('ModuleManager: cron cleanup failed: ' . $db->lasterror(), LOG_ERR);
        }

        // 3c. Document models — match on nom (standard schema: rowid, nom, type, entity)
        $resql = $db->query("DELETE FROM " . MAIN_DB_PREFIX . "document_model WHERE nom = '" . $db->escape($safeModName) . "'");
        if (!$resql) {
            $errors[] = 'Failed to clean document models: ' . $db->lasterror();
            dol_syslog('ModuleManager: document_model cleanup failed: ' . $db->lasterror(), LOG_ERR);
        }

        // 3d. Action triggers — match exact name or Dolibarr's object@module format
        $resql = $db->query("DELETE FROM " . MAIN_DB_PREFIX . "c_action_trigger WHERE elementtype = '" . $db->escape($safeModName) . "' OR elementtype LIKE '%@" . $db->escape($safeModName) . "'");
        if (!$resql) {
            $errors[] = 'Failed to clean action triggers: ' . $db->lasterror();
            dol_syslog('ModuleManager: trigger cleanup failed: ' . $db->lasterror(), LOG_ERR);
        }

        // 3e. Extrafields — match exact name or Dolibarr's object@module format
        $resql = $db->query("DELETE FROM " . MAIN_DB_PREFIX . "extrafields WHERE elementtype = '" . $db->escape($safeModName) . "' OR elementtype LIKE '%@" . $db->escape($safeModName) . "'");
        if (!$resql) {
            $errors[] = 'Failed to clean extrafields: ' . $db->lasterror();
            dol_syslog('ModuleManager: extrafields cleanup failed: ' . $db->lasterror(), LOG_ERR);
        }

        // 3f. Leftover constants (module-prefixed)
        $constPrefix = strtoupper($moduleName);
        $resql = $db->query("DELETE FROM " . MAIN_DB_PREFIX . "const WHERE name LIKE '" . $db->escape($constPrefix) . "\\_%' AND entity IN (0, " . ((int) $conf->entity) . ")");
        if (!$resql) {
            $errors[] = 'Failed to clean constants: ' . $db->lasterror();
            dol_syslog('ModuleManager: const cleanup failed: ' . $db->lasterror(), LOG_ERR);
        }

        // 3g. Remove MAIN_MODULE_ constant
        $mainConst = 'MAIN_MODULE_' . $constPrefix;
        $db->query("DELETE FROM " . MAIN_DB_PREFIX . "const WHERE name = '" . $db->escape($mainConst) . "'");

        // 3h. Safety-net: clean orphan menu entries
        $resql = $db->query("DELETE FROM " . MAIN_DB_PREFIX . "menu WHERE module = '" . $db->escape($safeModName) . "'");
        if (!$resql) {
            dol_syslog('ModuleManager: menu cleanup failed: ' . $db->lasterror(), LOG_WARNING);
        }

        // 3i. Safety-net: clean orphan permission definitions and user/group rights
        $resql = $db->query("DELETE FROM " . MAIN_DB_PREFIX . "rights_def WHERE module = '" . $db->escape($safeModName) . "'");
        if ($resql) {
            // Remove user rights referencing now-deleted permission IDs
            $db->query("DELETE FROM " . MAIN_DB_PREFIX . "user_rights WHERE fk_id NOT IN (SELECT id FROM " . MAIN_DB_PREFIX . "rights_def)");
            $db->query("DELETE FROM " . MAIN_DB_PREFIX . "usergroup_rights WHERE fk_id NOT IN (SELECT id FROM " . MAIN_DB_PREFIX . "rights_def)");
        } else {
            dol_syslog('ModuleManager: rights_def cleanup failed: ' . $db->lasterror(), LOG_WARNING);
        }

        if (empty($errors)) {
            $db->commit();
        } else {
            $db->rollback();
            dol_syslog('ModuleManager: DB cleanup had errors, rolled back', LOG_ERR);
        }

        // ---- Step 4: Delete module files ----
        if ($realModulePath && is_dir($realModulePath)) {
            dol_delete_dir_recursive($realModulePath);
            if (is_dir($realModulePath)) {
                $errors[] = 'Failed to delete module files at: ' . $realModulePath;
                dol_syslog('ModuleManager: file deletion failed for ' . $realModulePath, LOG_ERR);
            }
        }

        return array(
            'success' => empty($errors),
            'errors'  => $errors,
        );
    }

    /**
     * Find tables belonging to a module (cross-DB compatible).
     *
     * @param  DoliDB $db           Database handler
     * @param  string $likeEscaped  LIKE-escaped module name (lowercase)
     * @return array  List of table names
     */
    private static function findModuleTables($db, $likeEscaped)
    {
        $tables = array();
        // Escape LIKE wildcards in the DB prefix too (e.g. llx_ underscore is a wildcard)
        $prefixEscaped = str_replace(array('_', '%'), array('\\_', '\\%'), MAIN_DB_PREFIX);
        $pattern = $prefixEscaped . $likeEscaped . '\\_%';

        if ($db->type === 'pgsql') {
            $sql = "SELECT table_name FROM information_schema.tables"
                 . " WHERE table_schema = current_schema()"
                 . " AND table_name LIKE '" . $pattern . "'";
        } else {
            // MySQL / MariaDB
            $sql = "SHOW TABLES LIKE '" . $pattern . "'";
        }

        $resql = $db->query($sql);
        if ($resql) {
            while ($row = $db->fetch_row($resql)) {
                $tables[] = $row[0];
            }
        } else {
            dol_syslog('ModuleManager: table discovery query failed: ' . $db->lasterror(), LOG_ERR);
        }

        return $tables;
    }

    /**
     * Check if user has a specific right (compat with old and new Dolibarr).
     *
     * @param  User   $user    User object
     * @param  string $module  Module name
     * @param  string $perm    Permission name
     * @return bool
     */
    public static function hasRight($user, $module, $perm)
    {
        if (method_exists($user, 'hasRight')) {
            return $user->hasRight($module, $perm);
        }
        return !empty($user->rights->$module->$perm);
    }

    /**
     * Get a global Dolibarr constant (compat wrapper).
     *
     * @param  string $key     Constant name
     * @param  string $default Default value
     * @return string
     */
    public static function getDolGlobal($key, $default = '')
    {
        if (function_exists('getDolGlobalString')) {
            return getDolGlobalString($key, $default);
        }
        global $conf;
        return isset($conf->global->$key) ? (string) $conf->global->$key : $default;
    }
}
