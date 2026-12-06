<?php
// NCG contacts gate: контакти лише для UA/AL/GB/ЄС, без ботів і AI (stores.crm/cloudpanel-custom/contacts-gate)
if (is_file('/usr/local/share/ncg/contacts-gate/gate.php')) { require_once '/usr/local/share/ncg/contacts-gate/gate.php'; }
// Version
define('VERSION', '3.0.5.0');

// Configuration
if (is_file('config.php')) {
	/** @phpstan-ignore-next-line requireOnce.fileNotFound */
	require_once('config.php');
}

// Install
if (!defined('DIR_APPLICATION')) {
	header('Location: install/index.php');
	exit;
}

// Startup
require_once(DIR_SYSTEM . 'startup.php');

start('catalog');
