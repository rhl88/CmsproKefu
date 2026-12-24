<?php

namespace App\Apps\CmsproKefu\Tests\Feature;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Models\Message;
use App\Apps\CmsproKefu\Tests\KefuTestCase;

/**
 * 前台访客接口测试（/api/home/kefu）
 */
class VisitorApiTest extends KefuTestCase
{
    public function test_app_tables_exist(): void
    {
        $this->assertAppTablesExist();
    }

    public function test_config_endpoint_returns_public_settings(): void
    {
        $res = $this->getJson(self::VISITOR_API . '/config');
        $res->assertOk();
        $res->assertJson(['code' => 0]);
        $res->assertJsonPath('data.enabled', true);
        $res->assertJsonPath('data.sse.available', false);
        $res->assertJsonStructure(['data' => [
            'enabled', 'site_title', 'welcome_message', 'offline_message', 'in_work_time',
            'poll_interval', 'history_limit', 'max_content_length', 'robot_enabled',
            'queue_tip', 'handoff_tip', 'widget' => ['enabled', 'position', 'color', 'avatar'],
            'sse' => ['available', 'path'],
        ]]);
    }

    public function test_open_session_creates_waiting_conversation_without_agents(): void
    {
        $res = $this->postJson(self::VISITOR_API . '/session', ['channel' => 'widget', 'source_url' => 'https://example.com/']);
        $res->assertOk()->assertJson(['code' => 0]);

        $data = $res->json('data');
        $this->assertNotEmpty($data['visitor_token']);
        $this->assertTrue($data['created']);
        $this->assertSame(Conversation::STATUS_WAITING, $data['conversation']['status']);
        $this->assertSame(1, $data['queue_position']);
        $this->assertSame(1, Conversation::count());

        $conversation = Conversation::first();
        $this->assertSame($data['visitor_token'], $conversation->visitor_token);
        $this->assertNotEmpty($conversation->conversation_no);
        $this->assertStringStartsWith('KF', $conversation->conversation_no);
    }

    public function test_open_session_assigns_online_agent(): void
    {
        $admin = $this->createAdmin();
        $this->createAgent($admin, ['status' => Agent::STATUS_ONLINE]);

        $res = $this->postJson(self::VISITOR_API . '/session', []);
        $res->assertJsonPath('data.conversation.status', Conversation::STATUS_SERVING);
        $res->assertJsonPath('data.conversation.agent_admin_id', $admin->id);
    }

    public function test_open_session_prefers_requested_online_agent(): void
    {
        // 默认策略本应分给排序靠前/空闲的坐席，指定 agent_id 时优先分给该在线坐席
        $firstAdmin = $this->createAdmin();
        $this->createAgent($firstAdmin, ['status' => Agent::STATUS_ONLINE, 'sort' => 0]);
        $secondAdmin = $this->createAdmin();
        $secondAgent = $this->createAgent($secondAdmin, ['status' => Agent::STATUS_ONLINE, 'sort' => 5]);

        $res = $this->postJson(self::VISITOR_API . '/session', ['agent_id' => $secondAgent->id]);
        $res->assertJsonPath('data.conversation.status', Conversation::STATUS_SERVING);
        $res->assertJsonPath('data.conversation.agent_admin_id', $secondAdmin->id);
        $this->assertSame(1, (int) $secondAgent->fresh()->total_sessions);

        // 指定的坐席离线时回退到自动分配，仍分给在线的第一个坐席
        $offlineAdmin = $this->createAdmin();
        $offlineAgent = $this->createAgent($offlineAdmin, ['status' => Agent::STATUS_OFFLINE, 'sort' => 0]);
        $fallback = $this->postJson(self::VISITOR_API . '/session', ['agent_id' => $offlineAgent->id]);
        $fallback->assertJsonPath('data.conversation.status', Conversation::STATUS_SERVING);
        $fallback->assertJsonPath('data.conversation.agent_admin_id', $firstAdmin->id);
    }

