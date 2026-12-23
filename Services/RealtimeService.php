<?php

namespace App\Apps\CmsproKefu\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * 实时推送服务（kefusignal 拓展 SSE 网关的 PHP 侧客户端）
 *
 * - 订阅票据：PHP 用与拓展共享的密钥签发短时 HMAC 票据，浏览器凭票据订阅拓展 /sse
 * - 事件推送：PHP 在消息落库后 POST 拓展 /publish，由拓展转发给订阅连接的浏览器
 * - 可用性：拓展不可用（未安装 / 未运行 / 不可达）时 publish 静默返回 false，前端自动降级轮询
 */
class RealtimeService
{
    /** 可用性探测缓存键 */
    private const AVAILABLE_CACHE_KEY = 'cmspro.kefu:sse:available';

    /** 可用性缓存时长（秒） */
    private const AVAILABLE_CACHE_TTL = 5;

    /** 推送请求超时（秒） */
    private const PUBLISH_TIMEOUT = 1;

    public function __construct(private readonly KefuSignalRuntime $runtime)
    {
    }

    /** 会话频道 */
    public function channelForConversation(int $conversationId): string
    {
        return 'session:' . $conversationId;
    }

    /** 客服工作台频道 */
    public function channelForWorkbench(): string
    {
        return 'workbench';
    }

    /** 指定坐席频道 */
    public function channelForAgent(int $adminId): string
    {
        return 'agent:' . $adminId;
    }

    /**
     * 签发 SSE 订阅票据
     *
     * 格式：base64url(payload).hmac，payload 为 {c:频道, e:过期时间戳, n:随机串}
     */
    public function issueTicket(string $channel, int $ttl = 300): string
    {
        $exp = time() + max(30, $ttl);
        $payload = json_encode(['c' => $channel, 'e' => $exp, 'n' => bin2hex(random_bytes(6))], JSON_UNESCAPED_UNICODE);
        $encoded = self::base64UrlEncode((string) $payload);
        $signature = hash_hmac('sha256', $encoded, $this->runtime->secret());

        return $encoded . '.' . $signature;
    }

    /**
     * 校验 SSE 订阅票据
     *
     * @return array{channel:string,exp:int}|null 校验失败返回 null
     */
    public function verifyTicket(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        [$encoded, $signature] = $parts;
        $expected = hash_hmac('sha256', $encoded, $this->runtime->secret());
        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $json = json_decode((string) self::base64UrlDecode($encoded), true);
        if (! is_array($json) || empty($json['c']) || empty($json['e'])) {
            return null;
        }
        if ((int) $json['e'] < time()) {
            return null;
        }

        return ['channel' => (string) $json['c'], 'exp' => (int) $json['e']];
    }

    /**
     * 向拓展推送事件
     *
     * @param string               $channel 频道（session:{id} / workbench / agent:{admin_id}）
     * @param string               $event   事件名（message / conversation / ping）
     * @param array<string, mixed> $data    事件数据
     * @return bool 推送是否成功；失败时调用方依赖轮询兜底
     */
    public function publish(string $channel, string $event, array $data = []): bool
    {
        try {
            $res = Http::timeout(self::PUBLISH_TIMEOUT)
                ->connectTimeout(self::PUBLISH_TIMEOUT)
                ->withToken($this->runtime->secret())
                ->acceptJson()
                ->post($this->endpoint() . '/publish', [
                    'channel' => $channel,
                    'event' => $event,
                    'data' => $data,
                ]);

            return $res->successful() && (int) $res->json('code', -1) === 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * SSE 推送网关当前是否可用（探测结果缓存数秒）
     */
    public function isAvailable(): bool
    {
        return (bool) Cache::remember(self::AVAILABLE_CACHE_KEY, self::AVAILABLE_CACHE_TTL, function () {
            try {
                return Http::timeout(self::PUBLISH_TIMEOUT)
                    ->connectTimeout(self::PUBLISH_TIMEOUT)
                    ->get($this->endpoint() . '/healthz')
                    ->successful();
            } catch (\Throwable) {
                return false;
            }
        });
    }

    /** 清除可用性缓存（拓展启停后调用） */
    public function flushAvailability(): void
    {
        Cache::forget(self::AVAILABLE_CACHE_KEY);
    }

    /** 拓展本机地址 */
    public function endpoint(): string
    {
        return 'http://' . $this->runtime->listen();
    }

    /** 浏览器订阅 SSE 的公网路径（经 Nginx 反代） */
    public function ssePublicPath(): string
    {
        return $this->runtime->publicPrefix() . '/sse';
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;
        if ($remainder) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        return (string) base64_decode(strtr($value, '-_', '+/'));
    }
}