<?php

namespace App\Services;

use App\Models\SpjProject;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SpjPhoto
{
    public static function imageBlock(mixed $dataUrl): array
    {
        if (! is_string($dataUrl) || strlen($dataUrl) > 4200000
            || ! preg_match('#^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$#D', $dataUrl, $parts)) {
            throw ValidationException::withMessages(['form_data.photos' => 'Gunakan foto JPG/PNG maksimal 3 MB per foto.']);
        }
        $bytes = base64_decode($parts[2], true);
        $image = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $image || strlen($bytes) > 3 * 1024 * 1024 || $image['mime'] !== 'image/'.$parts[1] || $image[0] * $image[1] > 24000000) {
            throw ValidationException::withMessages(['form_data.photos' => 'Berkas foto tidak valid atau resolusinya terlalu besar.']);
        }

        return ['type' => 'image', 'mime' => $image['mime'], 'width' => $image[0], 'height' => $image[1], 'data' => $parts[2]];
    }

    /**
     * Persist any inline base64 photo data_urls onto disk under config('spj.storage_root'),
     * strip data_url from the persisted JSON so SQL payloads remain tiny (< 2 KB),
     * validate existing stored references, and clean up unreferenced slot files.
     */
    public static function persistFormPhotos(SpjProject $project, array $form): array
    {
        if (! array_key_exists('photos', $form) || ! is_array($form['photos'])) {
            return $form;
        }

        $root = rtrim((string) config('spj.storage_root'), '/\\');
        $relativeDir = self::projectPhotoDir($project);
        $absoluteDir = $root.'/'.$relativeDir;
        $keptFiles = [];
        $normalized = [];

        foreach (array_values($form['photos']) as $index => $photo) {
            if (! is_array($photo)) {
                continue;
            }

            $entry = [
                'id' => $photo['id'] ?? ($index + 1),
                'title' => isset($photo['title']) ? trim((string) $photo['title']) : '',
                'desc' => isset($photo['desc']) ? trim((string) $photo['desc']) : (isset($photo['description']) ? trim((string) $photo['description']) : ''),
            ];

            if (! empty($photo['data_url'])) {
                $block = self::imageBlock($photo['data_url']);
                $bytes = (string) base64_decode($block['data'], true);
                $ext = $block['mime'] === 'image/png' ? 'png' : 'jpg';
                $sha = substr(hash('sha256', $bytes), 0, 32);
                $fileName = "photo_{$sha}.{$ext}";
                $relativePath = "{$relativeDir}/{$fileName}";
                $targetPath = "{$absoluteDir}/{$fileName}";

                File::ensureDirectoryExists($absoluteDir);
                if (! is_file($targetPath)) {
                    $tmp = $targetPath.'.'.Str::uuid().'.tmp';
                    try {
                        File::put($tmp, $bytes);
                        File::move($tmp, $targetPath);
                    } finally {
                        if (is_file($tmp)) {
                            File::delete($tmp);
                        }
                    }
                }
                OperationalStorage::syncToRemote($relativePath);

                $entry += [
                    'file_path' => $relativePath,
                    'file_name' => $fileName,
                    'mime' => $block['mime'],
                    'width' => $block['width'],
                    'height' => $block['height'],
                ];
                $keptFiles[$fileName] = true;
            } elseif (! empty($photo['file_path'])) {
                $resolved = self::resolveStoredPath($project, (string) $photo['file_path']);
                if (! $resolved) {
                    throw ValidationException::withMessages(['form_data.photos' => 'Referensi berkas foto dokumentasi tidak ditemukan. Unggah ulang foto.']);
                }
                $info = @getimagesize($resolved['absolute']);
                if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png'], true)) {
                    throw ValidationException::withMessages(['form_data.photos' => 'Berkas foto dokumentasi rusak. Unggah ulang foto.']);
                }
                $entry += [
                    'file_path' => $resolved['relative'],
                    'file_name' => $resolved['file_name'],
                    'mime' => $info['mime'],
                    'width' => $info[0],
                    'height' => $info[1],
                ];
                $keptFiles[$resolved['file_name']] = true;
            }

            $normalized[] = $entry;
        }

        if (is_dir($absoluteDir)) {
            $rootReal = realpath($root);
            foreach (File::files($absoluteDir) as $existing) {
                $base = $existing->getFilename();
                $real = realpath($existing->getPathname());
                if (! isset($keptFiles[$base])
                    && preg_match('/^photo_[a-f0-9]{32}\.(jpg|png)$/', $base)
                    && $rootReal && $real
                    && str_starts_with($real, $rootReal.DIRECTORY_SEPARATOR)) {
                    OperationalStorage::deleteEverywhere("{$relativeDir}/{$base}");
                }
            }
        }

        $form['photos'] = $normalized;

        return $form;
    }

    public static function entryBlock(?SpjProject $project, array $photo): ?array
    {
        if (! empty($photo['data_url'])) {
            return self::imageBlock($photo['data_url']);
        }
        if ($project && ! empty($photo['file_path'])) {
            $resolved = self::resolveStoredPath($project, (string) $photo['file_path']);
            if (! $resolved) {
                throw ValidationException::withMessages(['form_data.photos' => 'Berkas foto dokumentasi belum tersedia. Unggah ulang foto.']);
            }
            $bytes = (string) file_get_contents($resolved['absolute']);
            $info = @getimagesizefromstring($bytes);
            if (! $info || ! in_array($info['mime'], ['image/jpeg', 'image/png'], true)) {
                throw ValidationException::withMessages(['form_data.photos' => 'Berkas foto dokumentasi tidak valid.']);
            }

            return [
                'type' => 'image',
                'mime' => $info['mime'],
                'width' => $info[0],
                'height' => $info[1],
                'data' => base64_encode($bytes),
            ];
        }

        return null;
    }

    /**
     * @return array{relative: string, absolute: string, file_name: string}|null
     */
    public static function resolveStoredPath(SpjProject $project, string $pathOrFile): ?array
    {
        $clean = str_replace('\\', '/', trim($pathOrFile));
        $dir = self::projectPhotoDir($project);
        $fileName = str_contains($clean, '/') ? basename($clean) : $clean;
        if (! preg_match('/^photo_[a-f0-9]{32}\.(jpg|png)$/', $fileName)) {
            return null;
        }
        $expectedRelative = "{$dir}/{$fileName}";
        if (str_contains($clean, '/') && $clean !== $expectedRelative) {
            return null;
        }

        $root = rtrim((string) config('spj.storage_root'), '/\\');
        OperationalStorage::ensureLocal($expectedRelative);
        $rootReal = realpath($root);
        $candidate = $root.'/'.$expectedRelative;
        $real = is_file($candidate) ? realpath($candidate) : false;
        if (! $rootReal || ! $real || ! str_starts_with($real, $rootReal.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return [
            'relative' => $expectedRelative,
            'absolute' => $real,
            'file_name' => $fileName,
        ];
    }

    private static function projectPhotoDir(SpjProject $project): string
    {
        return 'generated_docs/spj/'.Str::slug($project->project_id).'/photos';
    }
}
