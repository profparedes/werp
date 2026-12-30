<?php

return [

    'errors' => [
        'validation' => 'Os dados informados são inválidos.',
        'unauthenticated' => 'Não autenticado.',
        'forbidden' => 'Acesso negado.',
        'not_found' => 'Recurso não encontrado.',
        'bad_request' => 'Requisição inválida.',
        'method_not_allowed' => 'Método HTTP não permitido para esta rota.',
        'conflict' => 'Conflito com o estado atual do recurso.',
        'too_many_requests' => 'Muitas requisições. Tente novamente mais tarde.',
        'http_error' => 'Erro ao processar a requisição.',
        'internal' => 'Erro interno do servidor.',
        'inactive_user' => 'Usuário inativo.',
        'invalid_tenant' => 'Usuário ou tenant inválido.',
        'cron_secret' => 'Segredo de cron inválido ou ausente.',
        'storage_quota' => 'Cota de armazenamento excedida.',
        'duplicate_record' => 'Já existe um registro com os valores informados.',
        'integrity_constraint' => 'Operação viola uma restrição de integridade dos dados.',
        'file_duplicate' => 'Um arquivo com este file_id ou storage_key já existe.',
        'file_duplicate_generic' => 'Já existe um arquivo com os valores informados.',
        'file_in_use' => 'Não é possível excluir o arquivo enquanto houver vínculos ativos. Remova os vínculos na seção "Vinculado a" antes de excluir.',
        'file_link_exists' => 'Arquivo já está vinculado a esta entidade.',
        'file_link_duplicate' => 'Este arquivo já está vinculado a esta entidade.',
        'folder_not_empty' => 'Não é possível excluir a pasta enquanto houver subpastas ou arquivos ativos.',
        'folder_duplicate' => 'Já existe uma pasta com este nome ou vinculada a este módulo.',
        'eps_has_ieis_and_joints' => 'Não é possível excluir a EPS porque existem IEIS e juntas vinculadas.',
        'eps_has_ieis' => 'Não é possível excluir a EPS porque existem IEIS vinculadas.',
        'eps_has_joints' => 'Não é possível excluir a EPS porque existem juntas vinculadas.',
        'rqs_has_joints' => 'Não é possível excluir a RQS porque existem juntas vinculadas.',
        'rqps_has_eps' => 'Não é possível excluir a RQPS porque existem EPS vinculadas.',
        'joint_has_inspections' => 'Não é possível excluir a junta porque existem inspeções vinculadas.',
    ],

    'validation' => [
        'settings' => [
            'hidden_columns_not_allowed' => 'A coluna selecionada não existe no módulo ou não pode ser ocultada.',
            'at_least_one_field' => 'Informe ao menos um dos campos is_enabled ou hidden_columns.',
            'duplicate_module' => 'O mesmo módulo não pode aparecer mais de uma vez no lote.',
        ],
        'file' => [
            'invalid_storage_key' => 'storage_key inválido: use tenants/{tenant_id}/{uuid}.{ext} com extensão permitida (pdf, png, jpg ou jpeg).',
            'storage_key_foreign_tenant' => 'storage_key não pertence ao tenant atual.',
            'storage_key_file_mismatch' => 'storage_key não corresponde ao file_id informado.',
            'storage_key_mime_mismatch' => 'A extensão do storage_key não corresponde ao mime_type informado.',
            'not_found_in_storage' => 'O arquivo não foi encontrado no Storage. Envie o binário antes de confirmar.',
            'size_mismatch' => 'O tamanho informado (%d bytes) não corresponde ao arquivo enviado (%d bytes).',
        ],
        'file_link' => [
            'entity_not_found' => 'A entidade informada não existe no módulo ou foi excluída.',
        ],
        'folder' => [
            'duplicate_name' => 'Já existe uma pasta com este nome neste local.',
            'move_into_self' => 'A pasta não pode ser movida para dentro de si mesma.',
            'move_into_descendant' => 'A pasta não pode ser movida para dentro de uma subpasta sua.',
        ],
        'equipment' => [
            'calibration_expiration_before_last' => 'A validade da calibração deve ser igual ou posterior à data da última calibração.',
        ],
        'joint' => [
            'inspection_date_before_weld' => 'A data de inspeção deve ser igual ou posterior à data de soldagem.',
        ],
        'project' => [
            'end_date_before_start' => 'A previsão de término deve ser igual ou posterior à data de início.',
        ],
        'rqps' => [
            'expiration_before_issue' => 'A data de validade deve ser igual ou posterior à data de emissão.',
        ],
        'rqs' => [
            'expiration_before_issue' => 'A data de validade deve ser igual ou posterior à data de emissão.',
        ],
    ],

    'attributes' => [
        'login' => [
            'email' => 'e-mail',
            'password' => 'senha',
            'device_name' => 'nome do dispositivo',
            'token_name' => 'nome do token',
        ],
        'settings' => [
            'module_key' => 'módulo',
            'is_enabled' => 'ativo',
            'hidden_columns' => 'colunas ocultas',
            'hidden_column' => 'coluna oculta',
            'modules' => 'módulos',
        ],
    ],

    'databook' => [
        'warnings' => [
            'signed_url_failed' => 'Não foi possível gerar a URL assinada do arquivo "%s".',
            'pdf_too_large' => 'O PDF "%s" (%s) excede o limite individual de %s e ficou fora do ZIP; está disponível pelo link assinado no manifesto.',
            'pdf_missing_object' => 'O PDF "%s" não foi encontrado no Storage e ficou fora do ZIP; está disponível pelo link assinado no manifesto.',
            'limit_count' => 'Limite de %d PDF(s) por Data Book atingido; %d PDF(s) excedente(s) ficaram fora do ZIP e continuam disponíveis pelos links assinados no manifesto.',
            'limit_total_bytes' => 'Limite total de %s de PDFs por Data Book atingido; %d PDF(s) ficaram fora do ZIP e continuam disponíveis pelos links assinados no manifesto.',
        ],
        'checklist' => [
            'welder_unknown' => 'soldador não informado',
            'rqs_expired' => 'RQS %s do soldador "%s" está vencida%s.',
            'rqs_expired_suffix' => ' (validade %s)',
            'rqs_suspended' => 'RQS %s do soldador "%s" está suspensa.',
            'rqs_expires_today' => 'RQS %s do soldador "%s" vence hoje (%s).',
            'rqs_expires_in_days' => 'RQS %s do soldador "%s" vence em %d dia(s) (%s).',
            'joint_without_rqs' => 'Junta %s não possui RQS vinculada.',
            'joint_rejected' => 'Junta %s está reprovada.',
            'joint_without_inspection' => 'Junta %s não possui inspeção registrada.',
            'inspection_rejected' => 'Inspeção %s foi reprovada.',
            'inspection_pending' => 'Inspeção %s está pendente de resultado/laudo.',
            'missing_attachment' => '%s %s está sem arquivo/anexo vinculado.',
            'no_linked_files' => 'Nenhum arquivo está vinculado ao projeto ou aos registros consolidados.',
            'document_inspection' => 'Inspeção',
        ],
    ],

];
