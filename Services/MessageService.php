<?php

namespace App\Apps\CmsproKefu\Services;

use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Models\Message;
use App\Http\Responses\ApiResponse;
use App\Services\HookManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 在线客服消息服务
 *
 * 负责消息落库、会话摘要与未读数维护、访客频控、敏感词检测与 SSE 信号推送。
 */
class MessageService
{
    /** 会话列表摘要最大长度 */
    private const PREVIEW_MAX_LENGTH = 60;

    /** 增量拉取单次最大条数 */
    private const INCREMENTAL_LIMIT = 200;

    public function __construct(
        private readonly ConfigService $config,
        private readonly RealtimeService $realtime
    ) {
    }

    /**
     * 追加一条消息并更新会话摘要与未读数
     *
     * @param array<string, mixed> $meta
     */
    public function append(
        Conversation $conversation,
        string $senderType,
        ?int $senderId,
        string $msgType,
        string $content,
        array $meta = []
    ): Message {
        // 消息落库与会话摘要/未读数更新必须同成同败，避免出现「有新消息但摘要未变」的脏状态
        return DB::transaction(function () use ($conversation, $senderType, $senderId, $msgType, $content, $meta) {
            $message = Message::create([
                'conversation_id' => $conversation->id,
                'sender_type' => $senderType,
                'sender_id' => $senderId,
                'msg_type' => $msgType,
                'content' => $content,
                'meta' => $meta !== [] ? $meta : null,
                'is_read' => 0,
            ]);

            $conversation->last_message_at = now();
            $conversation->last_message_preview = $this->preview($content, $msgType);
            $conversation->last_sender_type = $senderType;

            if ($senderType === Message::SENDER_VISITOR) {
                $conversation->agent_unread = (int) $conversation->agent_unread + 1;
            } else {
                $conversation->visitor_unread = (int) $conversation->visitor_unread + 1;
            }
            $conversation->save();

            return $message;
        });
    }

    /**
     * 访客发送消息
     */
    public function sendByVisitor(Conversation $conversation, string $content): array
    {
        if ($conversation->isClosed()) {
            return ApiResponse::error(41001, '会话已结束，请重新发起咨询');
        }

        $content = trim($content);
        $maxLength = max(1, $this->config->int('max_content_length', 1000));

        if ($content === '') {
            return ApiResponse::error(42201, '消息内容不能为空');
        }
        if (mb_strlen($content) > $maxLength) {
            return ApiResponse::error(42202, '消息内容不能超过 ' . $maxLength . ' 个字符');
        }
        if (! $this->checkRateLimit($conversation->visitor_token)) {
            return ApiResponse::error(42901, '发送过于频繁，请稍后再试');
        }
        if (! $this->passSensitive($content)) {
            return ApiResponse::error(42203, '消息包含敏感内容，请修改后再发送');
        }

        $message = $this->append($conversation, Message::SENDER_VISITOR, null, Message::TYPE_TEXT, $content);
        $this->publishUpdate($conversation->fresh(), 'message');
        $this->fireHook('cmspro.kefu.message.sent', $conversation, $message);

        return ApiResponse::success([
            'message' => $message->toArray(),
            'conversation' => $this->conversationPayload($conversation->fresh()),
        ], '发送成功');
    }

    /**
     * 客服回复消息
     */
    public function sendByAgent(int $conversationId, int $adminId, string $content): array
    {
        $conversation = Conversation::find($conversationId);
        if (! $conversation) {
            return ApiResponse::error(40401, '会话不存在');
        }
        if ($conversation->isClosed()) {
            return ApiResponse::error(41001, '会话已结束，无法回复');
        }
        if ($conversation->status !== Conversation::STATUS_SERVING) {
            return ApiResponse::error(41002, '请先接入该会话再回复');
        }
        if ((int) $conversation->agent_admin_id !== $adminId) {
            return ApiResponse::error(40303, '该会话未分配给您，无法回复');
        }

        $content = trim($content);
        $maxLength = max(1, $this->config->int('max_content_length', 1000));
        if ($content === '') {
            return ApiResponse::error(42201, '回复内容不能为空');
        }
        if (mb_strlen($content) > $maxLength) {
            return ApiResponse::error(42202, '回复内容不能超过 ' . $maxLength . ' 个字符');
        }
        if (! $this->passSensitive($content)) {
            return ApiResponse::error(42203, '回复内容包含敏感内容，请修改后再发送');
        }

        $message = DB::transaction(function () use ($conversation, $adminId, $content) {
            $message = $this->append($conversation, Message::SENDER_AGENT, $adminId, Message::TYPE_TEXT, $content);
            // 客服回复视作已处理完访客未读消息
            $conversation->agent_unread = 0;
            $conversation->save();

            return $message;
        });

        $this->publishUpdate($conversation->fresh(), 'message');
        $this->fireHook('cmspro.kefu.message.sent', $conversation, $message);

        return ApiResponse::success([
            'message' => $message->toArray(),
            'conversation' => $this->conversationPayload($conversation->fresh()),
        ], '发送成功');
    }

