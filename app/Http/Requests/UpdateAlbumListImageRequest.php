<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAlbumListImageRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->route('albumList')->user_id === $this->user()->id;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048', 'dimensions:ratio=1'],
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
            'image.required' => 'Choose an image to upload.',
            'image.uploaded' => 'The list image can be at most 2 MB.',
            'image.image' => 'The list image must be a JPG, PNG, WebP or GIF.',
            'image.mimes' => 'The list image must be a JPG, PNG, WebP or GIF.',
            'image.max' => 'The list image can be at most 2 MB.',
            'image.dimensions' => 'The list image must be square.',
        ];
    }
}
