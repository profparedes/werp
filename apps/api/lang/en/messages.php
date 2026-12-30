<?php

return [

    'errors' => [
        'validation' => 'The provided data is invalid.',
        'unauthenticated' => 'Unauthenticated.',
        'forbidden' => 'Access denied.',
        'not_found' => 'Resource not found.',
        'bad_request' => 'Invalid request.',
        'method_not_allowed' => 'HTTP method not allowed for this route.',
        'conflict' => 'Conflict with the current state of the resource.',
        'too_many_requests' => 'Too many requests. Please try again later.',
        'http_error' => 'Error processing the request.',
        'internal' => 'Internal server error.',
        'inactive_user' => 'User is inactive.',
        'invalid_tenant' => 'Invalid user or tenant.',
        'cron_secret' => 'Invalid or missing cron secret.',
        'storage_quota' => 'Storage quota exceeded.',
        'duplicate_record' => 'A record with the provided values already exists.',
        'integrity_constraint' => 'Operation violates a data integrity constraint.',
        'file_duplicate' => 'A file with this file_id or storage_key already exists.',
        'file_duplicate_generic' => 'A file with the provided values already exists.',
        'file_in_use' => 'The file cannot be deleted while active links exist. Remove the links in the "Linked to" section before deleting.',
        'file_link_exists' => 'File is already linked to this entity.',
        'file_link_duplicate' => 'This file is already linked to this entity.',
        'folder_not_empty' => 'The folder cannot be deleted while it has subfolders or active files.',
        'folder_duplicate' => 'A folder with this name or linked to this module already exists.',
        'eps_has_ieis_and_joints' => 'The EPS cannot be deleted because linked IEIS and joints exist.',
        'eps_has_ieis' => 'The EPS cannot be deleted because linked IEIS exist.',
        'eps_has_joints' => 'The EPS cannot be deleted because linked joints exist.',
        'rqs_has_joints' => 'The RQS cannot be deleted because linked joints exist.',
        'rqps_has_eps' => 'The RQPS cannot be deleted because linked EPS exist.',
        'joint_has_inspections' => 'The joint cannot be deleted because linked inspections exist.',
    ],

    'validation' => [
        'settings' => [
            'hidden_columns_not_allowed' => 'The selected column does not exist in the module or cannot be hidden.',
            'at_least_one_field' => 'Provide at least one of the fields is_enabled or hidden_columns.',
            'duplicate_module' => 'The same module cannot appear more than once in the batch.',
        ],
        'file' => [
            'invalid_storage_key' => 'Invalid storage_key: use tenants/{tenant_id}/{uuid}.{ext} with an allowed extension (pdf, png, jpg, or jpeg).',
            'storage_key_foreign_tenant' => 'storage_key does not belong to the current tenant.',
            'storage_key_file_mismatch' => 'storage_key does not match the provided file_id.',
            'storage_key_mime_mismatch' => 'The storage_key extension does not match the provided mime_type.',
            'not_found_in_storage' => 'The file was not found in Storage. Upload the binary before confirming.',
            'size_mismatch' => 'The provided size (%d bytes) does not match the uploaded file (%d bytes).',
        ],
        'file_link' => [
            'entity_not_found' => 'The provided entity does not exist in the module or has been deleted.',
        ],
        'folder' => [
            'duplicate_name' => 'A folder with this name already exists in this location.',
            'move_into_self' => 'The folder cannot be moved into itself.',
            'move_into_descendant' => 'The folder cannot be moved into one of its subfolders.',
        ],
        'equipment' => [
            'calibration_expiration_before_last' => 'The calibration expiration must be equal to or later than the last calibration date.',
        ],
        'joint' => [
            'inspection_date_before_weld' => 'The inspection date must be equal to or later than the weld date.',
        ],
        'project' => [
            'end_date_before_start' => 'The expected end date must be equal to or later than the start date.',
        ],
        'rqps' => [
            'expiration_before_issue' => 'The expiration date must be equal to or later than the issue date.',
        ],
        'rqs' => [
            'expiration_before_issue' => 'The expiration date must be equal to or later than the issue date.',
        ],
    ],

    'attributes' => [
        'login' => [
            'email' => 'email',
            'password' => 'password',
            'device_name' => 'device name',
            'token_name' => 'token name',
        ],
        'settings' => [
            'module_key' => 'module',
            'is_enabled' => 'enabled',
            'hidden_columns' => 'hidden columns',
            'hidden_column' => 'hidden column',
            'modules' => 'modules',
        ],
    ],

    'databook' => [
        'warnings' => [
            'signed_url_failed' => 'Could not generate the signed URL for file "%s".',
            'pdf_too_large' => 'The PDF "%s" (%s) exceeds the individual limit of %s and was left out of the ZIP; it is available through the signed link in the manifest.',
            'pdf_missing_object' => 'The PDF "%s" was not found in Storage and was left out of the ZIP; it is available through the signed link in the manifest.',
            'limit_count' => 'The limit of %d PDF(s) per Data Book was reached; %d extra PDF(s) were left out of the ZIP and remain available through the signed links in the manifest.',
            'limit_total_bytes' => 'The total limit of %s of PDFs per Data Book was reached; %d PDF(s) were left out of the ZIP and remain available through the signed links in the manifest.',
        ],
        'checklist' => [
            'welder_unknown' => 'welder not provided',
            'rqs_expired' => 'RQS %s for welder "%s" is expired%s.',
            'rqs_expired_suffix' => ' (expires %s)',
            'rqs_suspended' => 'RQS %s for welder "%s" is suspended.',
            'rqs_expires_today' => 'RQS %s for welder "%s" expires today (%s).',
            'rqs_expires_in_days' => 'RQS %s for welder "%s" expires in %d day(s) (%s).',
            'joint_without_rqs' => 'Joint %s has no linked RQS.',
            'joint_rejected' => 'Joint %s is rejected.',
            'joint_without_inspection' => 'Joint %s has no recorded inspection.',
            'inspection_rejected' => 'Inspection %s was rejected.',
            'inspection_pending' => 'Inspection %s is pending a result/report.',
            'missing_attachment' => '%s %s has no linked file/attachment.',
            'no_linked_files' => 'No files are linked to the project or its consolidated records.',
            'document_inspection' => 'Inspection',
        ],
    ],

];
