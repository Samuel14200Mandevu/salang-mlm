<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductImageStorage
{
    public const DIRECTORY = 'products';

    public function store(UploadedFile $file, string $nameHint = 'product'): string
    {
        $extension = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg'));
        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }

        $filename = time().'_'.Str::slug(Str::limit($nameHint, 40, '')).'_'.Str::lower(Str::random(6)).'.'.$extension;
        $path = $file->storeAs(self::DIRECTORY, $filename, 'public');

        return basename((string) $path);
    }

    public function delete(?string $filename): void
    {
        if (! $filename) {
            return;
        }

        $path = $this->relativePath($filename);
        $disk = Storage::disk('public');

        if ($disk->exists($path)) {
            $disk->delete($path);
        }
    }

    public function replace(Product $product, UploadedFile $file): string
    {
        $this->delete($product->image);

        return $this->store($file, (string) ($product->name ?: 'product'));
    }

    public function relativePath(string $filename): string
    {
        if (str_starts_with($filename, self::DIRECTORY.'/')) {
            return $filename;
        }

        return self::DIRECTORY.'/'.ltrim($filename, '/');
    }

    public function url(?string $filename): ?string
    {
        if (! $filename) {
            return null;
        }

        if (str_starts_with($filename, 'http://') || str_starts_with($filename, 'https://')) {
            return $filename;
        }

        return Storage::disk('public')->url($this->relativePath($filename));
    }
}
