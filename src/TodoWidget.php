<?php

namespace DRP\Maint;

/**
 * Handle the todo widget for LibreNMS maintenance.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class TodoWidget extends ItemsWidget {
    protected const string KIND = 'todo';
    protected string $name = 'maint-todos';
}
