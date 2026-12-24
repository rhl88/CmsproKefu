<?php

namespace App\Apps\CmsproKefu\Tests\Feature;

use App\Apps\CmsproKefu\Install;
use App\Apps\CmsproKefu\Middleware\CheckKefuPermission;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Models\Message;
use App\Apps\CmsproKefu\Tests\KefuTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-23 验收整改回归测试
 *
 * 覆盖：消息表基础字段、日期区间参数、后台视图权限脚本与界面契约、聊天页与挂件图标合规、安装清权限缓存。
 */
class AcceptanceFixTest extends KefuTestCase
{
    public function test_messages_table_has_status_and_update_time(): void
    {
        $this->assertTrue(Schema::hasColumn('app_cmspro_kefu_messages', 'status'));
        $this->assertTrue(Schema::hasColumn('app_cmspro_kefu_messages', 'update_time'));

        $conv = $this->createConversation();
        $message = Message::create([
            'conversation_id' => $conv->id,
            'sender_type' => Message::SENDER_VISITOR,
            'sender_id' => null,
            'msg_type' => Message::TYPE_TEXT,
            'content' => '字段校验',
            'meta' => null,
            'is_read' => 0,
        ]);

        $this->assertSame(1, (int) $message->fresh()->status);
        $this->assertNotNull($message->fresh()->update_time);

        $serialized = $message->fresh()->toArray();
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $serialized['update_time']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $serialized['create_time']);
    }

    public function test_conversation_list_and_stats_accept_date_range(): void
    {
        $this->actingAdminWithAllPermissions();

        $inRange = $this->createConversation();
        DB::table('app_cmspro_kefu_conversations')->where('id', $inRange->id)->update(['create_time' => '2026-12-22 10:00:00']);

        $outRange = $this->createConversation();
        DB::table('app_cmspro_kefu_conversations')->where('id', $outRange->id)->update(['create_time' => '2026-12-01 10:00:00']);

        $range = urlencode('2026-12-20 ~ 2026-12-23');

        $list = $this->getJson(self::API . '/conversations?date_range=' . $range);
        $list->assertOk()->assertJson(['code' => 0]);
        $ids = array_column((array) $list->json('data.items'), 'id');
        $this->assertContains($inRange->id, $ids);
        $this->assertNotContains($outRange->id, $ids);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            (string) $list->json('data.items.0.create_time')
        );

        $stats = $this->getJson(self::API . '/stats?date_range=' . $range);
        $stats->assertOk()->assertJson(['code' => 0]);
        $this->assertSame('2026-12-20', $stats->json('data.range.start_date'));
        $this->assertSame('2026-12-23', $stats->json('data.range.end_date'));
        $this->assertSame(1, $stats->json('data.summary.range_total'));
    }

    public function test_admin_pages_render_permission_script_and_ui_contracts(): void
    {
        $this->actingAdminWithAllPermissions();

        $pages = ['workbench', 'conversations', 'agents', 'quick-replies', 'stats', 'settings', 'realtime'];
        foreach ($pages as $page) {
            $res = $this->get('/admin/cmspro/kefu/' . $page);
            $res->assertOk();
            $this->assertStringContainsString('CMSPRO_PERMISSIONS', (string) $res->getContent(), $page . ' 未引入前端权限脚本');
            $this->assertStringNotContainsString('#16baaa', (string) $res->getContent(), $page . ' 仍硬编码主色');
        }

        $conversations = (string) $this->get('/admin/cmspro/kefu/conversations')->getContent();
        $this->assertStringContainsString('skin: false', $conversations);
        $this->assertStringNotContainsString('page: true', $conversations);
        $this->assertStringContainsString('laydate.render', $conversations);
        $this->assertStringContainsString('dateRange', $conversations);
        $this->assertStringNotContainsString('type="date"', $conversations);
        $this->assertStringContainsString('data-permission="cmspro.kefu.session"', $conversations);
        $this->assertStringContainsString("table.on('rowDouble(convTable)'", $conversations);
        $this->assertStringContainsString('双击任意行查看会话详情', $conversations);

        $quickReplies = (string) $this->get('/admin/cmspro/kefu/quick-replies')->getContent();
        $this->assertStringContainsString('skin: false', $quickReplies);
        $this->assertStringNotContainsString('page: true', $quickReplies);
        $this->assertStringContainsString('data-permission="cmspro.kefu.quickreply"', $quickReplies);

        $agents = (string) $this->get('/admin/cmspro/kefu/agents')->getContent();
        $this->assertStringContainsString('skin: false', $agents);
        $this->assertStringNotContainsString('lay-ignore', $agents);
        $this->assertStringContainsString('lay-search', $agents);
        $this->assertStringContainsString('>工作人员</label>', $agents);
        $this->assertStringNotContainsString('>管理员</label>', $agents);
        $this->assertStringContainsString('data-permission="cmspro.kefu.agent"', $agents);

        $stats = (string) $this->get('/admin/cmspro/kefu/stats')->getContent();
        $this->assertStringNotContainsString('layui-form-label', $stats);
        $this->assertStringNotContainsString('★', $stats);
        $this->assertStringContainsString('fa-star', $stats);
        $this->assertStringContainsString('laydate.render', $stats);
        $this->assertStringContainsString('data-permission="cmspro.kefu.stats"', $stats);

        $workbench = (string) $this->get('/admin/cmspro/kefu/workbench')->getContent();
        $this->assertStringNotContainsString('shadeClose: true', $workbench);
        $this->assertStringNotContainsString('shade: 0.3', $workbench);
        $this->assertStringContainsString("shade: [0.5, '#000']", $workbench);
        $this->assertStringContainsString('closeBtn: 1', $workbench);

        $realtime = (string) $this->get('/admin/cmspro/kefu/realtime')->getContent();
        $this->assertStringContainsString('data-permission="cmspro.kefu.realtime"', $realtime);
    }

    public function test_chat_page_and_widget_use_official_icons_and_mobile_rules(): void
    {
        $this->seedConfig('enabled', '1');

        $chat = $this->get('/kefu')->assertOk();
        $html = (string) $chat->getContent();
        $this->assertStringNotContainsString('★', $html);
        $this->assertStringNotContainsString('<svg', $html);
        $this->assertStringContainsString('fa fa-star', $html);
        $this->assertStringContainsString('fa fa-paper-plane', $html);
        $this->assertStringContainsString('fa fa-headset', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringNotContainsString('maximum-scale=1', $html);
        $this->assertStringNotContainsString('window.confirm', $html);
        $this->assertStringContainsString('kefuConfirm', $html);
        $this->assertStringContainsString('prefers-reduced-motion', $html);
        $this->assertStringContainsString('-webkit-tap-highlight-color', $html);
        // 输入区与 Cmsprohome 弹出层客服一致：固定高度、不再用 autoGrow 导致初始即出现滚动条
        $this->assertStringNotContainsString('autoGrow', $html);
        $this->assertStringContainsString('height: 66px', $html);
        $this->assertStringContainsString('按 Enter 发送，Shift+Enter 换行', $html);
        // 消息行占满宽度，访客气泡按内容自适应（最多 82%），短消息不再被挤压换行
        $this->assertStringContainsString('.msg-row { display: flex; align-items: flex-start; gap: 8px; width: 100%; max-width: 100%;', $html);

        $widget = (string) $this->get('/kefu/widget.js')->assertOk()->getContent();
        $this->assertStringNotContainsString('<svg', $widget);
        $this->assertStringContainsString('kefu-headset.svg', $widget);
    }

    public function test_install_clears_permission_registration_cache(): void
    {
        $key = CheckKefuPermission::CACHE_KEY_PREFIX . 'cmspro.kefu.workbench';
        Cache::put($key, true, 300);
        $this->assertTrue(Cache::has($key));

        (new Install())->install();

        $this->assertFalse(Cache::has($key));
    }

    public function test_conversation_payload_keeps_date_format_after_serialize(): void
    {
        $this->actingAdminWithAllPermissions();
        $conv = $this->createConversation(['status' => Conversation::STATUS_SERVING]);

        $res = $this->getJson(self::API . '/conversations/' . $conv->id);
        $res->assertOk()->assertJson(['code' => 0]);
        $payload = $res->json('data.conversation');

        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $payload['create_time']);
        $this->assertStringNotContainsString('T', (string) $payload['create_time']);
    }
}