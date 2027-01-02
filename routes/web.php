<?php

use DRP\Maint\DatabaseUpgradeController;
use DRP\Maint\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'can:plugin.admin'])->get('maint/{device}/maintenance', \DRP\Maint\DeviceMaintenance::class)
    ->whereNumber('device')->name('device.maintenance');

Route::middleware(['web', 'auth', 'can:plugin.admin'])->prefix('maint')->name('maint.')->group(function (): void {
    Route::get('ports', [\DRP\Maint\DirectoryController::class, 'ports'])->name('ports');
    Route::match(['get', 'post'], 'circuits', [\DRP\Maint\DirectoryController::class, 'circuits'])->name('circuits');
    Route::match(['get', 'post'], 'circuits/providers', [\DRP\Maint\DirectoryController::class, 'circuitProviders'])->name('circuit-providers');
    Route::match(['get', 'post'], 'power', [\DRP\Maint\DirectoryController::class, 'power'])->name('power');
    Route::match(['get', 'post'], 'power/providers', [\DRP\Maint\DirectoryController::class, 'powerProviders'])->name('power-providers');
    Route::get('resources/export', [\DRP\Maint\DirectoryController::class, 'export'])->name('resources.export');
    Route::get('reports', \DRP\Maint\ReportController::class)->name('reports');
    Route::match(['get', 'post'], 'subscribers', \DRP\Maint\SubscriberController::class)->name('subscribers');
    Route::post('items/{id}/plan', \DRP\Maint\PlanController::class)->whereNumber('id')->name('plan');
    Route::get('calendar', \DRP\Maint\CalendarController::class)->name('calendar');
    Route::match(['get', 'post'], 'automation', \DRP\Maint\AutomationController::class)->name('automation');
    Route::match(['get', 'post'], 'items/{id}/schedule', \DRP\Maint\NativeController::class)->whereNumber('id')->name('native');
    Route::post('items/{id}/checklist', [\DRP\Maint\WorkflowController::class, 'checklist'])->whereNumber('id')->name('checklist');
    Route::match(['get', 'post'], 'templates', [\DRP\Maint\WorkflowController::class, 'templates'])->name('templates');
    Route::get('audit', [\DRP\Maint\WorkflowController::class, 'audit'])->name('audit');
});

Route::get('maint/branding', [SettingsController::class, 'appearance'])
    ->middleware(['web', 'auth', 'can:plugin.admin'])->name('maint.appearance');

Route::post('maint/branding', [SettingsController::class, 'branding'])
    ->middleware(['web', 'auth', 'can:plugin.admin'])->name('maint.branding');

Route::middleware(['web', 'auth'])->prefix('ajax/dash')->name('widget.')
    ->group(function (): void {
        Route::post('maint-notices', \DRP\Maint\NoticeWidget::class)->name('maint-notices');
        Route::post('maint-todos', \DRP\Maint\TodoWidget::class)->name('maint-todos');
    });

Route::middleware(['web', 'auth', 'can:plugin.admin'])
    ->prefix('maint/database')
    ->name('maint.database.')
    ->group(function (): void {
        Route::post('test', [DatabaseUpgradeController::class, 'check'])->name('test');
        Route::post('upgrade', [DatabaseUpgradeController::class, 'upgrade'])->name('upgrade');
        Route::post('credentials', [SettingsController::class, 'credentials'])->name('credentials');
    });

Route::middleware(['web', 'auth', 'can:plugin.admin'])
    ->prefix('maint/items')
    ->name('maint.items.')
    ->controller(\DRP\Maint\ItemController::class)
    ->group(function (): void {
        Route::post('notices/preview/{id?}', 'preview')->whereNumber('id')->name('preview');
        Route::post('contacts', 'contact')->name('contact');
        Route::match(['get', 'post'], 'import', [\DRP\Maint\ScheduleImportController::class, '__invoke'])->name('import');
        Route::get('notices', 'index')->defaults('kind', 'notice')->name('notice');
        Route::get('todos', 'index')->defaults('kind', 'todo')->name('todo');
        Route::get('history', 'history')->name('history');
        Route::get('{id}/delete', 'confirmDelete')->whereNumber('id')->name('confirm-delete');
        Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
        Route::get('{id}/edit', 'edit')->whereNumber('id')->name('edit');
        Route::patch('{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/', 'store')->name('store');
        Route::post('{id}/reopen', 'reopen')->whereNumber('id')->name('reopen');
        Route::post('{id}/complete', 'complete')->whereNumber('id')->name('complete');
    });

Route::get('maintenance-status/calendar', [\DRP\Maint\PublicStatusController::class, 'browse'])->name('maint.public.calendar');
Route::get('maintenance-status/{id}', [\DRP\Maint\PublicStatusController::class, 'event'])->whereNumber('id')->name('maint.event');
Route::get('maintenance-status/{id}/calendar.ics', [\DRP\Maint\PublicStatusController::class, 'calendar'])->whereNumber('id')->name('maint.ics');
Route::get('maintenance-status/json', [\DRP\Maint\PublicStatusController::class, 'feed'])->name('maint.feed');
Route::get('maintenance-status', \DRP\Maint\PublicStatusController::class)->name('maint.public');

Route::middleware(['web', 'auth', 'can:plugin.admin'])
    ->prefix('maint/items/{id}/progress')
    ->where(['id' => '[0-9]+'])
    ->controller(\DRP\Maint\ProgressController::class)
    ->name('maint.progress.')
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'store')->name('store');
        Route::post('withdraw', 'withdraw')->name('withdraw');
    });
