<?php

namespace DRP\Maint;

use Illuminate\Database\Migrations\DatabaseMigrationRepository;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Utility class for handling the maintenance database status and migrations.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
enum MaintenanceDatabase: string {
    case Ready = 'Maintenance database is up to date.';
    case Pending = 'Database upgrade required';
    case Missing = 'Open Database Settings and enter the shared plugin database login.';
    case Unavailable = 'Cannot check the plugin database. Check the connection and database permissions.';
    case Inconsistent = 'The maintenance table and Maintenance migration history disagree. Check the installation and backups before proceeding.';
    case Busy = 'Another Maintenance migration is running. Try again shortly.';

    public const CONNECTION = 'maint';
    public const PATH = __DIR__ . '/../database/migrations';
    private const INITIAL = '2026_12_24_000001_create_maint_items_table';

    private const DEVICE = '2026_12_24_000002_add_device_to_maint_items';

    private const UPDATES = '2026_12_26_000001_create_maint_updates_table';

    private const WINDOWS = '2026_12_28_000001_add_notice_windows';

    private const IMPACT = '2026_12_28_000002_add_service_impact';

    private const WORKFLOW = '2026_12_29_000001_add_maintenance_workflows';

    private const PLANNING = '2026_12_30_000001_add_planning';

    private const CONTACTS = '2026_12_30_000002_add_maintenance_contacts';

    private const PRIORITY = '2026_12_30_000003_add_todo_priority';

    private const POWER_LOCATIONS = '2027_01_02_000002_add_power_locations';

    private const RESOURCES = '2027_01_02_000001_add_resource_details';

    private const POWER_SALES = '2027_01_01_000006_add_power_provider_sales';

    private const CAPACITY = '2027_01_01_000005_add_circuit_capacity_and_sales';

    private const NETWORK = '2027_01_01_000004_add_circuit_network_details';

    private const POWER = '2027_01_01_000003_add_power_directory';

    private const DIRECTORY = '2027_01_01_000002_add_circuit_directory';

    private const REVIEW = '2027_01_01_000001_add_plan_review';

    private const DETAILS = '2026_12_31_000001_add_notice_details';

    private const COLUMNS = [
        'id',
        'kind',
        'message',
        'completed_at',
        'created_at',
        'updated_at',
    ];

    /**
     * Get the migrator instance for handling database migrations.
     *
     * @return Migrator
     *
     * @since 0.0.1
     */
    private static function migrator(): Migrator {
        $repository = new DatabaseMigrationRepository(app('db'), 'maint_migrations');
        $repository->setSource(self::CONNECTION);

        return new Migrator($repository, app('db'), app('files'), app('events'));
    }

