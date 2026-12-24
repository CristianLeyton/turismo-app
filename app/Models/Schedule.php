<?php

namespace App\Models;

use App\Support\SpecialTimes;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Schedule extends Model
{
    use SoftDeletes;

    /**
     * Horario habitual del que salió esta copia por fecha (ver forDate()).
     */
    private ?Schedule $habitual = null;

    /**
     * Horas especiales de la fecha de esta copia.
     *
     * @var array<int, string> localidad => H:i:s
     */
    private array $specialTimes = [];

    protected $fillable = [
        'route_id',
        'departure_time',
        'arrival_time',
        'name',
        'is_active',
    ];

    protected $casts = [
        'departure_time' => 'datetime:H:i',
        'arrival_time' => 'datetime:H:i',
        'is_active' => 'boolean',
    ];

    /**
     * El horario tal como rige en una fecha. Si ese día tiene horas especiales
     * devuelve una copia que las aplica (también en la salida y la llegada
     * generales); si no, el horario habitual.
     *
     * La copia no queda con cambios pendientes: guardarla no escribe las horas
     * especiales sobre las habituales.
     */
    public function forDate(CarbonInterface|string|null $date): self
    {
        $habitual = $this->habitual ?? $this;

        if (blank($date) || ! $habitual->exists) {
            return $habitual;
        }

        $specialTimes = app(SpecialTimes::class);
        $times = $specialTimes->for((int) $habitual->getKey(), $date);

        if ($times === []) {
            return $habitual;
        }

        $dated = clone $habitual;
        $dated->habitual = $habitual;
        $dated->specialTimes = $times;

        $ends = $specialTimes->endLocations($habitual);

        foreach (['departure_time' => $ends['first'], 'arrival_time' => $ends['last']] as $attribute => $locationId) {
            if ($locationId !== null && isset($times[$locationId])) {
                $dated->attributes[$attribute] = $times[$locationId];
                $dated->syncOriginalAttribute($attribute);
            }
        }

        return $dated;
    }

    /**
     * Hora especial de una parada, o null si rige la habitual. Solo la tienen
     * los horarios obtenidos con forDate().
     */
    public function specialTimeFor(?int $locationId): ?Carbon
    {
        $time = $this->specialTimes[$locationId] ?? null;

        return $time === null ? null : Carbon::parse($time);
    }

    /**
     * Salida habitual: desde ella se calculan las paradas sin hora especial.
     */
    public function habitualDepartureTime(): ?Carbon
    {
        return ($this->habitual ?? $this)->departure_time;
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    /**
     * Horarios disponibles para nuevas ventas (horario y ruta activos).
     */
    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereHas('route', fn (Builder $q) => $q->where('is_active', true));
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    /**
     * Formato de hora para mostrar
     */
    public function getFormattedDepartureTimeAttribute(): string
    {
        return $this->departure_time->format('H:i');
    }

    public function getFormattedArrivalTimeAttribute(): string
    {
        return $this->arrival_time ? $this->arrival_time->format('H:i') : '-';
    }

    /**
     * Nombre completo del horario (ej: "08:00 - 12:00" o "Mañana (08:00)")
     */
    public function getDisplayNameAttribute(): string
    {
        if ($this->name) {
            return "{$this->name} ({$this->formatted_departure_time} - {$this->formatted_arrival_time})";
        }

        return "{$this->formatted_departure_time} - {$this->formatted_arrival_time}";
    }
}
