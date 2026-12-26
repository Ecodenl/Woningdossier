<?php

namespace App\Services;

use Illuminate\Http\RedirectResponse;
use App\Models\Cooperation;
use App\Models\FileStorage;
use App\Models\FileType;
use App\Models\InputSource;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileStorageService
{
    /**
     * method to delete a file storage, and the file on the disk.
     *
     * @throws \Exception
     */
    public static function delete(FileStorage $fileStorage)
    {
        $fileStorage->delete();
        Storage::disk('downloads')->delete($fileStorage->filename);
    }

    /**
     * Method to download a given file.
     *
     * The filename can be a path (SmartTwin stores its artifacts per building in a subdirectory),
     * and a Content-Disposition filename may not contain slashes, so the name we hand back to the
     * browser is the basename unless the caller wants something more descriptive.
     *
     * The file is opened before the response is made, and that same handle is streamed (HD-36).
     * Storage::download() only opens the file while the response is being sent; the disk does not
     * throw, so a file that exists but cannot be read (permissions, or deleted in between because a
     * new report replaced it) gave a null stream and a TypeError in fpassthru(). An open handle also
     * keeps the contents readable when the file is deleted while it is being sent.
     */
    public static function download(FileStorage $fileStorage, ?string $downloadName = null): StreamedResponse|RedirectResponse
    {
        $disk = Storage::disk('downloads');
        $failed = fn () => redirect()->back()->with('warning', 'Er is iets fout gegaan');

        if (! $disk->exists($fileStorage->filename)) {
            return $failed();
        }

        $stream = $disk->readStream($fileStorage->filename);

        if (! is_resource($stream)) {
            Log::warning(__METHOD__ . ': file exists but could not be opened', [
                'file_storage_id' => $fileStorage->id,
                'filename'        => $fileStorage->filename,
                'path'            => $disk->path($fileStorage->filename),
                'readable'        => is_readable($disk->path($fileStorage->filename)),
            ]);

            return $failed();
        }

        $name = $downloadName ?? basename($fileStorage->filename);

        $response = new StreamedResponse(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type'   => $fileStorage->fileType->content_type,
            'Content-Length' => fstat($stream)['size'],
            'Pragma'         => 'no-cache',
            'Cache-Control'  => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'        => '0',
        ]);

        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            $name,
            str_replace('%', '', Str::ascii($name)),
        ));

        return $response;
    }

    /**
     * Check whether a file type is being processed for a given cooperation.
     */
    public static function isFileTypeBeingProcessedForCooperation(FileType $fileType, Cooperation $cooperation): bool
    {
        return $fileType->whereHas('files', function ($q) {
            $q->beingProcessed();
        })->first() instanceof FileType;
    }

    /**
     * Check whether a file type is being processed for a given user and its input source.
     */
    public static function isFileTypeBeingProcessedForUser(FileType $fileType, User $user, InputSource $inputSource): bool
    {
        return $fileType->whereHas('files', function ($q) use ($user, $inputSource) {
            $q->withExpired()->beingProcessed()->forMe($user)->forInputSource($inputSource);
        })->first() instanceof FileType;
    }
}
