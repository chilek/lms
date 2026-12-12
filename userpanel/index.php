<?php

/*
 *  LMS version 1.11-git
 *
 *  (C) Copyright 2001-2017 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
 */

// PLEASE DO NOT MODIFY ANYTHING BELOW THIS LINE UNLESS YOU KNOW
// *EXACTLY* WHAT ARE YOU DOING!!!
// *******************************************************************

ini_set('error_reporting', E_ALL & ~E_NOTICE & ~E_DEPRECATED);

if (!isset($_SERVER['HTTP_HOST'])) {
    $_SERVER['HTTP_HOST'] = '';
}

$CONFIG_FILE = DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'lms' . DIRECTORY_SEPARATOR . 'lms.ini';

// find alternative config files:
if (is_readable('lms.ini')) {
    $CONFIG_FILE = 'lms.ini';
} elseif (is_readable(DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'lms' . DIRECTORY_SEPARATOR . 'lms-' . $_SERVER['HTTP_HOST'] . ':' . $_SERVER['SERVER_PORT'] . '.ini')) {
    $CONFIG_FILE = DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'lms' . DIRECTORY_SEPARATOR . 'lms-' . $_SERVER['HTTP_HOST'] . ':' . $_SERVER['SERVER_PORT'] . '.ini';
} elseif (is_readable(DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'lms' . DIRECTORY_SEPARATOR . 'lms-' . $_SERVER['HTTP_HOST'] . '.ini')) {
    $CONFIG_FILE = DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'lms' . DIRECTORY_SEPARATOR . 'lms-' . $_SERVER['HTTP_HOST'] . '.ini';
} elseif (is_readable('..' . DIRECTORY_SEPARATOR .'lms.ini')) {
    $CONFIG_FILE = '..' . DIRECTORY_SEPARATOR .'lms.ini';
} elseif (!is_readable($CONFIG_FILE)) {
    die('Unable to read configuration file [' . $CONFIG_FILE . ']!');
}

define('CONFIG_FILE', $CONFIG_FILE);

// Parse configuration file
$CONFIG = (array) parse_ini_file($CONFIG_FILE, true);

