<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class StorePublicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasSupervisionAccess() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('is_published') && ! is_bool($this->is_published)) {
            $raw = $this->input('is_published');
            // FormData envoie parfois [0, 1] (hidden + checkbox) : garder la dernière valeur.
            if (is_array($raw)) {
                $raw = end($raw);
            }
            $this->merge([
                'is_published' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            ]);
        }

        $this->sanitizeMediasUpload();
    }

    protected function failedValidation(Validator $validator): void
    {
        Log::warning('publication.store.validation_failed', [
            'errors' => $validator->errors()->toArray(),
            'keys' => array_keys($this->all()),
            'title' => $this->input('title'),
            'title_type' => gettype($this->input('title')),
            'type' => $this->input('type'),
            'has_medias' => $this->hasFile('medias'),
            'content_type' => $this->header('Content-Type'),
            'method' => $this->method(),
            'ajax' => $this->ajax(),
            'wants_json' => $this->expectsJson(),
        ]);

        parent::failedValidation($validator);
    }

    protected function sanitizeMediasUpload(): void
    {
        if (! $this->hasFile('medias')) {
            if ($this->exists('medias')) {
                $this->request->remove('medias');
            }

            return;
        }

        $files = array_values(array_filter(
            Arr::wrap($this->file('medias')),
            static fn ($file) => $file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE
        ));

        $this->files->set('medias', $files);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['event', 'promotion'])],
            'description' => ['nullable', 'string'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_published' => ['sometimes', 'boolean'],
            'medias' => ['nullable', 'array', 'max:10'],
            'medias.*' => [
                'file',
                'mimes:jpg,jpeg,png,webp,mp4,mov,pdf',
                'max:51200',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Ajoutez un titre avant de publier.',
            'medias.*.file' => 'Un des fichiers joints est invalide ou incomplet.',
            'medias.*.mimes' => 'Fichiers acceptés : JPG, PNG, WebP, MP4, MOV ou PDF (pas HEIC).',
            'medias.*.max' => 'Chaque fichier ne doit pas dépasser 50 Mo.',
        ];
    }
}

