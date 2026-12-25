<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Policy for File Center files: authenticated read/download and write
 * (confirm upload, rename/move, delete) for admin/engineer/inspector
 * (viewer read-only).
 */
final class StoredFilePolicy extends CrudPolicy {}