    public function test_open_session_links_logged_in_user(): void
    {
        $user = \App\Models\User::create([
            'username' => 'kefu_u_' . uniqid(),
            'password' => bcrypt('123456'),
            'nickname' => '前台用户',
            'email' => 'kefu_u_' . uniqid() . '@example.com',
            'status' => 1,
        ]);
        $this->actingAs($user, 'web');

        $res = $this->postJson(self::VISITOR_API . '/session', []);
        $res->assertOk()->assertJson(['code' => 0]);

        $conversation = Conversation::first();
        $this->assertSame((int) $user->id, (int) $conversation->user_id);
    }

    public function test_open_session_reuses_active_conversation_for_same_token(): void
    {
        $first = $this->postJson(self::VISITOR_API . '/session', [])->json('data');
        $second = $this->withHeaders(['X-Kefu-Token' => $first['visitor_token']])
            ->postJson(self::VISITOR_API . '/session', [])
            ->json('data');

        $this->assertFalse($second['created']);
        $this->assertSame($first['conversation']['id'], $second['conversation']['id']);
        $this->assertSame(1, Conversation::count());
    }

    public function test_messages_require_valid_visitor_token(): void
    {
        $conv = $this->createConversation(['visitor_token' => 'visitor_tok_valid_0001']);

        // 缺少令牌
        $this->getJson(self::VISITOR_API . '/messages?conversation_id=' . $conv->id)
            ->assertOk()
            ->assertJson(['code' => 40101]);

        // 令牌不匹配 → 会话不存在或无权访问
        $this->withHeaders(['X-Kefu-Token' => 'visitor_other_000001'])
            ->getJson(self::VISITOR_API . '/messages?conversation_id=' . $conv->id)
            ->assertOk()
            ->assertJson(['code' => 40401]);

        // 缺少会话编号
        $this->withHeaders(['X-Kefu-Token' => 'visitor_tok_valid_0001'])
            ->getJson(self::VISITOR_API . '/messages')
            ->assertJson(['code' => 40002]);
    }

    public function test_visitor_send_message_updates_conversation(): void
    {
        $conv = $this->createConversation(['visitor_token' => 'visitor_tok_send_0001']);

        $res = $this->withHeaders(['X-Kefu-Token' => 'visitor_tok_send_0001'])
            ->postJson(self::VISITOR_API . '/send', ['conversation_id' => $conv->id, 'content' => '你好，在吗']);
        $res->assertOk()->assertJson(['code' => 0]);
        $this->assertSame('你好，在吗', $res->json('data.message.content'));
        $this->assertSame(Message::SENDER_VISITOR, $res->json('data.message.sender_type'));

        $conv->refresh();
        $this->assertSame('你好，在吗', $conv->last_message_preview);
        $this->assertSame(Message::SENDER_VISITOR, $conv->last_sender_type);
        $this->assertSame(1, $conv->agent_unread);
        $this->assertNotEmpty($conv->last_message_at);
    }

    public function test_visitor_send_validations(): void
    {
        $conv = $this->createConversation(['visitor_token' => 'visitor_tok_val_00001']);
        $h = ['X-Kefu-Token' => 'visitor_tok_val_00001'];

        // 空内容
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/send', ['conversation_id' => $conv->id, 'content' => '   '])
            ->assertJson(['code' => 42201]);

        // 超过最大长度
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/send', ['conversation_id' => $conv->id, 'content' => str_repeat('长', 1001)])
            ->assertJson(['code' => 42202]);

        // 频率限制：每分钟 2 条（固定测试时间，避免恰好跨自然分钟导致计数窗口重置）
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-23 12:00:00'));
        $this->seedConfig('rate_limit', '2');
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/send', ['conversation_id' => $conv->id, 'content' => '第一条'])
            ->assertJson(['code' => 0]);
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/send', ['conversation_id' => $conv->id, 'content' => '第二条'])
            ->assertJson(['code' => 0]);
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/send', ['conversation_id' => $conv->id, 'content' => '第三条'])
            ->assertJson(['code' => 42901]);
        $this->travelBack();
    }

