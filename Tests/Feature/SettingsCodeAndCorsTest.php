<?php

namespace App\Apps\CmsproKefu\Tests\Feature;

use App\Apps\CmsproKefu\Install;
use App\Apps\CmsproKefu\Middleware\AllowKefuCors;
use App\Apps\CmsproKefu\Tests\KefuTestCase;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * 客服设置页布局与「客服代码」生成、访客接口跨域接入测试
 */
class SettingsCodeAndCorsTest extends KefuTestCase
{
    /**
     * 设置页保存栏固定在页面底部（U57），并提供「客服代码」Tab
     */
    public function test_settings_page_has_fixed_bottom_bar_and_code_tab(): void
    {
        $this->actingAdminWithAllPermissions();

        $res = $this->get('/admin/cmspro/kefu/settings');
        $res->assertOk();
        $html = (string) $res->getContent();

        // 固定底部保存栏
        $this->assertStringContainsString('class="bottom-bar"', $html);
        $this->assertStringContainsString('.bottom-bar', $html);
        $this->assertStringContainsString('position: fixed', $html);
        $this->assertStringNotContainsString('class="button-container"', $html);
        $this->assertStringContainsString('id="btnSave"', $html);
        $this->assertStringContainsString('id="btnReload"', $html);

        // 「客服代码」Tab：客服列表代码 + 客服按钮代码 + 客服窗口代码，均带预览按钮
        $this->assertStringContainsString('客服代码', $html);
        $this->assertStringContainsString('KEFU_BASE', $html);
        $this->assertStringContainsString('客服列表代码', $html);
        $this->assertStringContainsString('/kefu/agents.js?ids=', $html);
        $this->assertStringContainsString('btnCopyAgentsCode', $html);
        $this->assertStringContainsString('btnPreviewAgentsCode', $html);
        $this->assertStringContainsString('客服按钮代码', $html);
        $this->assertStringContainsString('/kefu/widget.js', $html);
        $this->assertStringContainsString('btnCopyWidgetCode', $html);
        $this->assertStringContainsString('btnPreviewWidgetCode', $html);
        $this->assertStringContainsString('客服窗口代码', $html);
        $this->assertStringContainsString('embed=1&channel=widget', $html);
        $this->assertStringContainsString('btnCopyWindowCode', $html);
        $this->assertStringContainsString('btnPreviewWindowCode', $html);
        $this->assertStringContainsString('codeWidth', $html);
        $this->assertStringContainsString('codeHeight', $html);
        // 代码预览弹层（srcdoc iframe）
        $this->assertStringContainsString('openCodePreview', $html);
        $this->assertStringContainsString('code-preview-frame', $html);
        // 客服选择器
        $this->assertStringContainsString('agentPicker', $html);
        $this->assertStringContainsString('agent-pick-btn', $html);
    }

    /**
     * 悬浮挂件设置：客服头像支持上传 / 从附件中选择，主题色支持点击选择颜色
     */
    public function test_settings_page_supports_avatar_upload_and_color_picker(): void
    {
        $this->actingAdminWithAllPermissions();

        $res = $this->get('/admin/cmspro/kefu/settings');
        $res->assertOk();
        $html = (string) $res->getContent();

        // 客服头像：单行文本 + 上传 / 从附件中选择 + 预览
        $this->assertStringContainsString("it.name === 'widget_avatar'", $html);
        $this->assertStringContainsString('data-image-upload', $html);
        $this->assertStringContainsString('从附件中选择', $html);
        $this->assertStringContainsString('data-image-pick', $html);
        $this->assertStringContainsString('/api/admin/attachments/upload', $html);
        $this->assertStringContainsString('/admin/attachment?picker=1', $html);
        $this->assertStringContainsString('selectedAttachmentUrl', $html);
        $this->assertStringContainsString('data-image-preview', $html);

        // 主题色：点击颜色号/色块打开颜色选择器
        $this->assertStringContainsString("it.name === 'widget_color'", $html);
        $this->assertStringContainsString('setting-color-pick', $html);
        $this->assertStringContainsString('data-color-for', $html);
        $this->assertStringContainsString('data-color-text', $html);
        $this->assertStringContainsString('type="color"', $html);
    }

