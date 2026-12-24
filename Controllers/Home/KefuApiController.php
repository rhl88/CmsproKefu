<?php

namespace App\Apps\CmsproKefu\Controllers\Home;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Services\ConfigService;
use App\Apps\CmsproKefu\Services\ConversationService;
use App\Apps\CmsproKefu\Services\MessageService;
use App\Apps\CmsproKefu\Services\RealtimeService;
use App\Apps\CmsproKefu\Services\RobotService;
use App\Apps\CmsproKefu\Services\VisitorTokenService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AdminUser;
use Illuminate\Http\Request;

/**
 * 在线客服 · 前台访客接口（/api/home/kefu）
 *
 * 访客凭浏览器本地生成的 visitor_token 访问；站内已登录用户自动关联 user_id。
 */
class KefuApiController extends Controller
{
    public function __construct(
        private readonly ConfigService $config,
        private readonly VisitorTokenService $tokens,
        private readonly ConversationService $conversations,
        private readonly MessageService $messages,
        private readonly RealtimeService $realtime,
        private readonly RobotService $robot
    ) {
    }

    /**
     * 公开配置与能力探测（挂件与聊天页初始化调用）
     */
    public function config()
    {
        $enabled = $this->config->isEnabled();
        $sseAvailable = $enabled && $this->realtime->isAvailable();

        return ApiResponse::success([
            'enabled' => $enabled,
            'site_title' => (string) $this->config->get('site_title', '在线客服'),
            'welcome_message' => (string) $this->config->get('welcome_message', ''),
            'offline_message' => (string) $this->config->get('offline_message', ''),
            'work_hours_enabled' => $this->config->bool('work_hours_enabled', false),
            'in_work_time' => $this->config->isWorkTime(),
            'poll_interval' => max(3, $this->config->int('poll_interval', 8)),
            'history_limit' => max(10, $this->config->int('history_limit', 30)),
            'max_content_length' => max(50, $this->config->int('max_content_length', 1000)),
            'robot_enabled' => $this->config->bool('robot_enabled', false) && $this->robot->available(),
            'queue_tip' => (string) $this->config->get('queue_tip', '当前咨询人数较多，正在为您排队，请稍候…'),
            'handoff_tip' => (string) $this->config->get('handoff_tip', '已为您转接人工客服，请稍候…'),
            'widget' => [
                'enabled' => $this->config->bool('widget_enabled', true),
                'position' => (string) $this->config->get('widget_position', 'right_bottom'),
                'color' => (string) $this->config->get('widget_color', '#2563eb'),
                'avatar' => (string) $this->config->get('widget_avatar', ''),
            ],
            'sse' => [
                'available' => $sseAvailable,
                'path' => $this->realtime->ssePublicPath(),
            ],
        ]);
    }

    /**
     * 客服列表公开数据（外部站点「客服列表代码」脚本轮询展示在线状态）
     *
     * 仅返回指定坐席的公开信息（昵称 / 头像 / 状态），不暴露管理员账号等后台字段。
     * 在线客服总开关关闭时统一按离线展示，避免外部站点显示误导性的在线状态。
     */
    public function agents(Request $request)
    {
        $raw = trim((string) $request->input('ids', ''));
        $ids = [];
        if ($raw !== '' && preg_match('/^\d+(,\s*\d+)*$/', $raw)) {
            foreach (explode(',', $raw) as $part) {
                $id = (int) trim($part);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
            $ids = array_slice(array_values(array_unique($ids)), 0, 50);
        }

        $enabled = $this->config->isEnabled();
        $items = [];
        if ($ids !== []) {
            $rows = Agent::whereIn('id', $ids)->get()->keyBy('id');
            $adminMap = AdminUser::whereIn('id', $rows->pluck('admin_id')->all())
                ->get(['id', 'name', 'username', 'avatar'])
                ->keyBy('id');
            $host = $request->getSchemeAndHttpHost();

            foreach ($ids as $id) {
                /** @var Agent|null $agent */
                $agent = $rows->get($id);
                if (! $agent) {
                    continue;
                }
                $admin = $adminMap->get((int) $agent->admin_id);
                $nickname = trim((string) $agent->nickname);
                if ($nickname === '' && $admin) {
                    $nickname = (string) ($admin->name ?: $admin->username);
                }
                if ($nickname === '') {
                    $nickname = '客服';
                }

                $avatar = trim((string) $agent->avatar);
                if ($avatar === '' && $admin) {
                    $avatar = (string) ($admin->avatar ?? '');
                }
                $avatar = $this->absoluteUrl($avatar, $host);

                $status = $enabled ? (string) $agent->status : Agent::STATUS_OFFLINE;
                if (! array_key_exists($status, Agent::STATUS_LABELS)) {
                    $status = Agent::STATUS_OFFLINE;
                }

                $items[] = [
                    'id' => (int) $agent->id,
                    'nickname' => $nickname,
                    'avatar' => $avatar,
                    'status' => $status,
                    'status_label' => Agent::STATUS_LABELS[$status],
                ];
            }
        }

        return ApiResponse::success([
            'enabled' => $enabled,
            'agents' => $items,
        ]);
    }

    /**
     * 相对路径转绝对地址，供外部站点加载头像
     */
    private function absoluteUrl(string $url, string $host): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }
        if (str_starts_with($url, '//')) {
            return parse_url($host, PHP_URL_SCHEME) . ':' . $url;
        }

