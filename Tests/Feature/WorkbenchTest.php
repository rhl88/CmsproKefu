<?php

namespace App\Apps\CmsproKefu\Tests\Feature;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Models\Message;
use App\Apps\CmsproKefu\Models\QuickReply;
use App\Apps\CmsproKefu\Tests\KefuTestCase;

/**
 * 后台客服工作台接口测试
 */
class WorkbenchTest extends KefuTestCase
{
    public function test_guest_is_rejected_with_401(): void
    {
        $this->getJson(self::API . '/workbench/overview')->assertStatus(401);
    }

    public function test_admin_without_permission_gets_403(): void
    {
        $this->registerPermissions();
        $this->actingAdmin();

        $res = $this->getJson(self::API . '/workbench/overview');
        $res->assertStatus(403)->assertJson(['code' => 40301]);
    }

    public function test_overview_returns_stats_and_agent_state(): void
    {
        $admin = $this->actingAdminWithAllPermissions();
        $this->createAgent($admin, ['status' => Agent::STATUS_ONLINE, 'max_sessions' => 8]);
        $this->createConversation(['status' => Conversation::STATUS_WAITING]);
        $this->createConversation(['status' => Conversation::STATUS_SERVING, 'agent_admin_id' => $admin->id]);

        $res = $this->getJson(self::API . '/workbench/overview');
        $res->assertOk()->assertJson(['code' => 0]);
        $res->assertJsonPath('data.stats.waiting', 1);
        $res->assertJsonPath('data.stats.serving', 1);
        $res->assertJsonPath('data.stats.agents_online', 1);
        $res->assertJsonPath('data.my_agent.admin_id', $admin->id);
        $res->assertJsonPath('data.my_agent.is_me', true);
        $res->assertJsonPath('data.my_agent.max_sessions', 8);
        $res->assertJsonPath('data.sse.available', false);
    }

