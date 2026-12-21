<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Política do módulo Projetos/OS: leitura autenticada e escrita para
 * admin/engineer/inspector (viewer somente leitura), conforme o padrão
 * definido em WERP-019.
 */
final class ProjectPolicy extends CrudPolicy {}
