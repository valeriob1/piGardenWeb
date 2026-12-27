<?php

// --------------------------
// Custom Backpack Routes
// --------------------------
// This route file is loaded automatically by Backpack\Base.
// Routes you generate using Backpack\Generators will be placed here.

Route::group([
    'prefix'     => config('backpack.base.route_prefix', 'admin'),
    'middleware' => ['web', config('backpack.base.middleware_key', 'admin')],
    'namespace'  => 'App\Http\Controllers\Admin',
], function () { // custom admin routes

    Route::crud('icon', 'IconCrudController');
    Route::crud('log', 'LogCrudController');

}); // this should be the absolute last line of this file

Route::group([
    'prefix'     => config('backpack.base.route_prefix', 'admin'),
    'middleware' => ['web', config('backpack.base.middleware_key', 'admin')],
    'namespace'  => 'App\Http\Controllers\Auth',
], function () { // custom admin routes

    Route::get('account-api-token', 'MyAccountController@getApiTokenForm')->name('backpack.account.api_token');
    Route::post('account-api-token', 'MyAccountController@postApiTokenForm');

}); // this should be the absolute last line of this file


Route::group([
    'prefix'     => config('backpack.base.route_prefix', 'admin'),
    'middleware' => ['web', config('backpack.base.middleware_key', 'admin')],
    'namespace'  => 'App\Http\Controllers\PiGardenBase',
], function () { // custom admin routes

    Route::get('dashboard', [
        'uses' => 'PiGardenAdminController@getDashboard',
        'as' => 'admin.dashboard'
    ]);
    Route::get('/', function () {
        // The '/admin' route is not to be used as a page, because it breaks the menu's active state.
        return redirect(config('backpack.base.route_prefix').'/dashboard');
    });

    // Zone aliases: only safe characters, they are interpolated into the
    // line-based piGarden socket protocol
    $zonePattern = '[A-Za-z0-9_.\-]+';

    Route::get('zone/edit/{zone}',[
        'uses' => 'PiGardenAdminController@getZoneEdit',
        'as' => 'zone.edit'
    ])->where('zone', $zonePattern);

    // Commands that change something: POST only, so they need the CSRF token
    Route::post('zone/play/{zone}/{force?}', [
        'uses' => 'PiGardenAdminController@postZonePlay',
        'as' => 'zone.play'
    ])->where(['zone' => $zonePattern, 'force' => '(^$|force)']);

    Route::post('zone/play_in/{zone}/{start}/{length}/{force?}', [
        'uses' => 'PiGardenAdminController@postZonePlayIn',
        'as' => 'zone.play_in'
    ])->where([
        'zone' => $zonePattern,
        'start' => '[0-9]+',
        'length' => '[0-9]+',
        'force' => '(^$|force)'
    ]);

    Route::post('zone/play_in_cancel/{zone}', [
        'uses' => 'PiGardenAdminController@postZonePlayInCancel',
        'as' => 'zone.play_in_cancel'
    ])->where('zone', $zonePattern);

    Route::post('zone/pause/{zone}', [
        'uses' => 'PiGardenAdminController@postZonePause',
        'as' => 'zone.pause'
    ])->where('zone', $zonePattern);

    Route::post('zone/all_stop/{disable_scheduling?}', [
        'uses' => 'PiGardenAdminController@postZoneAllStop',
        'as' => 'zone.all_stop'
    ])->where([
        'disable_scheduling' => '(^$|disable_scheduling)'
    ]);

    Route::post('zone/all_enable_cron', [
        'uses' => 'PiGardenAdminController@postZoneAllCronEnable',
        'as' => 'zone.all_enable_cron'
    ]);

    Route::post('reboot', [
        'uses' => 'PiGardenAdminController@postReboot',
        'as' => 'reboot'
    ]);
    Route::post('poweroff', [
        'uses' => 'PiGardenAdminController@postPoweroff',
        'as' => 'poweroff'
    ]);

    // Their addresses opened as a page (old bookmarks, the redirect after the login)
    // must do nothing
    Route::get('{command}', function () {
        return redirect()->route('admin.dashboard');
    })->where('command', '(zone/(play|play_in|play_in_cancel|pause|all_stop|all_enable_cron)(/.*)?|reboot|poweroff)');

    Route::post('cron/put/{zone}', [
        'uses' => 'PiGardenAdminController@postCronPut',
        'as' => 'cron.put'
    ])->where('zone', $zonePattern);

    Route::get('initial_setup',[
        'uses' => 'PiGardenAdminController@getInitialSetup',
        'as' => 'initial_setup.get'
    ]);

    Route::post('initial_setup/post',[
        'uses' => 'PiGardenAdminController@postInitialSetup',
        'as' => 'initial_setup.post'
    ]);

}); // this should be the absolute last line of this file