    public function test_conversation_scopes(): void
    {
        $admin = $this->actingAdminWithAllPermissions();
        $other = $this->createAdmin('other');

        $waiting = $this->createConversation(['status' => Conversation::STATUS_WAITING]);
        $mine = $this->createConversation(['status' => Conversation::STATUS_SERVING, 'agent_admin_id' => $admin->id]);
        $others = $this->createConversation(['status' => Conversation::STATUS_SERVING, 'agent_admin_id' => $other->id]);
        $robot = $this->createConversation(['status' => Conversation::STATUS_ROBOT]);
        $closed = $this->createConversation(['status' => Conversation::STATUS_CLOSED]);

        $ids = fn (string $scope) => collect($this->getJson(self::API . '/workbench/conversations?scope=' . $scope)
            ->assertOk()->assertJson(['code' => 0])->json('data.items'))->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$waiting->id, $mine->id, $others->id, $robot->id], $ids('active'));
        $this->assertSame([$waiting->id], $ids('waiting'));
        $this->assertSame([$mine->id], $ids('mine'));
        $this->assertSame([$mine->id, $others->id], collect($ids('serving'))->sort()->values()->all());
        $this->assertSame([$robot->id], $ids('robot'));
        $this->assertSame([$closed->id], $ids('closed'));
    }

    public function test_claim_send_read_and_incremental_messages(): void
    {
        $admin = $this->actingAdminWithAllPermissions();
        $this->createAgent($admin, ['status' => Agent::STATUS_OFFLINE]);
        $conv = $this->createConversation(['visitor_token' => 'visitor_flow_000001']);

        // 接入前不能发送
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/send', ['content' => '稍等'])
            ->assertJson(['code' => 41002]);

        // 接入
        $claim = $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/claim');
        $claim->assertOk()->assertJson(['code' => 0]);
        $claim->assertJsonPath('data.conversation.status', Conversation::STATUS_SERVING);
        $claim->assertJsonPath('data.conversation.agent_admin_id', $admin->id);

        // 重复接入幂等
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/claim')
            ->assertOk()->assertJson(['code' => 0]);

        // 访客先发一条，产生客服未读
        $this->withHeaders(['X-Kefu-Token' => 'visitor_flow_000001'])
            ->postJson(self::VISITOR_API . '/send', ['conversation_id' => $conv->id, 'content' => '需要开发票'])
            ->assertJson(['code' => 0]);
        $this->assertSame(1, $conv->fresh()->agent_unread);

        // 客服拉取消息 → 自动标记已读
        $msgs = $this->getJson(self::API . '/workbench/conversations/' . $conv->id . '/messages?after_id=0');
        $msgs->assertOk()->assertJson(['code' => 0]);
        $this->assertCount(1, $msgs->json('data.messages'));
        $this->assertSame(0, $conv->fresh()->agent_unread);
        $visitorMsgId = (int) $msgs->json('data.messages.0.id');

        // 客服回复
        $send = $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/send', ['content' => '好的，马上为您处理']);
        $send->assertOk()->assertJson(['code' => 0]);
        $this->assertSame(Message::SENDER_AGENT, $send->json('data.message.sender_type'));
        $this->assertSame($admin->id, $send->json('data.message.sender_id'));
        $send->assertJsonPath('data.conversation.last_sender_type', Message::SENDER_AGENT);

        // 空内容 / 超长内容
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/send', ['content' => '  '])
            ->assertJson(['code' => 42201]);
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/send', ['content' => str_repeat('长', 1001)])
            ->assertJson(['code' => 42202]);

        // 增量拉取
        $inc = $this->getJson(self::API . '/workbench/conversations/' . $conv->id . '/messages?after_id=' . $visitorMsgId);
        $this->assertCount(1, $inc->json('data.messages'));
        $this->assertSame('好的，马上为您处理', $inc->json('data.messages.0.content'));

        // 人工已读
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/read')
            ->assertOk()->assertJson(['code' => 0]);

        // 访客侧可见客服回复
        $visitorMsgs = $this->withHeaders(['X-Kefu-Token' => 'visitor_flow_000001'])
            ->getJson(self::VISITOR_API . '/messages?conversation_id=' . $conv->id . '&after_id=' . $visitorMsgId);
        $this->assertCount(1, $visitorMsgs->json('data.messages'));
        $this->assertSame('好的，马上为您处理', $visitorMsgs->json('data.messages.0.content'));
    }

    public function test_claim_errors(): void
    {
        $admin = $this->actingAdminWithAllPermissions();
        $other = $this->createAdmin('other');

        // 不是坐席
        $conv = $this->createConversation(['status' => Conversation::STATUS_WAITING]);
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/claim')
            ->assertJson(['code' => 40302]);

        // 已被他人接待
        $this->createAgent($admin);
        $taken = $this->createConversation(['status' => Conversation::STATUS_SERVING, 'agent_admin_id' => $other->id]);
        $this->postJson(self::API . '/workbench/conversations/' . $taken->id . '/claim')
            ->assertJson(['code' => 40901]);

        // 已结束
        $closed = $this->createConversation(['status' => Conversation::STATUS_CLOSED]);
        $this->postJson(self::API . '/workbench/conversations/' . $closed->id . '/claim')
            ->assertJson(['code' => 41001]);

        // 不存在
        $this->postJson(self::API . '/workbench/conversations/999999/claim')
            ->assertJson(['code' => 40401]);
    }

    public function test_transfer_close_and_ownership_guard(): void
    {
        $admin = $this->actingAdminWithAllPermissions();
        $other = $this->createAdmin('agent_b');
        $roleB = $this->createRole('kefu_operator_b', '在线客服B');
        $other->roles()->attach($roleB->id);
        $this->grantRole($roleB, ['workbench']);
        $this->createAgent($admin);
        $this->createAgent($other, ['nickname' => '坐席B']);

        $conv = $this->createConversation(['status' => Conversation::STATUS_SERVING, 'agent_admin_id' => $admin->id]);

        // 转给自己被拒
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/transfer', ['to_admin_id' => $admin->id])
            ->assertJson(['code' => 40001]);

        // 转给不存在的坐席
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/transfer', ['to_admin_id' => 999999])
            ->assertJson(['code' => 40402]);

        // 正常转接
        $res = $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/transfer', ['to_admin_id' => $other->id]);
        $res->assertOk()->assertJson(['code' => 0]);
        $res->assertJsonPath('data.conversation.agent_admin_id', $other->id);
        $this->assertSame($other->id, (int) $conv->fresh()->agent_admin_id);

        // 原坐席已失去归属：发消息与结束均被拒
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/send', ['content' => '还在吗'])
            ->assertJson(['code' => 40303]);
        $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/close')
            ->assertJson(['code' => 40303]);

        // 新坐席结束会话
        $this->actingAs($other, 'admin');
        $closed = $this->postJson(self::API . '/workbench/conversations/' . $conv->id . '/close');
        $closed->assertOk()->assertJson(['code' => 0]);
        $closed->assertJsonPath('data.conversation.status', Conversation::STATUS_CLOSED);
        $this->assertSame('agent', $conv->fresh()->close_reason);
    }

    public function test_status_switch_and_queue_drain(): void
    {
        $admin = $this->actingAdminWithAllPermissions();
        $agent = $this->createAgent($admin, ['status' => Agent::STATUS_OFFLINE]);
        $waiting = $this->createConversation(['status' => Conversation::STATUS_WAITING]);

        // 非法状态
        $this->postJson(self::API . '/workbench/status', ['status' => 'unknown'])
            ->assertJson(['code' => 40001]);

        // 上线 → 自动接起排队会话
        $res = $this->postJson(self::API . '/workbench/status', ['status' => Agent::STATUS_ONLINE]);
        $res->assertOk()->assertJson(['code' => 0]);
        $res->assertJsonPath('data.my_agent.status', Agent::STATUS_ONLINE);

        $fresh = $waiting->fresh();
        $this->assertSame(Conversation::STATUS_SERVING, $fresh->status);
        $this->assertSame($admin->id, (int) $fresh->agent_admin_id);

        // 心跳刷新在线时间
        $this->postJson(self::API . '/workbench/heartbeat')->assertOk()->assertJson(['code' => 0]);
        $this->assertNotNull($agent->fresh()->last_online_at);

        // 切忙
        $this->postJson(self::API . '/workbench/status', ['status' => Agent::STATUS_BUSY])
            ->assertOk()->assertJsonPath('data.my_agent.status', Agent::STATUS_BUSY);
    }

    public function test_status_requires_agent_record(): void
    {
        $this->actingAdminWithAllPermissions();

        $this->postJson(self::API . '/workbench/status', ['status' => Agent::STATUS_ONLINE])
            ->assertJson(['code' => 40302]);
    }

    public function test_workbench_agents_and_quick_replies_and_sse_ticket(): void
    {
        $admin = $this->actingAdminWithAllPermissions();
        $this->createAgent($admin, ['status' => Agent::STATUS_ONLINE]);
        QuickReply::create(['group_name' => '常见', 'title' => '语气词', 'content' => '您好', 'sort' => 1, 'status' => 1, 'hits' => 0]);
        QuickReply::create(['group_name' => '常见', 'title' => '停用项', 'content' => '停用', 'sort' => 2, 'status' => 0, 'hits' => 0]);

        $agents = $this->getJson(self::API . '/workbench/agents');
        $agents->assertOk()->assertJson(['code' => 0]);
        $this->assertCount(1, $agents->json('data.agents'));
        $this->assertTrue($agents->json('data.agents.0.is_me'));

        $qr = $this->getJson(self::API . '/workbench/quick-replies');
        $qr->assertOk()->assertJson(['code' => 0]);
        $this->assertCount(1, $qr->json('data.items'));
        $this->assertSame('您好', $qr->json('data.items.0.content'));

        $ticket = $this->getJson(self::API . '/workbench/sse-ticket');
        $ticket->assertOk()->assertJson(['code' => 0]);
        $this->assertFalse($ticket->json('data.available'));
        $this->assertNotEmpty($ticket->json('data.ticket'));
    }
}