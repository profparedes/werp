<?php

declare(strict_types=1);

namespace Tests\Support\Files;

use App\Enums\UserRole;
use App\Models\StoredFile;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Files\StorageKey;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

trait FileCenterTestHelpers
{
    protected function tokenFor(Tenant $tenant, UserRole $role = UserRole::Admin): string
    {
        $user = User::factory()->for($tenant)->create(['role' => $role]);

        return $user->createToken('file-center-test')->plainTextToken;
    }

    protected function asToken(string $token): static
    {
        Auth::forgetGuards();

        return $this->withToken($token);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createStoredFile(Tenant $tenant, array $attributes = []): StoredFile
    {
        $fileId = (string) Str::uuid();
        $mimeType = (string) ($attributes['mime_type'] ?? StorageKey::MIME_PDF);
        $storageKey = (string) (
            $attributes['storage_key']
            ?? StorageKey::generateWithId($tenant->id, $fileId, $mimeType)
        );

        $file = new StoredFile;
        $file->id = $fileId;
        $file->fill(array_merge([
            'tenant_id' => $tenant->id,
            'folder_id' => null,
            'name' => 'arquivo.pdf',
            'storage_key' => $storageKey,
            'mime_type' => $mimeType,
            'size_bytes' => 128,
            'uploaded_by' => null,
        ], $attributes));
        $file->save();

        return $file->refresh();
    }
}
