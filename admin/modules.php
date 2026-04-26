<?php
/* Copyright (C) 2026  goonline.ma
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    modulemanager/admin/modules.php
 * \ingroup modulemanager
 * \brief   Module Manager - list and manage custom modules
 */

require '../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/custom/modulemanager/class/modulemanagertools.class.php';

$langs->load("admin");
$langs->load("modulemanager@modulemanager");

// Access check
if (!$user->admin && !ModuleManagerTools::hasRight($user, 'modulemanager', 'use')) {
    accessforbidden();
}

$form = new Form($db);

$action     = GETPOST('action', 'aZ09');
$moduleName = GETPOST('module_name', 'alpha');
$confirm    = GETPOST('confirm', 'alpha');

// ---------------------------------------------------------------------------
// Determine whether to show core modules (from setup toggle)
// ---------------------------------------------------------------------------
$showCore = (bool) ModuleManagerTools::getDolGlobal('MODULEMANAGER_SHOW_CORE');

// ---------------------------------------------------------------------------
// Scan /custom/ for module classes
// ---------------------------------------------------------------------------
$modulesDir    = DOL_DOCUMENT_ROOT . '/custom/';
$customModules = array();

if (is_dir($modulesDir)) {
    $dirs = dol_dir_list($modulesDir, 'directories', 0, '',
                         array('^\\.', '^CVS$', '^__'), '', SORT_ASC, 1);
    foreach ($dirs as $dir) {
        $modDir = $dir['fullname'] . '/core/modules/';
        if (!is_dir($modDir)) {
            continue;
        }
        $files = dol_dir_list($modDir, 'files', 0, '^mod.*\\.class\\.php$',
                              array(), '', SORT_ASC, 1);
        foreach ($files as $file) {
            $className = basename($file['name'], '.class.php');
            $moduleKey = strtolower(preg_replace('/^mod/i', '', $className));

            // Always skip ourselves
            if ($className === 'modModuleManager') {
                continue;
            }

            // Detect core modules: check if descriptor also exists in Dolibarr core path
            if (!$showCore) {
                $corePath = DOL_DOCUMENT_ROOT . '/core/modules/' . $className . '.class.php';
                if (file_exists($corePath)) {
                    continue;
                }
            }

            require_once $file['fullname'];
            if (!class_exists($className)) {
                continue;
            }

            $mod = new $className($db);
            if (empty($mod->numero)) {
                continue;
            }

            $constname = 'MAIN_MODULE_' . strtoupper($mod->name);
            $customModules[] = array(
                'name'         => $mod->name,
                'class'        => $className,
                'numero'       => $mod->numero,
                'version'      => $mod->version,
                'description'  => $mod->description,
                'enabled'      => !empty(ModuleManagerTools::getDolGlobal($constname)),
                'path'         => $dir['fullname'],
                'picto'        => $mod->picto,
                'rights_class' => $mod->rights_class,
            );
        }
    }
}

// ---------------------------------------------------------------------------
// Sort A→Z
// ---------------------------------------------------------------------------
usort($customModules, function ($a, $b) {
    return strcasecmp($a['name'], $b['name']);
});

// ---------------------------------------------------------------------------
// Resolve target module for actions (whitelist against discovered modules)
// ---------------------------------------------------------------------------
$targetMod = null;
if ($moduleName) {
    foreach ($customModules as $mod) {
        if ($mod['name'] === $moduleName) {
            $targetMod = $mod;
            break;
        }
    }
}

// ---------------------------------------------------------------------------
// CSRF token presence check for state-changing actions
// (Dolibarr 14+ main.inc.php validates correctness, this ensures presence)
// ---------------------------------------------------------------------------
if (in_array($action, array('enable', 'disable', 'uninstall'))) {
    if (empty(GETPOST('token', 'alpha'))) {
        accessforbidden('Missing security token. Please use the interface buttons.');
    }
}

