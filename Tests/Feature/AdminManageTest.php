<?php

namespace App\Apps\CmsproKefu\Tests\Feature;

use App\Apps\CmsproKefu\Install;
use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Models\Message;
use App\Apps\CmsproKefu\Models\QuickReply;
use App\Apps\CmsproKefu\Tests\KefuTestCase;

/**
 * 后台管理接口测试：会话记录、坐席、快捷回复、统计、设置、实时服务与后台页面
 */
class AdminManageTest extends KefuTestCase
{
    // ════════════════════════════════════════════════════════════
    // 会话记录（只读）
    // ════════════════════════════════════════════════════════════

    public function test_conversation_list_filters_and_detail(): void
    {
        $admin = $this->actingAdminWithAllPermissions();
        $agent = $this->createAgent($admin, ['nickname' => '小美']);

        $rated = $this->createConversation([
            'status' => Conversation::STATUS_CLOSED,
            'channel' => Conversation::CHANNEL_WEB,
            'visitor_name' => '张三',
            'agent_admin_id' => $admin->id,
            'rating' => 5,
        ]);
        $unrated = $this->createConversation([
            'status' => Conversation::STATUS_WAITING,
            'visitor_name' => '李四',
        ]);
        Message::create([
            'conversation_id' => $rated->id, 'sender_type' => Message::SENDER_VISITOR,
            'sender_id' => null, 'msg_type' => Message::TYPE_TEXT, 'content' => '你们几点下班', 'is_read' => 1,
        ]);

        $list = $this->getJson(self::API . '/conversations');
        $list->assertOk()->assertJson(['code' => 0]);
        $list->assertJsonPath('data.total', 2);
        $byId = collect($list->json('data.items'))->keyBy('id');
        // agent_name 取管理员显示名（AdminUser.name）
        $this->assertSame('kefu_perm', $byId[$rated->id]['agent_name']);
        $this->assertSame(1, $byId[$rated->id]['message_count']);
        $this->assertSame(0, $byId[$unrated->id]['message_count']);

        // 过滤：已评价、渠道、关键词、坐席
        $this->assertSame(1, $this->getJson(self::API . '/conversations?rated=1')->json('data.total'));
        $this->assertSame(1, $this->getJson(self::API . '/conversations?rated=0')->json('data.total'));
        $this->assertSame(1, $this->getJson(self::API . '/conversations?channel=web')->json('data.total'));
        $this->assertSame(1, $this->getJson(self::API . '/conversations?status=waiting')->json('data.total'));
        $this->assertSame(1, $this->getJson(self::API . '/conversations?agent_admin_id=' . $admin->id)->json('data.total'));
        $this->assertSame(1, $this->getJson(self::API . '/conversations?keyword=张三')->json('data.total'));

        // 详情
        $detail = $this->getJson(self::API . '/conversations/' . $rated->id);
        $detail->assertOk()->assertJson(['code' => 0]);
        $detail->assertJsonPath('data.conversation.id', $rated->id);
        $detail->assertJsonPath('data.conversation.rating', 5);
        $detail->assertJsonPath('data.conversation.channel', Conversation::CHANNEL_WEB);
        $this->assertCount(1, $detail->json('data.messages'));
        $this->assertSame('你们几点下班', $detail->json('data.messages.0.content'));

        // 消息接口
        $msgs = $this->getJson(self::API . '/conversations/' . $rated->id . '/messages');
        $msgs->assertOk()->assertJson(['code' => 0]);
        $this->assertCount(1, $msgs->json('data.messages'));

        // 不存在
        $this->getJson(self::API . '/conversations/999999')->assertJson(['code' => 40401]);
    }

    // ════════════════════════════════════════════════════════════
    // 客服坐席
    // ════════════════════════════════════════════════════════════

