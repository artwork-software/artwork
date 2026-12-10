<?php

namespace Artwork\Modules\AppApi\Enums;

use Artwork\Modules\Project\Enum\ProjectTabComponentEnum;

/**
 * How the app renders a column of core's project list (project_management_builders). Columns
 * without a cell in the web list (title, actions, components the builder offers but never fills)
 * have no kind and stay out of the app.
 */
enum ProjectListColumnKind: string
{
    case State = 'state';
    case Names = 'names';
    case People = 'people';
    case Text = 'text';
    case Link = 'link';
    case Date = 'date';
    case Period = 'period';
    case Checkbox = 'checkbox';
    case Budget = 'budget';
    case KeyFigures = 'key_figures';

    public static function forType(ProjectTabComponentEnum $type): ?self
    {
        return match ($type) {
            ProjectTabComponentEnum::PROJECT_STATUS => self::State,
            ProjectTabComponentEnum::PROJECT_TEAM,
            ProjectTabComponentEnum::SHIFT_CONTACT_PERSONS => self::People,
            ProjectTabComponentEnum::PROJECT_GROUP,
            ProjectTabComponentEnum::PROJECT_ATTRIBUTES,
            ProjectTabComponentEnum::RELEVANT_DATES_FOR_SHIFT_PLANNING,
            ProjectTabComponentEnum::CRM_CONTACT_LIST,
            ProjectTabComponentEnum::DROPDOWN,
            ProjectTabComponentEnum::CHECKBOX_LIST => self::Names,
            ProjectTabComponentEnum::ARTIST_NAME_DISPLAY,
            ProjectTabComponentEnum::GENERAL_SHIFT_INFORMATION,
            ProjectTabComponentEnum::TEXT_FIELD,
            ProjectTabComponentEnum::TEXT_AREA => self::Text,
            ProjectTabComponentEnum::LINK => self::Link,
            ProjectTabComponentEnum::PROJECT_BUDGET_DEADLINE => self::Date,
            ProjectTabComponentEnum::PROJECT_PERIOD => self::Period,
            ProjectTabComponentEnum::CHECKBOX => self::Checkbox,
            ProjectTabComponentEnum::BUDGET_INFORMATIONS => self::Budget,
            ProjectTabComponentEnum::BI_KEY_FIGURES => self::KeyFigures,
            default => null,
        };
    }
}
