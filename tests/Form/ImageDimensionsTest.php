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

    public function test_an_exact_size(): void
    {
        $slide = ImageUpload::make('a')->dimensions(width: 1890, height: 800);

        $this->assertNull($slide->refusal(self::png(1890, 800)));
        $this->assertSame('The image must be 1890 × 800 pixels.', $slide->refusal(self::png(1890, 801)));
        $this->assertSame('The image must be 1890 pixels wide.', ImageUpload::make('a')->dimensions(width: 1890)->refusal(self::png(1889, 5)));
        $this->assertSame('The image must be 5 pixels high.', ImageUpload::make('a')->dimensions(height: 5)->refusal(self::png(1889, 6)));
    }

    public function test_a_renamed_image_of_another_type_is_refused(): void
    {
        $webp = self::file('a.jpg', "RIFF\x10\x00\x00\x00WEBPVP8 ");
        $message = 'The file must be a file of type: .jpg, .JPEG.';

        $this->assertSame($message, ImageUpload::make('a')->accept(['.jpg', '.JPEG'])->refusal($webp));
        $this->assertNull(ImageUpload::make('a')->accept(['.jpg', '.JPEG'])->refusal(self::file('a.jpg', "\xFF\xD8\xFF\xE0")));
        $this->assertNull(ImageUpload::make('a')->refusal($webp));
    }

    public function test_avif(): void
    {
        $this->assertNull(ImageUpload::make('a')->accept(['.avif'])->refusal(self::file('a.avif', "\x00\x00\x00\x20ftypavif\x00\x00\x00\x00")));
        $this->assertSame('The file must be an image.', ImageUpload::make('a')->refusal(self::file('a.avif', "\x00\x00\x00\x20ftypheic")));
    }

    /** A PNG's signature and header: all `getimagesize` reads. */
    private static function png(int $width, int $height): UploadedFile
    {
        return self::file('a.png', "\x89PNG\r\n\x1A\n".pack('N', 13).'IHDR'.pack('NN', $width, $height)."\x08\x02\x00\x00\x00".pack('N', 0));
    }

    private static function file(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $bytes);

        return new UploadedFile($name, $path, 100, valid: true);
    }

    public function test_a_minimum_size_refuses_a_smaller_image(): void
    {
        $field = ImageUpload::make('a')->dimensions(maxWidth: 1200, maxHeight: 630, minWidth: 600, minHeight: 315);

        $this->assertSame('The image must be at least 600 pixels wide.', $field->refusal(self::png(599, 400)));
        $this->assertSame('The image must be at least 315 pixels high.', $field->refusal(self::png(800, 314)));
        $this->assertNull($field->refusal(self::png(600, 315)));
        $this->assertNull($field->refusal(self::png(1200, 630)));
    }
}
