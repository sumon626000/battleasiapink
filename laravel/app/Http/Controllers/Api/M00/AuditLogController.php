<?php

namespace App\Http\Controllers\Api\M00;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Foundation (M00) — read-only audit search + CSV export (permission audit.view). No update/delete endpoints by design. */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'audit.view')) {
            return $deny;
        }
        $perPage = max(1, min(200, (int) $request->query('perPage', $request->query('per_page', 25))));
        $page = max(1, (int) $request->query('page', 1));
        $q = $this->filtered($request);
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->forPage($page, $perPage)->get();
        $names = $this->actorNames($rows->pluck('actor_id')->filter()->unique()->all());

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn (AuditLog $a) => $this->serialize($a, $names))->all(),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'actions' => AuditLog::query()->select('action')->distinct()->orderBy('action')->limit(300)->pluck('action')->all(),
            'entityTypes' => AuditLog::query()->whereNotNull('entity_type')->select('entity_type')->distinct()->orderBy('entity_type')->limit(200)->pluck('entity_type')->all(),
        ]]);
    }

    public function export(Request $request): StreamedResponse|JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'audit.view')) {
            return $deny;
        }
        $q = $this->filtered($request);
        $count = (clone $q)->count();
        $max = 50000;
        Audit::log(AdminAccess::actorId($request), 'audit.exported', 'audit_logs', null, [], [], null, [
            'filters' => $request->only(['actor', 'action', 'entityType', 'entityId', 'from', 'to', 'q']),
            'rows' => min($count, $max),
        ]);
        $file = 'audit-log-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($q, $max) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'created_at', 'actor_id', 'actor', 'action', 'entity_type', 'entity_id', 'reason', 'before', 'after', 'meta', 'ip', 'user_agent', 'correlation_id'], ',', '"', '\\');
            $sent = 0;
            $q->orderByDesc('id')->chunk(1000, function ($rows) use ($out, &$sent, $max) {
                $names = $this->actorNames($rows->pluck('actor_id')->filter()->unique()->all());
                foreach ($rows as $a) {
                    if ($sent >= $max) {
                        return false;
                    }
                    fputcsv($out, [
                        $a->id, $a->created_at?->toIso8601String(), $a->actor_id, $names[(string) $a->actor_id] ?? '',
                        $a->action, $a->entity_type, $a->entity_id, $this->csvSafe((string) $a->reason),
                        $a->before ? json_encode($a->before, JSON_UNESCAPED_UNICODE) : '',
                        $a->after ? json_encode($a->after, JSON_UNESCAPED_UNICODE) : '',
                        $a->meta ? json_encode($a->meta, JSON_UNESCAPED_UNICODE) : '',
                        $a->ip, $this->csvSafe((string) $a->user_agent), $a->correlation_id,
                    ], ',', '"', '\\');
                    $sent++;
                }

                return true;
            });
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request): Builder
    {
        $q = AuditLog::query();
        $actor = trim((string) $request->query('actor', ''));
        if ($actor !== '') {
            if (ctype_digit($actor)) {
                $q->where('actor_id', (int) $actor);
            } else {
                $ids = User::where('email', 'like', '%'.$actor.'%')->orWhere('username', 'like', '%'.$actor.'%')->limit(200)->pluck('id');
                $q->whereIn('actor_id', $ids);
            }
        }
        if ($action = trim((string) $request->query('action', ''))) {
            str_ends_with($action, '*') ? $q->where('action', 'like', rtrim($action, '*').'%') : $q->where('action', $action);
        }
        if ($type = trim((string) $request->query('entityType', $request->query('entity_type', '')))) {
            $q->where('entity_type', $type);
        }
        if (($id = trim((string) $request->query('entityId', $request->query('entity_id', '')))) !== '') {
            $q->where('entity_id', $id);
        }
        if ($cid = trim((string) $request->query('correlationId', ''))) {
            $q->where('correlation_id', $cid);
        }
        if ($from = $this->date($request->query('from'))) {
            $q->where('created_at', '>=', $from->startOfDay());
        }
        if ($to = $this->date($request->query('to'))) {
            $q->where('created_at', '<=', $to->endOfDay());
        }
        if (($text = trim((string) $request->query('q', ''))) !== '') {
            $q->where(fn ($w) => $w->where('action', 'like', "%{$text}%")->orWhere('reason', 'like', "%{$text}%")->orWhere('entity_id', $text));
        }

        return $q;
    }

    private function date(mixed $v): ?Carbon
    {
        if (! is_string($v) || $v === '') {
            return null;
        }
        try {
            return Carbon::parse($v);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string,string> */
    private function actorNames(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return User::whereIn('id', $ids)->get(['id', 'username', 'email'])
            ->mapWithKeys(fn ($u) => [(string) $u->id => $u->username.' <'.$u->email.'>'])->all();
    }

    private function serialize(AuditLog $a, array $names): array
    {
        return [
            'id' => (string) $a->id,
            'actorId' => $a->actor_id ? (string) $a->actor_id : null,
            'actorName' => $a->actor_id ? ($names[(string) $a->actor_id] ?? null) : 'system',
            'action' => $a->action,
            'entityType' => $a->entity_type,
            'entityId' => $a->entity_id,
            'before' => $a->before,
            'after' => $a->after,
            'reason' => $a->reason,
            'meta' => $a->meta,
            'ip' => $a->ip,
            'userAgent' => $a->user_agent,
            'correlationId' => $a->correlation_id,
            'createdAt' => $a->created_at?->toIso8601String(),
        ];
    }

    /** Neutralise spreadsheet formula injection. */
    private function csvSafe(string $v): string
    {
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }
}
