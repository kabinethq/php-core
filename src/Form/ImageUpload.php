<?php

namespace Kabinet\Form;

use Kabinet\Backend;
use Kabinet\Http\Response;
use Kabinet\Http\UploadedFile;
use Kabinet\Ports\Files;

/**
 * A FileUpload for an image: PNG, JPEG, GIF or WebP, told by its bytes, not by what the client says.
 * Served inline, as the type its bytes are.
 */
class ImageUpload extends FileUpload
{
    /** Signatures, as a regex on the first bytes, by type. */
    private const TYPES = [
        'image/png' => '/^\x89PNG\r\n\x1A\n/',
        'image/jpeg' => '/^\xFF\xD8\xFF/',
        'image/gif' => '/^GIF8[79]a/',
        'image/webp' => '/^RIFF.{4}WEBP/s',
    ];

    public static function make(string $key): static
    {
        return parent::make($key)->accept(['.png', '.jpg', '.jpeg', '.gif', '.webp']);
    }

    public function refusal(?UploadedFile $file): ?string
    {
        $refusal = parent::refusal($file);
        if ($refusal === null && self::type((string) file_get_contents($file->path, length: 12)) === null) {
            return Backend::translator()->translate('The file must be an image.');
        }

        return $refusal;
    }

    public function headers(string $path, Files $files): array
    {
        return [
            'Content-Type' => self::type($files->head($path, 12)) ?? 'application/octet-stream',
            'Content-Disposition' => Response::disposition('inline', basename($path)),
        ];
    }

    /** The image type `head`, a file's first bytes, is, or null for anything else. */
    private static function type(string $head): ?string
    {
        foreach (self::TYPES as $type => $signature) {
            if (preg_match($signature, $head) === 1) {
                return $type;
            }
        }

        return null;
    }
}
