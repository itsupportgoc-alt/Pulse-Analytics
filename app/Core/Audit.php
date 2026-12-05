<?php

declare(strict_types=1);

namespace App\Core;

final class Audit
{
    public static function log(string $action, string $entityType = '', string $entityId = '', string $description = ''): void
    {
        try {
            $userId = $_SESSION['admin_id'] ?? null;
            Database::insert('audit_logs', [
                'admin_user_id' => $userId ?: null,
                'action'        => substr($action, 0, 60),
                'entity_type'   => substr($entityType, 0, 40),
                'entity_id'     => substr($entityId, 0, 64),
                'description'   => substr($description, 0, 500),
                'ip_address'    => substr(client_ip(), 0, 45),
                'user_agent'    => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'created_at'    => now(),
            ]);
        } catch (\Throwable $e) {
            log_exception($e);
        }
    }
}
