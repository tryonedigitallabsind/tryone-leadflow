<?php

// Shared by the screens (session) and the public API (token).
use App\Http\Controllers\HomeController as Home;
use App\Http\Controllers\LeadController as Leads;
use App\Http\Controllers\PipelineController as Pipelines;
use App\Http\Controllers\RecordController as Records;
use App\Http\Controllers\SettingsController as Settings;
use App\Http\Controllers\TransferController as Transfer;
use Illuminate\Support\Facades\Route;

foreach (['leads', 'contacts', 'companies', 'deals', 'tasks'] as $entity) {
    Route::controller(Records::class)->group(function () use ($entity) {
        Route::get($entity, 'index')->defaults('entity', $entity);
        Route::post($entity, 'store')->defaults('entity', $entity);
        Route::get("$entity/{id}", 'show')->whereNumber('id')->defaults('entity', $entity);
        Route::put("$entity/{id}", 'update')->whereNumber('id')->defaults('entity', $entity);
        Route::delete("$entity/{id}", 'destroy')->whereNumber('id')->defaults('entity', $entity);
        if ($entity !== 'tasks') {
            Route::post("$entity/{id}/notes", 'note')->whereNumber('id')->defaults('entity', $entity);
            Route::put("$entity/{id}/tags", 'tags')->whereNumber('id')->defaults('entity', $entity);
        }
    });
}

Route::get('leads/{id}/duplicates', [Leads::class, 'duplicates'])->whereNumber('id');
Route::post('leads/{id}/archive', [Leads::class, 'archive'])->whereNumber('id');
Route::post('leads/{id}/merge', [Leads::class, 'merge'])->whereNumber('id');
Route::post('leads/{id}/convert', [Leads::class, 'convert'])->whereNumber('id');

Route::get('pipelines', [Pipelines::class, 'index']);
Route::post('pipelines', [Pipelines::class, 'store']);
Route::get('pipelines/{id}/board', [Pipelines::class, 'board'])->whereNumber('id');
Route::put('pipelines/{id}', [Pipelines::class, 'update'])->whereNumber('id');
Route::delete('pipelines/{id}', [Pipelines::class, 'destroy'])->whereNumber('id');

Route::get('imports', [Transfer::class, 'history']);
Route::post('imports', [Transfer::class, 'preview']);
Route::post('imports/{id}/run', [Transfer::class, 'run'])->whereNumber('id');
Route::get('imports/{id}/errors.csv', [Transfer::class, 'errors'])->whereNumber('id');
Route::get('export/{entity}', [Transfer::class, 'export'])->whereIn('entity', ['leads', 'contacts', 'companies', 'deals', 'tasks']);

Route::get('reports', [Home::class, 'reports']);
Route::get('search', [Home::class, 'search']);
Route::get('filters', [Home::class, 'filters']);
Route::post('filters', [Home::class, 'saveFilter']);
Route::delete('filters/{id}', [Home::class, 'destroyFilter'])->whereNumber('id');
Route::get('notifications', [Home::class, 'notifications']);
Route::post('notifications/read', [Home::class, 'read']);

Route::get('organization', [Settings::class, 'organization']);
Route::put('organization', [Settings::class, 'updateOrganization']);
Route::get('roles', [Settings::class, 'roles']);
Route::get('users', [Settings::class, 'members']);
Route::put('users/{id}', [Settings::class, 'updateMember'])->whereNumber('id');
Route::delete('users/{id}', [Settings::class, 'removeMember'])->whereNumber('id');
Route::get('invitations', [Settings::class, 'invitations']);
Route::post('invitations', [Settings::class, 'invite']);
Route::delete('invitations/{id}', [Settings::class, 'revoke'])->whereNumber('id');
Route::get('custom-fields', [Records::class, 'customFields']);
Route::post('custom-fields', [Settings::class, 'storeField']);
Route::delete('custom-fields/{id}', [Settings::class, 'destroyField'])->whereNumber('id');
Route::get('scoring', [Settings::class, 'scoring']);
Route::post('scoring', [Settings::class, 'saveRule']);
Route::put('scoring/{id}', [Settings::class, 'saveRule'])->whereNumber('id');
Route::delete('scoring/{id}', [Settings::class, 'destroyRule'])->whereNumber('id');
Route::get('tags', [Settings::class, 'tags']);
Route::delete('tags/{id}', [Settings::class, 'destroyTag'])->whereNumber('id');
Route::get('audit', [Settings::class, 'audit']);
