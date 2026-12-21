<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Política do módulo RQPS: leitura autenticada e escrita para
 * admin/engineer/inspector (viewer somente leitura).
 */
final class RqpsPolicy extends CrudPolicy {}
