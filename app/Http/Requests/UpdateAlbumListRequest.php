<?php

namespace App\Http\Requests;

use App\Rules\ValidAlbumListTitleSlug;
use Illuminate\Container\Container;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAlbumListRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $albumList = $this->route('albumList');

        return $albumList->user_id === $this->user()->id
            && ! $albumList->isLocked();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255', Container::getInstance()->make(ValidAlbumListTitleSlug::class)],
            'description' => ['nullable', 'string', 'max:1000'],
            'force_slug' => ['nullable', 'boolean'],
            'show_scores' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Get custom error messages for validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'A title is required for your list.',
        ];
    }
}
