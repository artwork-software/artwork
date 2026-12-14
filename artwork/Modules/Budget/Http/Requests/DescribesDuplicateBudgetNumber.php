<?php

namespace Artwork\Modules\Budget\Http\Requests;

use Illuminate\Database\Eloquent\Model;

/**
 * Klare Meldung, wenn eine Konto- oder Kostenträgernummer schon vergeben ist: nennt die Nummer und den
 * Eintrag, der sie trägt, statt nur „bereits vergeben“.
 */
trait DescribesDuplicateBudgetNumber
{
    /**
     * @param class-string<Model> $modelClass
     */
    protected function duplicateNumberMessage(string $modelClass, string $column, string $message): string
    {
        $number = (string) $this->input($column);
        $existing = $modelClass::query()->where($column, $number)->value('title');

        return __($message, ['number' => $number, 'title' => (string) ($existing ?? '')]);
    }
}
