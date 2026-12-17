<?php

namespace Artwork\Modules\Department\Models;

use Artwork\Core\Database\Models\Model;
use Artwork\Modules\Checklist\Models\Checklist;
use Artwork\Modules\Checklist\Models\ChecklistTemplate;
use Artwork\Modules\Inventory\Models\InventoryTag;
use Artwork\Modules\Invitation\Models\Invitation;
use Artwork\Modules\Permission\Models\Permission;
use Artwork\Modules\Project\Models\Project;
use Artwork\Modules\Room\Models\Room;
use Artwork\Modules\User\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Laravel\Scout\Searchable;

/**
 * @property int $id
 * @property string $name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string $svg_name
 * @property-read \Illuminate\Database\Eloquent\Relations\Pivot|null $pivot Pivot einer belongsToMany-Abfrage
 *                (z. B. department_room mit is_admin/can_request)
 */
class Department extends Model
{
    use HasFactory;
    use Searchable;

    protected $fillable = [
        'name',
        'svg_name'
    ];

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }


    /**
     * Berechtigungs-Gruppe: Rechte, die alle Mitglieder des Teams zusätzlich zu ihren eigenen erben.
     *
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'department_permission');
    }

    /**
     * Räume, die das Team verwaltet (department_room.is_admin) – Mitglieder gelten dort als Raumadmins.
     * @return BelongsToMany<Room, $this>
     */
    public function administeredRooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'department_room')
            ->wherePivot('is_admin', true);
    }

    /**
     * @return BelongsToMany<Invitation, $this>
     */
    public function invitations(): BelongsToMany
    {
        return $this->belongsToMany(Invitation::class);
    }


    /**
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class);
    }


    /**
     * @return BelongsToMany<Checklist, $this>
     */
    public function checklists(): BelongsToMany
    {
        return $this->belongsToMany(Checklist::class);
    }


    /**
     * @return BelongsToMany<ChecklistTemplate, $this>
     */
    //@todo: fix phpcs error - refactor function name to checklistTemplates
    //phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    public function checklist_templates(): BelongsToMany
    {
        return $this->belongsToMany(ChecklistTemplate::class);
    }

    public function scopeNameLike(Builder $builder, string $name): Builder
    {
        return $builder->where('name', 'like', $name . '%');
    }

    /**
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'name' => $this->name,
        ];
    }

    /**
     * @return BelongsToMany<InventoryTag, $this>
     */
    public function inventoryTagsWithEditPermission(): BelongsToMany
    {
        return $this->belongsToMany(
            InventoryTag::class,
            'inventory_tag_department',
            'department_id',
            'inventory_tag_id'
        );
    }
}
