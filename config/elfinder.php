<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Upload dir
    |--------------------------------------------------------------------------
    |
    | The dir where to store the images (relative from public).
    |
    */
    'dir' => ['uploads'],

    /*
    |--------------------------------------------------------------------------
    | Filesystem disks (Flysytem)
    |--------------------------------------------------------------------------
    |
    | Define an array of Filesystem disks, which use Flysystem.
    | You can set extra options, example:
    |
    | 'my-disk' => [
    |        'URL' => url('to/disk'),
    |        'alias' => 'Local storage',
    |    ]
    */
    'disks' => [
        //'uploads',
        //'public',
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes group config
    |--------------------------------------------------------------------------
    |
    | The default group settings for the elFinder routes.
    |
    */

    'route' => [
        'prefix'     => config('backpack.base.route_prefix', 'admin').'/elfinder',
        'middleware' => ['web', config('backpack.base.middleware_key', 'admin'), \App\Http\Middleware\ProtectElfinder::class],
    ],

    /*
    |--------------------------------------------------------------------------
    | Access filter
    |--------------------------------------------------------------------------
    |
    | Filter callback to check the files
    |
    */

    'access' => 'Barryvdh\Elfinder\Elfinder::checkAccess',

    /*
    |--------------------------------------------------------------------------
    | Roots
    |--------------------------------------------------------------------------
    |
    | By default, the roots file is LocalFileSystem, with the above public dir.
    | If you want custom options, you can set your own roots below.
    |
    */

    'roots' => null,

    /*
    |--------------------------------------------------------------------------
    | Options
    |--------------------------------------------------------------------------
    |
    | These options are merged, together with 'roots' and passed to the Connector.
    | See https://github.com/Studio-42/elFinder/wiki/Connector-configuration-options-2.1
    |
    */

    'options' => [],

    /*
    |--------------------------------------------------------------------------
    | Root options
    |--------------------------------------------------------------------------
    |
    | Applied to every root. The file manager only holds the zone icons, so it
    | accepts raster images and nothing else: no SVG, which can carry scripts.
    | The name is checked too, because the web server chooses how to serve a
    | file from its extension and not from its content.
    |
    */

    'root_options' => [
        'uploadOrder' => ['deny', 'allow'],
        'uploadDeny' => ['all'],
        'uploadAllow' => ['image/png', 'image/jpeg', 'image/gif', 'image/webp'],
        'acceptedName' => '/^[^.\/\\\\][^\/\\\\]*\.(png|jpe?g|gif|webp)$/i',
        'acceptedDirname' => '/^[^.\/\\\\][^\/\\\\]*$/',
        'disabled' => ['archive', 'chmod', 'edit', 'editor', 'extract', 'mkfile', 'netmount', 'put', 'zipdl'],
    ],

];