    public function test_visitor_messages_incremental_and_read(): void
    {
        $conv = $this->createConversation([
            'visitor_token' => 'visitor_tok_msg_00001',
            'status' => Conversation::STATUS_SERVING,
            'visitor_unread' => 2,
        ]);
        $m1 = Message::create([
            'conversation_id' => $conv->id, 'sender_type' => Message::SENDER_VISITOR,
            'sender_id' => null, 'msg_type' => Message::TYPE_TEXT, 'content' => '访客消息1', 'is_read' => 0,
        ]);
        $m2 = Message::create([
            'conversation_id' => $conv->id, 'sender_type' => Message::SENDER_AGENT,
            'sender_id' => 1, 'msg_type' => Message::TYPE_TEXT, 'content' => '客服回复1', 'is_read' => 0,
        ]);
        $m3 = Message::create([
            'conversation_id' => $conv->id, 'sender_type' => Message::SENDER_AGENT,
            'sender_id' => 1, 'msg_type' => Message::TYPE_TEXT, 'content' => '客服回复2', 'is_read' => 0,
        ]);

        $h = ['X-Kefu-Token' => 'visitor_tok_msg_00001'];

        // 全量拉取：返回全部历史且访客未读清零
        $all = $this->withHeaders($h)->getJson(self::VISITOR_API . '/messages?conversation_id=' . $conv->id . '&after_id=0');
        $all->assertOk()->assertJson(['code' => 0]);
        $this->assertCount(3, $all->json('data.messages'));
        $this->assertSame('访客消息1', $all->json('data.messages.0.content'));
        $conv->refresh();
        $this->assertSame(0, $conv->visitor_unread);

        // 增量拉取：只返回 after_id 之后的消息
        $inc = $this->withHeaders($h)->getJson(self::VISITOR_API . '/messages?conversation_id=' . $conv->id . '&after_id=' . $m2->id);
        $inc->assertOk();
        $this->assertCount(1, $inc->json('data.messages'));
        $this->assertSame($m3->id, (int) $inc->json('data.messages.0.id'));

        // 无新消息
        $none = $this->withHeaders($h)->getJson(self::VISITOR_API . '/messages?conversation_id=' . $conv->id . '&after_id=' . $m3->id);
        $this->assertCount(0, $none->json('data.messages'));

        // 已读接口
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/read', ['conversation_id' => $conv->id])
            ->assertOk()->assertJson(['code' => 0]);
        $this->assertSame(2, Message::where('conversation_id', $conv->id)->where('sender_type', Message::SENDER_AGENT)->where('is_read', 1)->count());
    }

    public function test_visitor_handoff_moves_robot_to_waiting(): void
    {
        $conv = $this->createConversation([
            'visitor_token' => 'visitor_tok_ho_000001',
            'status' => Conversation::STATUS_ROBOT,
        ]);
        $h = ['X-Kefu-Token' => 'visitor_tok_ho_000001'];

        $res = $this->withHeaders($h)->postJson(self::VISITOR_API . '/handoff', ['conversation_id' => $conv->id]);
        $res->assertOk()->assertJson(['code' => 0]);

        $conv->refresh();
        $this->assertSame(Conversation::STATUS_WAITING, $conv->status);
        $this->assertTrue(
            Message::where('conversation_id', $conv->id)->where('sender_type', Message::SENDER_SYSTEM)->exists()
        );

        // 有在线坐席时转人工直接进入接待中
        $admin = $this->createAdmin();
        $this->createAgent($admin, ['status' => Agent::STATUS_ONLINE]);

        $conv2 = $this->createConversation([
            'visitor_token' => 'visitor_tok_ho_000002',
            'status' => Conversation::STATUS_ROBOT,
        ]);
        $this->withHeaders(['X-Kefu-Token' => 'visitor_tok_ho_000002'])
            ->postJson(self::VISITOR_API . '/handoff', ['conversation_id' => $conv2->id])
            ->assertOk()->assertJson(['code' => 0]);
        $conv2->refresh();
        $this->assertSame(Conversation::STATUS_SERVING, $conv2->status);
        $this->assertSame((int) $admin->id, (int) $conv2->agent_admin_id);
    }

