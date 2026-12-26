<?php

namespace DRP\Maint;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class Branding
{
    public static function display(array $settings): array
    {
        return [
            'companyName' => $settings['company_name'] ?? '',
            'companyLogo' => $settings['company_logo'] ?? null,
        ];
    }

    public static function logo(UploadedFile $file): string
    {
        // Re-encode just the visible image, without metadata or the original file name.
        $source = function_exists('imagecreatefromstring') ? @imagecreatefromstring($file->get()) : false;
        if (! $source) {
            throw ValidationException::withMessages(['logo' => __('Cannot read the logo. Check the image and PHP GD support.')]);
        }

        $scale = min(1, 480 / imagesx($source), 160 / imagesy($source));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        ob_start();
        try {
            imagepng($target);

            return 'data:image/png;base64,' . base64_encode(ob_get_contents());
        } finally {
            ob_end_clean();
        }
    }
}
