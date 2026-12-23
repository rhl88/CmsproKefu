<?php

namespace App\Apps\CmsproKefu\Services;

use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * AI 知识库机器人服务
 *
 * 访客消息在 status=robot 时先由机器人回答：
 * 1. 检索 AI 知识库（cmspro_knowledge_search），最高分低于阈值判为未命中 → 转人工
 * 2. 命中则拼接参考资料调用 AI 基座语言模型生成回答，写入 sender_type=robot 的消息
 * 3. 访客明确要求转人工、知识库或模型不可用、模型调用失败 → 一律转人工排队
 */
class RobotService
{
    /** 访客要求转人工的关键词 */
    private const HANDOFF_KEYWORDS = ['转人工', '人工客服', '人工服务', '找人工', '联系人工', '真人'];

    /** 生成回答的最大 token 数 */
    private const MAX_TOKENS = 600;

    public function __construct(
        private readonly ConfigService $config,
        private readonly MessageService $messages,
        private readonly ConversationService $conversations
    ) {
    }

    /**
     * 机器人是否可用：知识库检索助手与 AI 基座语言模型均就绪
     */
    public function available(): bool
    {
        if (! function_exists('cmspro_knowledge_search')) {
            return false;
        }

        $aiClass = '\\App\\Apps\\CmsproAibase\\Support\\Ai';
        if (! class_exists($aiClass)) {
            return false;
        }

        try {
            return (bool) $aiClass::installed() && (bool) $aiClass::available('language');
        } catch (\Throwable) {
            return false;
        }
    }

    /** 当前会话是否由机器人接管 */
    public function shouldHandle(Conversation $conversation): bool
    {
        return $conversation->status === Conversation::STATUS_ROBOT && $this->available();
    }

    /**
     * 调度机器人处理访客消息
     *
     * 非测试环境延迟到响应发送后执行（app()->terminating），避免阻塞访客接口响应；
     * 测试环境直接同步执行，便于断言。
     */
    public function dispatch(Conversation $conversation, string $text): void
    {
        if (! $this->shouldHandle($conversation)) {
            return;
        }

        if (app()->runningUnitTests()) {
            $this->handle($conversation, $text);

            return;
        }

        $conversationId = $conversation->id;
        app()->terminating(function () use ($conversationId, $text) {
            try {
                $fresh = Conversation::find($conversationId);
                if ($fresh) {
                    $this->handle($fresh, $text);
                }
            } catch (\Throwable) {
                // 机器人异常由 handle 内部转人工兜底，此处仅防御进程级异常
            }
        });
    }

    /**
     * 处理一条访客消息：回答或转人工
     */
    public function handle(Conversation $conversation, string $visitorText): void
    {
        if ($conversation->status !== Conversation::STATUS_ROBOT) {
            return;
        }

        $text = trim($visitorText);

        // 1. 访客明确要求转人工
        if ($this->wantsHuman($text)) {
            $this->handoff($conversation);

            return;
        }

        // 2. 知识库检索
        try {
            $kbIds = $this->parseKbIds();
            $limit = max(1, min(10, $this->config->int('search_limit', 3)));
            $minScore = max(0.0, min(1.0, $this->config->float('min_score', 0.35)));

            $result = cmspro_knowledge_search($text, $kbIds, [
                'limit' => $limit,
                'min_score' => $minScore,
                'mode' => 'auto',
            ]);
        } catch (\Throwable) {
            $this->handoff($conversation);

            return;
        }

        $items = is_array($result['items'] ?? null) ? $result['items'] : [];
        $topScore = 0.0;
        foreach ($items as $item) {
            $topScore = max($topScore, (float) ($item['score'] ?? 0));
        }
        if ($items === [] || $topScore < $minScore) {
            $this->handoff($conversation);

            return;
        }

        // 3. 调用语言模型生成回答
        $context = trim((string) ($result['context'] ?? ''));
        if ($context === '') {
            $parts = [];
            foreach ($items as $item) {
                $parts[] = (string) ($item['title'] ?? '') . "\n" . (string) ($item['content'] ?? '');
            }
            $context = implode("\n\n", $parts);
        }

        $system = trim((string) $this->config->get('system_prompt', ''));
        $system .= "\n\n以下是从知识库检索到的参考资料，请优先依据资料回答访客问题；资料没有覆盖的内容请如实说明，不要编造，并引导访客转接人工客服。\n\n" . $context;

        try {
            $aiClass = '\\App\\Apps\\CmsproAibase\\Support\\Ai';
            $options = [
                'system' => $system,
                'max_tokens' => self::MAX_TOKENS,
            ];
            $model = trim((string) $this->config->get('model', ''));
            if ($model !== '') {
                $options['model'] = $model;
            }

            $aiResult = $aiClass::for('cmspro.kefu', 'robot_chat')->chat(
                [['role' => 'user', 'content' => $text]],
                $options
            );
            $answer = trim((string) ($aiResult->text ?? ''));
        } catch (\Throwable) {
            $answer = '';
        }

        if ($answer === '') {
            $this->handoff($conversation);

            return;
        }

        // 4. 写入机器人回答
        $fresh = Conversation::find($conversation->id);
        if (! $fresh || $fresh->status !== Conversation::STATUS_ROBOT) {
            return;
        }

        $this->messages->append(
            $fresh,
            Message::SENDER_ROBOT,
            null,
            Message::TYPE_TEXT,
            $answer,
            [
                'robot' => true,
                'sources' => array_map(static fn ($item) => [
                    'title' => (string) ($item['title'] ?? ''),
                    'score' => round((float) ($item['score'] ?? 0), 4),
                    'document_id' => (int) ($item['document_id'] ?? 0),
                ], $items),
            ]
        );
        $this->messages->publishUpdate($fresh->fresh(), 'message');
    }

    /**
     * 会话由机器人转人工：写入系统提示并尝试分配坐席，无空闲则进入排队
     */
    public function handoff(Conversation $conversation): void
    {
        $fresh = Conversation::find($conversation->id);
        if (! $fresh || $fresh->isClosed() || $fresh->status === Conversation::STATUS_SERVING) {
            return;
        }

        $tip = trim((string) $this->config->get('handoff_tip', '已为您转接人工客服，请稍候…'));

        // 会话状态切回排队与系统提示消息落库保持同一事务
        DB::transaction(function () use ($fresh, $tip) {
            $fresh->status = Conversation::STATUS_WAITING;
            $fresh->save();

            if ($tip !== '') {
                $this->messages->append($fresh, Message::SENDER_SYSTEM, null, Message::TYPE_SYSTEM, $tip);
            }
        });

        $this->messages->publishUpdate($fresh->fresh(), 'status');
        $this->conversations->tryAssign($fresh);
    }

    /**
     * 访客是否要求转人工
     */
    public function wantsHuman(string $text): bool
    {
        foreach (self::HANDOFF_KEYWORDS as $keyword) {
            if (mb_stripos($text, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * 解析配置的知识库 ID 列表（留空表示全部启用知识库）
     *
     * @return array<int, int>
     */
    protected function parseKbIds(): array
    {
        $raw = trim((string) $this->config->get('kb_ids', ''));
        if ($raw === '') {
            return [];
        }

        $ids = [];
        foreach (preg_split('/[,，\s]+/', $raw) ?: [] as $part) {
            if (ctype_digit($part)) {
                $ids[] = (int) $part;
            }
        }

        return array_values(array_unique($ids));
    }
}