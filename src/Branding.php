<?php

namespace DRP\Maint;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Branding handles the visual branding settings for the application.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class Branding {
    public const COLORS = [
        'background' => '#f4f7fa',
        'card' => '#ffffff',
        'text' => '#172f43',
        'secondary' => '#495f73',
        'accent' => '#117a76',
        'company' => '#0b6965',
        'border' => '#d6e1e8',
        'link' => '#096764',
        'timeline' => '#137b77',
    ];

    public const COLOR_PATTERN = '/^#[a-fA-F0-9]{6}$/D';

    /**
     * Get the color palette, merging saved values with defaults.
     *
     * @param mixed $saved The saved color settings.
     * @return array
     *
     * @since 0.0.1
     */
    public static function palette(mixed $saved): array {
        $colors = self::COLORS;
        foreach ($colors as $key => $default) {
            $value = $saved[$key] ?? null;
            if (is_string($value) && preg_match(self::COLOR_PATTERN, $value)) {
                $colors[$key] = $value;
            }
        }

        return $colors;
    }

    /**
     * Get the display settings for branding.
     *
     * @param array $settings The settings array.
     * @return array
     *
     * @since 0.0.1
     */
    public static function display(array $settings): array {
        return [
            'colors' => self::palette($settings['public_colors'] ?? []),
            'companyName' => $settings['company_name'] ?? '',
            'companyLogo' => $settings['company_logo'] ?? null,
        ];
    }

    /**
     * Process and return the logo as a base64-encoded PNG.
     *
     * @param UploadedFile $file The uploaded logo file.
     * @return string
     *
     * @since 0.0.1
     */
    public static function logo(UploadedFile $file): string {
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
