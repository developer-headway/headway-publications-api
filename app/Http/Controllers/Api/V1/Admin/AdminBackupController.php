<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\HeadwayException;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\BackupService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class AdminBackupController
{
    public function download(
        Request $request,
        AuthService $auth,
        BackupService $backups,
        AuditService $audit
    ) {
        $admin = $request->attributes->get('headway_user');
        $audit->limit('backup:'.$admin->id, 3, 3600000);

        if (! $auth->verifyPassword((string) $request->input('password', ''), $admin->password_hash, (int) $admin->id)) {
            throw new HeadwayException(403, 'સંચાલકનો હાલનો પાસવર્ડ આપો.');
        }

        $encrypted = $backups->createEncryptedBackup();
        $audit->log((int) $admin->id, 'backup_download');

        $filename = 'headway-backup-'.ApiResponse::nowMs().'.hbsbak';

        return response($encrypted, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}

