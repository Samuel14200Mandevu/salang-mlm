<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;

class ProductImageStorage
{
    public const DIRECTORY = 'products';

    public function store(UploadedFile $file, string $nameHint = 'product'): string
    {
        if ($this->looksLikeHeic($file) && ! $this->canDecodeWithGd($file)) {
            throw new \InvalidArgumentException(
                'Photo HEIC non supportée sur le serveur. Sur iPhone : Réglages → Appareil photo → Formats → « Le plus compatible », ou convertissez en JPG avant l’envoi.'
            );
        }

        $filename = time().'_'.Str::slug(Str::limit($nameHint, 40, '')).'_'.Str::lower(Str::random(6)).'.jpg';
        $encoded = $this->encodeToJpeg($file);

        if ($encoded !== null) {
            Storage::disk('public')->put(self::DIRECTORY.'/'.$filename, $encoded);

            return $filename;
        }

        // Fallback : stocker le fichier tel quel (déjà JPG/PNG/WEBP côté client)
        $extension = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg'));
        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }
        if (in_array($extension, ['heic', 'heif'], true)) {
            throw new \InvalidArgumentException(
                'Impossible d’enregistrer cette photo HEIC. Choisissez un JPG ou PNG.'
            );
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

    private function encodeToJpeg(UploadedFile $file): ?string
    {
        try {
            $manager = new ImageManager(new Driver);
            $image = $manager->decode($file->getRealPath());
            $image->scaleDown(width: 1600, height: 1600);

            return (string) $image->encode(new JpegEncoder(quality: 86));
        } catch (\Throwable $e) {
            Log::warning('ProductImageStorage encode failed', [
                'error' => $e->getMessage(),
                'name' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
            ]);

            return null;
        }
    }

    private function canDecodeWithGd(UploadedFile $file): bool
    {
        return $this->encodeToJpeg($file) !== null;
    }

    private function looksLikeHeic(UploadedFile $file): bool
    {
        $name = strtolower((string) $file->getClientOriginalName());
        $mime = strtolower((string) ($file->getMimeType() ?: ''));

        if (str_contains($mime, 'heic') || str_contains($mime, 'heif')) {
            return true;
        }

        if (preg_match('/\.(heic|heif)$/', $name)) {
            return true;
        }

        $path = $file->getRealPath();
        if (! $path || ! is_readable($path)) {
            return false;
        }

        $handle = fopen($path, 'rb');
        if (! $handle) {
            return false;
        }

        $header = fread($handle, 16) ?: '';
        fclose($handle);

        if (strlen($header) < 12) {
            return false;
        }

        // ISO BMFF : ....ftypXXXX
        if (substr($header, 4, 4) !== 'ftyp') {
            return false;
        }

        $brand = strtolower(substr($header, 8, 4));

        return in_array($brand, ['heic', 'heif', 'mif1', 'msf1', 'heix', 'hevc'], true);
    }
}
