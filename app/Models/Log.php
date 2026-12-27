<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Support\Facades\Cache;

class Log extends Model
{
    use CrudTrait;

    /*
    |--------------------------------------------------------------------------
    | GLOBAL VARIABLES
    |--------------------------------------------------------------------------
    */

    protected $table = 'logs';
    // protected $primaryKey = 'id';
    // public $timestamps = false;
    // protected $guarded = ['id'];
    protected $fillable = [
        'type',
        'level',
        'datetime_log',
        'message',
        'username',
        'client_ip',
    ];
    // protected $hidden = [];
    // protected $dates = [];

    /*
    |--------------------------------------------------------------------------
    | FUNCTIONS
    |--------------------------------------------------------------------------
    */

    /**
     * Lines that piGarden sends all day long and say nothing once they are old:
     * type, level and beginning of the message ("!" escapes the wildcards). Whatever is not listed here is
     * never deleted, so a message added to piGarden in the future is kept.
     */
    const ROUTINE = [
        ['rain', 'info', 'check!_rain!_sensor - now is not raining%'],
        ['rain', 'info', 'check!_rain!_online - weather=%'],
        ['socket_server', 'info', 'socket connection from: % - command: status%'],
    ];

    /** Rows deleted at most by one call: it runs inside a request of piGarden. */
    const PRUNE_BATCH = 5000;

    /**
     * Delete the routine lines received more than $days days ago (0 = keep them).
     *
     * Works a batch per call; when nothing is left it rests until the next day.
     * The age is the one of the reception: the clock of a Raspberry can be wrong.
     */
    public static function pruneRoutine(int $days): int
    {
        if ($days <= 0 || Cache::has('logs.routine_pruned')) {
            return 0;
        }

        $ids = static::query()
            ->where('created_at', '<', now()->subDays($days))
            ->where(function ($query) {
                foreach (self::ROUTINE as [$type, $level, $message]) {
                    $query->orWhere(fn ($q) => $q->where('type', $type)->where('level', $level)
                        ->whereRaw("message like ? escape '!'", [$message]));
                }
            })
            ->orderBy('id')->limit(self::PRUNE_BATCH)->pluck('id');

        // In groups: SQLite and MySQL limit the parameters of a query
        foreach ($ids->chunk(500) as $chunk) {
            static::whereIn('id', $chunk->all())->delete();
        }

        if ($ids->count() < self::PRUNE_BATCH) {
            Cache::put('logs.routine_pruned', true, now()->addDay());
        }

        return $ids->count();
    }

    /*
    |--------------------------------------------------------------------------
    | RELATIONS
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | ACCESORS
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | MUTATORS
    |--------------------------------------------------------------------------
    */
}