// Check for configuration vars and set default values
$CONFIG['directories']['sys_dir'] = (!isset($CONFIG['directories']['sys_dir']) ? getcwd() : $CONFIG['directories']['sys_dir']);
$CONFIG['directories']['lib_dir'] = (!isset($CONFIG['directories']['lib_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'lib' : $CONFIG['directories']['lib_dir']);
$CONFIG['directories']['userpanel_dir'] = (!isset($CONFIG['directories']['userpanel_dir']) ? getcwd() : $CONFIG['directories']['userpanel_dir']);
$CONFIG['directories']['modules_dir'] = (!isset($CONFIG['directories']['modules_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'modules' : $CONFIG['directories']['modules_dir']);
$CONFIG['directories']['storage_dir'] = (!isset($CONFIG['directories']['storage_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'storage' : $CONFIG['directories']['storage_dir']);
$CONFIG['directories']['smarty_compile_dir'] = !isset($CONFIG['directories']['userpanel_smarty_compile_dir'])
    ? $CONFIG['directories']['userpanel_dir'] . DIRECTORY_SEPARATOR . 'templates_c'
    : $CONFIG['directories']['userpanel_smarty_compile_dir'];
$CONFIG['directories']['plugin_dir'] = (!isset($CONFIG['directories']['plugin_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'plugins' : $CONFIG['directories']['plugin_dir']);
$CONFIG['directories']['plugins_dir'] = $CONFIG['directories']['plugin_dir'];
$CONFIG['directories']['doc_dir'] = (!isset($CONFIG['directories']['doc_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'documents' : $CONFIG['directories']['doc_dir']);
$CONFIG['directories']['vendor_dir'] = (!isset($CONFIG['directories']['vendor_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'vendor' : $CONFIG['directories']['vendor_dir']);
$CONFIG['directories']['cache_dir'] = (!isset($CONFIG['directories']['cache_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'cache' : $CONFIG['directories']['cache_dir']);

define('USERPANEL_DIR', $CONFIG['directories']['userpanel_dir']);
define('USERPANEL_LIB_DIR', USERPANEL_DIR . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR);
define('USERPANEL_MODULES_DIR', USERPANEL_DIR . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR);

define('SYS_DIR', $CONFIG['directories']['sys_dir']);
define('LIB_DIR', $CONFIG['directories']['lib_dir']);
define('DOC_DIR', $CONFIG['directories']['doc_dir']);
define('MODULES_DIR', $CONFIG['directories']['modules_dir']);
define('STORAGE_DIR', $CONFIG['directories']['storage_dir']);
define('SMARTY_COMPILE_DIR', $CONFIG['directories']['smarty_compile_dir']);
define('PLUGIN_DIR', $CONFIG['directories']['plugin_dir']);
define('PLUGINS_DIR', $CONFIG['directories']['plugin_dir']);
define('VENDOR_DIR', $CONFIG['directories']['vendor_dir']);
define('CACHE_DIR', $CONFIG['directories']['cache_dir']);

define('K_TCPDF_EXTERNAL_CONFIG', true);

// include required files

// Load autoloader
$composer_autoload_path = VENDOR_DIR . DIRECTORY_SEPARATOR . 'autoload.php';
if (file_exists($composer_autoload_path)) {
    require_once $composer_autoload_path;
} else {
    die("Composer autoload not found. Run 'composer install' command from LMS directory and try again. More informations at https://getcomposer.org/");
}

require_once(USERPANEL_LIB_DIR . DIRECTORY_SEPARATOR . 'checkdirs.php');
require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'common.php');

// Initialize database

$DB = null;

try {
    $DB = LMSDB::getInstance();
} catch (Exception $ex) {
    trigger_error($ex->getMessage(), E_USER_WARNING);
    // can't work without database
    die("Fatal error: cannot connect to database!<BR>");
}

// Redirect to SSL
$_FORCE_SSL = ConfigHelper::checkConfig('userpanel.force_ssl', ConfigHelper::getConfig('phpui.force_ssl'));
if ($_FORCE_SSL && (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] != 'on')) {
     header('Location: https://'.$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI']);
     exit(0);
}

$_TIMEOUT = ConfigHelper::getConfig('userpanel.timeout');

$_SERVER['REMOTE_ADDR'] = str_replace("::ffff:", "", $_SERVER['REMOTE_ADDR']);

require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'language.php');
require_once(USERPANEL_LIB_DIR . DIRECTORY_SEPARATOR . 'Session.class.php');

// Initialize templates engine (must be before locale settings)
$SMARTY = new LMSSmarty;

// test for proper version of Smarty

if (constant('Smarty::SMARTY_VERSION')) {
    $ver_chunks = preg_split('/[- ]/', preg_replace('/^smarty-/i', '', Smarty::SMARTY_VERSION), -1, PREG_SPLIT_NO_EMPTY);
} else {
    $ver_chunks = null;
}

if (count($ver_chunks) < 1 || version_compare('3.1', $ver_chunks[0]) > 0) {
    die('<B>Wrong version of Smarty engine! We support only Smarty-3.x greater than 3.0.</B>');
}

define('SMARTY_VERSION', $ver_chunks[0]);

// Include required files (including sequence is important)
include_once(LIB_DIR . DIRECTORY_SEPARATOR . 'definitions.php');

$AUTH = null;
$SYSLOG = SYSLOG::getInstance();
if ($SYSLOG) {
    $SYSLOG->NewTransaction('userpanel');
}

$LMS = new LMS($DB, $AUTH, $SYSLOG);

require_once(USERPANEL_LIB_DIR . DIRECTORY_SEPARATOR . 'Userpanel.class.php');
require_once(USERPANEL_LIB_DIR . DIRECTORY_SEPARATOR . 'ULMS.class.php');

Localisation::appendUiLanguage(USERPANEL_DIR . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'locale');

unset($LMS); // reset LMS class to enable wrappers for LMS older versions

$LMS = new ULMS($DB, $AUTH, $SYSLOG);

$plugin_manager = LMSPluginManager::getInstance();
$LMS->setPluginManager($plugin_manager);
$SMARTY->setPluginManager($plugin_manager);

// Load plugin files and register hook callbacks
$plugins = $plugin_manager->getAllPluginInfo(LMSPluginManager::OLD_STYLE);
if (!empty($plugins)) {
    foreach ($plugins as $plugin_name => $plugin) {
        if ($plugin['enabled']) {
            require(LIB_DIR . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . $plugin_name . '.php');
        }
    }
}

$SESSION = new Session($DB, $_TIMEOUT);
$USERPANEL = new USERPANEL($DB, $SESSION);

// Initialize modules

$enabled_modules = ConfigHelper::getConfig('userpanel.enabled_modules', null, true);
if (!is_null($enabled_modules)) {
    $enabled_modules = explode(',', $enabled_modules);
}

$modules_dirs = array(USERPANEL_MODULES_DIR);
$modules_dirs = $plugin_manager->executeHook('userpanel_modules_dir_initialized', $modules_dirs);
$USERPANEL->setModuleDirectories($modules_dirs);

foreach ($modules_dirs as $suspected_module_dir) {
    $dh  = opendir($suspected_module_dir);
    while (false !== ($filename = readdir($dh))) {
        if ((is_null($enabled_modules) || in_array($filename, $enabled_modules)) && (preg_match('/^[a-zA-Z0-9]/', $filename))
            && (is_dir($suspected_module_dir . $filename)) && file_exists($suspected_module_dir . $filename . DIRECTORY_SEPARATOR . 'configuration.php')) {
            Localisation::appendUiLanguage($suspected_module_dir . $filename . DIRECTORY_SEPARATOR . 'locale');
            include($suspected_module_dir . $filename . DIRECTORY_SEPARATOR . 'configuration.php');
            if (is_dir($suspected_module_dir . $filename . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR)) {
                $plugins = glob($suspected_module_dir . $filename . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . '*.php');
                if (!empty($plugins)) {
                    foreach ($plugins as $plugin_name) {
                        if (is_readable($plugin_name)) {
                            include($plugin_name);
                        }
                    }
                }
            }
        }
    }
}

$SMARTY->setTemplateDir(null);
$style = ConfigHelper::getConfig('userpanel.style', 'default');
$startupmodule = ConfigHelper::getConfig('userpanel.startup_module', 'info');
$SMARTY->addTemplateDir(array(
    USERPANEL_DIR . DIRECTORY_SEPARATOR . 'style' . DIRECTORY_SEPARATOR .  $style . DIRECTORY_SEPARATOR . 'templates',
    USERPANEL_DIR . DIRECTORY_SEPARATOR . 'templates',
));
$SMARTY->setCompileDir(SMARTY_COMPILE_DIR);
$SMARTY->debugging = ConfigHelper::checkConfig('phpui.smarty_debug');
require_once(USERPANEL_LIB_DIR . DIRECTORY_SEPARATOR . 'smarty_addons.php');

$layout['lmsdbv'] = $DB->GetVersion();
$layout['lmsv'] = LMS::SOFTWARE_VERSION;
$layout['lmsvr'] = LMS::getSoftwareRevision();
$layout['smarty_version'] = SMARTY_VERSION;
$layout['hostname'] = hostname();
$layout['dberrors'] =& $DB->GetErrors();
$layout['url'] = 'http' . (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on' ? 's' : '') . '://'
    . $_SERVER['HTTP_HOST']
    . $_SERVER['REQUEST_URI'];
    //. substr($_SERVER['REQUEST_URI'], 0, strrpos($_SERVER['REQUEST_URI'], '/') + 1);

$SMARTY->assignByRef('modules', $USERPANEL->MODULES);
$SMARTY->assignByRef('layout', $layout);
$SMARTY->assign('page_header', ConfigHelper::getConfig('userpanel.page_header'));
$SMARTY->assign('company_logo', ConfigHelper::getConfig('userpanel.company_logo'));
$SMARTY->assign('timeout', $_TIMEOUT);

$extra_css = ConfigHelper::getConfig('userpanel.extra_style', '');
if (preg_match('#https?://#', $extra_css)) {
    $extra_css = '<link type="text/css" rel="stylesheet" href="' . $extra_css . '">';
} elseif (is_readable($extra_css)) {
    $extra_css = '<style>' . PHP_EOL . file_get_contents((strpos($extra_css, DIRECTORY_SEPARATOR) === 0 ? '' : SYS_DIR . DIRECTORY_SEPARATOR) . $extra_css) . PHP_EOL . '</style>';
} else {
    $extra_css = '';
}
$SMARTY->assign('extra_css', $extra_css);

header('X-Powered-By: LMS/'.$layout['lmsv']);

$plugin_manager->executeHook('userpanel_lms_initialized', $LMS);

$plugin_manager->executeHook('userpanel_smarty_initialized', $SMARTY);

if ($SESSION->islogged && !isset($_GET['pinreset'])) {
    $SMARTY->assign('csrf_token', $SESSION->getPostToken());
    $module = isset($_GET['m']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['m']) : '';
    $function = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['f'] ?? '');
    if ($SESSION->isPasswdChangeRequired) {
        if ($module != 'info' || ($function != 'updatepinform' && $function != 'updatepin')) {
            $SESSION->close();
            header('Location: ?m=info&f=updatepinform');
            die;
        }
        $SMARTY->assign('passwd_change_required', true);
    }

    if (isset($USERPANEL->MODULES[$module])) {
        $USERPANEL->MODULES[$module]['selected'] = true;
    }

    // Userpanel rights module
    $rights = $USERPANEL->GetCustomerRights($SESSION->id);
    $SMARTY->assign('rights', $rights);

    $divisionId = $LMS->GetCustomerDivision($SESSION->id);
    ConfigHelper::setFilter($divisionId);
    $pinAppStatus = $SESSION->getPinAppStatus();
    $SMARTY->assign('pin_app_available', $pinAppStatus !== null);
    $SMARTY->assign('pin_app_enabled', $pinAppStatus === true);

    if (ConfigHelper::checkConfig('userpanel.hide_nodes_modules')) {
        if (!$DB->GetOne('SELECT COUNT(*) FROM vnodes WHERE ownerid = ? LIMIT 1', array($SESSION->id))) {
            $USERPANEL->RemoveModule('notices');
            $USERPANEL->RemoveModule('stats');
        }
    }

    $module_dir = null;
    foreach ($modules_dirs as $suspected_module_dir) {
        if (file_exists($suspected_module_dir . $module . DIRECTORY_SEPARATOR . 'functions.php')
            && isset($USERPANEL->MODULES[$module])) {
            $module_dir = $suspected_module_dir;
            break;
        }
    }

    // Userpanel popup for urgent notice
    $res = $LMS->ExecHook('userpanel_module_call_before');

    $LMS->executeHook('userpanel_' . $module . '_on_load');

    if ($module_dir !== null) {
        $SMARTY->assign('menuitems', $USERPANEL->getMenuItems());
        $SMARTY->assign('customername', $LMS->GetCustomerName($SESSION->id));

        include($module_dir . $module . DIRECTORY_SEPARATOR . 'functions.php');

        $function = $function ?: 'main';
        if (function_exists('module_'.$function)) {
            $to_execute = 'module_'.$function;
            $layout['userpanel_module'] = $module;
            $layout['userpanel_function'] = $function;

            $SMARTY->assign('callback_result', $USERPANEL->executeCallbacks($SMARTY));

            $to_execute();
        } else {
                $layout['error'] = trans('Function <b>$a</b> in module <b>$b</b> not found!', $function, $module);
                $SMARTY->display('error.html');
        }
    } elseif ($module=='') {
        if (!empty($module)) {
            $SESSION->redirect('?m=' . $module);
        } else {
            $SESSION->redirect('?m=' . $startupmodule);
        }
    } else {
        $layout['error'] = trans('Module <b>$a</b> not found!', $module);
        $SMARTY->display('error.html');
    }

    if (!$SESSION->is_set('lastmodule') || $SESSION->get('lastmodule') != $module) {
        $SESSION->save('lastmodule', $module);
    }
} elseif (isset($_GET['pinreset'])) {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    $pinData = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['pinreset'] ?? null) : null;
    $appReset = $_GET['pinreset'] === 'app';
    if (!Session::pinRecoveryTransportAllowed()) {
        $pinReset = ['unavailable' => trans('PIN recovery requires a secure HTTPS connection.')];
    } elseif ($appReset && $SESSION->islogged) {
        $pinReset = ['unavailable' => trans('Log out of eBOK and open the PIN reset link again.')];
    } elseif ($appReset) {
        $pinReset = Session::pinAppEnabled()
            ? $SESSION->resetPinWithApp($pinData)
            : ['unavailable' => trans('PIN recovery with an app is not available. Use a PIN reminder or contact support.')];
    } elseif ($SESSION->islogged) {
        // Read the account from the link without spending a reset attempt.
        $pinReset = $SESSION->resetPin($_GET['pinreset'], null);
        if (!empty($pinReset['customerid'])) {
            if ((int) $SESSION->id !== $pinReset['customerid']) {
                $pinReset = ['unavailable' => trans('Log out of eBOK and open the PIN reset link again.')];
            } elseif (is_array($pinData)) {
                $pinReset = $SESSION->resetPin($_GET['pinreset'], $pinData);
            }
        }
    } else {
        $pinReset = $SESSION->resetPin($_GET['pinreset'], $pinData);
    }
    if (!empty($pinReset['done'])) {
        if ($SESSION->islogged) {
            $SESSION->LogOut();
        }
        header('Refresh: 10; url=?');
    }
    $SMARTY->assign('pinreset', $pinReset);
    $SMARTY->display('pinreset.html');
} else {
    $SMARTY->assign('error', $SESSION->error);
    $SMARTY->assign('info', $SESSION->info);
    $SMARTY->assign('sms_wait', $SESSION->getSmsWait());
    $SMARTY->assign('sms_service', $LMS->getCustomerSMSService());
    $SMARTY->assign('target', '?' . $_SERVER['QUERY_STRING']);

    if ($SESSION->authCodeRequired()) {
        header('Cache-Control: no-store');
        $loginApp = $SESSION->get('session_auth_app') && !$SESSION->getLoginContactPrompt();
        $SMARTY->assign([
            'authcode_required' => true,
            'login_contact_prompt' => $SESSION->getLoginContactPrompt(),
            'login_code_sent' => $SESSION->get('session_authcode') !== null,
            'login_app' => $loginApp,
            'login_app_email' => $loginApp && $SESSION->canSendLoginAppEmail(),
            'login_app_sms' => $loginApp && $SESSION->canSendLoginAppSms(),
            'csrf_token' => $SESSION->getPostToken(),
        ]);
    }

    $SMARTY->display('login.html');
}

$SESSION->close();
