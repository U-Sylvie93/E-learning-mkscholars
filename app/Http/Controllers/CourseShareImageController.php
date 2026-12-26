<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CourseShareImageController
{
    public function __invoke(string $slug): Response|RedirectResponse
    {
        $course = rescue(fn (): ?Course => Schema::hasTable('courses')
            ? Course::query()->with('academy')->where('slug', $slug)->where('status', Course::STATUS_PUBLISHED)->first()
            : null, report: false);
        $placeholder = $course ? null : collect(config('mkscholars.courses'))->firstWhere('slug', $slug);

        abort_unless($course || $placeholder, 404);

        $fallback = Course::fallbackImageForAcademy($course?->academy?->name ?? ($placeholder['academy'] ?? null));
        $coverUrl = $course?->coverImageUrl() ?? ($placeholder['image'] ?? null) ?? $fallback;

        if (! function_exists('imagejpeg')) {
            return redirect($coverUrl);
        }

        $paths = array_unique(array_filter([$this->localImagePath($coverUrl), $this->localImagePath($fallback)]));
        foreach ($paths as $path) {
            $key = 'course-share-image:'.hash('sha256', $path.'|'.filemtime($path).'|'.filesize($path));
            $jpeg = Cache::remember($key, now()->addDays(7), fn (): ?string => $this->renderJpeg($path));
            if ($jpeg !== null) {
                return response($jpeg, 200, [
                    'Content-Type' => 'image/jpeg',
                    'Cache-Control' => 'public, max-age=86400',
                ]);
            }
        }

        return redirect($fallback);
    }

    private function localImagePath(string $url): ?string
    {
        $path = ltrim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/');
        if (str_starts_with($path, 'storage/')) {
            $root = Storage::disk('public')->path('');
            $relative = substr($path, strlen('storage/'));
        } elseif (str_starts_with($path, 'images/')) {
            $root = public_path('images');
            $relative = substr($path, strlen('images/'));
        } else {
            return null;
        }

        $base = realpath($root);
        $file = realpath($root.DIRECTORY_SEPARATOR.$relative);

        return $base && $file && str_starts_with($file, $base.DIRECTORY_SEPARATOR) && is_file($file) ? $file : null;
    }

    private function renderJpeg(string $path): ?string
    {
        $size = @getimagesize($path);
        if (! $size || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 20_000_000 || filesize($path) > 10_000_000) {
            return null;
        }

        $contents = @file_get_contents($path);
        $source = $contents === false ? false : @imagecreatefromstring($contents);
        if (! $source) {
            return null;
        }

        $canvas = imagecreatetruecolor(1200, 630);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 243, 248, 251));
        $scale = min(1200 / $size[0], 630 / $size[1]);
        $width = max(1, (int) round($size[0] * $scale));
        $height = max(1, (int) round($size[1] * $scale));
        imagecopyresampled($canvas, $source, intdiv(1200 - $width, 2), intdiv(630 - $height, 2), 0, 0, $width, $height, $size[0], $size[1]);

        foreach ([78, 65, 50, 35] as $quality) {
            ob_start();
            imagejpeg($canvas, null, $quality);
            $jpeg = ob_get_clean();

            if ($jpeg && strlen($jpeg) <= 300 * 1024) {
                return $jpeg;
            }
        }

        return null;
    }
}
