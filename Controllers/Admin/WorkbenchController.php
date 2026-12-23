<?php

namespace App\Apps\CmsproKefu\Controllers\Admin;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Models\QuickReply;
use App\Apps\CmsproKefu\Services\ConfigService;
use App\Apps\CmsproKefu\Services\ConversationService;
use App\Apps\CmsproKefu\Services\MessageService;
use App\Apps\CmsproKefu\Services\RealtimeService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AdminUser;
use Illuminate\Http\Request;

/**
 * 在线客服 · 客服工作台控制器
 *
 * 会话列表 / 消息收发 / 接入 / 转接 / 结束 / 在线状态 / SSE 票据。
 * 实时通道不可用时前端自动走轮询（接口均为幂等查询）。
 */
class WorkbenchController extends Controller
{
    /** 工作台会话列表最大条数 */
    private const LIST_LIMIT = 100;

    public function __construct(
        private readonly ConfigService $config,
        private readonly ConversationService $conversations,
        private readonly MessageService $messages,
        private readonly RealtimeService $realtime
    ) {
    }

    /**
     * 工作台页面
     */
    public function index()
    {
        $admin = auth('admin')->user();
        $adminId = (int) $admin->id;

        return view('cmspro.kefu::Admin.workbench.index', [
            'adminId' => $adminId,
            'adminName' => (string) ($admin->name ?: $admin->username),
            'myAgent' => Agent::where('admin_id', $adminId)->first(),
        ]);
    }

    /**
     * 概览：统计数据、我的坐席状态、实时通道能力
     */
    public function overview()
    {
        $adminId = $this->adminId();
        $agent = Agent::where('admin_id', $adminId)->first();
        $servingCounts = Conversation::serving()
            ->selectRaw('agent_admin_id, COUNT(*) as c')
            ->groupBy('agent_admin_id')
            ->pluck('c', 'agent_admin_id')
            ->toArray();

        return ApiResponse::success([
            'stats' => $this->conversations->stats(),
            'my_agent' => $agent ? $this->agentPayload($agent, [], $servingCounts, $adminId) : null,
            'poll_interval' => max(3, $this->config->int('poll_interval', 8)),
            'sse' => [
                'available' => $this->realtime->isAvailable(),
                'path' => $this->realtime->ssePublicPath(),
            ],
        ]);
    }

