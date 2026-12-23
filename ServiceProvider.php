<?php

namespace App\Apps\CmsproKefu;

use App\Apps\CmsproKefu\Middleware\CheckKefuPermission;
use App\Apps\CmsproKefu\Middleware\ForceJsonResponse;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

/**
 * 在线客服 · 服务提供者
 *
 * 注册内容：
 * 1. 应用级中间件别名（cmspro.kefu.permission），按路由挂载权限校验
 * 2. 后台页面 / 后台接口 / 前台聊天页与访客接口 四组路由
 * 3. 视图命名空间 cmspro.kefu::
 * 4. 应用配置合并（Config/kefu.php → config('apps.cmspro.kefu')）
 */
class ServiceProvider extends BaseServiceProvider
{
    /** 应用根目录相对路径 */
    private const APP_PATH = 'app/Apps/CmsproKefu';

    /** 应用标识 */
    public const APP_ID = 'cmspro.kefu';

    /** 应用配置命名空间 */
    private const CONFIG_KEY = 'apps.cmspro.kefu';

    /** 视图命名空间 */
    private const VIEW_NAMESPACE = 'cmspro.kefu';

    public function register(): void
    {
        $this->mergeConfigFrom(
            base_path(self::APP_PATH . '/Config/kefu.php'),
            self::CONFIG_KEY
        );
    }

    public function boot(): void
    {
        $this->registerMiddlewareAlias();
        $this->registerRoutes();
        $this->loadViews();
    }

    /**
     * 注册权限中间件别名
     *
     * 用法：->middleware('cmspro.kefu.permission:workbench')
     */
    protected function registerMiddlewareAlias(): void
    {
        $this->app['router']->aliasMiddleware(
            'cmspro.kefu.permission',
            CheckKefuPermission::class
        );
    }

    /**
     * 注册四组路由
     *
     * 页面路由与接口路由分两组挂载：接口组 ForceJsonResponse 必须排在 auth 之前，
     * 确保校验失败 422、会话过期 401 均为 JSON 而非 302。具体中间件在路由文件内声明。
     */
    protected function registerRoutes(): void
    {
        // ── 后台管理端：/admin/cmspro/kefu（页面 + /api 业务接口）──
        Route::prefix('admin/cmspro/kefu')
            ->group(base_path(self::APP_PATH . '/Routes/admin.php'));

        // ── 前台访客接口：/api/home/kefu ──
        Route::prefix('api/home/kefu')
            ->middleware(['web'])
            ->group(base_path(self::APP_PATH . '/Routes/home_api.php'));

        // ── 前台页面：/kefu（独立聊天页）──
        Route::middleware(['web'])
            ->group(base_path(self::APP_PATH . '/Routes/home.php'));
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path(self::APP_PATH . '/Views'),
            self::VIEW_NAMESPACE
        );
    }
}