    public function test_visitor_close_rate_and_reopen(): void
    {
        $conv = $this->createConversation(['visitor_token' => 'visitor_tok_close_0001']);
        $h = ['X-Kefu-Token' => 'visitor_tok_close_0001'];

        // 结束会话
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/close', ['conversation_id' => $conv->id])
            ->assertOk()->assertJson(['code' => 0]);
        $conv->refresh();
        $this->assertSame(Conversation::STATUS_CLOSED, $conv->status);
        $this->assertSame('visitor', $conv->close_reason);
        $this->assertNotEmpty($conv->closed_at);

        // 已结束会话不能再发送
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/send', ['conversation_id' => $conv->id, 'content' => '还在吗'])
            ->assertJson(['code' => 41001]);

        // 评分越界
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/rate', ['conversation_id' => $conv->id, 'rating' => 6])
            ->assertJson(['code' => 42204]);

        // 正常评分
        $this->withHeaders($h)->postJson(self::VISITOR_API . '/rate', ['conversation_id' => $conv->id, 'rating' => 5, 'comment' => '服务很好'])
            ->assertOk()->assertJson(['code' => 0]);
        $conv->refresh();
        $this->assertSame(5, $conv->rating);
        $this->assertSame('服务很好', $conv->rating_comment);
        $this->assertNotEmpty($conv->rated_at);

        // 已结束会话后重新咨询 → 创建新会话
        $again = $this->withHeaders($h)->postJson(self::VISITOR_API . '/session', [])->json('data');
        $this->assertTrue($again['created']);
        $this->assertNotSame($conv->id, $again['conversation']['id']);
    }

    public function test_disabled_switch_blocks_visitor_api(): void
    {
        $this->seedConfig('enabled', '0');

        $res = $this->postJson(self::VISITOR_API . '/session', []);
        $res->assertOk()->assertJson(['code' => 50302]);

        $cfg = $this->getJson(self::VISITOR_API . '/config')->json('data');
        $this->assertFalse($cfg['enabled']);
        $this->assertFalse($cfg['sse']['available']);
    }

    public function test_sse_ticket_endpoint_returns_ticket(): void
    {
        $conv = $this->createConversation(['visitor_token' => 'visitor_tok_sse_00001']);

        $res = $this->withHeaders(['X-Kefu-Token' => 'visitor_tok_sse_00001'])
            ->getJson(self::VISITOR_API . '/sse-ticket?conversation_id=' . $conv->id);
        $res->assertOk()->assertJson(['code' => 0]);
        $this->assertFalse($res->json('data.available'));
        $this->assertNotEmpty($res->json('data.path'));
    }

    public function test_widget_script_endpoint(): void
    {
        $res = $this->get('/kefu/widget.js');
        $res->assertOk();
        $this->assertStringContainsString('application/javascript', (string) $res->headers->get('Content-Type'));
        $this->assertStringContainsString('cmspro-kefu-widget', (string) $res->getContent());
        $this->assertStringContainsString('/api/home/kefu/config', (string) $res->getContent());
    }

    public function test_chat_page_renders(): void
    {
        $res = $this->get('/kefu');
        $res->assertOk();
        $res->assertSee('kefuApp', false);
        $res->assertSee('/api/home/kefu', false);
        $res->assertSee('在线客服');

        $embed = $this->get('/kefu?embed=1&channel=widget&agent_id=7');
        $embed->assertOk();
        $embed->assertSee('is-embed', false);
        $this->assertMatchesRegularExpression('/agentId:\s*7/', (string) $embed->getContent());
        // 回归：elRatingDone 必须已声明，避免会话创建成功后抛 ReferenceError 被误报为「会话创建失败」
        $embed->assertSee("var elRatingDone = \$('kefuRatingDone');", false);
        // 回归：时间格式化捕获组索引正确（m[1]=月 m[2]=日 m[3]=时 m[4]=分），避免出现 24-09 22:undefined
        $embed->assertSee("return m[1] + '-' + m[2] + ' ' + m[3] + ':' + m[4];", false);
    }
}