    /**
     * 工作台会话列表
     *
     * scope: active（进行中）/ waiting / robot / serving / mine / closed
     */
    public function conversations(Request $request)
    {
        $adminId = $this->adminId();
        $scope = (string) $request->input('scope', 'active');
        $keyword = trim((string) $request->input('keyword', ''));

        $query = Conversation::query();

        switch ($scope) {
            case 'waiting':
                $query->where('status', Conversation::STATUS_WAITING);
                break;
            case 'robot':
                $query->where('status', Conversation::STATUS_ROBOT);
                break;
            case 'serving':
                $query->where('status', Conversation::STATUS_SERVING);
                break;
            case 'mine':
                $query->where('status', Conversation::STATUS_SERVING)->where('agent_admin_id', $adminId);
                break;
            case 'closed':
                $query->where('status', Conversation::STATUS_CLOSED);
                break;
            case 'active':
            default:
                $query->whereIn('status', Conversation::ACTIVE_STATUSES);
                $scope = 'active';
        }

        if ($keyword !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $keyword) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('conversation_no', 'like', $like)
                    ->orWhere('visitor_name', 'like', $like)
                    ->orWhere('visitor_contact', 'like', $like);
            });
        }

        if ($scope === 'closed') {
            $query->orderByDesc('closed_at')->orderByDesc('id');
        } else {
            $query->orderByDesc('last_message_at')->orderByDesc('id');
        }

        $items = $query->limit(self::LIST_LIMIT)->get();
        $names = $this->adminNames($items->pluck('agent_admin_id')->filter()->all());

        return ApiResponse::success([
            'scope' => $scope,
            'items' => $items->map(fn (Conversation $c) => $this->listItem($c, $names, $adminId))->all(),
            'stats' => $this->conversations->stats(),
        ]);
    }

    /**
     * 工作台拉取会话消息（打开会话时 after_id=0 拉最近历史，之后按 after_id 增量）
     */
    public function messages($id, Request $request)
    {
        $adminId = $this->adminId();
        $conversation = Conversation::find((int) $id);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }

        $afterId = max(0, (int) $request->input('after_id', 0));
        $messages = $this->messages->listMessages($conversation, $afterId);

        // 接待中且归属自己：查看即视为已读
        if ($conversation->status === Conversation::STATUS_SERVING && (int) $conversation->agent_admin_id === $adminId) {
            $this->messages->markReadByAgent($conversation);
        }
        $conversation->refresh();

        $names = $this->adminNames([$conversation->agent_admin_id]);

        return ApiResponse::success([
            'conversation' => $this->detailItem($conversation, $names, $adminId),
            'messages' => $messages->toArray(),
            'queue_position' => $this->conversations->queuePosition($conversation),
        ]);
    }

    /**
     * 接入会话
     */
    public function claim($id)
    {
        $res = $this->conversations->claim((int) $id, $this->adminId());
        if (($res['code'] ?? -1) === 0) {
            $conversation = Conversation::find((int) $id);
            if ($conversation) {
                $res['data'] = [
                    'conversation' => $this->detailItem($conversation, $this->adminNames([$conversation->agent_admin_id]), $this->adminId()),
                ];
            }
        }

        return $res;
    }

    /**
     * 客服回复消息
     */
    public function send($id, Request $request)
    {
        $res = $this->messages->sendByAgent((int) $id, $this->adminId(), (string) $request->input('content', ''));
        if (($res['code'] ?? -1) === 0) {
            $conversation = Conversation::find((int) $id);
            if ($conversation) {
                $res['data']['conversation'] = $this->listItem(
                    $conversation,
                    $this->adminNames([$conversation->agent_admin_id]),
                    $this->adminId()
                );
            }
        }

        return $res;
    }

    /**
     * 客服侧已读
     */
    public function read($id)
    {
        $adminId = $this->adminId();
        $conversation = Conversation::find((int) $id);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }
        if ($conversation->status === Conversation::STATUS_SERVING && (int) $conversation->agent_admin_id === $adminId) {
            $this->messages->markReadByAgent($conversation);
        }

        return ApiResponse::success(['conversation' => $this->listItem($conversation->fresh(), $this->adminNames([$conversation->agent_admin_id]), $adminId)]);
    }

    /**
     * 转接会话给其他坐席
     */
    public function transfer($id, Request $request)
    {
        $adminId = $this->adminId();
        $conversation = Conversation::find((int) $id);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }
        if ((int) $conversation->agent_admin_id !== $adminId) {
            return ApiResponse::error(40303, '该会话未分配给您，无法转接');
        }

        $res = $this->conversations->transfer((int) $id, (int) $request->input('to_admin_id', 0), $adminId);
        if (($res['code'] ?? -1) === 0) {
            $fresh = Conversation::find((int) $id);
            if ($fresh) {
                $res['data'] = [
                    'conversation' => $this->detailItem($fresh, $this->adminNames([$fresh->agent_admin_id]), $adminId),
                ];
            }
        }

        return $res;
    }

    /**
     * 结束会话
     */
    public function close($id)
    {
        $adminId = $this->adminId();
        $conversation = Conversation::find((int) $id);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }
        // 仅负责该会话的客服（或尚未被人工接入的会话）可结束
        if ($conversation->agent_admin_id !== null && (int) $conversation->agent_admin_id !== $adminId) {
            return ApiResponse::error(40303, '该会话由其他客服接待，无法结束');
        }

        $res = $this->conversations->close((int) $id, 'agent');
        if (($res['code'] ?? -1) === 0) {
            $fresh = Conversation::find((int) $id);
            if ($fresh) {
                $res['data'] = [
                    'conversation' => $this->listItem($fresh, $this->adminNames([$fresh->agent_admin_id]), $adminId),
                ];
            }
        }

        return $res;
    }

    /**
     * 坐席列表（转接下拉与工作台展示）
     */
    public function agents()
    {
        $adminId = $this->adminId();
        $agents = Agent::orderBy('sort')->orderBy('id')->get();
        $names = $this->adminNames($agents->pluck('admin_id')->all());
        $servingCounts = Conversation::serving()
            ->selectRaw('agent_admin_id, COUNT(*) as c')
            ->groupBy('agent_admin_id')
            ->pluck('c', 'agent_admin_id')
            ->toArray();

        return ApiResponse::success([
            'agents' => $agents->map(fn (Agent $a) => $this->agentPayload($a, $names, $servingCounts, $adminId))->all(),
        ]);
    }

    /**
     * 启用中的快捷回复（工作台侧栏）
     */
    public function quickReplies()
    {
        $items = QuickReply::enabled()
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'group_name', 'title', 'content', 'sort']);

        return ApiResponse::success(['items' => $items->toArray()]);
    }

    /**
     * SSE 订阅票据（工作台频道）
     */
    public function sseTicket()
    {
        return ApiResponse::success([
            'available' => $this->realtime->isAvailable(),
            'path' => $this->realtime->ssePublicPath(),
            'ticket' => $this->realtime->issueTicket($this->realtime->channelForWorkbench(), 600),
        ]);
    }

    /**
     * 心跳：坐席在线时刷新活跃时间，并尝试接起排队的会话
     */
    public function heartbeat()
    {
        $adminId = $this->adminId();
        $agent = Agent::where('admin_id', $adminId)->first();

        if ($agent) {
            if ($agent->status === Agent::STATUS_ONLINE) {
                $agent->last_online_at = now();
                $agent->save();
                $this->drainWaitingQueue();
            } elseif ($agent->status === Agent::STATUS_BUSY) {
                $agent->last_online_at = now();
                $agent->save();
            }
        }

        $servingCounts = Conversation::serving()
            ->selectRaw('agent_admin_id, COUNT(*) as c')
            ->groupBy('agent_admin_id')
            ->pluck('c', 'agent_admin_id')
            ->toArray();

        return ApiResponse::success([
            'stats' => $this->conversations->stats(),
            'my_agent' => $agent ? $this->agentPayload($agent->fresh(), $this->adminNames([$adminId]), $servingCounts, $adminId) : null,
        ]);
    }

    /**
     * 切换我的坐席在线状态（online / busy / offline）
     */
    public function status(Request $request)
    {
        $adminId = $this->adminId();
        $status = (string) $request->input('status', '');
        if (! array_key_exists($status, Agent::STATUS_LABELS)) {
            return ApiResponse::error(40001, '无效的坐席状态');
        }

        $agent = Agent::where('admin_id', $adminId)->first();
        if (! $agent) {
            return ApiResponse::error(40302, '您还不是客服坐席，请先在「客服坐席」中添加自己');
        }

        $agent->status = $status;
        $agent->last_online_at = now();
        $agent->save();

        // 上线后尝试把排队中的访客分配给可用坐席
        if ($status === Agent::STATUS_ONLINE) {
            $this->drainWaitingQueue();
        }

        // 通知其他坐席刷新坐席状态
        $this->realtime->publish($this->realtime->channelForWorkbench(), 'update', [
            'conversation_id' => 0,
            'type' => 'agent',
            'status' => $status,
        ]);

        $servingCounts = Conversation::serving()
            ->selectRaw('agent_admin_id, COUNT(*) as c')
            ->groupBy('agent_admin_id')
            ->pluck('c', 'agent_admin_id')
            ->toArray();

        return ApiResponse::success([
            'my_agent' => $this->agentPayload($agent->fresh(), $this->adminNames([$adminId]), $servingCounts, $adminId),
        ], '状态已切换为「' . Agent::STATUS_LABELS[$status] . '」');
    }

    // ══ 内部辅助 ═══════════════════════════════════════════════

    /**
     * 尝试接起排队中的访客会话（最多循环 10 次，无可分配坐席即停）
     */
    protected function drainWaitingQueue(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $next = Conversation::waiting()->orderBy('id')->first();
            if (! $next) {
                return;
            }
            if (! $this->conversations->tryAssign($next)) {
                return;
            }
        }
    }

    protected function adminId(): int
    {
        return (int) auth('admin')->id();
    }

    /**
     * 批量取管理员显示名
     *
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

    /**
     * 访客展示名（未留称呼时用令牌前缀生成临时标识）
     */
    protected function visitorDisplayName(Conversation $c): string
    {
        if (trim((string) $c->visitor_name) !== '') {
            return (string) $c->visitor_name;
        }

        return '访客' . strtoupper(substr((string) $c->visitor_token, 0, 4));
    }

    /**
     * 会话列表项载荷
     *
     * @param array<int, string> $names
     * @return array<string, mixed>
     */
    protected function listItem(Conversation $c, array $names = [], int $adminId = 0): array
    {
        $agentId = (int) $c->agent_admin_id;
        // 日期统一取模型序列化结果（casts 与 serializeDate 已输出 Y-m-d H:i:s），避免手工二次 format
        $serialized = $c->toArray();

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
            'last_message_preview' => (string) $c->last_message_preview,
            'last_message_at' => $serialized['last_message_at'] ?? null,
            'last_sender_type' => (string) $c->last_sender_type,
            'agent_unread' => (int) $c->agent_unread,
            'visitor_unread' => (int) $c->visitor_unread,
            'rating' => (int) $c->rating,
            'is_mine' => $c->status === Conversation::STATUS_SERVING && $agentId === $adminId,
            'is_closed' => $c->isClosed(),
            'wait_minutes' => $this->waitMinutes($c),
            'create_time' => $serialized['create_time'] ?? null,
            'closed_at' => $serialized['closed_at'] ?? null,
        ];
    }

    /**
     * 会话详情载荷（列表项 + 详情字段）
     *
     * @param array<int, string> $names
     * @return array<string, mixed>
     */
    protected function detailItem(Conversation $c, array $names = [], int $adminId = 0): array
    {
        $serialized = $c->toArray();

        return array_merge($this->listItem($c, $names, $adminId), [
            'visitor_user_id' => $c->user_id ? (int) $c->user_id : null,
            'rating_comment' => (string) $c->rating_comment,
            'rated_at' => $serialized['rated_at'] ?? null,
            'close_reason' => (string) $c->close_reason,
        ]);
    }

    /**
     * 等待人工的排队时长（分钟），非等待状态返回 0
     */
    protected function waitMinutes(Conversation $c): int
    {
        if ($c->status !== Conversation::STATUS_WAITING || ! $c->create_time) {
            return 0;
        }

        return intdiv(max(0, now()->getTimestamp() - $c->create_time->getTimestamp()), 60);
    }

    /**
     * 坐席载荷
     *
     * @param array<int, string> $names
     * @param array<int, mixed>  $servingCounts
     * @return array<string, mixed>
     */
    protected function agentPayload(Agent $a, array $names = [], array $servingCounts = [], int $currentAdminId = 0): array
    {
        $adminId = (int) $a->admin_id;
        // 日期统一取模型序列化结果（casts 与 serializeDate 已输出 Y-m-d H:i:s），避免手工二次 format
        $serialized = $a->toArray();

        return [
            'id' => (int) $a->id,
            'admin_id' => $adminId,
            'admin_name' => $names[$adminId] ?? '',
            'nickname' => (string) $a->nickname,
            'avatar' => (string) $a->avatar,
            'status' => (string) $a->status,
            'status_label' => Agent::STATUS_LABELS[$a->status] ?? '未知',
            'max_sessions' => (int) $a->max_sessions,
            'serving_count' => (int) ($servingCounts[$adminId] ?? 0),
            'total_sessions' => (int) $a->total_sessions,
            'last_online_at' => $serialized['last_online_at'] ?? null,
            'is_me' => $adminId === $currentAdminId,
            'is_available' => $a->isAvailable(),
        ];
    }
}