<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Policy for File Center folders: authenticated read, write for
 * admin/engineer/inspector (viewer read-only).
 */
final class FolderPolicy extends CrudPolicy {}
