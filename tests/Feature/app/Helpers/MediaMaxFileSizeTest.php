<?php

namespace Tests\Feature\app\Helpers;

use App\Helpers\MediaHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Plank\Mediable\Exceptions\MediaUpload\FileSizeException;
use Plank\Mediable\Facades\MediaUploader;
use Tests\TestCase;

/**
 * The uploaders validate files with Laravel's "max" rule (kilobytes of 1024 bytes) and then hand them to the
 * Mediable uploader, which has its own byte limit. Both limits must match, otherwise a file can pass validation
 * and still crash the upload with a FileSizeException.
 */
final class MediaMaxFileSizeTest extends TestCase
{
    private ?string $path = null;

    protected function tearDown(): void
    {
        if ($this->path !== null && file_exists($this->path)) {
            unlink($this->path);
        }

        parent::tearDown();
    }

    public function test_mediable_limit_matches_validation_limit(): void
    {
        $this->assertSame(
            MediaHelper::getMaxFileSize() * 1024,
            config('mediable.max_size')
        );
    }

    public function test_largest_file_that_passes_validation_is_accepted_by_uploader(): void
    {
        $file = $this->fileOfBytes(MediaHelper::getMaxFileSize() * 1024);

        $this->assertTrue($this->passesValidation($file));

        MediaUploader::fromSource($file->getRealPath())
            ->toDestination('uploads', 'tests')
            ->verifyFile();
    }

    public function test_file_above_limit_is_rejected_by_validation_and_uploader(): void
    {
        $file = $this->fileOfBytes(MediaHelper::getMaxFileSize() * 1024 + 1);

        $this->assertFalse($this->passesValidation($file));

        $this->expectException(FileSizeException::class);

        MediaUploader::fromSource($file->getRealPath())
            ->toDestination('uploads', 'tests')
            ->verifyFile();
    }

    private function passesValidation(UploadedFile $file): bool
    {
        // Call the rule directly: a failing passes() builds translated messages, which are stored in the database.
        return Validator::make([], [])->validateMax('document', $file, [MediaHelper::getMaxFileSize()]);
    }

    private function fileOfBytes(int $bytes): UploadedFile
    {
        $this->path = sys_get_temp_dir() . '/' . uniqid('media', true) . '.txt';

        $handle = fopen($this->path, 'w');
        ftruncate($handle, $bytes);
        fclose($handle);

        return new UploadedFile($this->path, 'document.txt', 'text/plain', null, true);
    }
}
