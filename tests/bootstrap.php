<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Use real LibreNMS models, but never bootstrap its application or read its .env.
$root = getenv('LIBRENMS_ROOT') ?: '/opt/librenms';
if (! is_file($root . '/vendor/autoload.php')) {
    throw new RuntimeException('Set LIBRENMS_ROOT to a LibreNMS checkout with Composer dependencies installed.');
}
$loader = require $root . '/vendor/autoload.php';
$loader->unregister();
$loader->register(false); // Prefer the plugin under test over installed releases.

if (! class_exists('Date')) {
    class_alias(\Illuminate\Support\Facades\Date::class, 'Date');
}
