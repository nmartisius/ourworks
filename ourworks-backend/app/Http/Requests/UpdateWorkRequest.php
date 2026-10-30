<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Every field is optional; only those sent are changed. Sending "tags"
 * replaces the whole tag list, so it must still include the rating and warnings.
 */
class UpdateWorkRequest extends StoreWorkRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('work'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['content_rules_version']); // Agreed to when the work was posted.

        foreach (['pseudonym_id', 'title', 'tags'] as $field) {
            $rules[$field] = ['sometimes', ...array_filter($rules[$field], fn (mixed $rule): bool => $rule !== 'required')];
        }

        return [
            ...$rules,
            'published' => ['sometimes', 'boolean'],
        ];
    }
}
