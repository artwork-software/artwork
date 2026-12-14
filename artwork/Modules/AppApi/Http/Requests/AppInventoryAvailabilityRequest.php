<?php

namespace Artwork\Modules\AppApi\Http\Requests;

/**
 * Availability of one article: the web's usage view allows up to a year (InventoryArticleController::usageData),
 * and one article's issues stay cheap to read over that span — unlike the list endpoints' 62 days.
 */
class AppInventoryAvailabilityRequest extends AppDateRangeRequest
{
    protected const MAX_RANGE_DAYS = 366;
}
