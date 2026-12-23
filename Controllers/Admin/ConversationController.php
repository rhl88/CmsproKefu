<?php

namespace App\Apps\CmsproKefu\Controllers\Admin;

use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Models\Message;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AdminUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 在线客服 · 会话记录（只读）
 *
 * 支持按状态、客服、评价、关键词、日期筛选，查看完整对话记录。
 */
class ConversationController extends Controller
{
    /** 单次详情最多返回消息条数 */
    private const DETAIL_MESSAGE_LIMIT = 1000;

    /**
     * 会话记录页面
     */
    public function index()
    {
        return view('cmspro.kefu::Admin.conversations.index');
    }

    /**
     * 会话列表（分页）
     */
    public function list(Request $request)
    {
        $perPage = max(1, min(100, (int) $request->input('per_page', 20)));
        $page = max(1, (int) $request->input('page', 1));

        $query = Conversation::query();

        $status = (string) $request->input('status', '');
        if ($status !== '' && array_key_exists($status, Conversation::STATUS_LABELS)) {
            $query->where('status', $status);
        }

        $agentAdminId = (int) $request->input('agent_admin_id', 0);
        if ($agentAdminId > 0) {
            $query->where('agent_admin_id', $agentAdminId);
        }

        $rated = (string) $request->input('rated', '');
        if ($rated === '1') {
            $query->where('rating', '>', 0);
        } elseif ($rated === '0') {
            $query->where('rating', 0);
        }

        $channel = (string) $request->input('channel', '');
        if (in_array($channel, [Conversation::CHANNEL_WIDGET, Conversation::CHANNEL_WEB], true)) {
            $query->where('channel', $channel);
        }

        $keyword = trim((string) $request->input('keyword', ''));
        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('conversation_no', 'like', $like)
                    ->orWhere('visitor_name', 'like', $like)
                    ->orWhere('visitor_contact', 'like', $like)
                    ->orWhere('last_message_preview', 'like', $like);
            });
        }

        $startDate = trim((string) $request->input('start_date', ''));
        if ($startDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $query->where('create_time', '>=', $startDate . ' 00:00:00');
        }
        $endDate = trim((string) $request->input('end_date', ''));
        if ($endDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $query->where('create_time', '<=', $endDate . ' 23:59:59');
        }

        $total = (clone $query)->count();
        $items = $query->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get();

        $names = $this->adminNames($items->pluck('agent_admin_id')->filter()->all());
        $messageCounts = Message::whereIn('conversation_id', $items->pluck('id')->all())
            ->selectRaw('conversation_id, COUNT(*) as c')
            ->groupBy('conversation_id')
            ->pluck('c', 'conversation_id')
            ->toArray();

        return ApiResponse::success([
            'items' => $items->map(fn (Conversation $c) => $this->rowPayload($c, $names, $messageCounts))->all(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    /**
     * 会话详情（含会话信息与评价）
     */
    public function detail($id)
    {
        $conversation = Conversation::find((int) $id);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }

        $names = $this->adminNames([$conversation->agent_admin_id]);

        return ApiResponse::success([
            'conversation' => $this->detailPayload($conversation, $names),
            'messages' => $this->messagesPayload($conversation),
        ]);
    }

    /**
     * 会话消息列表（详情弹窗使用）
     */
    public function messages($id)
    {
        $conversation = Conversation::find((int) $id);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }

        return ApiResponse::success([
            'conversation_id' => (int) $conversation->id,
            'messages' => $this->messagesPayload($conversation),
        ]);
    }

    // ══ 内部辅助 ═══════════════════════════════════════════════

    /**
     * @param array<int, string> $names
     * @param array<int, mixed>  $messageCounts
     * @return array<string, mixed>
     */
    protected function rowPayload(Conversation $c, array $names = [], array $messageCounts = []): array
    {
        $agentId = (int) $c->agent_admin_id;

        return [
            'id' => (int) $c->id,
            'conversation_no' => (string) $c->conversation_no,
            'channel' => (string) $c->channel,
            'status' => (string) $c->status,
            'status_label' => $c->status_label,
            'visitor_name' => $this->visitorDisplayName($c),
            'visitor_contact' => (string) $c->visitor_contact,
            'source_url' => (string) $c->source_url,
            'agent_admin_id' => $agentId ?: null,
            'agent_name' => $agentId && isset($names[$agentId]) ? $names[$agentId] : '',
            'message_count' => (int) ($messageCounts[$c->id] ?? 0),
            'last_message_preview' => (string) $c->last_message_preview,
            'last_message_at' => $c->last_message_at?->format('Y-m-d H:i:s'),
            'rating' => (int) $c->rating,
            'create_time' => $c->create_time?->format('Y-m-d H:i:s'),
            'closed_at' => $c->closed_at?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array<int, string> $names
     * @return array<string, mixed>
     */
    protected function detailPayload(Conversation $c, array $names = []): array
    {
        $row = $this->rowPayload($c, $names);
        $row['visitor_user_id'] = $c->user_id ? (int) $c->user_id : null;
        $row['visitor_token_prefix'] = substr((string) $c->visitor_token, 0, 6);
        $row['close_reason'] = (string) $c->close_reason;
        $row['rating_comment'] = (string) $c->rating_comment;
        $row['rated_at'] = $c->rated_at?->format('Y-m-d H:i:s');
        $row['duration_seconds'] = $this->durationSeconds($c);

        return $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function messagesPayload(Conversation $c): array
    {
        return Message::where('conversation_id', $c->id)
            ->orderBy('id')
            ->limit(self::DETAIL_MESSAGE_LIMIT)
            ->get()
            ->map(fn (Message $m) => [
                'id' => (int) $m->id,
                'sender_type' => (string) $m->sender_type,
                'sender_id' => $m->sender_id ? (int) $m->sender_id : null,
                'msg_type' => (string) $m->msg_type,
                'content' => (string) $m->content,
                'meta' => $m->meta,
                'is_read' => (int) $m->is_read,
                'create_time' => $m->create_time?->format('Y-m-d H:i:s'),
            ])
            ->all();
    }

    protected function durationSeconds(Conversation $c): int
    {
        if (! $c->create_time) {
            return 0;
        }
        $end = $c->closed_at ?: now();

        return max(0, $end->getTimestamp() - $c->create_time->getTimestamp());
    }

    protected function visitorDisplayName(Conversation $c): string
    {
        if (trim((string) $c->visitor_name) !== '') {
            return (string) $c->visitor_name;
        }

        return '访客' . strtoupper(substr((string) $c->visitor_token, 0, 4));
    }

    /**
     * @param array<int, mixed> $ids
     * @return array<int, string>
     */
    protected function adminNames(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }

        $map = [];
        foreach (AdminUser::whereIn('id', $ids)->get(['id', 'name', 'username']) as $u) {
            $map[(int) $u->id] = (string) ($u->name ?: $u->username);
        }

        return $map;
    }
}