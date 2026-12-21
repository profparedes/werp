<?php

declare(strict_types=1);

namespace Tests\Support\Crud;

/**
 * Controller usado para provar o tratamento de conflitos de integridade (409)
 * da camada base, sem as regras de unicidade do Form Request "normal".
 */
final class TestConflictProjectController extends TestProjectController
{
    protected function storeRequestClass(): string
    {
        return TestLooseProjectRequest::class;
    }
}
