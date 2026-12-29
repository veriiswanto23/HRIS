<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->canAccessModule('audit_logs'), 403);

        $action = $request->string('action')->toString();
        $type = $request->string('type')->toString();
        $search = trim($request->string('search')->toString());

        $logs = AuditLog::query()
            ->with('user:id,name,email')
            ->when($action !== '', fn ($q) => $q->where('action', $action))
            ->when($type !== '', fn ($q) => $q->where('auditable_type', $type))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('description', 'ilike', "%{$search}%")
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"));
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'user_name' => $log->user?->name ?? 'Sistem',
                'user_email' => $log->user?->email,
                'user_role' => $log->user_role,
                'action' => $log->action,
                'auditable_type' => $log->auditable_type,
                'auditable_id' => $log->auditable_id,
                'description' => $log->description,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            ]);

        return Inertia::render('AuditLogs/Index', [
            'logs' => $logs,
            'filters' => [
                'action' => $action,
                'type' => $type,
                'search' => $search,
            ],
            'options' => [
                'actions' => AuditLog::select('action')->distinct()->orderBy('action')->pluck('action')->all(),
                'types' => AuditLog::select('auditable_type')->distinct()->orderBy('auditable_type')->pluck('auditable_type')->all(),
            ],
        ]);
    }
}
