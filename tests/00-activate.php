<?php
require __DIR__.'/lib.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
foreach(['brownie/brownie.php','test-companion/test-companion.php','other-plugin/other-plugin.php'] as $p){ $r=activate_plugin($p); echo $p.': '.(is_wp_error($r)?$r->get_error_message():'activated')."\n"; }
