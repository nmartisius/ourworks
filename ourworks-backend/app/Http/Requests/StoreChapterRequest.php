<?php

namespace App\Http\Requests;

use App\Models\Chapter;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreChapterRequest extends FormRequest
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
        return [
            'title' => ['nullable', 'string', 'max:'.Chapter::TITLE_MAX],
            'notes' => ['nullable', 'string', 'max:'.Chapter::NOTES_MAX],
            'body' => ['required', 'string', 'max:'.Chapter::BODY_MAX],
            'end_notes' => ['nullable', 'string', 'max:'.Chapter::NOTES_MAX],
            'published' => ['sometimes', 'boolean'],
        ];
    }
}
