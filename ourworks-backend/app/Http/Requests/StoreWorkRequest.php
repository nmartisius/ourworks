<?php

namespace App\Http\Requests;

use App\ContentRules;
use App\Models\Tag;
use App\Models\Work;
use App\TagCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Tags are sent as one list of {category, name} pairs, rating and warnings
 * included, e.g. [{"category": "rating", "name": "Teen and Up"}, ...].
 */
class StoreWorkRequest extends FormRequest
{
    /**
     * Collapse whitespace in tag names so equivalent spellings match.
     */
    protected function prepareForValidation(): void
    {
        $tags = $this->input('tags');

        if (is_array($tags)) {
            $this->merge(['tags' => array_map(
                fn (mixed $tag): mixed => is_array($tag) && is_string($tag['name'] ?? null)
                    ? [...$tag, 'name' => Tag::normalizeName($tag['name'])]
                    : $tag,
                $tags,
            )]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The version the author agreed to; an outdated one means they must read the new rules.
            'content_rules_version' => ['required', 'string', Rule::in([ContentRules::VERSION])],
            'pseudonym_id' => ['required', 'integer', Rule::exists('pseudonyms', 'id')->where('user_id', $this->user()->id)],
            'title' => ['required', 'string', 'max:'.Work::TITLE_MAX],
            'summary' => ['nullable', 'string', 'max:'.Work::SUMMARY_MAX],
            'language' => ['sometimes', 'string', 'max:35', 'regex:/^[a-z]{2,3}(-[A-Za-z0-9]{1,8})*$/D'],
            'expected_chapters' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'tags' => ['required', 'list', 'max:'.(Tag::MAX_PER_WORK + 25)],
            'tags.*' => ['array:category,name'],
            'tags.*.category' => ['required', Rule::enum(TagCategory::class)],
            'tags.*.name' => ['required', 'string', 'max:'.Tag::NAME_MAX, 'not_regex:/[,\p{Cc}]/u'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content_rules_version.required' => 'Agree to the content rules before posting.',
            'content_rules_version.in' => 'The content rules have changed. Read and agree to the new version before posting.',
            'pseudonym_id.exists' => 'Choose one of your own pseudonyms.',
            'tags.required' => 'Choose a rating and content warnings.',
            'tags.*.name.not_regex' => 'Tags cannot contain commas.',
        ];
    }

    /**
     * Check the tag list as a whole once each tag is well-formed.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->has('tags')) {
                return;
            }

            foreach ($this->tagListErrors(collect($this->input('tags'))) as $error) {
                $validator->errors()->add('tags', $error);
            }
        }];
    }

    /**
     * @param  Collection<int, array{category: string, name: string}>  $tags
     * @return list<string>
     */
    private function tagListErrors(Collection $tags): array
    {
        $errors = [];
        $namesByCategory = $tags
            ->unique(fn (array $tag): string => $tag['category'].':'.mb_strtolower($tag['name']))
            ->groupBy('category')
            ->map(fn (Collection $group): Collection => $group->pluck('name'));

        foreach (TagCategory::cases() as $category) {
            $names = $namesByCategory->get($category->value, collect());

            if ($names->count() < $category->minPerWork() || $names->count() > ($category->maxPerWork() ?? PHP_INT_MAX)) {
                $errors[] = match ($category) {
                    TagCategory::Rating => 'Choose exactly one rating.',
                    TagCategory::Warning => 'Choose at least one content warning, or "'.Tag::NO_WARNINGS.'".',
                    default => 'Choose the allowed number of '.mb_strtolower($category->label()).'.',
                };
            }

            if ($category->isPreset() && $names->isNotEmpty()) {
                $presets = Tag::query()->where('category', $category)->pluck('name', 'name_normalized');

                foreach ($names as $name) {
                    if (! $presets->has(mb_strtolower($name))) {
                        $errors[] = '"'.$name.'" is not one of the '.mb_strtolower($category->label()).' options.';
                    }
                }
            }
        }

        $warnings = $namesByCategory->get(TagCategory::Warning->value, collect())->map(fn (string $name): string => mb_strtolower($name));

        if ($warnings->count() > 1 && $warnings->contains(mb_strtolower(Tag::NO_WARNINGS))) {
            $errors[] = '"'.Tag::NO_WARNINGS.'" cannot be combined with other warnings.';
        }

        $openTagCount = $namesByCategory
            ->reject(fn (Collection $names, string $category): bool => TagCategory::from($category)->isPreset())
            ->sum(fn (Collection $names): int => $names->count());

        if ($openTagCount > Tag::MAX_PER_WORK) {
            $errors[] = 'A work can have at most '.Tag::MAX_PER_WORK.' tags besides its rating and warnings.';
        }

        return $errors;
    }
}
