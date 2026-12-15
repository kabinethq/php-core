<?php

namespace Kabinet\Form;

use Kabinet\Backend;
use Kabinet\Http\Response;
use Kabinet\Http\UploadedFile;
use Kabinet\Ports\Files;

/**
 * A FileUpload for an image: PNG, JPEG, GIF, WebP or AVIF, told by its bytes, not by what the client says.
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
        'image/avif' => '/^.{4}ftypavi[fs]/s',
    ];

    /** The type the bytes of a file with an accepted extension are. */
    private const EXTENSIONS = [
        '.png' => 'image/png',
        '.jpg' => 'image/jpeg',
        '.jpeg' => 'image/jpeg',
        '.jfif' => 'image/jpeg',
        '.gif' => 'image/gif',
        '.webp' => 'image/webp',
        '.avif' => 'image/avif',
    ];

    /** @var array{?int, ?int, int|float|null, ?int, ?int} the largest width and height, in pixels, width / height, and the exact width and height */
    private array $dimensions = [null, null, null, null, null, null, null];

    public static function make(string $key): static
    {
        return parent::make($key)->accept(['.png', '.jpg', '.jpeg', '.gif', '.webp', '.avif']);
    }

    /**
     * The image's size, checked on upload: at least `minWidth` × `minHeight` and at most `maxWidth` × `maxHeight`
     * pixels, and `ratio` its width over its height (`1`: a square, `16 / 9`), or exactly `width` × `height`. Null: any.
     */
    public function dimensions(?int $maxWidth = null, ?int $maxHeight = null, int|float|null $ratio = null, ?int $width = null, ?int $height = null, ?int $minWidth = null, ?int $minHeight = null): static
    {
        $this->dimensions = [$maxWidth, $maxHeight, $ratio, $width, $height, $minWidth, $minHeight];

        return $this;
    }

    public function refusal(?UploadedFile $file): ?string
    {
        $refusal = parent::refusal($file);
        if ($refusal !== null) {
            return $refusal;
        }
        $type = self::type((string) file_get_contents($file->path, length: 12));
        if ($type === null) {
            return Backend::translator()->translate('The file must be an image.');
        }
        // A renamed file: the bytes must be of a type the field takes, whatever the name says.
        $types = array_map(fn (string $extension) => self::EXTENSIONS[strtolower($extension)] ?? null, $this->props['accept']);
        if (! in_array($type, $types, true) && ! in_array(null, $types, true)) {
            return Backend::translator()->translate('The file must be a file of type: :values.', ['values' => implode(', ', $this->props['accept'])]);
        }

        return $this->sizeRefusal($file->path);
    }

    /** Why the image at `path` is not the size `dimensions` asks for; null when it is. */
    private function sizeRefusal(string $path): ?string
    {
        [$maxWidth, $maxHeight, $ratio, $exactWidth, $exactHeight, $minWidth, $minHeight] = $this->dimensions;
        if (array_filter($this->dimensions, fn ($limit) => $limit !== null) === []) {
            return null;
        }
        $t = Backend::translator();
        [$width, $height] = getimagesize($path) ?: [0, 0];
        if ($width === 0 || $height === 0) {
            return $t->translate('The file must be an image.');
        }
        if ($width !== ($exactWidth ?? $width) || $height !== ($exactHeight ?? $height)) {
            return match (null) {
                $exactHeight => $t->translate('The image must be :width pixels wide.', ['width' => $exactWidth]),
                $exactWidth => $t->translate('The image must be :height pixels high.', ['height' => $exactHeight]),
                default => $t->translate('The image must be :width × :height pixels.', ['width' => $exactWidth, 'height' => $exactHeight]),
            };
        }
        if ($minWidth !== null && $width < $minWidth) {
            return $t->translate('The image must be at least :min pixels wide.', ['min' => $minWidth]);
        }
        if ($minHeight !== null && $height < $minHeight) {
            return $t->translate('The image must be at least :min pixels high.', ['min' => $minHeight]);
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
