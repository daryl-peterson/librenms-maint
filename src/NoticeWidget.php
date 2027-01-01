<?php

namespace DRP\Maint;

use DRP\Maint\ItemsWidget;

/**
 * Widget for displaying maintenance notices.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class NoticeWidget extends ItemsWidget {
    protected const string KIND = 'notice';
    protected string $name = 'maint-notices';
}
