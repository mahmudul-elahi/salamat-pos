<?php

declare(strict_types=1);

namespace App\Helpers\Traits;

use App\Services\Upload\PastedPictureUploader;

/**
 * For models with editor texts: pictures pasted into them are uploaded when the model is saved.
 */
trait StoresPastedPictures
{
    /**
     * @return list<string> the columns holding editor texts
     */
    abstract public static function editorTextColumns(): array;

    public static function bootStoresPastedPictures(): void
    {
        static::saving(function ($model): void {
            foreach (static::editorTextColumns() as $column) {
                // Not $model->{$column}: Product answers that with its description from another table
                $text = $model->getAttributes()[$column] ?? null;

                if ($model->isDirty($column) && PastedPictureUploader::hasPastedPicture($text)) {
                    $model->setAttribute($column, app(PastedPictureUploader::class)->replaceIn($text));
                }
            }
        });
    }
}
