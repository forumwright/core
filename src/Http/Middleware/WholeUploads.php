<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Around the address Livewire and Filament send files to. On a full disk Livewire answers "stored" for a file that isn't there,
 * or only half: the page then says "Upload complete" and saves nothing. This looks, and says no.
 */
final class WholeUploads
{
    public function handle(Request $request, Closure $next): Response
    {
        $sent = array_map(fn (UploadedFile $f): int|false => $f->getSize(), array_values(array_filter(Arr::flatten([$request->file('files')])))); // before they're moved
        $response = $next($request);
        if (! $response instanceof JsonResponse || ! $response->isSuccessful() || ! is_array($paths = $response->getData(true)['paths'] ?? null)) {
            return $response;
        }
        $disk = Storage::disk(FileUploadConfiguration::disk());
        $stored = array_map(fn (mixed $p): string => is_string($p) ? (string) TemporaryUploadedFile::extractPathFromSignedPath($p) : '', array_values($paths));
        foreach ($stored as $i => $name) {
            $path = FileUploadConfiguration::path($name);
            if ($name === '' || ! $disk->exists($path) || $disk->size($path) !== ($sent[$i] ?? false)) {
                $disk->delete(array_merge(...array_map(fn (string $n): array => [FileUploadConfiguration::path($n), FileUploadConfiguration::path($n.'.json')], array_filter($stored))));

                return new JsonResponse(['message' => __('forumwright::ui.upload_failed')], Response::HTTP_INSUFFICIENT_STORAGE);
            }
        }

        return $response;
    }
}
