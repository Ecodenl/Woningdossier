<?php

namespace Tests\Feature\app\Jobs;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Helpers\MediaHelper;
use App\Jobs\PdfReport;
use App\Models\Cooperation;
use App\Models\FileStorage;
use App\Models\FileType;
use App\Models\InputSource;
use App\Models\Media;
use App\Models\Scan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Plank\Mediable\Facades\MediaUploader;
use RuntimeException;
use Tests\TestCase;

#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class PdfReportTest extends TestCase
{
    use RefreshDatabase;


    protected User $user;
    protected Cooperation $cooperation;
    protected FileStorage $fileStorage;
    protected FileType $fileType;
    protected Scan $scan;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('uploads');
        Storage::fake('downloads');
        $this->withoutVite();

        // One user is seeded, we'll just use it.
        $this->user = User::first();
        $this->cooperation = $this->user->cooperation;
        $this->fileType = FileType::findByShort('pdf-report');
        $this->scan = Scan::findByShort(Scan::QUICK);

        $this->fileStorage = FileStorage::create([
            'building_id' => $this->user->building->id,
            'cooperation_id' => $this->cooperation->id,
            'input_source_id' => InputSource::findByShort(InputSource::MASTER_SHORT)->id,
            'file_type_id' => $this->fileType->id,
            'filename' => 'pdf-report-test.pdf',
            'is_being_processed' => true,
        ]);
    }

    public function test_report_is_generated_when_cooperation_logo_is_read_as_zero_by_zero(): void
    {
        // mPDF crashes with a DivisionByZeroError on an image it reads as 0x0 (HD-29).
        $logo = $this->uploadCooperationMedia($this->zeroByZeroJpeg(), MediaHelper::LOGO);

        Log::spy();

        PdfReport::dispatchSync($this->user, $this->fileType, $this->fileStorage, $this->scan);

        Storage::disk('downloads')->assertExists('pdf-report-test.pdf');
        $this->assertFalse($this->fileStorage->fresh()->is_being_processed);

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context = []) => str_contains($message, 'Skipped image in PDF')
                && $context['media_id'] === $logo->id
                && $context['tag'] === MediaHelper::LOGO
                && $context['mediable_id'] === $this->cooperation->id
            )
            ->once();
    }

    public function test_report_adds_context_of_the_user_to_the_logging(): void
    {
        Log::spy();

        PdfReport::dispatchSync($this->user, $this->fileType, $this->fileStorage, $this->scan);

        Log::shouldHaveReceived('withContext')
            ->with(['pdf_report' => $this->expectedContext()])
            ->once();
    }

    public function test_failed_report_is_logged_with_context_of_the_user(): void
    {
        Log::spy();

        $job = new PdfReport($this->user, $this->fileType, $this->fileStorage, $this->scan);
        $job->failed(new RuntimeException('Something went wrong'));

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message, array $context = []) => str_contains($message, 'Failed to generate PDF report')
                && $context === $this->expectedContext() + [
                    'exception' => RuntimeException::class,
                    'message' => 'Something went wrong',
                ]
            )
            ->once();

        $this->assertModelMissing($this->fileStorage);
    }

    protected function expectedContext(): array
    {
        return [
            'account_id' => $this->user->account_id,
            'user_id' => $this->user->id,
            'building_id' => $this->user->building->id,
            'cooperation_id' => $this->cooperation->id,
            'cooperation_slug' => $this->cooperation->slug,
            'scan' => Scan::QUICK,
            'file_storage_id' => $this->fileStorage->id,
        ];
    }

    protected function uploadCooperationMedia(string $contents, string $tag): Media
    {
        $media = MediaUploader::fromString($contents)
            ->toDestination('uploads', $this->cooperation->slug)
            ->useFilename($tag)
            ->upload();

        $this->cooperation->syncMedia($media, [$tag]);

        return $media;
    }

    /**
     * A valid JPEG of which the frame header claims a width and height of 0.
     */
    protected function zeroByZeroJpeg(): string
    {
        $image = imagecreatetruecolor(10, 10);
        ob_start();
        imagejpeg($image);
        $data = ob_get_clean();

        $sof = strpos($data, "\xFF\xC0");
        for ($i = 5; $i <= 8; $i++) {
            $data[$sof + $i] = "\0";
        }

        return $data;
    }
}