    public function test_agent_crud_and_delete_guard(): void
    {
        $this->actingAdminWithAllPermissions();
        $adminB = $this->createAdmin('kefu_b');

        // 列表附带管理员下拉
        $empty = $this->getJson(self::API . '/agents');
        $empty->assertOk()->assertJson(['code' => 0]);
        $this->assertNotEmpty($empty->json('data.admins'));

        // 非法输入
        $this->postJson(self::API . '/agents', [])->assertJson(['code' => 40001]);
        $this->postJson(self::API . '/agents', ['admin_id' => $adminB->id, 'max_sessions' => 0])->assertJson(['code' => 40001]);
        $this->postJson(self::API . '/agents', ['admin_id' => $adminB->id, 'status' => 'unknown'])->assertJson(['code' => 40001]);
        $this->postJson(self::API . '/agents', ['admin_id' => 999999, 'max_sessions' => 3])->assertJson(['code' => 40402]);

        // 新增
        $created = $this->postJson(self::API . '/agents', [
            'admin_id' => $adminB->id,
            'nickname' => '',
            'max_sessions' => 4,
            'status' => Agent::STATUS_ONLINE,
            'sort' => 2,
        ]);
        $created->assertOk()->assertJson(['code' => 0]);
        $agentId = (int) $created->json('data.agent.id');
        $this->assertNotEmpty($created->json('data.agent.nickname'));
        $this->assertSame(4, (int) $created->json('data.agent.max_sessions'));

        // 重复添加
        $this->postJson(self::API . '/agents', ['admin_id' => $adminB->id, 'max_sessions' => 3])
            ->assertJson(['code' => 40901]);

        // 修改
        $updated = $this->putJson(self::API . '/agents/' . $agentId, [
            'nickname' => '坐席B',
            'max_sessions' => 9,
            'status' => Agent::STATUS_OFFLINE,
            'sort' => 5,
        ]);
        $updated->assertOk()->assertJson(['code' => 0]);
        $this->assertSame('坐席B', $updated->json('data.agent.nickname'));
        $this->assertSame(Agent::STATUS_OFFLINE, $updated->json('data.agent.status'));

        // 列表
        $list = $this->getJson(self::API . '/agents?keyword=坐席B');
        $this->assertSame(1, count($list->json('data.items')));

        // 有待接待会话时禁止删除
        $serving = $this->createConversation([
            'status' => Conversation::STATUS_SERVING,
            'agent_admin_id' => $adminB->id,
        ]);
        $this->deleteJson(self::API . '/agents/' . $agentId)->assertJson(['code' => 41003]);

        // 结束会话后可删除
        $serving->update(['status' => Conversation::STATUS_CLOSED]);
        $this->deleteJson(self::API . '/agents/' . $agentId)->assertOk()->assertJson(['code' => 0]);
        $this->assertNull(Agent::find($agentId));
    }

    // ════════════════════════════════════════════════════════════
    // 快捷回复
    // ════════════════════════════════════════════════════════════

    public function test_quick_reply_crud(): void
    {
        $this->actingAdminWithAllPermissions();

        // 校验
        $this->postJson(self::API . '/quick-replies', ['title' => '', 'content' => 'x'])->assertJson(['code' => 40001]);
        $this->postJson(self::API . '/quick-replies', ['title' => '标题', 'content' => ''])->assertJson(['code' => 40001]);
        $this->postJson(self::API . '/quick-replies', ['title' => '标题', 'content' => '内容', 'status' => 9])->assertJson(['code' => 40001]);

        // 新增
        $created = $this->postJson(self::API . '/quick-replies', [
            'group_name' => '售后',
            'title' => '发票说明',
            'content' => '电子发票将在 24 小时内发送到您的邮箱。',
            'sort' => 3,
            'status' => 1,
        ]);
        $created->assertOk()->assertJson(['code' => 0]);
        $id = (int) $created->json('data.item.id');
        $this->assertSame('售后', $created->json('data.item.group_name'));

        // 修改
        $updated = $this->putJson(self::API . '/quick-replies/' . $id, [
            'group_name' => '财务',
            'title' => '发票说明',
            'content' => '更新后的发票说明',
            'sort' => 1,
            'status' => 0,
        ]);
        $updated->assertOk()->assertJson(['code' => 0]);
        $this->assertSame(0, (int) $updated->json('data.item.status'));
        $this->assertSame('更新后的发票说明', $updated->json('data.item.content'));

        // 列表：关键词 / 状态 / 分页
        $this->createQuickReply('问候', '您好', 1);
        $all = $this->getJson(self::API . '/quick-replies');
        $all->assertOk()->assertJson(['code' => 0]);
        $this->assertSame(2, (int) $all->json('data.total'));

        $this->assertSame(1, (int) $this->getJson(self::API . '/quick-replies?status=1')->json('data.total'));
        $this->assertSame(1, (int) $this->getJson(self::API . '/quick-replies?keyword=发票')->json('data.total'));
        $paged = $this->getJson(self::API . '/quick-replies?per_page=1&page=2');
        $this->assertSame(1, count($paged->json('data.items')));

        // 删除
        $this->deleteJson(self::API . '/quick-replies/' . $id)->assertOk()->assertJson(['code' => 0]);
        $this->deleteJson(self::API . '/quick-replies/' . $id)->assertJson(['code' => 40401]);
        $this->putJson(self::API . '/quick-replies/999999', ['title' => 'x', 'content' => 'y'])->assertJson(['code' => 40401]);
    }

