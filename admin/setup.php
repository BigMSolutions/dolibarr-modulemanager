<?php
/* Copyright (C) 2026  goonline.ma
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    modulemanager/admin/setup.php
 * \ingroup modulemanager
 * \brief   Module Manager setup page
 */

require '../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/custom/modulemanager/class/modulemanagertools.class.php';

$langs->load("admin");
$langs->load("modulemanager@modulemanager");

if (!$user->admin && !ModuleManagerTools::hasRight($user, 'modulemanager', 'use')) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');

// Whitelist of allowed parameters — prevents arbitrary constant injection
$allowedParams = array(
    'MODULEMANAGER_SHOW_CORE',
);

// CSRF token presence check for state-changing actions
if (in_array($action, array('set', 'del'))) {
    if (empty(GETPOST('token', 'alpha'))) {
        accessforbidden('Missing security token');
    }
}

if ($action === 'set') {
    $param = GETPOST('param', 'alpha');
    $value = GETPOST('value', 'alpha');
    if (in_array($param, $allowedParams) && $value !== '') {
        dolibarr_set_const($db, $param, $value, 'chaine', 0, '', $conf->entity);
    }
}

if ($action === 'del') {
    $param = GETPOST('param', 'alpha');
    if (in_array($param, $allowedParams)) {
        dolibarr_del_const($db, $param, $conf->entity);
    }
}

$title = $langs->trans("ModuleManagerSetup");
llxHeader('', $title);

print load_fiche_titre($title, '', 'title_setup');

print '<div class="fichecenter">';
print '<div class="fichethirdleft"></div>';
print '<div class="fichetwothirdright">';
print '<div class="div-table-responsive">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Setting") . '</td>';
print '<td>' . $langs->trans("Value") . '</td>';
print '<td class="center">' . $langs->trans("Actions") . '</td>';
print '</tr>';

// Setting: Show core modules too
$param = 'MODULEMANAGER_SHOW_CORE';

print '<tr class="oddeven">';
print '<td>' . $langs->trans("ShowCoreModules") . '</td>';
print '<td>' . ajax_constantonoff($param, array(), $conf->entity) . '</td>';
print '<td class="center">' . $langs->trans("ToggleToEnable") . '</td>';
print '</tr>';

print '</table>';
print '</div>';
print '</div>';
print '</div>';

// Info box
print '<br>';
print info_admin($langs->trans("ModuleManagerSetupInfo"), 0, 0, 1, 'info');

llxFooter();
$db->close();
