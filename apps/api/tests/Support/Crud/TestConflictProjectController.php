<?php

declare(strict_types=1);

namespace Tests\Support\Crud;

/**
 * Controller used to verify integrity conflict handling (409) in the base
 * layer, without the "normal" Form Request uniqueness rules.
 */
final class TestConflictProjectController extends TestProjectController
{
    protected function storeRequestClass(): string
    {
        return TestLooseProjectRequest::class;
    }
}
