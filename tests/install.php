<?php
define('WP_INSTALLING',true);
require '/home/claude/wptest/site/wp-load.php';
require ABSPATH.'wp-admin/includes/upgrade.php';
$r=wp_install('Test','admin','a@example.com',true,'','pass123');
print_r($r);
