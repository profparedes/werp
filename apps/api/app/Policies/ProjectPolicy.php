<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Policy for the Projects/WO module: authenticated read, write for
 * admin/engineer/inspector (viewer read-only).
 */
final class ProjectPolicy extends CrudPolicy {}
