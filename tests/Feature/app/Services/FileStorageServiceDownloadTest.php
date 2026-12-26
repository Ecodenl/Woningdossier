<?php

namespace Tests\Feature\app\Services;

use App\Models\FileStorage;
use App\Models\FileType;
use App\Services\FileStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * HD-36: a file that exists but cannot be read gave a TypeError in fpassthru() instead of a message,
 * because the downloads disk does not throw and Storage::download() only opens the file while the
 * response is sent.
 */
final class FileStorageServiceDownloadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('downloads');
    }

    public function test_a_readable_file_is_downloaded(): void
    {
        Storage::disk('downloads')->put('1234AB12-jan-jansen-Coach.pdf', '%PDF-test');

        $response = FileStorageService::download($this->fileStorage('1234AB12-jan-jansen-Coach.pdf'));

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('9', $response->headers->get('Content-Length'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('1234AB12-jan-jansen-Coach.pdf', $response->headers->get('Content-Disposition'));
        $this->assertSame('%PDF-test', $this->streamed($response));
    }

    public function test_a_file_in_a_subdirectory_is_downloaded_under_its_basename_or_the_given_name(): void
    {
        Storage::disk('downloads')->put('smart-twin/12/advice.json', '{}');
        $fileStorage = $this->fileStorage('smart-twin/12/advice.json');

        $this->assertStringContainsString(
            'filename=advice.json',
            FileStorageService::download($fileStorage)->headers->get('Content-Disposition'),
        );
        $this->assertStringContainsString(
            'filename=building-12-advice.json',
            FileStorageService::download($fileStorage, 'building-12-advice.json')->headers->get('Content-Disposition'),
        );
    }

    public function test_a_missing_file_redirects_back_with_a_warning(): void
    {
        $response = FileStorageService::download($this->fileStorage('missing.pdf'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('Er is iets fout gegaan', session('warning'));
    }

    public function test_a_file_that_cannot_be_read_redirects_back_with_a_warning_and_is_logged(): void
    {
        if (function_exists('posix_getuid') && posix_getuid() === 0) {
            $this->markTestSkipped('root can read a file without read permissions.');
        }

        Storage::disk('downloads')->put('unreadable.pdf', '%PDF-test');
        $path = Storage::disk('downloads')->path('unreadable.pdf');
        chmod($path, 0000);
        Log::spy();

        try {
            $response = FileStorageService::download($this->fileStorage('unreadable.pdf', 151754));
        } finally {
            chmod($path, 0644);
        }

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('Er is iets fout gegaan', session('warning'));

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context = []) => str_contains($message, 'could not be opened')
                && $context['file_storage_id'] === 151754
                && $context['filename'] === 'unreadable.pdf'
                && $context['readable'] === false
            )
            ->once();
    }

    public function test_a_file_deleted_after_the_response_is_made_is_still_sent(): void
    {
        // A new report replaces the old one by deleting it; the download that was already under way
        // keeps the handle it opened.
        Storage::disk('downloads')->put('replaced.pdf', '%PDF-old');

        $response = FileStorageService::download($this->fileStorage('replaced.pdf'));
        Storage::disk('downloads')->delete('replaced.pdf');

        $this->assertSame('%PDF-old', $this->streamed($response));
    }

    private function fileStorage(string $filename, int $id = 1): FileStorage
    {
        $fileStorage = new FileStorage(['filename' => $filename]);
        $fileStorage->id = $id;
        $fileStorage->setRelation('fileType', (new FileType())->forceFill(['content_type' => 'application/pdf']));

        return $fileStorage;
    }

    private function streamed(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return ob_get_clean();
    }
}