    /**
     * 发送系统提示消息
     */
    public function sendSystem(Conversation $conversation, string $content): Message
    {
        $message = $this->append($conversation, Message::SENDER_SYSTEM, null, Message::TYPE_SYSTEM, $content);
        $this->publishUpdate($conversation->fresh(), 'message');

        return $message;
    }

    /**
     * 拉取会话消息
     *
     * afterId = 0 时返回最近 history_limit 条历史（时间正序）；afterId > 0 时返回该 ID 之后的增量。
     *
     * @return Collection<int, Message>
     */
    public function listMessages(Conversation $conversation, int $afterId = 0): Collection
    {
        if ($afterId <= 0) {
            $limit = max(10, min(200, $this->config->int('history_limit', 30)));

            return Message::where('conversation_id', $conversation->id)
                ->orderByDesc('id')
                ->limit($limit)
                ->get()
                ->reverse()
                ->values();
        }

        return Message::where('conversation_id', $conversation->id)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(self::INCREMENTAL_LIMIT)
            ->get();
    }

    /**
     * 访客已读：客服/机器人/系统消息置为已读，访客未读清零
     */
    public function markReadByVisitor(Conversation $conversation): void
    {
        DB::transaction(function () use ($conversation) {
            Message::where('conversation_id', $conversation->id)
                ->where('sender_type', '!=', Message::SENDER_VISITOR)
                ->where('is_read', 0)
                ->update(['is_read' => 1]);

            if ((int) $conversation->visitor_unread !== 0) {
                $conversation->visitor_unread = 0;
                $conversation->save();
            }
        });
    }

    /**
     * 客服已读：访客消息置为已读，客服未读清零
     */
    public function markReadByAgent(Conversation $conversation): void
    {
        DB::transaction(function () use ($conversation) {
            Message::where('conversation_id', $conversation->id)
                ->where('sender_type', Message::SENDER_VISITOR)
                ->where('is_read', 0)
                ->update(['is_read' => 1]);

            if ((int) $conversation->agent_unread !== 0) {
                $conversation->agent_unread = 0;
                $conversation->save();
            }
        });
    }

    /**
     * 会话对外输出载荷（访客端与后台统一口径）
     *
     * @return array<string, mixed>
     */
    public function conversationPayload(Conversation $conversation): array
    {
        // 日期统一取模型序列化结果（casts 与 serializeDate 已输出 Y-m-d H:i:s），避免手工二次 format
        $serialized = $conversation->toArray();

        return [
            'id' => $conversation->id,
            'conversation_no' => $conversation->conversation_no,
            'status' => $conversation->status,
            'status_label' => $conversation->status_label,
            'agent_admin_id' => $conversation->agent_admin_id,
            'last_message_at' => $serialized['last_message_at'] ?? null,
            'last_message_preview' => $conversation->last_message_preview,
            'last_sender_type' => $conversation->last_sender_type,
            'visitor_unread' => (int) $conversation->visitor_unread,
            'agent_unread' => (int) $conversation->agent_unread,
            'rating' => (int) $conversation->rating,
            'closed_at' => $serialized['closed_at'] ?? null,
            'create_time' => $serialized['create_time'] ?? null,
        ];
    }

    /**
     * 访客发送频率限制（单令牌每分钟条数）
     */
    public function checkRateLimit(string $visitorToken): bool
    {
        $limit = $this->config->int('rate_limit', 20);
        if ($limit <= 0) {
            return true;
        }

        $key = 'cmspro.kefu:rate:' . $visitorToken . ':' . now()->format('YmdHi');
        $count = (int) Cache::get($key, 0);
        if ($count >= $limit) {
            return false;
        }
        Cache::put($key, $count + 1, 70);

        return true;
    }

    /**
     * 敏感词检测：配置开启且敏感词应用可用时，命中拦截规则的消息将被拒绝
     */
    public function passSensitive(string $content): bool
    {
        if ((string) $this->config->get('sensitive_source', 'off') !== 'app') {
            return true;
        }
        if (! function_exists('cmspro_sensitivewords_check')) {
            return true;
        }

        try {
            $res = cmspro_sensitivewords_check($content, 'kefu', 'cmspro.kefu');

            return (bool) ($res['passed'] ?? true);
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * 向 SSE 推送消息变化信号
     */
    public function publishUpdate(Conversation $conversation, string $type): void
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
     * 生成会话摘要
     */
    protected function preview(string $content, string $msgType): string
    {
        if ($msgType === Message::TYPE_SYSTEM) {
            return mb_substr($content, 0, self::PREVIEW_MAX_LENGTH);
        }

        $flat = trim((string) preg_replace('/\s+/u', ' ', $content));

        return mb_substr($flat, 0, self::PREVIEW_MAX_LENGTH);
    }

    protected function fireHook(string $hook, mixed ...$args): void
    {
        try {
            app(HookManager::class)->doAction($hook, ...$args);
        } catch (\Throwable) {
            // 钩子异常不影响业务主流程
        }
    }
}