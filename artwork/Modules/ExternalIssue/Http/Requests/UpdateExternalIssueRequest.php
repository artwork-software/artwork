<?php

namespace Artwork\Modules\ExternalIssue\Http\Requests;

use Artwork\Core\FileHandling\Upload\SafeUploadFile;
use Artwork\Modules\ExternalIssue\Models\ExternalIssue;
use Illuminate\Foundation\Http\FormRequest;

class UpdateExternalIssueRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $issue = $this->route('externalIssue');

        if (!$issue instanceof ExternalIssue || !($this->user()?->can('update', $issue) ?? false)) {
            return false;
        }

        // Projektwechsel nur, wenn im Zielprojekt angelegt werden dürfte.
        $newProjectId = $this->integer('project_id') ?: null;

        if ($newProjectId !== null && $newProjectId !== (int) $issue->project_id) {
            return $this->user()->can('create', [ExternalIssue::class, $newProjectId]);
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // ein Verleih hat keinen Materialwert
            'material_value' => [
                \Illuminate\Validation\Rule::requiredIf(fn (): bool => !$this->boolean('is_rental')),
                'nullable',
                'numeric',
                'min:0',
            ],
            'name' => 'required|string|max:255',
            // zählt zum Verleih (Kasse des Fundus); nur mit eingeschaltetem Verleih-Arbeitsplatz gesetzt
            'is_rental' => 'nullable|boolean',
            'issued_by_id' => 'nullable|exists:users,id',
            'received_by_id' => 'nullable|exists:users,id',
            'project_id' => 'nullable|exists:projects,id',
            'issue_date' => 'required|date',
            'return_date' => 'required|date|after_or_equal:issue_date',
            'return_remarks' => 'nullable|string',
            'external_name' => 'required|string|max:255',
            'external_address' => 'nullable|string|max:255',
            'external_email' => 'nullable|email|max:255',
            'external_phone' => 'nullable|string|max:50',
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt,zip', 'max:20480', new SafeUploadFile()],
            'special_items' => 'nullable|array',
            'special_items.*.name' => 'required|string|max:255',
            'special_items.*.quantity' => 'required|integer|min:1',
            'special_items.*.description' => 'nullable|string',
            'special_items.*.inventory_category_id' => 'nullable|exists:inventory_categories,id',
            'special_items.*.inventory_sub_category_id' => 'nullable|exists:inventory_sub_categories,id',
            'articles' => 'nullable|array',
            'articles.*.id' => [
                'required',
                // Doppelte Einträge überschrieben sich beim Speichern (letzter gewinnt, Mengen gingen verloren)
                'distinct',
                // Bereits verknüpfte Artikel dürfen inzwischen im Papierkorb liegen (bleiben Teil der Ausgabe)
                \Illuminate\Validation\Rule::exists('inventory_articles', 'id')
                    ->where(fn ($query) => $query->whereNull('deleted_at')
                        ->orWhereIn('id', $this->attachedArticleIds())),
            ],
            'articles.*.quantity' => 'required|integer|min:1',
            // Verleihpreise (nur wirksam, wenn die Preisermittlung eingeschaltet ist)
            'price_mode' => ['nullable', \Illuminate\Validation\Rule::in(['per_day', 'flat'])],
            'discount' => ['nullable', 'array'],
            'discount.name' => ['nullable', 'string', 'max:255'],
            'discount.type' => ['required_with:discount.value', \Illuminate\Validation\Rule::in(['amount', 'percent'])],
            'discount.value' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'articles.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            // Einzelstücke der Position (beim Scannen festgehalten)
            'articles.*.detailed_article_ids' => ['nullable', 'array', 'max:500'],
            'articles.*.detailed_article_ids.*' => ['integer'],
            // freie Positionen mit Betrag (Reinigung, Verspätung, Schaden)
            'charges' => ['nullable', 'array', 'max:30'],
            'charges.*.name' => ['required', 'string', 'max:255'],
            'charges.*.amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'charges_present' => ['nullable', 'boolean'],
            'crm_contact_id' => ['nullable', 'integer', 'exists:crm_contacts,id'],
            'create_crm_contact' => ['nullable', 'boolean'],
            'articles.*.discount' => ['nullable', 'array'],
            'articles.*.discount.name' => ['nullable', 'string', 'max:255'],
            'articles.*.discount.type' => [
                'required_with:articles.*.discount.value',
                \Illuminate\Validation\Rule::in(['amount', 'percent']),
            ],
            'articles.*.discount.value' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'special_items_done' => 'boolean',
        ];
    }

    /**
     * @return array<int, int>
     */
    private function attachedArticleIds(): array
    {
        $issue = $this->route('externalIssue');
        if ($issue === null) {
            return [];
        }

        return $issue->articles()->pluck('inventory_articles.id')->map(fn ($id): int => (int) $id)->all();
    }
}
