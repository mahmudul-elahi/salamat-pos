<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Pos\Blog\BlogPost;
use App\Models\Pos\Description\LongDescription;
use App\Models\Pos\News\News;
use App\Models\Pos\Product\Product;
use App\Services\Upload\PastedPictureUploader;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Cleans texts saved before pasted pictures were uploaded on save. Safe to run again.
 */
class ExtractPastedPicturesCommand extends Command
{
    protected $signature = 'pictures:extract-pasted
        {--only= : blog, news, description or product}
        {--dry-run : List the texts without changing them}';

    protected $description = 'Upload pictures pasted into blog, news and product texts, and link to them instead';

    private const array MODELS = [
        'blog' => BlogPost::class,
        'news' => News::class,
        'description' => LongDescription::class,
        'product' => Product::class,
    ];

    public function handle(PastedPictureUploader $uploader): int
    {
        $only = $this->option('only');

        if ($only !== null && ! isset(self::MODELS[$only])) {
            $this->error('Unknown type. Use: '.implode(', ', array_keys(self::MODELS)));

            return self::INVALID;
        }

        $unfinished = 0;

        foreach ($only === null ? self::MODELS : [$only => self::MODELS[$only]] as $type => $model) {
            foreach ($model::editorTextColumns() as $column) {
                foreach ($model::query()->where($column, 'like', '%data:image/%')->pluck('id') as $id) {
                    $unfinished += $this->clean($uploader, $type, $model::query()->findOrFail($id), $column) ? 0 : 1;
                }
            }
        }

        return $unfinished === 0 || $this->option('dry-run') ? self::SUCCESS : self::FAILURE;
    }

    private function clean(PastedPictureUploader $uploader, string $type, Model $record, string $column): bool
    {
        $before = (string) $record->getRawOriginal($column);

        if ($this->option('dry-run')) {
            $this->line(sprintf('%s %d: %d KB', $type, $record->getKey(), strlen($before) / 1024));

            return false;
        }

        $after = $uploader->replaceIn($before);

        // Keeps updated_at (the sitemap uses it) and skips a text someone saved in the meantime
        $saved = $after !== $before && $record->newQueryWithoutScopes()
            ->whereKey($record->getKey())
            ->where('updated_at', $record->getRawOriginal('updated_at'))
            ->toBase()
            ->update([$column => $after]) === 1;

        if ($saved) {
            $page = $record instanceof LongDescription ? $record->model()->first() : $record;

            if ($page && method_exists($page, 'revalidateFrontendCache')) {
                $page->revalidateFrontendCache();
            }
        }

        $done = $saved && ! PastedPictureUploader::hasPastedPicture($after);
        $this->line(sprintf('%s %d: %d KB -> %d KB%s', $type, $record->getKey(), strlen($before) / 1024, strlen($after) / 1024, $done ? '' : ' (NOT finished)'));

        return $done;
    }
}