    // ════════════════════════════════════════════════════════════
    // 统计
    // ════════════════════════════════════════════════════════════

    public function test_stats_data(): void
    {
        $admin = $this->actingAdminWithAllPermissions();
        $this->createAgent($admin, ['nickname' => '小美']);

        $this->createConversation([
            'status' => Conversation::STATUS_CLOSED,
            'agent_admin_id' => $admin->id,
            'rating' => 5,
            'closed_at' => now(),
        ]);
        $this->createConversation([
            'status' => Conversation::STATUS_CLOSED,
            'agent_admin_id' => $admin->id,
            'rating' => 3,
            'closed_at' => now(),
        ]);
        $this->createConversation(['status' => Conversation::STATUS_WAITING]);

        $res = $this->getJson(self::API . '/stats?start_date=' . date('Y-m-d', strtotime('-2 days')) . '&end_date=' . date('Y-m-d'));
        $res->assertOk()->assertJson(['code' => 0]);
        $res->assertJsonPath('data.range.days', 3);
        $res->assertJsonPath('data.summary.range_total', 3);
        $res->assertJsonPath('data.summary.range_closed', 2);
        $res->assertJsonPath('data.summary.rating_count', 2);
        $res->assertJsonPath('data.summary.rating_avg', 4);
        $res->assertJsonPath('data.summary.waiting', 1);

        // 评分分布固定 5→1 顺序
        $this->assertCount(5, $res->json('data.rating_distribution'));
        $this->assertSame(5, (int) $res->json('data.rating_distribution.0.rating'));
        $this->assertSame(1, (int) $res->json('data.rating_distribution.0.count'));
        $this->assertSame(1, (int) $res->json('data.rating_distribution.2.count'));

        // 每日趋势
        $this->assertCount(3, $res->json('data.trend'));
        $today = collect($res->json('data.trend'))->firstWhere('date', date('Y-m-d'));
        $this->assertSame(3, (int) $today['total']);
        $this->assertSame(2, (int) $today['closed']);

        // 按坐席
        $this->assertCount(1, $res->json('data.by_agent'));
        $this->assertSame('小美', $res->json('data.by_agent.0.agent_name'));
        $this->assertSame(2, (int) $res->json('data.by_agent.0.total'));
        $this->assertEquals(4.0, (float) $res->json('data.by_agent.0.rating_avg'));

        // 非法日期回退默认值、起止颠倒自动交换
        $fallback = $this->getJson(self::API . '/stats?start_date=bad&end_date=bad');
        $fallback->assertOk()->assertJsonPath('data.range.days', 7);

        $swapped = $this->getJson(self::API . '/stats?start_date=2026-12-10&end_date=2026-12-01');
        $swapped->assertOk()->assertJsonPath('data.range.start_date', '2026-12-01');
        $swapped->assertJsonPath('data.range.end_date', '2026-12-10');
    }

    // ════════════════════════════════════════════════════════════
    // 设置（依赖 Install 写入 manifest 配置项）
    // ════════════════════════════════════════════════════════════

