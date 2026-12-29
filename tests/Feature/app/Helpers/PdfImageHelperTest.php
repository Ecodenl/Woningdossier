<?php

namespace Tests\Feature\app\Helpers;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Helpers\MediaHelper;
use App\Helpers\PdfImageHelper;
use App\Models\Cooperation;
use App\Models\Media;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Plank\Mediable\Facades\MediaUploader;
use Tests\TestCase;

#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class PdfImageHelperTest extends TestCase
{
    use RefreshDatabase;


    protected Cooperation $cooperation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('uploads');
        $this->cooperation = Cooperation::first();
    }

    public function test_valid_image_resolves_to_local_path(): void
    {
        $media = $this->upload($this->png(20, 10));

        Log::spy();

        $path = PdfImageHelper::localPath($media, MediaHelper::LOGO);

        $this->assertSame(Storage::disk('uploads')->path($media->getDiskPath()), $path);
        Log::shouldNotHaveReceived('warning');
    }

    public function test_no_media_resolves_to_null(): void
    {
        $this->assertNull(PdfImageHelper::localPath(null, MediaHelper::LOGO));
    }

    public function test_image_read_as_zero_by_zero_is_skipped(): void
    {
        $media = $this->upload($this->zeroByZeroJpeg());

        $this->assertSkipped($media, 'Image has no usable dimensions (0x0)');
    }

    public function test_file_that_is_not_an_image_is_skipped(): void
    {
        // The cooperation logo may be any of the accepted file mimes, including a PDF.
        $media = $this->upload("%PDF-1.4\n%%EOF\n");

        $this->assertSkipped($media, 'File is not a readable image');
    }

    public function test_missing_file_is_skipped(): void
    {
        $media = $this->upload($this->png(20, 10));
        Storage::disk('uploads')->delete($media->getDiskPath());

        $this->assertSkipped($media, 'File does not exist on disk');
    }

    protected function assertSkipped(Media $media, string $reason): void
    {
        Log::spy();

        $this->assertNull(PdfImageHelper::localPath($media, MediaHelper::LOGO));

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context = []) => str_contains($message, $reason)
                && $context['media_id'] === $media->id
                && $context['tag'] === MediaHelper::LOGO
                && $context['mediable_type'] === $this->cooperation->getMorphClass()
                && $context['mediable_id'] === $this->cooperation->id
            )
            ->once();
    }

    /**
     * Uploads and retrieves the media like the PDF does, so the pivot (mediable type and ID) is set.
     */
    protected function upload(string $contents): Media
    {
        $media = MediaUploader::fromString($contents)
            ->toDestination('uploads', $this->cooperation->slug)
            ->useFilename(MediaHelper::LOGO)
            ->upload();

        $this->cooperation->syncMedia($media, [MediaHelper::LOGO]);

        return $this->cooperation->fresh()->firstMedia(MediaHelper::LOGO);
    }

    protected function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return ob_get_clean();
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
