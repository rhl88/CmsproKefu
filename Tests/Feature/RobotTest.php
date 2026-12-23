<?php

namespace App\Apps\CmsproKefu\Tests\Feature;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Models\Message;
use App\Apps\CmsproKefu\Services\RobotService;
use App\Apps\CmsproKefu\Tests\KefuTestCase;

/**
 * AI 知识库机器人兜底测试
 */
class RobotTest extends KefuTestCase
{
    public function test_wants_human_keywords(): void
    {
        $robot = app(RobotService::class);
        foreach (['转人工', '我要人工客服', '帮我找人工', '联系人工处理', '换真人来'] as $text) {
            $this->assertTrue($robot->wantsHuman($text), $text);
        }
        foreach (['你好', '怎么开发票', '人工'] as $text) {
            $this->assertFalse($robot->wantsHuman($text), $text);
        }
    }

    public function test_handoff_moves_robot_conversation_to_waiting_with_tip(): void
    {
        $this->seedConfig('handoff_tip', '正在为您转接人工，请稍等');
        $conv = $this->createConversation(['status' => Conversation::STATUS_ROBOT]);

        app(RobotService::class)->handoff($conv);

        $fresh = $conv->fresh();
        $this->assertSame(Conversation::STATUS_WAITING, $fresh->status);

        $tip = Message::where('conversation_id', $conv->id)->where('sender_type', Message::SENDER_SYSTEM)->first();
        $this->assertNotNull($tip);
        $this->assertSame('正在为您转接人工，请稍等', $tip->content);
        $this->assertSame(Message::TYPE_SYSTEM, $tip->msg_type);
    }

    public function test_handoff_assigns_online_agent(): void
    {
        $admin = $this->createAdmin();
        $this->createAgent($admin, ['status' => Agent::STATUS_ONLINE]);
        $conv = $this->createConversation(['status' => Conversation::STATUS_ROBOT]);

        app(RobotService::class)->handoff($conv);

        $fresh = $conv->fresh();
        $this->assertSame(Conversation::STATUS_SERVING, $fresh->status);
        $this->assertSame($admin->id, (int) $fresh->agent_admin_id);
    }

    public function test_handoff_is_noop_for_closed_or_serving(): void
    {
        $closed = $this->createConversation(['status' => Conversation::STATUS_CLOSED]);
        app(RobotService::class)->handoff($closed);
        $this->assertSame(Conversation::STATUS_CLOSED, $closed->fresh()->status);

        $serving = $this->createConversation(['status' => Conversation::STATUS_ROBOT]);
        $serving->update(['status' => Conversation::STATUS_SERVING]);
        app(RobotService::class)->handoff($serving);
        $this->assertSame(Conversation::STATUS_SERVING, $serving->fresh()->status);
        $this->assertSame(0, Message::where('conversation_id', $serving->id)->count());
    }

    public function test_dispatch_does_nothing_when_robot_unavailable(): void
    {
        $robot = app(RobotService::class);
        if ($robot->available()) {
            $this->markTestSkipped('当前测试环境 AI 基座与知识库均可用，跳过不可用分支');
        }

        $conv = $this->createConversation(['status' => Conversation::STATUS_ROBOT, 'visitor_token' => 'visitor_robot_000001']);

        $this->assertFalse($robot->shouldHandle($conv));

        // 访客发送消息 → 正常落库，但会话仍停留在 robot 状态，不产生机器人/系统回复
        $this->withHeaders(['X-Kefu-Token' => 'visitor_robot_000001'])
            ->postJson(self::VISITOR_API . '/send', ['conversation_id' => $conv->id, 'content' => '转人工'])
            ->assertOk()->assertJson(['code' => 0]);

        $this->assertSame(Conversation::STATUS_ROBOT, $conv->fresh()->status);
        $this->assertSame(1, Message::where('conversation_id', $conv->id)->count());
    }

    public function test_robot_enabled_config_does_not_take_effect_without_dependencies(): void
    {
        $this->seedConfig('robot_enabled', '1');

        $robot = app(RobotService::class);
        if ($robot->available()) {
            $this->markTestSkipped('当前测试环境 AI 基座与知识库均可用，跳过不可用分支');
        }

        // 依赖不可用时，新会话不会进入 robot 状态，而是直接进入人工排队
        $res = $this->postJson(self::VISITOR_API . '/session', []);
        $res->assertOk()->assertJson(['code' => 0]);
        $this->assertSame(Conversation::STATUS_WAITING, $res->json('data.conversation.status'));
    }
}