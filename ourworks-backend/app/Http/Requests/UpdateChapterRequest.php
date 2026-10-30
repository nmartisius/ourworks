<?php

namespace App\Http\Requests;

/**
 * Every field is optional; only those sent are changed.
 */
class UpdateChapterRequest extends StoreChapterRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['body'] = ['sometimes', ...array_filter($rules['body'], fn (mixed $rule): bool => $rule !== 'required')];

        return $rules;
    }
}
