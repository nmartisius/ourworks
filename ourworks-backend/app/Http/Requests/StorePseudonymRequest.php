<?php

namespace App\Http\Requests;

use App\Models\Pseudonym;
use Illuminate\Foundation\Http\FormRequest;

class StorePseudonymRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => Pseudonym::nameRules(owner: $this->user()),
        ];
    }
}
