# Module Manager for Dolibarr

A utility module to **list**, **inspect**, and **cleanly uninstall** custom modules in Dolibarr.

## Features

- **Lists all custom modules** — scans `/custom/` directory, auto-detects core vs. custom
- **Shows status** — enabled/disabled with inline toggle
- **Clean uninstall** — one-click deep removal:
  - Disables the module
  - Drops module-specific database tables
  - Removes cron jobs
  - Removes document model entries
  - Removes action triggers
  - Removes extrafields
  - Cleans up module constants
  - Deletes module files from disk
- **Safe by default** — confirmation dialog, path containment validation, module name whitelist
- **Configurable** — toggle to show core modules in the list
- **Cross-database** — supports MySQL/MariaDB and PostgreSQL

## Installation

1. Upload the `modulemanager` folder to `/custom/`
2. Go to **Home > Setup > Modules**
3. Find "Module Manager" in the **Admin** family
4. Enable it

## Usage

Navigate to **Tools > Module Manager** to see all custom modules.

## Clean Uninstall Steps

1. Disables the module (calls `unactivateModule`)
2. Drops tables prefixed with `llx_{module}_`
3. Removes cron jobs
4. Removes document models
5. Removes action triggers
6. Removes extrafields
7. Cleans up module constants
8. Removes `MAIN_MODULE_XXX` constant
9. Deletes module files from disk

## Requirements

- Dolibarr 14.0+
- PHP 7.4+

## Author

goonline.ma
