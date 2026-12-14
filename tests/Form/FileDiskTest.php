<?php

namespace Kabinet\Tests\Form;

use Kabinet\Form\FileUpload;
use Kabinet\Tests\Fakes\FakeFiles;
use Kabinet\Tests\TestCase;

/** A file field keeps its files on the panel's disk, a named one, or the one its closure picks for a record. */
final class FileDiskTest extends TestCase
{
    public function test_a_file_field_picks_its_disk(): void
    {
        $record = (object) ['tenant' => 7];

        $this->assertNull(FileUpload::make('a')->files($record)->disk);
        $this->assertSame('s3', FileUpload::make('a')->disk('s3')->files($record)->disk);
        $this->assertSame('tenant-7', FileUpload::make('a')->disk(fn (object $r) => "tenant-{$r->tenant}")->files($record)->disk);
    }

    public function test_a_hashed_name_keeps_only_the_extension(): void
    {
        $sent = 'Знижка 50% #1?.JPG';

        $this->assertSame($sent, FileUpload::make('a')->storedName($sent));
        $field = FileUpload::make('a')->hashedName();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}\.jpg$/', $field->storedName($sent));
        $this->assertNotSame($field->storedName($sent), $field->storedName($sent));
    }
}
