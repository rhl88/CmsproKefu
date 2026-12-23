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

        // 「客服代码」Tab：客服按钮代码 + 客服窗口代码
        $this->assertStringContainsString('客服代码', $html);
        $this->assertStringContainsString('KEFU_BASE', $html);
        $this->assertStringContainsString('客服按钮代码', $html);
        $this->assertStringContainsString('/kefu/widget.js', $html);
        $this->assertStringContainsString('btnCopyWidgetCode', $html);
        $this->assertStringContainsString('客服窗口代码', $html);
        $this->assertStringContainsString('embed=1&channel=widget', $html);
        $this->assertStringContainsString('btnCopyWindowCode', $html);
        $this->assertStringContainsString('codeWidth', $html);
        $this->assertStringContainsString('codeHeight', $html);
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