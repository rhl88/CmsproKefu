<?php

namespace App\Apps\CmsproKefu\Tests\Feature;

use App\Apps\CmsproKefu\Services\KefuSignalRuntime;
use App\Apps\CmsproKefu\Services\RealtimeService;
use App\Apps\CmsproKefu\Tests\KefuTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * 实时推送客户端（RealtimeService）测试
 *
 * 用 Http::fake 模拟 kefusignal 拓展，不依赖真实 Go 进程。
 */
class RealtimeServiceTest extends KefuTestCase
{
    private function realtime(): RealtimeService
    {
        return app(RealtimeService::class);
    }

    public function test_channel_names(): void
    {
        $rt = $this->realtime();
        $this->assertSame('session:12', $rt->channelForConversation(12));
        $this->assertSame('workbench', $rt->channelForWorkbench());
        $this->assertSame('agent:7', $rt->channelForAgent(7));
    }

    public function test_sse_ticket_issue_and_verify(): void
    {
        $rt = $this->realtime();

        $token = $rt->issueTicket('session:33', 120);
        $this->assertStringContainsString('.', $token);

        $payload = $rt->verifyTicket($token);
        $this->assertNotNull($payload);
        $this->assertSame('session:33', $payload['channel']);
        $this->assertGreaterThan(time(), $payload['exp']);

        // 篡改签名 → 校验失败
        $this->assertNull($rt->verifyTicket($token . '0'));
        $this->assertNull($rt->verifyTicket('not-a-ticket'));
        $this->assertNull($rt->verifyTicket(''));

        // 篡改载荷 → 校验失败
        [$encoded, $signature] = explode('.', $token);
        $forgedEncoded = rtrim(strtr(base64_encode(json_encode(['c' => 'workbench', 'e' => time() + 60, 'n' => 'x'])), '+/', '-_'), '=');
        $this->assertNull($rt->verifyTicket($forgedEncoded . '.' . $signature));
    }

    public function test_expired_ticket_is_rejected(): void
    {
        $rt = $this->realtime();
        $secret = app(KefuSignalRuntime::class)->secret();

        $encoded = rtrim(strtr(base64_encode((string) json_encode([
            'c' => 'workbench',
            'e' => time() - 5,
            'n' => 'expired',
        ])), '+/', '-_'), '=');
        $expired = $encoded . '.' . hash_hmac('sha256', $encoded, $secret);

        $this->assertNull($rt->verifyTicket($expired));
    }

    public function test_publish_posts_signed_payload(): void
    {
        $secret = app(KefuSignalRuntime::class)->secret();
        Http::fake([
            'http://127.0.0.1:19482/publish' => Http::response(['code' => 0, 'data' => ['delivered' => 1]]),
        ]);

        $ok = $this->realtime()->publish('session:5', 'update', ['conversation_id' => 5, 'status' => 'serving', 'type' => 'status']);
        $this->assertTrue($ok);

        Http::assertSent(function ($request) use ($secret) {
            return $request->url() === 'http://127.0.0.1:19482/publish'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer ' . $secret)
                && $request['channel'] === 'session:5'
                && $request['event'] === 'update'
                && (int) $request['data']['conversation_id'] === 5;
        });
    }

    public function test_publish_returns_false_on_failure(): void
    {
        Http::fake([
            'http://127.0.0.1:19482/publish' => Http::response(['code' => 50001, 'message' => 'bad'], 500),
        ]);
        $this->assertFalse($this->realtime()->publish('workbench', 'update', []));

        Http::fake([
            'http://127.0.0.1:19482/publish' => Http::response(['code' => 40001], 200),
        ]);
        $this->assertFalse($this->realtime()->publish('workbench', 'update', []));
    }

    public function test_publish_returns_false_when_unreachable(): void
    {
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('connection refused');
        });
        $this->assertFalse($this->realtime()->publish('workbench', 'update', []));
    }

    public function test_availability_probe_and_cache(): void
    {
        Cache::forget('cmspro.kefu:sse:available');
        Http::fake([
            'http://127.0.0.1:19482/healthz' => Http::response('ok'),
            'http://127.0.0.1:19482/publish' => Http::response(['code' => 0]),
        ]);

        $rt = $this->realtime();
        $this->assertTrue($rt->isAvailable());
        // 二次调用命中缓存，不再发请求
        $this->assertTrue($rt->isAvailable());
        Http::assertSentCount(1);

        // 清除缓存后重新探测
        $rt->flushAvailability();
        $this->assertTrue($rt->isAvailable());
        Http::assertSentCount(2);
    }

    public function test_availability_false_when_health_check_fails(): void
    {
        Cache::forget('cmspro.kefu:sse:available');
        Http::fake([
            'http://127.0.0.1:19482/healthz' => Http::response('', 503),
        ]);

        $this->assertFalse($this->realtime()->isAvailable());
    }

    public function test_public_paths_and_endpoint(): void
    {
        $rt = $this->realtime();
        $this->assertSame('http://127.0.0.1:19482', $rt->endpoint());
        $this->assertSame('/kefu-sse/sse', $rt->ssePublicPath());
    }

    public function test_runtime_config_keys(): void
    {
        $runtime = app(KefuSignalRuntime::class);
        $cfg = $runtime->runtimeConfig();

        $this->assertSame('127.0.0.1:19482', $cfg['listen']);
        $this->assertSame('/kefu-sse', $cfg['public_prefix']);
        $this->assertGreaterThanOrEqual(32, strlen((string) $cfg['secret']));
        $this->assertStringEndsWith('storage/app_cmspro_kefu/logs/kefusignal.log', str_replace('\\', '/', (string) $cfg['log_file']));
    }
}