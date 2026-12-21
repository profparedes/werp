<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Política do módulo Consumíveis: leitura autenticada e escrita para
 * admin/engineer/inspector (viewer somente leitura), conforme o padrão
 * definido em WERP-019.
 */
final class ConsumablePolicy extends CrudPolicy {}
