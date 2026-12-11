<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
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

        $type = $this->input('type');
        if (! in_array($type, ['event', 'promotion'], true)) {
            $type = 'event';
        }

        $this->merge([
            'title' => $this->resolveTitle(),
            'type' => $type,
        ]);

        $this->sanitizeMediasUpload();
    }

    protected function resolveTitle(): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $this->input('title', ''))) ?? '');
        if ($title !== '') {
            return Str::limit($title, 255, '');
        }

        $description = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $this->input('description', ''))) ?? '');
        if ($description !== '') {
            return Str::limit($description, 80, '…');
        }

        if ($this->hasFile('medias')) {
            return 'Publication média';
        }

        return 'Publication';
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
                'max:20480',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $description = trim((string) $this->input('description', ''));
            if ($description === '' && ! $this->hasFile('medias')) {
                $validator->errors()->add(
                    'description',
                    'Écrivez un texte ou ajoutez une photo, une vidéo ou un PDF.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'medias.*.file' => 'Un des fichiers joints est invalide ou incomplet.',
            'medias.*.mimes' => 'Fichiers acceptés : JPG, PNG, WebP, MP4, MOV ou PDF. Sur iPhone, les HEIC sont convertis automatiquement ; sinon choisissez JPG.',
            'medias.*.max' => 'Chaque fichier ne doit pas dépasser 20 Mo (évite le délai Cloudflare).',
        ];
    }
}

