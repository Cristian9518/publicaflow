<?php

use App\Models\Publication;
use App\Services\Publishing\PublicationDispatcher;
use App\Services\Publishing\PublicationMediaCleaner;
use App\Services\Threads\ThreadsTokenRefresher;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Schedule::call(fn () => app(PublicationDispatcher::class)->dispatchDue())
    ->name('publications-dispatch-due')
    ->everyMinute()
    ->withoutOverlapping(2);

Artisan::command('publications:purge-media {--dry-run : Solo muestra lo que se borraría}', function (PublicationMediaCleaner $cleaner): void {
    $dryRun = (bool) $this->option('dry-run');
    $disk = Storage::disk('public');
    $files = [];

    foreach (Publication::query()->whereHas('targets')->get() as $publication) {
        foreach ($cleaner->cleanPublished($publication, true) as $path) {
            $files[$path] = $disk->size($path);
        }

        if (! $dryRun) {
            $cleaner->cleanPublished($publication);
        }
    }

    foreach ($cleaner->cleanOrphans(true) as $path) {
        $files[$path] = $disk->size($path);
    }

    if (! $dryRun) {
        $cleaner->cleanOrphans();
    }

    $this->info(($dryRun ? 'Se borrarían ' : 'Borrados ').count($files).' archivos ('.round(array_sum($files) / 1048576, 1).' MB).');
})->purpose('Borra del servidor los videos y portadas de publicaciones terminadas y los archivos sin uso');

Schedule::call(fn () => Artisan::call('publications:purge-media'))
    ->name('publications-purge-media')
    ->daily();

Schedule::call(fn () => app(ThreadsTokenRefresher::class)->refreshIfDue())
    ->name('threads-refresh-token')
    ->daily();

Schedule::call(fn () => Artisan::call('queue:work', [
    'connection' => 'database',
    '--queue' => 'publishing',
    '--stop-when-empty' => true,
    '--max-time' => 50,
    '--sleep' => 1,
    '--tries' => 1,
]))
    ->name('publications-publishing-queue')
    ->everyMinute()
    ->withoutOverlapping(2);