    /**
     * Get the status of the maintenance database.
     *
     * @return self
     *
     * @since 0.0.1
     */
    public static function status(): self {
        $db = config('database.connections.' . self::CONNECTION);
        if (empty($db['database']) || ($db['driver'] !== 'sqlite' && (empty($db['username'])
            || strcasecmp($db['database'], DB::connection()->getDatabaseName()) === 0))) {
            return self::Missing;
        }

        try {
            $migrator = self::migrator();
            $files = array_keys($migrator->getMigrationFiles([self::PATH]));
            $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
            $schema = Schema::connection(self::CONNECTION);
            $exists = $schema->hasTable('maint_items');
            $workflow = in_array(self::WORKFLOW, $ran, true);
            $planning = in_array(self::PLANNING, $ran, true);
            $contacts = in_array(self::CONTACTS, $ran, true);
            $details = in_array(self::DETAILS, $ran, true);
            $review = in_array(self::REVIEW, $ran, true);
            $directory = in_array(self::DIRECTORY, $ran, true);
            $power = in_array(self::POWER, $ran, true);
            $network = in_array(self::NETWORK, $ran, true);
            $capacity = in_array(self::CAPACITY, $ran, true);
            $powerSales = in_array(self::POWER_SALES, $ran, true);
            $resources = in_array(self::RESOURCES, $ran, true);
            $shared = ['account_number', 'service_address', 'provider_ticket', 'contract_expires'];
            $powerLocations = in_array(self::POWER_LOCATIONS, $ran, true);
            if (
                !in_array(self::POWER_LOCATIONS, $files, true) || ($powerLocations && !$resources)
                || ($power && $schema->hasColumn('maint_power_meters', 'location_id')) !== $powerLocations
                || !in_array(self::RESOURCES, $files, true) || ($resources && !$powerSales)
                || ($power && $schema->hasColumns('maint_power_meters', $shared)) !== $resources
                || ($power && $schema->hasColumns('maint_circuits', [...$shared, 'port_id', 'circuit_type', 'circuit_role'])) !== $resources
                || ! in_array(self::POWER_SALES, $files, true) || ($powerSales && !$capacity)
                || ($power && $schema->hasColumns('maint_power_providers', ['sales_name', 'sales_phone', 'sales_email'])) !== $powerSales
                || ! in_array(self::CAPACITY, $files, true) || ($capacity && !$network)
                || ($network && $schema->hasColumns('maint_circuits', ['link_speed_mbps', 'purchased_mbps'])) !== $capacity
                || ($network && $schema->hasColumns('maint_circuit_providers', ['sales_name', 'sales_phone', 'sales_email'])) !== $capacity
                || ! in_array(self::NETWORK, $files, true) || ($network && !$power)
                || ($power && $schema->hasColumn('maint_circuit_providers', 'asn')) !== $network
                || ($directory && $schema->hasColumn('maint_circuits', 'interface_ip')) !== $network
                || ($directory && $schema->hasColumn('maint_circuits', 'gateway')) !== $network
                || ! in_array(self::POWER, $files, true) || ($power && !$directory)
                || $schema->hasTable('maint_power_providers') !== $power
                || $schema->hasTable('maint_power_meters') !== $power
                || $schema->hasTable('maint_circuit_providers') !== $power
                || ! in_array(self::DIRECTORY, $files, true)
                || $schema->hasTable('maint_providers') !== ($directory && !$power)
                || $schema->hasTable('maint_circuits') !== $directory
                || ! in_array(self::REVIEW, $files, true)
                || $schema->hasTable('maint_subscribers') !== $review
                || ($exists && $schema->hasColumns('maint_items', ['review', 'requested_by'])) !== $review
                || ! in_array(self::DETAILS, $files, true)
                || ($exists && $schema->hasColumns('maint_items', ['title', 'service', 'area'])) !== $details
                || ($schema->hasTable('maint_updates') && $schema->hasColumn('maint_updates', 'service')) !== $details
                || ! in_array(self::PRIORITY, $files, true)
                || ($exists && $schema->hasColumn('maint_items', 'priority')) !== in_array(self::PRIORITY, $ran, true)
                || ! in_array(self::CONTACTS, $files, true)
                || $schema->hasTable('maint_contacts') !== $contacts
                || ($exists && $schema->hasColumn('maint_items', 'device_label')) !== $contacts
                || ! in_array(self::PLANNING, $files, true)
                || $schema->hasTable('maint_rules') !== $planning
                || $schema->hasTable('maint_deliveries') !== $planning
                || ($exists && $schema->hasColumns('maint_items', ['technician_id', 'supporting', 'recipients', 'auto_start'])) !== $planning
                || ($schema->hasTable('maint_updates') && $schema->hasColumns('maint_updates', ['area', 'restoration_at'])) !== $planning
                || ! in_array(self::WORKFLOW, $files, true)
                || $schema->hasTable('maint_templates') !== $workflow
                || $schema->hasTable('maint_audit') !== $workflow
                || ($workflow && (! $schema->hasColumns('maint_templates', ['id', 'name', 'minutes', 'tasks', 'draft', 'message'])
                    || ! $schema->hasColumns('maint_audit', ['id', 'item_id', 'actor', 'action', 'details', 'created_at'])))
                || ($exists && $schema->hasColumns('maint_items', ['targets', 'parent_id', 'schedule_id', 'draft'])) !== $workflow
                || ! in_array(self::INITIAL, $files, true) || ! in_array(self::DEVICE, $files, true)
                || ($exists && $schema->hasColumn('maint_items', 'device_id')) !== in_array(self::DEVICE, $ran, true)
                || ! in_array(self::IMPACT, $files, true)
                || ($schema->hasTable('maint_updates') && $schema->hasColumn('maint_updates', 'impact')) !== in_array(self::IMPACT, $ran, true)
                || ! in_array(self::WINDOWS, $files, true)
                || ($exists && $schema->hasColumn('maint_items', 'starts_at')) !== in_array(self::WINDOWS, $ran, true)
                || ($exists && $schema->hasColumn('maint_items', 'ends_at')) !== in_array(self::WINDOWS, $ran, true)
                || ! in_array(self::UPDATES, $files, true)
                || $schema->hasTable('maint_updates') !== in_array(self::UPDATES, $ran, true)
                || (in_array(self::UPDATES, $ran, true) && ! $schema->hasColumns('maint_updates', [
                    'id',
                    'item_id',
                    'title',
                    'status',
                    'published',
                    'starts_at',
                    'ends_at',
                    'body',
                    'created_at',
                ]))
                || $exists !== in_array(self::INITIAL, $ran, true)
                || ($exists && ! $schema->hasColumns('maint_items', self::COLUMNS))
            ) {
                return self::Inconsistent;
            }

            return array_diff($files, $ran) ? self::Pending : self::Ready;
        } catch (Throwable) {
            return self::Unavailable;
        }
    }

    /**
     * Upgrade the maintenance database by running pending migrations.
     *
     * @return self
     *
     * @since 0.0.1
     */
    public static function upgrade(): self {
        $result = Cache::lock('maint:database-upgrade', 900)->get(function () {
            $status = self::status();
            if ($status !== self::Pending) {
                return $status;
            }
            $migrator = self::migrator();
            if (! $migrator->repositoryExists()) {
                $migrator->getRepository()->createRepository();
            }
            $migrator->usingConnection(self::CONNECTION, fn() => $migrator->run([self::PATH]));

            return self::status();
        });

        return $result ?: self::Busy;
    }
}
