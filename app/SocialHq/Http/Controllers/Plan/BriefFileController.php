<?php

declare(strict_types=1);

namespace App\SocialHq\Http\Controllers\Plan;

use App\Enums\Media\Type as MediaType;
use App\Http\Controllers\Controller;
use App\SocialHq\Http\Requests\Plan\StoreBriefFileRequest;
use App\SocialHq\Plan\PlanAccess;
use App\SocialHq\Plan\PlanWork;
use App\SocialHq\Production\BriefFile;
use App\SocialHq\Production\BriefRounds;
use App\SocialHq\Production\BriefStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Files uploaded for a brief's creative rounds. They are private: served
 * only through this controller to people who work in the workspace. Anyone
 * who may upload may remove a file until its round goes for review.
 */
class BriefFileController extends Controller
{
    public function store(StoreBriefFileRequest $request, int $item): RedirectResponse
    {
        $brief = PlanAccess::item($request, $item, PlanWork::Creative)->brief ?? abort(Response::HTTP_NOT_FOUND);

        BriefRounds::upload($brief, $request->user(), $request->file('file'), (string) $request->file('file')->getMimeType(), $request->validated('note'));

        return back();
    }

    /**
     * Remove a file from the round that hasn't gone for review yet.
     */
    public function destroy(Request $request, int $item, int $file): RedirectResponse
    {
        // Social HQ roles: removing is creative work on this brief, as uploading is.
        $brief = PlanAccess::item($request, $item, PlanWork::Creative)->brief ?? abort(Response::HTTP_NOT_FOUND);

        BriefRounds::removeFile($brief, $file);

        return back()->with('flash.success', __('socialhq_production.flash.file_removed'));
    }

    public function show(Request $request, int $item, int $file): StreamedResponse
    {
        $brief = PlanAccess::item($request, $item)->brief ?? abort(Response::HTTP_NOT_FOUND);
        $stored = BriefFile::query()->where('brief_id', $brief->id)->findOrFail($file);

        abort_unless(BriefStorage::disk()->exists($stored->path), Response::HTTP_NOT_FOUND);

        // Shown in the page only when it is an image, a video or a PDF (by its sniffed type); anything else downloads.
        $inline = MediaType::fromMime($stored->mime_type) !== null && ! $request->boolean('download');

        return BriefStorage::disk()->response($stored->path, $stored->original_name, [
            'Content-Type' => $stored->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ], $inline ? 'inline' : 'attachment');
    }
}