        return $host . '/' . ltrim($url, '/');
    }

    /**
     * 创建或恢复会话
     */
    public function openSession(Request $request)
    {
        if (! $this->config->isEnabled()) {
            return ApiResponse::error(50302, '在线客服暂未开启');
        }

        $token = $this->tokens->fromRequest($request);
        if ($token === null) {
            $token = $this->tokens->generate();
        }

        $userId = null;
        try {
            if (auth('web')->check()) {
                $userId = (int) auth('web')->id();
            }
        } catch (\Throwable) {
            $userId = null;
        }

        $result = $this->conversations->openVisitor($token, [
            'channel' => (string) $request->input('channel', Conversation::CHANNEL_WIDGET),
            'visitor_name' => (string) $request->input('visitor_name', ''),
            'visitor_contact' => (string) $request->input('visitor_contact', ''),
            'source_url' => (string) $request->input('source_url', $request->headers->get('referer', '')),
            'user_id' => $userId,
            'agent_id' => max(0, (int) $request->input('agent_id', 0)),
        ]);

        $conversation = $result['conversation'];
        $messages = $this->messages->listMessages($conversation, 0);
        $this->messages->markReadByVisitor($conversation);
        $conversation->refresh();

        return ApiResponse::success([
            'visitor_token' => $token,
            'created' => $result['created'],
            'conversation' => $this->messages->conversationPayload($conversation),
            'messages' => $messages->toArray(),
            'queue_position' => $this->conversations->queuePosition($conversation),
            'sse' => $this->ssePayload($conversation),
        ]);
    }

    /**
     * 拉取消息（增量 / 历史）
     */
    public function messages(Request $request)
    {
        $auth = $this->resolveConversation($request);
        if ($auth['error'] !== null) {
            return $auth['error'];
        }
        /** @var Conversation $conversation */
        $conversation = $auth['conversation'];

        $afterId = max(0, (int) $request->input('after_id', 0));
        $messages = $this->messages->listMessages($conversation, $afterId);

        if ($afterId > 0 || $messages->isNotEmpty()) {
            $this->messages->markReadByVisitor($conversation);
        }
        $conversation->refresh();

        return ApiResponse::success([
            'conversation' => $this->messages->conversationPayload($conversation),
            'messages' => $messages->toArray(),
            'queue_position' => $this->conversations->queuePosition($conversation),
        ]);
    }

    /**
     * 访客发送消息
     */
    public function send(Request $request)
    {
        $auth = $this->resolveConversation($request);
        if ($auth['error'] !== null) {
            return $auth['error'];
        }
        /** @var Conversation $conversation */
        $conversation = $auth['conversation'];

        $res = $this->messages->sendByVisitor($conversation, (string) $request->input('content', ''));

        if (($res['code'] ?? -1) === 0) {
            // 机器人接管中：延迟生成机器人回复（响应发送后执行，不阻塞访客）
            $this->robot->dispatch($conversation->fresh(), (string) $request->input('content', ''));
        }

        return $res;
    }

    /**
     * 访客已读
     */
    public function read(Request $request)
    {
        $auth = $this->resolveConversation($request);
        if ($auth['error'] !== null) {
            return $auth['error'];
        }

        $this->messages->markReadByVisitor($auth['conversation']);

        return ApiResponse::success(['conversation' => $this->messages->conversationPayload($auth['conversation']->fresh())]);
    }

    /**
     * 访客请求转人工（机器人接待中）
     */
    public function handoff(Request $request)
    {
        $auth = $this->resolveConversation($request);
        if ($auth['error'] !== null) {
            return $auth['error'];
        }
        /** @var Conversation $conversation */
        $conversation = $auth['conversation'];

        if ($conversation->status === Conversation::STATUS_ROBOT) {
            $this->robot->handoff($conversation);
        }
        $conversation->refresh();

        return ApiResponse::success([
            'conversation' => $this->messages->conversationPayload($conversation),
            'queue_position' => $this->conversations->queuePosition($conversation),
        ], '已为您转接人工客服');
    }

    /**
     * 访客主动结束会话
     */
    public function close(Request $request)
    {
        $auth = $this->resolveConversation($request);
        if ($auth['error'] !== null) {
            return $auth['error'];
        }

        return $this->conversations->close($auth['conversation']->id, 'visitor');
    }

    /**
     * 满意度评价
     */
    public function rate(Request $request)
    {
        $auth = $this->resolveConversation($request);
        if ($auth['error'] !== null) {
            return $auth['error'];
        }
        /** @var Conversation $conversation */
        $conversation = $auth['conversation'];

        $rating = (int) $request->input('rating', 0);
        if ($rating < 1 || $rating > 5) {
            return ApiResponse::error(42204, '请选择 1-5 星评价');
        }
        $comment = mb_substr(trim((string) $request->input('comment', '')), 0, 500);

        $conversation->rating = $rating;
        $conversation->rating_comment = $comment;
        $conversation->rated_at = now();
        $conversation->save();

        return ApiResponse::success([
            'conversation' => $this->messages->conversationPayload($conversation->fresh()),
        ], '感谢您的评价');
    }

    /**
     * 获取 SSE 订阅票据
     */
    public function sseTicket(Request $request)
    {
        $auth = $this->resolveConversation($request);
        if ($auth['error'] !== null) {
            return $auth['error'];
        }

        return ApiResponse::success($this->ssePayload($auth['conversation']));
    }

    /**
     * 统一会话归属校验（令牌 + 会话 ID）
     *
     * @return array{conversation:Conversation|null,error:mixed}
     */
    protected function resolveConversation(Request $request): array
    {
        if (! $this->config->isEnabled()) {
            return ['conversation' => null, 'error' => ApiResponse::error(50302, '在线客服暂未开启')];
        }

        $token = $this->tokens->fromRequest($request);
        if ($token === null) {
            return ['conversation' => null, 'error' => ApiResponse::error(40101, '访客身份无效，请刷新页面重试')];
        }

        $conversationId = (int) $request->input('conversation_id', 0);
        if ($conversationId <= 0) {
            return ['conversation' => null, 'error' => ApiResponse::error(40002, '缺少会话编号')];
        }

        $conversation = $this->conversations->findForVisitor($conversationId, $token);
        if (! $conversation) {
            return ['conversation' => null, 'error' => ApiResponse::error(40401, '会话不存在或无权访问')];
        }

        return ['conversation' => $conversation, 'error' => null];
    }

    /**
     * SSE 订阅信息（不可用时 available=false，前端走轮询）
     *
     * @return array<string, mixed>
     */
    protected function ssePayload(Conversation $conversation): array
    {
        if (! $this->realtime->isAvailable()) {
            return ['available' => false, 'path' => $this->realtime->ssePublicPath(), 'ticket' => ''];
        }

        return [
            'available' => true,
            'path' => $this->realtime->ssePublicPath(),
            'ticket' => $this->realtime->issueTicket($this->realtime->channelForConversation($conversation->id), 600),
        ];
    }
}