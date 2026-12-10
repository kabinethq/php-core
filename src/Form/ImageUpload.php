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

    /** @var array{?int, ?int, int|float|null} the largest width and height, in pixels, and width / height */
    private array $dimensions = [null, null, null];

    public static function make(string $key): static
    {
        return parent::make($key)->accept(['.png', '.jpg', '.jpeg', '.gif', '.webp']);
    }

    /**
     * The image's size, checked on upload: at most `maxWidth` × `maxHeight` pixels, and `ratio` its width
     * over its height (`1`: a square, `16 / 9`). Null: any.
     */
    public function dimensions(?int $maxWidth = null, ?int $maxHeight = null, int|float|null $ratio = null): static
    {
        $this->dimensions = [$maxWidth, $maxHeight, $ratio];

        return $this;
    }

    public function refusal(?UploadedFile $file): ?string
    {
        $refusal = parent::refusal($file);
        if ($refusal === null && self::type((string) file_get_contents($file->path, length: 12)) === null) {
            return Backend::translator()->translate('The file must be an image.');
        }

        return $refusal ?? $this->sizeRefusal($file->path);
    }

    /** Why the image at `path` is not the size `dimensions` asks for; null when it is. */
    private function sizeRefusal(string $path): ?string
    {
        [$maxWidth, $maxHeight, $ratio] = $this->dimensions;
        if ($maxWidth === null && $maxHeight === null && $ratio === null) {
            return null;
        }
        $t = Backend::translator();
        [$width, $height] = getimagesize($path) ?: [0, 0];
        if ($width === 0 || $height === 0) {
            return $t->translate('The file must be an image.');
        }
        if ($maxWidth !== null && $width > $maxWidth) {
            return $t->translate('The image must be at most :max pixels wide.', ['max' => $maxWidth]);
        }
        if ($maxHeight !== null && $height > $maxHeight) {
            return $t->translate('The image must be at most :max pixels high.', ['max' => $maxHeight]);
        }
        // A pixel off either way still fits: 201 × 200 is square.
        if ($ratio !== null && abs($width - $height * $ratio) > 1 && abs($height - $width / $ratio) > 1) {
            return $t->translate('The image must have a width to height ratio of :ratio.', ['ratio' => round($ratio, 2)]);
        }

        return null;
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
