<?php

namespace App\Http\Controllers\Content;

use App\Email\ImageProcessor;
use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreMediaRequest;
use App\Models\Media;
use App\Models\Team;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    private const TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'];

    public function index(Team $currentTeam): JsonResponse
    {
        Gate::authorize('manageContent', $currentTeam);

        return response()->json(Media::latest('id')->limit(500)->get()->map(self::summary(...)));
    }

    public function store(StoreMediaRequest $request, Team $currentTeam, ImageProcessor $images): JsonResponse
    {
        $upload = $request->file('file');
        $image = $images->process($upload) ?? throw ValidationException::withMessages([
            'file' => __('That image cannot be used. Try a JPG or PNG of up to 24 megapixels.'),
        ]);
        $file = Str::uuid().'.'.$image['extension'];

        if (! Media::disk()->put("media/{$file}", $image['content'])) {
            throw new RuntimeException('Cannot store the image.');
        }

        $media = Media::create([
            'file' => $file,
            'original_name' => Str::limit(basename($upload->getClientOriginalName()), 200),
            'width' => $image['width'],
            'height' => $image['height'],
            'bytes' => strlen($image['content']),
        ]);

        return response()->json(self::summary($media), 201);
    }

    /** It also disappears from the emails already sent. */
    public function destroy(Team $currentTeam, Media $media, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('manageContent', $currentTeam);

        $media->delete();
        Media::disk()->delete("media/{$media->file}");
        $audit->record(AuditAction::ImageDeleted, $currentTeam, properties: ['summary' => $media->original_name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Image deleted.')]);

        return to_route('templates.index', $currentTeam);
    }

    /** Public: email programs download it without a session. */
    public function show(string $file): StreamedResponse
    {
        $path = "media/{$file}";
        abort_unless(Media::disk()->exists($path), 404);

        return response()->stream(function () use ($path): void {
            $stream = Media::disk()->readStream($path);

            if ($stream !== null) {
                fpassthru($stream);
                fclose($stream);
            }
        }, headers: [
            'Content-Type' => self::TYPES[pathinfo($file, PATHINFO_EXTENSION)],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }

    /** @return array{id: int, src: string, name: string, width: int, height: int} */
    public static function summary(Media $media): array
    {
        return ['id' => $media->id, 'src' => $media->url(), 'name' => $media->original_name, 'width' => $media->width, 'height' => $media->height];
    }
}
