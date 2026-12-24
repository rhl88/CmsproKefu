<?php

namespace App\Apps\CmsproKefu\Services;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Http\Responses\ApiResponse;
use App\Services\HookManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 在线客服会话服务
 *
 * 负责会话创建/复用、坐席自动分配（最少会话 / 轮询）、坐席手动接入、转接与结束。
 */
class ConversationService
{
    /** 轮询分配游标缓存键（记录上一次分配到的 admin_id） */
    private const RR_CACHE_KEY = 'cmspro.kefu:assign:last_admin';

    public function __construct(
        private readonly ConfigService $config,
        private readonly RealtimeService $realtime
    ) {
    }

    /**
     * 打开（创建或复用）访客会话
     *
     * @param string               $visitorToken 访客令牌
     * @param array<string, mixed> $data         channel / user_id / visitor_name / visitor_contact / source_url
     * @return array{conversation: Conversation, created: bool}
     */
    public function openVisitor(string $visitorToken, array $data = []): array
    {
        $existing = Conversation::ownedByToken($visitorToken)
            ->open()
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            $changed = false;
            if (! empty($data['user_id']) && (int) $existing->user_id !== (int) $data['user_id']) {
                $existing->user_id = (int) $data['user_id'];
                $changed = true;
            }
            if (! empty($data['visitor_name']) && $existing->visitor_name === '') {
                $existing->visitor_name = mb_substr((string) $data['visitor_name'], 0, 50);
                $changed = true;
            }
            if (! empty($data['visitor_contact']) && $existing->visitor_contact === '') {
                $existing->visitor_contact = mb_substr((string) $data['visitor_contact'], 0, 120);
                $changed = true;
            }
            if ($changed) {
                $existing->save();
            }

            // 处于排队状态的会话，若当前有空闲坐席则立刻分配（点击指定客服发起对话时优先分配给该客服）
            if ($existing->status === Conversation::STATUS_WAITING) {
                $this->tryAssign($existing, (int) ($data['agent_id'] ?? 0));
                $existing->refresh();
            }

            return ['conversation' => $existing, 'created' => false];
        }

        $status = Conversation::STATUS_WAITING;
        if ($this->config->isWorkTime() && $this->isRobotReady()) {
            $status = Conversation::STATUS_ROBOT;
        }

        $conversation = Conversation::create([
            'conversation_no' => $this->generateConversationNo(),
            'channel' => in_array($data['channel'] ?? '', [Conversation::CHANNEL_WIDGET, Conversation::CHANNEL_WEB], true)
                ? $data['channel']
                : Conversation::CHANNEL_WIDGET,
            'visitor_token' => $visitorToken,
            'user_id' => ! empty($data['user_id']) ? (int) $data['user_id'] : null,
            'visitor_name' => mb_substr((string) ($data['visitor_name'] ?? ''), 0, 50),
            'visitor_contact' => mb_substr((string) ($data['visitor_contact'] ?? ''), 0, 120),
            'source_url' => mb_substr((string) ($data['source_url'] ?? ''), 0, 500),
            'status' => $status,
            'visitor_unread' => 0,
            'agent_unread' => 0,
            'rating' => 0,
        ]);

        if ($status === Conversation::STATUS_WAITING) {
            $this->tryAssign($conversation, (int) ($data['agent_id'] ?? 0));
            $conversation->refresh();
        }

        $this->fireHook('cmspro.kefu.conversation.created', $conversation);
        $this->publishConversationUpdate($conversation, 'conversation');

