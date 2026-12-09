<?php

namespace App\Models;

use App\Services\DigitalFiles;
use App\Services\ImageStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file (kept on a private disk, never publicly reachable) or an external link
 * that buyers of a digital product receive once their order is paid.
 */
class ProductFile extends Model
{
    public const KINDS = ['file' => 'File', 'link' => 'Link'];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['size' => 'integer', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        // Database row first, then the private file (never the other way round).
        static::deleted(function (ProductFile $file) {
            if ($file->path) {
                \Illuminate\Support\Facades\DB::afterCommit(fn () => app(DigitalFiles::class)->delete($file->path));
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isLink(): bool
    {
        return $this->kind === 'link';
    }

    /** "PDF", "ZIP", "LINK". */
    public function format(): string
    {
        if ($this->isLink()) {
            return 'LINK';
        }
        $ext = pathinfo((string) ($this->original_name ?: $this->path), PATHINFO_EXTENSION);

        return $ext !== '' ? strtoupper(substr($ext, 0, 8)) : 'FILE';
    }

    public function sizeLabel(): ?string
    {
        return $this->size ? ImageStorage::humanBytes($this->size) : null;
    }

    /** What the product page lists under "What you get" (never the file's location). */
    public function toStorefront(): array
    {
        return ['name' => $this->name, 'format' => $this->format(), 'size' => $this->sizeLabel(), 'is_link' => $this->isLink()];
    }
}
