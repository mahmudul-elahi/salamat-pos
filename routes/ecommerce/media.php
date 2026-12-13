<?php

declare(strict_types=1);

use App\Http\Controllers\Pos\Media\MediaController;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'ecommerce', 'middleware' => 'auth.permission'], function (Router $router) {

    $router->get('medias', [MediaController::class, 'allMedias'])
        ->name('medias.index');

    $router->post('upload-medias/{folderId?}', [MediaController::class, 'updateMedia'])
        ->name('medias.update');

    $router->post('upload-medias-chunk/{folderId?}', [MediaController::class, 'uploadMediaChunk'])
        ->name('medias_video.upload');

    $router->delete('medias/{media}', [MediaController::class, 'delete'])
        ->name('medias.delete');

    $router->post('medias/bulk-delete', [MediaController::class, 'bulkDelete'])
        ->name('delete_medias.bulk');

    $router->post('medias/restore', [MediaController::class, 'restoreMedia'])
        ->name('medias.restore');

    $router->post('medias/force-delete', [MediaController::class, 'forceDeleteMedia'])
        ->name('medias.force_delete');

    $router->post('medias/move', [MediaController::class, 'moveMedia'])
        ->name('medias.move');

    $router->post('folder-create', [MediaController::class, 'folderCreate'])
        ->name('media_folders.create');

    $router->patch('media-folders/{folder}', [MediaController::class, 'folderRename'])
        ->name('media_folders.update');

    $router->delete('media-folders/{folder}', [MediaController::class, 'folderDelete'])
        ->name('media_folders.delete');

    $router->patch('medias/alt-text/{media}', [MediaController::class, 'updateAltText'])
        ->name('media_alt_text.create');
});

// Without Permissions

Route::group(['prefix' => 'ecommerce'], function (Router $router) {
    $router->get('media-folders', [MediaController::class, 'allFolders'])
        ->name('media_folders.view');
});
