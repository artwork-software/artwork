<?php

namespace Artwork\Modules\Checklist\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Modules\Department\Models\Department;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Project\Models\ProjectTab;
use Artwork\Modules\Project\Models\Traits\BelongsToProject;
use Artwork\Modules\Task\Models\Task;
use Artwork\Modules\User\Models\Traits\BelongsToUser;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property int $project_id
 * @property int $user_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @property Collection|Task[] $tasks
 * @property-read Project $project
 * @property-read User $user
 * @property Collection|Department[]|array $departments
 */
class Checklist extends Model
{
    use BelongsToProject;
    use BelongsToUser;
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'project_id',
        'user_id',
        'tab_id',
        'private',
    ];

    protected $casts = [
        'private' => 'boolean',
    ];

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id', 'users');
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id', 'id', 'projects');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'checklist_user',
            'checklist_id',
            'user_id'
        )->without([
            'calendar_settings', 'calendarAbo', 'shiftCalendarAbo'
        ]);
    }

    public function hasProject(): bool
    {
        // project_id kann gesetzt sein, während das Projekt bereits soft-deleted ist
        // (Relation dann null) – beide Bedingungen prüfen, sonst Null-Deref auf $this->project.
        return $this->project_id !== null && $this->project !== null;
    }

    /**
     * Den Projektverlauf liest jede Person mit Projekt-Sichtrecht. Private Listen und Listen aus Tabs,
     * die nicht für alle sichtbar sind (oder deren Tab es nicht mehr gibt), schreiben deshalb keine
     * Einträge hinein: Namen von Liste und Aufgaben blieben dort sonst für alle lesbar.
     */
    public function belongsInProjectHistory(): bool
    {
        if (!$this->hasProject() || $this->private) {
            return false;
        }

        return $this->tab_id === null || ProjectTab::query()
            ->without(['components', 'sidebarTabs'])
            ->whereKey($this->tab_id)
            ->where('visible_for_all', true)
            ->exists();
    }
}
