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
 * \file    core/modules/modModuleManager.class.php
 * \ingroup modulemanager
 * \brief   Description and activation file for the module ModuleManager.
 */

include_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

/**
 * Description and activation class for module ModuleManager
 */
class modModuleManager extends DolibarrModules
{
    /**
     * Constructor. Define names, constants, directories, boxes, permissions
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs, $conf;

        $this->db = $db;

        $this->numero = 441001;
        $this->rights_class = 'modulemanager';
        $this->family = "admin";
        $this->module_position = '90';
        $this->name = preg_replace('/^mod/i', '', get_class($this));
        $this->description = "Manage custom modules: list, inspect, and cleanly uninstall them.";
        $this->version = '1.1.0';
        $this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);
        $this->picto = 'tools';

        $this->module_parts = array();

        $this->dirs = array();

        $this->config_page_url = array("setup.php@modulemanager");

        $this->hidden = false;
        $this->depends = array();
        $this->requiredby = array();
        $this->conflictwith = array();
        $this->langfiles = array("modulemanager@modulemanager");
        $this->phpmin = array(7, 4);

        $this->need_dolibarr_version = array(14, 0);
        $this->need_javascript_ajax = 0;

        $this->warnings_activation = array();
        $this->warnings_activation_ext = array();

        // Permissions
        $r = 0;
        $this->rights = array();
        $this->rights[$r][0] = $this->numero + $r;
        $this->rights[$r][1] = 'Use Module Manager';
        $this->rights[$r][4] = 'modulemanager';
        $this->rights[$r][5] = 'use';
        $r++;
        $this->rights[$r][0] = $this->numero + $r;
        $this->rights[$r][1] = 'Uninstall modules (destructive)';
        $this->rights[$r][4] = 'modulemanager';
        $this->rights[$r][5] = 'uninstall';
        $r++;

        // Menu — use its own index starting at 0
        $m = 0;
        $this->menu = array();
        $this->menu[$m] = array(
            'fk_menu'  => 'fk_mainmenu=tools',
            'type'     => 'left',
            'titre'    => 'Module Manager',
            'mainmenu' => 'tools',
            'leftmenu' => 'modulemanager',
            'url'      => '/modulemanager/admin/modules.php',
            'langs'    => 'modulemanager@modulemanager',
            'position' => 100,
            'enabled'  => '$conf->modulemanager->enabled',
            'perms'    => '$user->admin || !empty($user->rights->modulemanager->use)',
            'target'   => '',
            'user'     => 2,
        );
    }

    /**
     * Function called when module is enabled.
     *
     * @param array  $array_sql SQL statements to run
     * @param string $options   Options
     * @return int   1 if OK, 0 if KO
     */
    public function init($array_sql = array(), $options = '')
    {
        $sql = array();
        return $this->_init($sql, $options);
    }

    /**
     * Function called when module is disabled.
     *
     * @param array  $array_sql SQL statements to run
     * @param string $options   Options
     * @return int   1 if OK, 0 if KO
     */
    public function remove($array_sql = array(), $options = '')
    {
        $sql = array();
        return $this->_remove($sql, $options);
    }
}
