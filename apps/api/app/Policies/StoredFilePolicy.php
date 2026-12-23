<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Política dos arquivos da Central de Arquivos: leitura/download autenticados e
 * escrita (confirmar upload, renomear/mover, excluir) para
 * admin/engineer/inspector (viewer somente leitura).
 */
final class StoredFilePolicy extends CrudPolicy {}
