<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Metadados de arquivo da Central de Arquivos. O nome `StoredFile` evita
 * ambiguidade com a facade `Illuminate\Support\Facades\File` e mantém a
 * tabela `files`.
 */
#[Fillable([
    'tenant_id',
    'folder_id',
    'name',
    'storage_key',
    'mime_type',
    'size_bytes',
    'uploaded_by',
])]
class StoredFile extends DomainModel
{
    protected $table = 'files';

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'folder_id');
    }

    /**
     * @return HasMany<FileLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(FileLink::class, 'file_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'deleted_at' => 'datetime',
        ];
    }
}
