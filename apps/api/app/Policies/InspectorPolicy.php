<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Policy for the Inspectors module: authenticated read, write for
 * admin/engineer/inspector (viewer read-only).
 */
final class InspectorPolicy extends CrudPolicy {}
