<?php

namespace App\Http\Controllers\Pos\Media;

use App\Exceptions\GeneralException;
use App\Http\Controllers\Controller;
use App\Models\Ecommerce\MediaFolder\MediaFolder;
use App\Services\Upload\WebpConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaController extends Controller
{
    /** Uploads made outside any folder are stored here, so it must always exist. */
    private const int ROOT_FOLDER_ID = 1;

    // public function allMedias()
    // {
    //     return Media::query()
    //         ->orderByDesc('id')
    //         ->paginate(request('per_page', 10))
    //         ->through(function ($media) {
    //             return [
    //                 'id' => $media->id,
    //                 'name' => $media->name,
    //                 'file_name' => $media->file_name,
    //                 'collection' => $media->collection_name,
    //                 'mime_type' => $media->mime_type,
    //                 'size' => $media->size,
    //                 'url' => $media->getFullUrl(),
    //                 'alt' => $media->getCustomProperty('alt_text', ''),
    //                 'created_at' => $media->created_at->format('Y-m-d H:i:s'),
    //             ];
    //         });
    // }
    public function allMedias(Request $request)
    {
        $folderId = $request->query('folder_id');
        $seacrh = $request->query('search');

        $query = Media::query()
            ->when($seacrh, function ($q) use ($seacrh) {
                $q->where('name', 'like', "%{$seacrh}%");
            })
            ->whereNotIn('collection_name', ['review_images', 'customer_profile_picture'])
            ->when(
                $request->boolean('trashed'),
                fn ($q) => $q->whereNotNull('trashed_at')->orderByDesc('trashed_at'),
                fn ($q) => $q->whereNull('trashed_at'),
            )
            ->orderByDesc('id');

        if ($folderId) {
            $query->where('model_type', (new MediaFolder)->getMorphClass())
                ->where('model_id', $folderId);
        }

        return $query->cursorPaginate(request('per_page', 24))
            ->through(fn ($media) => [
                'id' => $media->id,
                'name' => $media->name,
                'file_name' => $media->file_name,
                'collection' => $media->collection_name,
                'mime_type' => $media->mime_type,
                'size' => $media->size,
                'url' => $media->getFullUrl(),
                'alt' => $media->getCustomProperty('alt_text', ''),
                'created_at' => $media->created_at->format('Y-m-d H:i:s'),
                'trashed_at' => $media->trashed_at, // the trash cursor is built from this
            ]);
    }

    public function allFolders(Request $request)
    {
        $parentId = $request->query('parent_id');

        return MediaFolder::query()
            ->when(is_null($parentId), fn ($q) => $q->whereNull('parent_id'))
            ->when(! is_null($parentId), fn ($q) => $q->where('parent_id', $parentId))
            ->get();
    }

    // public function updateMedia(Request $request, $folderId = null)
    // {
    //     $request->validate([
    //         'files.*' => 'required|file|max:10240', // max 10MB per file
    //     ]);

    //     $folder = $folderId ? MediaFolder::query()->find($folderId) : MediaFolder::query()->updateOrCreate([
    //         'id' => 1,
    //     ], [
    //         'name' => 'root',
    //         'parent_id' => null
    //     ]);

    //     if ($request->hasFile('files')) {
    //         foreach ($request->file('files') as $file) {
    //             $folder->addMedia($file)->toMediaCollection('global_media');
    //         }
    //     }

    //     return successResponse('Image Upload has been successfully');
    // }
    public function updateMedia(Request $request, WebpConverter $webpConverter, $folderId = null)
    {
        $request->validate([
            'files.*' => 'required|file|max:10240',
        ], [
            'files.*.max' => 'Each file must be 10 MB or smaller.',
            'files.*.uploaded' => 'Each file must be 10 MB or smaller.',
        ]);

        // Root folder fallback
        $folder = $folderId
            ? MediaFolder::findOrFail($folderId)
            : MediaFolder::firstOrCreate(
                ['id' => 1],
                ['name' => 'root', 'parent_id' => null]
            );

        foreach ($request->file('files', []) as $file) {
            $webp = $webpConverter->convert($file);

            if ($webp === null) {
                $folder->addMedia($file)->toMediaCollection('global_media');

                continue;
            }

            $name = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

            $folder
                ->addMediaFromString($webp)
                ->usingName($name)
                ->usingFileName("{$name}.webp")
                ->toMediaCollection('global_media');
        }

        return successResponse('Image Upload has been successfully');
    }

    public function uploadMediaChunk(Request $request, $folderId = null)
    {
        $request->validate([
            'chunk' => 'required|file',
            'chunkIndex' => 'required|integer|min:0',
            'totalChunks' => 'required|integer|min:1',
            'fileId' => 'required|string',
            'fileName' => 'required|string',
        ]);

        $chunkIndex = (int) $request->input('chunkIndex');
        $totalChunks = (int) $request->input('totalChunks');
        $fileId = preg_replace('/[^a-zA-Z0-9\-_]/', '_', $request->input('fileId'));
        $fileName = $this->safeFileName($request->input('fileName'));

        $folder = $folderId
            ? MediaFolder::findOrFail($folderId)
            : MediaFolder::firstOrCreate(
                ['id' => 1],
                ['name' => 'root', 'parent_id' => null]
            );

        // Temp directory for this specific file's chunks
        $tmpDir = storage_path("app/chunks/{$fileId}");
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0755, true);
        }

        // Save this chunk
        $request->file('chunk')->move($tmpDir, "chunk_{$chunkIndex}");

        // Check if all chunks have arrived
        $uploadedChunks = glob("{$tmpDir}/chunk_*");
        if (count($uploadedChunks) < $totalChunks) {
            // Not done yet
            return response()->json(['message' => 'Chunk received', 'done' => false]);
        }

        // All chunks received — merge them
        $mergedPath = "{$tmpDir}/{$fileName}";
        $out = fopen($mergedPath, 'wb');

        for ($i = 0; $i < $totalChunks; $i++) {
            $chunkPath = "{$tmpDir}/chunk_{$i}";
            $in = fopen($chunkPath, 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            unlink($chunkPath); // cleanup chunk
        }

        fclose($out);

        // Add merged file to media library
        $folder
            ->addMedia($mergedPath)
            ->usingFileName($fileName)
            ->toMediaCollection('global_media');

        // Cleanup temp dir
        @rmdir($tmpDir);

        return successResponse('Image Upload has been successfully');
    }

    public function updateAltText(Request $request, Media $media)
    {
        $request->validate([
            'alt_text' => 'nullable|string|max:255',
        ]);

        $media->setCustomProperty('alt_text', $request->input('alt_text'));
        $media->save();

        return response()->json(['success' => true, 'alt_text' => $media->getCustomProperty('alt_text')]);
    }

    /**
     * Files are only marked as trashed: they keep working wherever they are used
     * until they are permanently deleted from the trash.
     */
    public function delete(Media $media): JsonResponse
    {
        $this->moveToTrash([$media->id]);

        return successResponse('File moved to the trash');
    }

    public function bulkDelete(Request $request): JsonResponse
    {
        $movedCount = $this->moveToTrash($this->validatedIds($request));

        return successResponse("{$movedCount} file(s) moved to the trash");
    }

    public function restoreMedia(Request $request): JsonResponse
    {
        $restoredCount = Media::query()
            ->whereIn('id', $this->validatedIds($request))
            ->whereNotNull('trashed_at')
            ->update(['trashed_at' => null]);

        return successResponse("{$restoredCount} file(s) restored");
    }

    /**
     * Permanently delete files, together with the stored file itself. Only files
     * that are already in the trash can be deleted this way.
     */
    public function forceDeleteMedia(Request $request): JsonResponse
    {
        $trashedFiles = Media::query()
            ->whereIn('id', $this->validatedIds($request))
            ->whereNotNull('trashed_at')
            ->get();

        $trashedFiles->each(fn (Media $media) => $media->delete());

        return successResponse("{$trashedFiles->count()} file(s) permanently deleted");
    }

    public function folderCreate(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'parent_id' => 'nullable|exists:media_folders,id',
        ]);

        try {
            $folder = MediaFolder::query()->create($request->only('name', 'parent_id'));

            // Create folder in S3 (dummy file)
            $path = $this->getFolderPath($folder);
            Storage::disk(getenv('FILESYSTEM_DISK'))->put($path.'/.gitkeep', '');

            return response()->json(['success' => true, 'folder' => $folder]);
        } catch (\Exception $exception) {
            throw new GeneralException($exception->getMessage(), $exception->getCode(), $exception);
        }
    }

    /**
     * Renaming never changes a file's URL: files are stored by media id, not by folder name.
     *
     * @throws GeneralException
     */
    public function folderRename(Request $request, MediaFolder $folder): JsonResponse
    {
        if ($folder->id === self::ROOT_FOLDER_ID) {
            throw new GeneralException('This folder cannot be renamed.');
        }

        $folder->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]));

        return successResponse('Folder renamed successfully');
    }

    /**
     * Move media library files into another folder. Only the folder link changes, so
     * every place that already uses a file keeps working. Files that belong to other
     * records (e.g. settings or reviews) also show under All Media, and are left alone.
     *
     * @throws GeneralException
     */
    public function moveMedia(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
            'folder_id' => ['required', 'integer', 'exists:media_folders,id'],
        ]);

        $movableIds = Media::query()
            ->where('model_type', (new MediaFolder)->getMorphClass())
            ->whereIn('id', $validated['ids'])
            ->pluck('id');

        if ($movableIds->isEmpty()) {
            throw new GeneralException('These files belong to other records, so they cannot be moved.');
        }

        Media::query()
            ->whereIn('id', $movableIds)
            ->update(['model_id' => $validated['folder_id']]);

        $movedCount = $movableIds->count();

        $skippedCount = count($validated['ids']) - $movedCount;
        $message = "{$movedCount} file(s) moved successfully.";

        if ($skippedCount > 0) {
            $message .= " {$skippedCount} file(s) belong to other records and were not moved.";
        }

        return successResponse($message);
    }

    /**
     * Delete a folder and its sub-folders. Products, sliders and pages link to
     * uploaded files directly, so a folder that still holds files is kept. Files that
     * are already in the trash move to the root folder, so they can still be restored.
     *
     * @throws GeneralException
     */
    public function folderDelete(MediaFolder $folder): JsonResponse
    {
        if ($folder->id === self::ROOT_FOLDER_ID) {
            throw new GeneralException('This folder cannot be deleted.');
        }

        $folderFiles = Media::query()
            ->where('model_type', $folder->getMorphClass())
            ->whereIn('model_id', $this->folderTreeIds($folder));

        $filesCount = $folderFiles->clone()->whereNull('trashed_at')->count();

        if ($filesCount > 0) {
            throw new GeneralException("This folder still has {$filesCount} file(s) in it or its sub-folders. Delete the files first.");
        }

        DB::transaction(function () use ($folderFiles, $folder): void {
            $folderFiles->whereNotNull('trashed_at')->update(['model_id' => self::ROOT_FOLDER_ID]);
            $folder->delete();
        });

        return successResponse('Folder deleted successfully');
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function moveToTrash(array $ids): int
    {
        return Media::query()
            ->whereIn('id', $ids)
            ->whereNull('trashed_at')
            ->update(['trashed_at' => now()]);
    }

    /**
     * @return array<int, int>
     */
    private function validatedIds(Request $request): array
    {
        return $request->validate([
            'ids' => ['required', 'array', 'max:2000'],
            'ids.*' => ['integer', 'distinct'],
        ])['ids'];
    }

    /**
     * The folder's id and the ids of every folder below it.
     *
     * @return array<int, int>
     */
    private function folderTreeIds(MediaFolder $folder): array
    {
        $treeIds = [$folder->id];
        $levelIds = $treeIds;

        while ($levelIds !== []) {
            $levelIds = MediaFolder::query()->whereIn('parent_id', $levelIds)->pluck('id')->all();
            $treeIds = [...$treeIds, ...$levelIds];
        }

        return $treeIds;
    }

    /**
     * Strip any directory part and unsafe characters from a client-supplied file name.
     */
    private function safeFileName(string $fileName): string
    {
        $safeName = preg_replace('/[^a-zA-Z0-9.\-_ ]/', '_', basename(str_replace('\\', '/', $fileName)));
        $safeName = ltrim((string) $safeName, '.');

        return $safeName !== '' ? $safeName : 'upload';
    }

    private function getFolderPath(MediaFolder $folder)
    {
        $path = $folder->name;
        $parent = $folder->parent_id ? MediaFolder::find($folder->parent_id) : null;

        while ($parent) {
            $path = $parent->name.'/'.$path;
            $parent = $parent->parent_id ? MediaFolder::find($parent->parent_id) : null;
        }

        return $path;
    }
}