    /**
     * 设置接口返回可选客服列表；公开客服列表接口按 ids 过滤并展示在线状态（关闭总开关统一离线）
     */
    public function test_agents_list_api_filters_selected_agents_and_reports_online_status(): void
    {
        $this->actingAdminWithAllPermissions();

        $adminOnline = $this->createAdmin('online');
        $adminBusy = $this->createAdmin('busy');
        $adminOffline = $this->createAdmin('offline');
        $online = $this->createAgent($adminOnline, ['nickname' => '小美', 'status' => 'online', 'avatar' => '/uploads/a.png']);
        $busy = $this->createAgent($adminBusy, ['nickname' => '小刚', 'status' => 'busy']);
        $offline = $this->createAgent($adminOffline, ['nickname' => '', 'status' => 'offline']);

        // 设置接口附带可选客服（供「客服列表代码」勾选，不暴露管理员账号）
        $settings = $this->getJson(self::API . '/settings');
        $settings->assertOk()->assertJson(['code' => 0]);
        $agents = collect($settings->json('data.agents'))->keyBy('id');
        $this->assertCount(3, $agents);
        $this->assertSame('小美', $agents[$online->id]['nickname']);
        $this->assertSame('online', $agents[$online->id]['status']);
        $this->assertSame('在线', $agents[$online->id]['status_label']);
        $this->assertSame((string) $adminOffline->name, $agents[$offline->id]['nickname']);
        $this->assertArrayNotHasKey('admin_id', $agents[$online->id]);

        // 公开接口按 ids 顺序返回所选客服，仅含公开字段
        $res = $this->withHeaders(['Origin' => 'https://external.example.org'])
            ->getJson(self::VISITOR_API . '/agents?ids=' . $busy->id . ',' . $online->id . ',999999');
        $res->assertOk()->assertJson(['code' => 0]);
        $res->assertHeader('Access-Control-Allow-Origin', '*');
        $this->assertTrue($res->json('data.enabled'));
        $list = $res->json('data.agents');
        $this->assertCount(2, $list);
        $this->assertSame($busy->id, $list[0]['id']);
        $this->assertSame('忙碌', $list[0]['status_label']);
        $this->assertSame($online->id, $list[1]['id']);
        $this->assertSame('在线', $list[1]['status_label']);
        $this->assertStringEndsWith('/uploads/a.png', $list[1]['avatar']);
        $this->assertArrayNotHasKey('admin_id', $list[1]);

        // 非法 ids 不报错，返回空列表
        $bad = $this->getJson(self::VISITOR_API . '/agents?ids=1,abc');
        $bad->assertOk()->assertJson(['code' => 0]);
        $this->assertSame([], $bad->json('data.agents'));

        // 关闭在线客服总开关后，所有坐席统一按离线展示
        $this->seedConfig('enabled', '0');
        $disabled = $this->getJson(self::VISITOR_API . '/agents?ids=' . $online->id);
        $disabled->assertOk();
        $this->assertFalse($disabled->json('data.enabled'));
        $this->assertSame('offline', $disabled->json('data.agents.0.status'));
        $this->assertSame('离线', $disabled->json('data.agents.0.status_label'));
    }

    /**
     * 客服列表脚本按 ids 输出可嵌入 JS，含状态配色与轮询渲染逻辑
     */
    public function test_agent_list_script_is_embeddable(): void
    {
        $res = $this->get('/kefu/agents.js?ids=2,1');
        $res->assertOk();
        $this->assertStringContainsString('application/javascript', (string) $res->headers->get('Content-Type'));
        $js = (string) $res->getContent();
        $this->assertStringContainsString('cmspro-kefu-agents', $js);
        $this->assertStringContainsString('/api/home/kefu/agents?ids=', $js);
        $this->assertStringContainsString('"2,1"', $js);
        $this->assertStringContainsString('在线', $js);
        $this->assertStringContainsString('忙碌', $js);
        $this->assertStringContainsString('离线', $js);
        $this->assertStringContainsString('setInterval(load, 20000)', $js);
        $this->assertStringContainsString('cmspro-kefu-chat-modal', $js);
        $this->assertStringContainsString("agent_id=' + encodeURIComponent(id)", $js);
        $this->assertStringContainsString('点击咨询', $js);

        // 非法 ids 清洗为空，不输出脚本注入内容
        $bad = $this->get('/kefu/agents.js?ids=<script>');
        $bad->assertOk();
        $this->assertStringNotContainsString('<script>', (string) $bad->getContent());
        $this->assertStringContainsString('var IDS = "";', (string) $bad->getContent());
    }

    /**
     * 访客公开配置支持外部站点跨域读取（CORS），并处理 OPTIONS 预检
     */
    public function test_visitor_api_supports_cors_for_external_sites(): void
    {
        (new Install())->install();

        $res = $this->withHeaders(['Origin' => 'https://external.example.org'])
            ->getJson(self::VISITOR_API . '/config');
        $res->assertOk();
        $res->assertJson(['code' => 0]);
        $res->assertHeader('Access-Control-Allow-Origin', '*');

        $opt = $this->withHeaders(['Origin' => 'https://external.example.org'])
            ->call('OPTIONS', self::VISITOR_API . '/config');
        $opt->assertStatus(204);
        $opt->assertHeader('Access-Control-Allow-Origin', '*');
    }

    /**
     * 访客接口豁免 CSRF，保障外部站点 iframe 跨站嵌入（第三方 Cookie 受限）时仍可建立会话
     */
    public function test_visitor_routes_exclude_csrf_and_keep_cors_middleware(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/home/kefu/'));

        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $this->assertContains(
                ValidateCsrfToken::class,
                $route->excludedMiddleware(),
                $route->uri() . ' 应豁免 CSRF'
            );
        }

        $config = $routes->first(fn ($route) => $route->uri() === 'api/home/kefu/config');
        $this->assertNotNull($config);
        $this->assertContains(AllowKefuCors::class, $config->gatherMiddleware());
    }
}