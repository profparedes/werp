<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Política do módulo Inspeções: leitura autenticada e escrita para
 * admin/engineer/inspector (viewer somente leitura).
 */
final class InspectionPolicy extends CrudPolicy {}
