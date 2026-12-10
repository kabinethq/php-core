<?php

namespace Kabinet\Tests\Form;

use Kabinet\Form\ImageUpload;
use Kabinet\Http\UploadedFile;
use Kabinet\Tests\TestCase;

/** An image field refuses an upload of the wrong size, read from the image's own header. */
final class ImageDimensionsTest extends TestCase
{
    public function test_without_dimensions_any_size_goes(): void
    {
        $this->assertNull(ImageUpload::make('a')->refusal(self::png(5000, 10)));
    }

    public function test_an_image_larger_than_allowed_is_refused(): void
    {
        $field = ImageUpload::make('a')->dimensions(maxWidth: 200, maxHeight: 100);

        $this->assertNull($field->refusal(self::png(200, 100)));
        $this->assertSame('The image must be at most 200 pixels wide.', $field->refusal(self::png(201, 100)));
        $this->assertSame('The image must be at most 100 pixels high.', $field->refusal(self::png(200, 101)));
    }

    public function test_the_ratio_allows_a_pixel_off(): void
    {
        $square = ImageUpload::make('a')->dimensions(ratio: 1);
        $wide = ImageUpload::make('a')->dimensions(ratio: 16 / 9);

        $this->assertNull($square->refusal(self::png(200, 200)));
        $this->assertNull($square->refusal(self::png(201, 200)));
        $this->assertSame('The image must have a width to height ratio of 1.', $square->refusal(self::png(202, 200)));
        $this->assertNull($wide->refusal(self::png(1920, 1081)));
        $this->assertSame('The image must have a width to height ratio of 1.78.', $wide->refusal(self::png(1920, 1200)));
    }

    /** A PNG's signature and header: all `getimagesize` reads. */
    private static function png(int $width, int $height): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($path, "\x89PNG\r\n\x1A\n".pack('N', 13).'IHDR'.pack('NN', $width, $height)."\x08\x02\x00\x00\x00".pack('N', 0));

        return new UploadedFile('a.png', $path, 100, valid: true);
    }
}