    public function test_settings_read_and_update(): void
    {
        $this->actingAdminWithAllPermissions();
        (new Install())->install();

        $res = $this->getJson(self::API . '/settings');
        $res->assertOk()->assertJson(['code' => 0]);
        $groups = collect($res->json('data.groups'));
        $this->assertCount(5, $groups);
        $this->assertSame('客服基础设置', $groups[0]['title']);
        $this->assertSame('app_cmspro_kefu_basic', $groups[0]['name']);

        // 配置项短名来自 code 去前缀，而不是中文 title
        $basic = collect($groups[0]['items'])->keyBy('name');
        $this->assertTrue($basic->has('enabled'));
        $this->assertFalse($basic->has('启用客服'));
        $this->assertSame('启用客服', $basic['enabled']['title']);
        $this->assertSame('1', $basic['enabled']['value']);
        $this->assertNotEmpty($basic['enabled']['tips']);

        // 下拉选项随 manifest 入库
        $widget = collect($groups[1]['items'])->keyBy('name');
        $this->assertSame('select', $widget['widget_position']['type']);
        $this->assertCount(3, $widget['widget_position']['options']);

        // 保存合法配置
        $put = $this->putJson(self::API . '/settings', ['items' => [
            'site_title' => '康源客服',
            'poll_interval' => '5',
            'welcome_message' => '您好呀',
            'widget_color' => '#ff6600',
            'widget_position' => 'left_bottom',
            'strategy' => 'round_robin',
            'min_score' => '0.5',
            'max_content_length' => '500',
        ]]);
        $put->assertOk()->assertJson(['code' => 0, 'message' => '保存成功']);

        // 重新读取确认已生效
        $after = collect($this->getJson(self::API . '/settings')->json('data.groups.0.items'))->keyBy('name');
        $this->assertSame('康源客服', $after['site_title']['value']);
        $this->assertSame('5', $after['poll_interval']['value']);

        // 未知配置项 / 非法值
        $this->putJson(self::API . '/settings', ['items' => ['not_exists' => 'x']])->assertJson(['code' => 40001]);
        $this->putJson(self::API . '/settings', ['items' => ['widget_color' => 'red']])->assertJson(['code' => 40001]);
        $this->putJson(self::API . '/settings', ['items' => ['poll_interval' => '1']])->assertJson(['code' => 40001]);
        $this->putJson(self::API . '/settings', ['items' => ['work_hours_start' => '25:00']])->assertJson(['code' => 40001]);
        $this->putJson(self::API . '/settings', ['items' => ['site_title' => '']])->assertJson(['code' => 40001]);
        $this->putJson(self::API . '/settings', ['items' => ['mode' => 'x']])->assertJson(['code' => 40001]);
        $this->putJson(self::API . '/settings', ['items' => []])->assertJson(['code' => 40001]);

        // 依赖应用未安装时，开启机器人 / 敏感词应用被拦截
        $this->putJson(self::API . '/settings', ['items' => ['robot_enabled' => '1']])->assertJson(['code' => 40001]);
        $this->putJson(self::API . '/settings', ['items' => ['sensitive_source' => 'app']])->assertJson(['code' => 40001]);
    }

    // ════════════════════════════════════════════════════════════
    // 实时服务
    // ════════════════════════════════════════════════════════════

    public function test_realtime_overview_and_logs(): void
    {
        $this->actingAdminWithAllPermissions();

        $res = $this->getJson(self::API . '/realtime/overview');
        $res->assertOk()->assertJson(['code' => 0]);
        $res->assertJsonStructure(['data' => [
            'extension' => ['available', 'installed', 'running'],
            'probe' => ['reachable'],
            'config' => ['path', 'exists', 'listen', 'public_prefix', 'nginx_upstream', 'sse_url'],
            'sse' => ['available', 'public_path', 'endpoint'],
        ]]);
        $res->assertJsonPath('data.config.sse_url', '/kefu-sse/sse');
        $res->assertJsonPath('data.sse.available', false);

        // 日志接口：本地服务不可用时返回业务错误码（HTTP 仍为 200）
        $logs = $this->getJson(self::API . '/realtime/logs?tail=50');
        $logs->assertOk();
        $logs->assertJsonStructure(['code', 'message']);
        $this->assertContains($logs->json('code'), [0, 50001, 50301]);
    }

    // ════════════════════════════════════════════════════════════
    // 后台页面渲染与权限拦截
    // ════════════════════════════════════════════════════════════

    public function test_admin_pages_render_for_authorized_admin(): void
    {
        $this->actingAdminWithAllPermissions();

        foreach (['workbench', 'conversations', 'agents', 'quick-replies', 'stats', 'settings', 'realtime'] as $page) {
            $res = $this->get('/admin/cmspro/kefu/' . $page);
            $res->assertOk();
            $res->assertSee('/admin/cmspro/kefu/api', false);
        }
    }

    public function test_admin_page_renders_forbidden_view_without_permission(): void
    {
        $this->registerPermissions();
        $this->actingAdmin();

        $res = $this->get('/admin/cmspro/kefu/workbench');
        $res->assertStatus(403);
        $this->assertStringContainsString('无访问权限', (string) $res->getContent());
    }

    public function test_admin_page_redirects_guest_to_login(): void
    {
        $res = $this->get('/admin/cmspro/kefu/workbench');
        $res->assertRedirect();
    }

    /**
     * 构造一条快捷回复
     */
    private function createQuickReply(string $title, string $content, int $status): QuickReply
    {
        return QuickReply::create([
            'group_name' => '常用',
            'title' => $title,
            'content' => $content,
            'sort' => 1,
            'hits' => 0,
            'status' => $status,
        ]);
    }
}