        return ['conversation' => $conversation, 'created' => true];
    }

    /**
     * 尝试为等待中的会话分配在线坐席
     *
     * @param int $preferredAgentId 访客指定的客服坐席 ID（0 表示不指定）；指定坐席在线且未满额时优先分配，否则回退自动分配
     * @return Agent|null 被选中的坐席，未分配返回 null
     */
    public function tryAssign(Conversation $conversation, int $preferredAgentId = 0): ?Agent
    {
        if ($conversation->isClosed() || $conversation->status !== Conversation::STATUS_WAITING) {
            return null;
        }
        if ($conversation->agent_admin_id !== null) {
            return null;
        }
        if (! $this->config->isWorkTime()) {
            return null;
        }

        // 各坐席当前接待中的会话数
        $counts = Conversation::serving()
            ->selectRaw('agent_admin_id, COUNT(*) as c')
            ->groupBy('agent_admin_id')
            ->pluck('c', 'agent_admin_id');

        if ($preferredAgentId > 0) {
            $preferred = Agent::find($preferredAgentId);
            if ($preferred
                && $preferred->status === Agent::STATUS_ONLINE
                && (int) ($counts[$preferred->admin_id] ?? 0) < max(1, (int) $preferred->max_sessions)) {
                return $this->assignAgent($conversation, $preferred);
            }
        }

        $agents = Agent::query()
            ->where('status', Agent::STATUS_ONLINE)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->filter(fn (Agent $a) => (int) ($counts[$a->admin_id] ?? 0) < max(1, (int) $a->max_sessions))
            ->values();

        if ($agents->isEmpty()) {
            return null;
        }

        $strategy = (string) $this->config->get('strategy', 'least_busy');
        if ($strategy === 'round_robin') {
            $last = (int) Cache::get(self::RR_CACHE_KEY, 0);
            $picked = $agents->first(fn (Agent $a) => $a->admin_id > $last) ?? $agents->first();
            Cache::forever(self::RR_CACHE_KEY, $picked->admin_id);
        } else {
            $picked = $agents->sort(function (Agent $a, Agent $b) use ($counts) {
                return [
                    (int) ($counts[$a->admin_id] ?? 0),
                    (int) $a->sort,
                    (int) $a->admin_id,
                ] <=> [
                    (int) ($counts[$b->admin_id] ?? 0),
                    (int) $b->sort,
                    (int) $b->admin_id,
                ];
            })->first();
        }

        return $this->assignAgent($conversation, $picked);
    }

    /**
     * 将会话分配给指定坐席（会话归属与累计接待数同成同败），并触达事件与实时通知
     */
    protected function assignAgent(Conversation $conversation, Agent $agent): Agent
    {
        DB::transaction(function () use ($conversation, $agent) {
            $conversation->agent_admin_id = $agent->admin_id;
            $conversation->status = Conversation::STATUS_SERVING;
            $conversation->save();
            $agent->increment('total_sessions');
        });

        $this->fireHook('cmspro.kefu.conversation.assigned', $conversation, $agent);
        $this->publishConversationUpdate($conversation->fresh(), 'status');

        return $agent;
    }

    /**
     * 坐席手动接入会话（工作台点击「接入」）
     */
    public function claim(int $conversationId, int $adminId): array
    {
        $conversation = Conversation::find($conversationId);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }
        if ($conversation->isClosed()) {
            return ApiResponse::error(41001, '会话已结束，无法接入');
        }

        $agent = Agent::where('admin_id', $adminId)->first();
        if (! $agent) {
            return ApiResponse::error(40302, '您还不是客服坐席，请先在「客服坐席」中添加自己');
        }

        if ($conversation->agent_admin_id !== null && (int) $conversation->agent_admin_id !== $adminId) {
            return ApiResponse::error(40901, '该会话已由其他客服接待');
        }

        if ($conversation->status === Conversation::STATUS_SERVING && (int) $conversation->agent_admin_id === $adminId) {
            return ApiResponse::success(['conversation' => $conversation], '已接入该会话');
        }

        DB::transaction(function () use ($conversation, $agent, $adminId) {
            $conversation->agent_admin_id = $adminId;
            $conversation->status = Conversation::STATUS_SERVING;
            $conversation->save();
            $agent->increment('total_sessions');
        });

        // 客服接入后，未读的访客消息由该客服查看
        $this->publishConversationUpdate($conversation->fresh(), 'status');

        return ApiResponse::success(['conversation' => $conversation->fresh()], '已接入该会话');
    }

    /**
     * 将会话转接给其他坐席
     */
    public function transfer(int $conversationId, int $toAdminId, int $operatorAdminId): array
    {
        $conversation = Conversation::find($conversationId);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }
        if ($conversation->isClosed()) {
            return ApiResponse::error(41001, '会话已结束，无法转接');
        }
        if ($conversation->status !== Conversation::STATUS_SERVING) {
            return ApiResponse::error(41002, '仅接待中的会话可以转接');
        }
        if ($toAdminId === $operatorAdminId) {
            return ApiResponse::error(40001, '不能转接给自己');
        }

        $target = Agent::where('admin_id', $toAdminId)->first();
        if (! $target) {
            return ApiResponse::error(40402, '目标客服不存在');
        }

        $previousAdminId = (int) $conversation->agent_admin_id;
        DB::transaction(function () use ($conversation, $target, $toAdminId) {
            $conversation->agent_admin_id = $toAdminId;
            $conversation->save();
            $target->increment('total_sessions');
        });

        // 通知原坐席（会话已转出）、目标坐席与新会话频道
        if ($previousAdminId > 0) {
            $this->realtime->publish($this->realtime->channelForAgent($previousAdminId), 'update', [
                'conversation_id' => $conversation->id,
                'type' => 'status',
            ]);
        }
        $this->publishConversationUpdate($conversation->fresh(), 'status');
        $this->fireHook('cmspro.kefu.conversation.assigned', $conversation, $target);

        return ApiResponse::success(['conversation' => $conversation->fresh()], '已转接给' . $target->nickname);
    }

    /**
     * 结束会话
     */
    public function close(int $conversationId, string $by = 'agent', string $reason = ''): array
    {
        $conversation = Conversation::find($conversationId);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }
        if ($conversation->isClosed()) {
            return ApiResponse::success(['conversation' => $conversation], '会话已结束');
        }

        $conversation->status = Conversation::STATUS_CLOSED;
        $conversation->closed_at = now();
        $conversation->close_reason = $reason !== '' ? $reason : $by;
        $conversation->save();

        $this->publishConversationUpdate($conversation->fresh(), 'status');
        $this->fireHook('cmspro.kefu.conversation.closed', $conversation->fresh());

        // 坐席容量释放后，尝试接起最早的一位排队访客
        $next = Conversation::waiting()->orderBy('id')->first();
        if ($next) {
            $this->tryAssign($next);
        }

        return ApiResponse::success(['conversation' => $conversation->fresh()], '会话已结束');
    }

    /**
     * 访客在排队队列中的位置（1 表示排在最前）
     */
    public function queuePosition(Conversation $conversation): int
    {
        if ($conversation->status !== Conversation::STATUS_WAITING) {
            return 0;
        }

        return Conversation::waiting()->where('id', '<', $conversation->id)->count() + 1;
    }

    /**
     * 取出访客令牌归属的指定会话（校验归属）
     */
    public function findForVisitor(int $conversationId, string $visitorToken): ?Conversation
    {
        return Conversation::where('id', $conversationId)
            ->where('visitor_token', $visitorToken)
            ->first();
    }

    /**
     * 概览统计（工作台顶栏与统计页共用）
     *
     * @return array<string, mixed>
     */
    public function stats(): array
    {
        $todayStart = date('Y-m-d 00:00:00');

        $rated = Conversation::where('rating', '>', 0);

        return [
            'waiting' => Conversation::waiting()->count(),
            'serving' => Conversation::serving()->count(),
            'today_total' => Conversation::where('create_time', '>=', $todayStart)->count(),
            'today_closed' => Conversation::where('closed_at', '>=', $todayStart)->count(),
            'rating_avg' => round((float) (clone $rated)->avg('rating'), 2),
            'rating_count' => (clone $rated)->count(),
            'agents_online' => Agent::where('status', Agent::STATUS_ONLINE)->count(),
        ];
    }

    /**
     * 生成会话编号：KF + 年月日 + 6 位流水号
     */
    public function generateConversationNo(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $no = 'KF' . date('Ymd') . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
            if (! Conversation::where('conversation_no', $no)->exists()) {
                return $no;
            }
        }

        return 'KF' . date('YmdHis') . random_int(100, 999);
    }

    /**
     * 向 SSE 推送会话变化信号
     *
     * SSE 仅作「有新数据」的信号，浏览器收到后自行调用 HTTP 接口拉取增量数据。
     */
    public function publishConversationUpdate(Conversation $conversation, string $type): void
    {
        $payload = [
            'conversation_id' => $conversation->id,
            'status' => $conversation->status,
            'type' => $type,
        ];

        $this->realtime->publish($this->realtime->channelForConversation($conversation->id), 'update', $payload);
        $this->realtime->publish($this->realtime->channelForWorkbench(), 'update', $payload);

        if ($conversation->agent_admin_id) {
            $this->realtime->publish(
                $this->realtime->channelForAgent((int) $conversation->agent_admin_id),
                'update',
                $payload
            );
        }
    }

    /**
     * 机器人是否就绪（延迟解析避免循环依赖）
     */
    protected function isRobotReady(): bool
    {
        try {
            return (bool) $this->config->bool('robot_enabled', false)
                && app(RobotService::class)->available();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * 触发应用自定义 Action 钩子（异常不干扰主流程）
     */
    protected function fireHook(string $hook, mixed ...$args): void
    {
        try {
            app(HookManager::class)->doAction($hook, ...$args);
        } catch (\Throwable) {
            // 钩子异常不影响业务主流程
        }
    }
}