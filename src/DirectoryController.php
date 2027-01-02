<?php

namespace DRP\Maint;

use App\Models\Device;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * DirectoryController handles the management of circuit and power directories within the maintenance plugin.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class DirectoryController {
    /**
     * DirectoryController constructor.
     *
     * @param PluginManagerInterface $plugins The plugin manager instance.
     *
     * @since 0.0.1
     */
    public function __construct(private PluginManagerInterface $plugins) {
    }

    public function ports(Request $request): \Illuminate\Http\JsonResponse
    {
        Workflow::authorize($this->plugins);
        $id = $request->validate(['device' => 'required|integer|min:1'])['device'];
        abort_unless($this->authorizeDevice((int) $id), 404);

        return response()->json(CircuitPorts::choices((int) $id)->map(
            fn ($name, $id) => ['id' => $id, 'name' => $name]
        )->values())->header('Cache-Control', 'private, no-store');
    }

    /**
     * Display the list of circuits.
     *
     * @param Request $request The HTTP request instance.
     * @return View|RedirectResponse
     *
     * @since 0.0.1
     */
    public function circuits(Request $request): View|RedirectResponse {
        return $this->directory($request, power: false, assignments: true);
    }

    /**
     * Display the list of circuit providers.
     *
     * @param Request $request The HTTP request instance.
     * @return View|RedirectResponse
     *
     * @since 0.0.1
     */
    public function circuitProviders(Request $request): View|RedirectResponse {
        return $this->directory($request, power: false, assignments: false);
    }

    /**
     * Display the list of power meters.
     *
     * @param Request $request The HTTP request instance.
     * @return View|RedirectResponse
     *
     * @since 0.0.1
     */
    public function power(Request $request): View|RedirectResponse {
        return $this->directory($request, power: true, assignments: true);
    }

    /**
     * Display the list of power providers.
     *
     * @param Request $request The HTTP request instance.
     * @return View|RedirectResponse
     *
     * @since 0.0.1
     */
    public function powerProviders(Request $request): View|RedirectResponse {
        return $this->directory($request, power: true, assignments: false);
    }

    /**
     * Display the directory based on the type and assignments.
     *
     * @param Request $request The HTTP request instance.
     * @param bool $power Whether to display power-related entries.
     * @param bool $assignments Whether to display assignments or providers.
     * @return View|RedirectResponse
     *
     * @since 0.0.1
     */
    private function directory(Request $request, bool $power, bool $assignments): View|RedirectResponse {
        Workflow::authorize($this->plugins);
        $listRoute = $power ? 'maint.power' : 'maint.circuits';
        $providerRoute = $power ? 'maint.power-providers' : 'maint.circuit-providers';
        $route = $assignments ? $listRoute : $providerRoute;
        $assignmentTable = $power ? 'maint_power_meters' : 'maint_circuits';
        $providerTable = $power ? 'maint_power_providers' : 'maint_circuit_providers';
        $db = DB::connection('maint');
        $table = $db->table($assignments ? $assignmentTable : $providerTable);

        if ($request->isMethod('post')) {
            $input = $request->validate(['id' => 'nullable|integer|min:1', 'action' => 'required|in:save,delete']);
            $id = $input['id'] ?? null;
            $delete = $input['action'] === 'delete';
            $db->transaction(function () use ($db, $request, $assignments, $table, $id, $delete, $providerTable, $assignmentTable, $power) {
                $kind = $assignments ? ($power ? 'power meter' : 'circuit') : ($power ? 'power provider' : 'circuit provider');
                if ($id) {
                    $row = (clone $table)->lockForUpdate()->find($id);
                    abort_unless($row, 404);
                    if ($assignments) {
                        $this->authorizeDevice($row->device_id);
                    }
                    Workflow::checkRevision($request, $row);
                }
                if ($delete) {
                    abort_unless($id, 404);
                    $request->validate(['confirm' => 'accepted']);
                    if (!$assignments && $db->table($assignmentTable)->where('provider_id', $id)->exists()) {
                        throw ValidationException::withMessages(['provider_id' => __('Reassign or delete this provider’s linked records first.')]);
                    }
                    $table->delete($id);
                    Workflow::log(null, 'Deleted ' . $kind, "#$id");

                    return;
                }

                if (!$assignments && $request->has('phone_rows')) {
                    $data = $request->validate([
                        'phone_rows' => 'array',
                        'phone_rows.*' => 'array:label,number',
                        'phone_rows.*.label' => ['nullable', 'string', 'not_regex:/\R/'],
                        'phone_rows.*.number' => ['nullable', 'string', 'not_regex:/\R/'],
                    ]);
                    $lines = [];
                    $primary = $request->input('primary_phone');
                    foreach ($data['phone_rows'] as $index => $phone) {
                        $label = trim($phone['label'] ?? '');
                        $number = trim($phone['number'] ?? '');
                        if ($label !== '' && $number === '') {
                            throw ValidationException::withMessages(['phones' => __('Enter a phone number for each label.')]);
                        }
                        if ($number !== '') {
                            $lines[$index] = $label === '' ? $number : "$label - $number";
                        }
                    }
                    if (is_scalar($primary) && isset($lines[$primary])) {
                        $lines = [$primary => $lines[$primary]] + $lines;
                    }
                    $request->merge(['phones' => implode("\n", $lines)]);
                }
                $fields = $request->validate(['notes' => 'nullable|string|max:8000'] + ($assignments ? [
                    'reference' => 'required|string|max:160',
                    'account_number' => 'nullable|string|max:100',
                    'service_address' => 'nullable|string|max:255',
                    'provider_ticket' => 'nullable|string|max:100',
                    'contract_expires' => 'nullable|date_format:Y-m-d',
                    'provider_id' => 'required|integer|min:1',
                    'device_id' => 'nullable|integer|min:1',
                ] : [
                    'name' => 'required|string|max:160',
                    'phones' => 'nullable|string|max:2000',
                    'website' => 'nullable|url:http,https|max:2048',
                ]));
                if (!$power && $assignments) {
                    $fields += $request->validate([
                        'interface_ip' => ['nullable', 'string', 'max:49', static function ($attribute, $value, $fail) {
                            [$ip, $prefix] = array_pad(explode('/', $value, 2), 2, null);
                            $max = str_contains($ip, ':') ? 128 : 32;
                            if (!filter_var($ip, FILTER_VALIDATE_IP)
                                || ($prefix !== null && (!preg_match('/^(0|[1-9][0-9]{0,2})$/D', $prefix) || (int) $prefix > $max))) {
                                $fail(__('Enter an IPv4 or IPv6 address with an optional prefix length.'));
                            }
                        }],
                        'port_id' => 'nullable|integer|min:1',
                        'circuit_type' => 'nullable|string|max:80',
                        'circuit_role' => 'nullable|in:Primary,Backup,Redundant',
                        'gateway' => 'nullable|ip|max:45',
                        'link_speed_mbps' => 'nullable|integer|between:100,400000',
                        'purchased_mbps' => 'nullable|integer|between:1,400000',
                    ]);
                } elseif (!$assignments) {
                    if (!$power) {
                        $fields += $request->validate(['asn' => 'nullable|integer|between:1,4294967294']);
                    }
                    $fields += $request->validate([
                        'sales_name' => 'nullable|string|max:160',
                        'sales_phone' => 'nullable|string|max:100',
                        'sales_email' => 'nullable|string|email|max:254',
                    ]);
                }
                if ($assignments && $power) {
                    $fields += $request->validate(['location_id' => 'nullable|integer|min:1']);
                    if (!empty($fields['location_id']) && PowerLocations::visible([(int) $fields['location_id']])->isEmpty()) {
                        throw ValidationException::withMessages(['location_id' => __('Choose an available location.')]);
                    }
                }
                $unique = clone $table;
                $key = $assignments ? 'reference' : 'name';
                $fields[$key] = trim($fields[$key]);
                if ($assignments) {
                    $fields['device_id'] ??= null;
                    if ($fields['device_id']) {
                        $device = Device::find($fields['device_id']);
                        if (!$device || Gate::denies('view', $device)) {
                            throw ValidationException::withMessages(['device_id' => __('Choose an available device.')]);
                        }
                    }
                    if (!$power) {
                        if (!empty($fields['port_id'])) {
                            $port = \App\Models\Port::where('device_id', $fields['device_id'])
                                ->where('deleted', 0)->find($fields['port_id']);
                            if (!$fields['device_id'] || !$port || Gate::denies('view', $port)) {
                                throw ValidationException::withMessages(['port_id' => __('Choose an available interface on the assigned device.')]);
                            }
                        } elseif ((int) ($row->device_id ?? 0) !== (int) $fields['device_id'] || array_key_exists('port_id', $fields)) {
                            $fields['port_id'] = null;
                        }
                    }
                    if (!$db->table($providerTable)->lockForUpdate()->find($fields['provider_id'])) {
                        throw ValidationException::withMessages(['provider_id' => __('Choose an available provider.')]);
                    }
                    $unique->where('provider_id', $fields['provider_id']);
                }
                if ($id) {
                    $unique->where('id', '<>', $id);
                }
                if ($unique->where($key, $fields[$key])->exists()) {
                    throw ValidationException::withMessages([$key => $assignments
                        ? __('This ID already exists for this provider.') : __('This provider already exists.')]);
                }
                $fields['updated_at'] = now();
                if ($id) {
                    $table->where('id', $id)->update($fields);
                    Workflow::log(null, 'Updated ' . $kind, "#$id");
                } else {
                    $newId = $table->insertGetId($fields + ['created_at' => now()]);
                    Workflow::log(null, 'Added ' . $kind, "#$newId");
                }
            });

            return redirect()->route($route)->with('maint_directory', $delete ? __('Record deleted.') : __('Changes saved.'));
        }

        $filters = $request->validate([
            'view' => 'integer|min:1',
            'edit' => 'integer|min:1',
            'provider' => 'nullable|integer|min:1',
            'device' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:160',
            'sort' => 'in:reference,device,location,provider,phone,contract',
            'location' => 'nullable|integer|min:1',
            'direction' => 'in:asc,desc',
            'page' => 'integer|min:1|max:1000000',
        ]);
        if (!$request->hasAny(['view', 'add', 'edit'])) {
            $filters = ViewPreferences::filters($request, $route, $filters);
        }
        $providers = $db->table($providerTable)->orderBy('name')->get()->keyBy('id');
        $listLabel = $power ? __('Power meters') : __('Circuits');
        $providerLabel = $power ? __('Power providers') : __('Circuit providers');
        $base = compact('route', 'assignments', 'providers', 'filters', 'power', 'listRoute', 'providerRoute', 'listLabel', 'providerLabel');
        if (isset($filters['view'])) {
            $row = $table->find($filters['view']);
            abort_unless($row, 404);
            $device = $assignments ? $this->authorizeDevice($row->device_id) : null;
            $provider = $assignments ? $providers->get($row->provider_id) : $row;
            abort_unless($provider, 404);
            if ($device && !$power) {
                CircuitPorts::attach(collect([$row]), collect([$device->device_id => $device->hostname]));
            }
            if ($assignments && $power) {
                PowerLocations::attach(collect([$row]));
            }
            unset($filters['view']);

            return view('maint::directory-view', compact('row', 'device', 'provider', 'filters') + $base);
        }
        if ($request->hasAny(['add', 'edit'])) {
            $row = isset($filters['edit']) ? $table->find($filters['edit']) : null;
            abort_if(isset($filters['edit']) && !$row, 404);
            $device = null;
            if ($assignments) {
                $this->authorizeDevice($row->device_id ?? null);
                $selected = $request->old('device_id', $row ? $row->device_id : ($filters['device'] ?? null));
                if (is_numeric($selected)) {
                    $device = $this->authorizeDevice((int) $selected);
                }
            }

            $selectedPort = $request->old('port_id', $row->port_id ?? null);
            $portLabel = null;
            if (!$power && $device && $selectedPort) {
                $portLabel = CircuitPorts::choices($device->device_id)->get($selectedPort);
            }

            $locations = $power && $assignments ? PowerLocations::visible() : collect();

            return view('maint::directory-form', $base + compact('row', 'device', 'portLabel', 'selectedPort', 'locations'));
        }

        $filterDevice = null;
        $locations = $power && $assignments ? PowerLocations::visible() : collect();
        if ($assignments) {
            if (!empty($filters['provider'])) {
                $table->where('provider_id', $filters['provider']);
            }
            if (!empty($filters['device'])) {
                $filterDevice = $this->authorizeDevice((int) $filters['device']);
                $table->where('device_id', $filters['device']);
            }
            if ($power && !empty($filters['location'])) {
                abort_unless($locations->has((int) $filters['location']), 404);
                $table->where('location_id', $filters['location']);
            }
            [$rows, $devices] = $this->visibleAssignments($table);
            if ($power) {
                PowerLocations::attach($rows);
            }
        } else {
            $rows = $providers;
            $devices = collect();
        }
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $rows = $rows->filter(function ($row) use ($assignments, $providers, $devices, $search) {
                $provider = $assignments ? $providers->get($row->provider_id) : $row;
                $text = implode(' ', [
                    $row->reference ?? '',
                    $row->account_number ?? '',
                    $row->service_address ?? '',
                    $row->provider_ticket ?? '',
                    $row->contract_expires ?? '',
                    $row->circuit_type ?? '',
                    $row->circuit_role ?? '',
                    $row->interface_name ?? '',
                    $row->location_name ?? '',
                    $devices->get($row->device_id ?? 0),
                    $provider->name,
                    isset($provider->asn) ? 'AS' . $provider->asn : '',
                    $provider->sales_name ?? '',
                    $provider->sales_phone ?? '',
                    $provider->sales_email ?? '',
                    $row->interface_ip ?? '',
                    $row->gateway ?? '',
                    $provider->phones,
                    $provider->website,
                    $provider->notes,
                    $row->notes
                ]);

                return mb_stripos($text, $search) !== false;
            });
        }

        $sort = $filters['sort'] ?? ($assignments ? 'reference' : 'provider');
        $descending = ($filters['direction'] ?? 'asc') === 'desc';
        $rows = $rows->sortBy(function ($row) use ($sort, $devices, $assignments, $providers) {
            $provider = $assignments ? $providers->get($row->provider_id) : $row;
            return match ($sort) {
                'device' => $devices->get($row->device_id ?? 0, ''),
                'location' => $row->location_name ?? '',
                'phone' => strtok($provider->phones ?? '', "\r\n") ?: '',
                'contract' => $row->contract_expires ?? '',
                'reference' => $row->reference ?? $provider->name,
                default => $provider->name,
            };
        }, SORT_NATURAL | SORT_FLAG_CASE, $descending);
        $total = $rows->count();
        $pages = max(1, (int) ceil($total / 25));
        $page = min($pages, (int) ($filters['page'] ?? 1));
        $rows = $rows->forPage($page, 25);

        return view('maint::directory', $base + compact('rows', 'devices', 'filterDevice', 'locations', 'sort', 'descending', 'total', 'pages', 'page'));
    }

    /**
     * Retrieve the visible assignments for the given table.
     *
     * @param \Illuminate\Database\Query\Builder $table The database query builder instance.
     * @return array An array containing the rows and devices.
     *
     * @since 0.0.1
     */
    private function visibleAssignments(\Illuminate\Database\Query\Builder $table): array {
        $rows = $table->orderBy('reference')->get();
        $devices = ItemDevices::visibleNames($rows);
        // Keep orphaned assignments editable after LibreNMS removes a device.
        $unknown = $rows->pluck('device_id')->filter()->unique()->diff($devices->keys());
        if ($unknown->isNotEmpty()) {
            $hidden = Device::whereKey($unknown->values()->all())->pluck('device_id');
            $rows = $rows->reject(fn($row) => $hidden->contains($row->device_id));
        }

        CircuitPorts::attach($rows, $devices);

        return [$rows, $devices];
    }

    /**
     * Export the maintenance directory as an HTML file.
     *
     * @return \Illuminate\Http\Response
     *
     * @since 0.0.1
     */
    public function export(Request $request): \Illuminate\Http\Response {
        Workflow::authorize($this->plugins);
        $db = DB::connection('maint');
        $generated = now(config('app.timezone'));
        $pdf = $request->has('format');
        abort_if($pdf && $request->query('format') !== 'pdf', 404);
        abort_if($pdf && (!$request->hasAny(['circuit', 'meter']) || $request->has('power_providers')), 404);
        if ($request->has('power_providers')) {
            abort_if($request->input('power_providers') !== 'all' || $request->hasAny(['circuit', 'meter']), 404);
            $providers = $db->table('maint_power_providers')->orderBy('name')->get();
            $html = view('maint::power-provider-export', compact('providers', 'generated'))->render();

            return $this->download($html, 'power-providers-' . $generated->format('Y-m-d-His') . '.html');
        }
        if ($request->hasAny(['circuit', 'meter'])) {
            abort_if($request->has(['circuit', 'meter']), 404);
            $power = $request->has('meter');
            $scope = $request->query($power ? 'meter' : 'circuit');
            abort_if($pdf && $scope === 'all', 404);
            $query = $db->table($power ? 'maint_power_meters' : 'maint_circuits');
            if ($scope !== 'all') {
                abort_unless(is_string($scope) && preg_match('/^[1-9][0-9]*$/D', $scope), 404);
                $query->where('id', $scope);
            }
            [$rows, $devices] = $this->visibleAssignments($query);
            abort_if($scope !== 'all' && $rows->isEmpty(), 404);
            if ($power) {
                PowerLocations::attach($rows);
            }
            $providers = $db->table($power ? 'maint_power_providers' : 'maint_circuit_providers')->whereIn('id', $rows->pluck('provider_id')->unique())
                ->get()->keyBy('id');
            $html = view('maint::assignment-export', compact('power', 'rows', 'devices', 'providers', 'generated', 'pdf'))->render();

            $prefix = $power ? 'power-meters' : 'circuits';
            $filename = "$prefix-$scope-" . $generated->format('Y-m-d-His');
            if ($pdf) {
                $options = new \Dompdf\Options();
                $options->setDefaultFont('DejaVu Sans');
                $options->setIsRemoteEnabled(false);
                $options->setIsPhpEnabled(false);
                $options->setIsJavascriptEnabled(false);
                $document = new \Dompdf\Dompdf($options);
                $document->setPaper('letter');
                $document->loadHtml($html, 'UTF-8');
                $document->render();

                return $this->download($document->output(), $filename . '.pdf', 'application/pdf');
            }

            return $this->download($html, $filename . '.html');
        }

        $sections = [];
        foreach (['circuits' => 'circuit', 'power_meters' => 'power'] as $table => $type) {
            [$rows, $devices] = $this->visibleAssignments($db->table('maint_' . $table));
            if ($type === 'power') {
                PowerLocations::attach($rows);
            }
            $providers = $db->table('maint_' . $type . '_providers')->orderBy('name')->get();
            $sections[$type] = [
                'title' => $type === 'power' ? __('Power meters') : __('Circuits'),
                'identifier' => $type === 'power' ? __('Meter ID') : __('Circuit ID'),
                'providers' => $providers,
                'assignments' => $rows->groupBy('provider_id'),
                'devices' => $devices,
            ];
        }
        $html = view('maint::emergency', compact('sections', 'generated'))->render();
        $filename = 'maintenance-resources-' . $generated->format('Y-m-d-His') . '.html';

        return $this->download($html, $filename);
    }

    private function download(string $content, string $filename, string $contentType = 'text/html; charset=UTF-8'): \Illuminate\Http\Response {
        return new \Illuminate\Http\Response($content, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Authorize access to a device by its ID.
     *
     * @param int|null $id The device ID.
     * @return Device|null The authorized device or null if not found.
     *
     * @since 0.0.1
     */
    private function authorizeDevice(?int $id): ?Device {
        $device = $id ? Device::find($id) : null;
        abort_if($device && Gate::denies('view', $device), 403);

        return $device;
    }
}
