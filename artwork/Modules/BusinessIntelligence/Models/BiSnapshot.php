<?php

namespace Artwork\Modules\BusinessIntelligence\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\User\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiSnapshot extends Model
{
    use HasFactory;

    protected $table = 'bi_snapshots';

    protected $fillable = [
        'project_id',
        'scope',
        'name',
        'snapshot_date',
        'data',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'snapshot_date' => 'date',
        ];
    }

    /**
     * Personen-Felder, die ein Snapshot zu einem Zeitaufwand speichert und ausliefert.
     */
    private const TIME_EFFORT_USER_FIELDS = ['id', 'first_name', 'last_name'];

    /**
     * Zeitaufwände tragen nur die Kennung und den Namen der Person: der komplette User enthielt je nach
     * erstellender Person private E-Mail-Adressen und Telefonnummern, die alle Projekt-Lesenden sahen.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function withoutPrivateUserData(array $data): array
    {
        if (!is_array($data['time_efforts'] ?? null)) {
            return $data;
        }

        $data['time_efforts'] = array_map(static function (mixed $timeEffort): mixed {
            if (!is_array($timeEffort) || !is_array($timeEffort['user'] ?? null)) {
                return $timeEffort;
            }

            $timeEffort['user'] = array_intersect_key(
                $timeEffort['user'],
                array_flip(self::TIME_EFFORT_USER_FIELDS)
            );

            return $timeEffort;
        }, $data['time_efforts']);

        return $data;
    }

    /**
     * Ältere Snapshots haben den kompletten User gespeichert: beim Ausliefern immer kürzen.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $array = parent::toArray();
        if (is_array($array['data'] ?? null)) {
            $array['data'] = self::withoutPrivateUserData($array['data']);
        }

        return $array;
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id', 'id', 'projects');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id', 'users');
    }
}