// ---------------------------------------------------------------------------
// Actions
// ---------------------------------------------------------------------------
if ($action === 'uninstall' && $targetMod) {
    if (!$user->admin && !ModuleManagerTools::hasRight($user, 'modulemanager', 'uninstall')) {
        accessforbidden();
    }

    if ($confirm === 'yes') {
        $result = ModuleManagerTools::cleanUninstall(
            $targetMod['name'],
            $targetMod['path'],
            $db, $conf, $langs, $user
        );

        if ($result['success']) {
            setEventMessage($langs->trans("ModuleUninstalledSuccessfully", $targetMod['name']), 'mesgs');
        } else {
            $errMsg = $langs->trans("ModuleUninstallFailed", $targetMod['name']);
            if (!empty($result['errors'])) {
                $errMsg .= '<br>' . implode('<br>', array_map('dol_escape_htmltag', $result['errors']));
            }
            setEventMessage($errMsg, 'errors');
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
    // else: show confirmation dialog (after llxHeader below)
}

if ($action === 'disable' && $targetMod) {
    $className = 'mod' . $targetMod['name'];
    $res = unactivateModule($className);
    // unactivateModule returns '' on success, error string on failure
    if (empty($res)) {
        setEventMessage($langs->trans("ModuleDisabled", $targetMod['name']), 'mesgs');
    } else {
        setEventMessage($langs->trans("ModuleDisableFailed", $targetMod['name']) . ': ' . dol_escape_htmltag($res), 'errors');
    }
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

if ($action === 'enable' && $targetMod) {
    $className = 'mod' . $targetMod['name'];
    $res = activateModule($className);
    // activateModule: returns '' or array on success, error string on failure
    if (is_string($res) && !empty($res)) {
        setEventMessage($langs->trans("ModuleEnableFailed", $targetMod['name']) . ': ' . dol_escape_htmltag($res), 'errors');
    } else {
        setEventMessage($langs->trans("ModuleEnabled", $targetMod['name']), 'mesgs');
    }
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Handle invalid module name in action
if ($action && in_array($action, array('enable', 'disable', 'uninstall')) && !$targetMod) {
    setEventMessage($langs->trans("ModuleNotFound"), 'errors');
    $action = '';
}

// =============================================================================
// PAGE OUTPUT
// =============================================================================
$title = $langs->trans("ModuleManagerTitle");
llxHeader('', $title);

print load_fiche_titre($title, '', 'title_setup');

// Confirmation dialog for uninstall
if ($action === 'uninstall' && $targetMod && $confirm !== 'yes') {
    print $form->formconfirm(
        $_SERVER['PHP_SELF'] . '?module_name=' . urlencode($targetMod['name']) . '&action=uninstall&token=' . newToken(),
        $langs->trans("ConfirmUninstall"),
        $langs->trans("ConfirmUninstallModule", $targetMod['name']) . '<br><br><strong class="error">' . $langs->trans("FilesWillBeDeletedWarning") . '</strong>',
        'uninstall',
        '',
        0,
        1,
        'warning'
    );
}

print '<div class="fichecenter">';
print '<div class="fichethirdleft"></div>';
print '<div class="fichetwothirdright">';
print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<th>' . $langs->trans("ModuleName") . '</th>';
print '<th>' . $langs->trans("Version") . '</th>';
print '<th>' . $langs->trans("ModuleNumber") . '</th>';
print '<th class="center">' . $langs->trans("Status") . '</th>';
print '<th>' . $langs->trans("Description") . '</th>';
print '<th class="center">' . $langs->trans("Actions") . '</th>';
print '</tr>';

$token = newToken();

if (count($customModules) === 0) {
    print '<tr><td colspan="6" class="opacitymedium">' . $langs->trans("NoCustomModulesFound") . '</td></tr>';
} else {
    foreach ($customModules as $mod) {
        $statusPicto = $mod['enabled']
            ? img_picto($langs->trans("Enabled"), 'statut4')
            : img_picto($langs->trans("Disabled"), 'statut5');
        $statusLabel = $mod['enabled'] ? $langs->trans("Enabled") : $langs->trans("Disabled");

        print '<tr class="oddeven">';
        print '<td>' . img_picto('', $mod['picto']) . ' <strong>' . dol_escape_htmltag($mod['name']) . '</strong></td>';
        print '<td>' . dol_escape_htmltag($mod['version']) . '</td>';
        print '<td>' . (int) $mod['numero'] . '</td>';
        print '<td class="center">' . $statusPicto . ' ' . $statusLabel . '</td>';
        print '<td class="maxwidth200">' . dol_escape_htmltag($mod['description']) . '</td>';
        print '<td class="center nowrap">';

        if ($mod['enabled']) {
            print '<a class="butAction" href="' . $_SERVER['PHP_SELF'] . '?module_name=' . urlencode($mod['name']) . '&action=disable&token=' . $token . '">' . $langs->trans("Disable") . '</a>';
        } else {
            print '<a class="butAction" href="' . $_SERVER['PHP_SELF'] . '?module_name=' . urlencode($mod['name']) . '&action=enable&token=' . $token . '">' . $langs->trans("Enable") . '</a>';
        }

        if ($user->admin || ModuleManagerTools::hasRight($user, 'modulemanager', 'uninstall')) {
            print ' <a class="butActionDelete" href="' . $_SERVER['PHP_SELF'] . '?module_name=' . urlencode($mod['name']) . '&action=uninstall&token=' . $token . '">' . $langs->trans("Uninstall") . '</a>';
        }

        print '</td>';
        print '</tr>';
    }
}

print '</table>';
print '</div>';
print '</div>';
print '</div>';

llxFooter();
$db->close();
