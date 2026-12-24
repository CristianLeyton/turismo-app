<?php

namespace App\Models;

use App\Support\SpecialTimes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hora especial de una parada para un horario en una fecha puntual. Se carga
 * con ScheduleSpecialTimesService y se lee con Schedule::forDate().
 */
class ScheduleSpecialTime extends Model
{
    protected $fillable = [
        'date',
        'schedule_id',
        'location_id',
        'time',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => app(SpecialTimes::class)->flush());
        static::deleted(fn () => app(SpecialTimes::class)->flush());
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
