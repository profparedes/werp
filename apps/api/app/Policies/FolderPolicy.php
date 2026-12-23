<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Política das pastas da Central de Arquivos: leitura autenticada e escrita para
 * admin/engineer/inspector (viewer somente leitura).
 */
final class FolderPolicy extends CrudPolicy {}
