<?php

namespace App\Jobs;

use App\Helpers\Queue;
use App\Jobs\Middleware\CheckLastResetAt;
use App\Models\FileStorage;
use App\Models\FileType;
use App\Models\Scan;
use App\Models\User;
use App\Services\UserReport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Sentry\State\Scope;
use Throwable;

class PdfReport extends NonHandleableJobAfterReset
{
    protected User $user;
    protected FileType $fileType;
    protected FileStorage $fileStorage;
    protected Scan $scan;

    /**
     * PdfReport constructor.
     */
    public function __construct(User $user, FileType $fileType, FileStorage $fileStorage, Scan $scan)
    {
        parent::__construct();
        $this->onQueue(Queue::EXPORTS);
        $this->fileType = $fileType;
        $this->fileStorage = $fileStorage;
        $this->user = $user;
        $this->scan = $scan;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $this->addReportContext();

        $pdf = app(UserReport::class)->render($this->user, $this->scan);

        // save the pdf report
        Storage::disk('downloads')->put($this->fileStorage->filename, $pdf);

        $this->fileStorage->finishProcess();
    }

    public function failed(Throwable $exception)
    {
        Log::error(__CLASS__ . ': Failed to generate PDF report', $this->reportContext() + [
            'exception' => get_class($exception),
            'message' => $exception->getMessage(),
        ]);

        $this->fileStorage->delete();

        report($exception);
    }

    /**
     * Identifies for whom the report is made. Only IDs and the cooperation slug, no personal data.
     */
    public function reportContext(): array
    {
        return [
            'account_id' => $this->user->account_id,
            'user_id' => $this->user->id,
            'building_id' => $this->user->building?->id,
            'cooperation_id' => $this->user->cooperation_id,
            'cooperation_slug' => $this->user->cooperation?->slug,
            'scan' => $this->scan->short,
            'file_storage_id' => $this->fileStorage->id,
        ];
    }

    /**
     * The queue worker has no request, so the SentryContext middleware never runs for this job. Add the context
     * here so every log line and every exception (as reported by the worker) shows for whom the PDF was made.
     * Both the log context and the Sentry scope are reset by the worker per job.
     */
    protected function addReportContext(): void
    {
        $context = $this->reportContext();

        Log::withContext(['pdf_report' => $context]);

        if (app()->bound('sentry')) {
            \Sentry\configureScope(function (Scope $scope) use ($context) {
                $scope->setUser(['id' => $context['user_id'], 'account' => $context['account_id']]);
                $scope->setTags([
                    'building:id' => (string) $context['building_id'],
                    'cooperation:id' => (string) $context['cooperation_id'],
                    'cooperation:slug' => (string) $context['cooperation_slug'],
                ]);
                $scope->setContext('pdf_report', $context);
            });
        }
    }

    public function middleware(): array
    {
        return [new CheckLastResetAt($this->user->building)];
    }
}
