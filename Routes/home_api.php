<?php

/**
 * 在线客服 · 前台访客接口路由
 *
 * 挂载信息（ServiceProvider::registerRoutes）：
 * - 前缀：api/home/kefu
 * - 组级中间件：['web']，无认证；访客身份由 visitor_token 校验（X-Kefu-Token 请求头）
 *
 * 接口组额外叠加：
 * - ForceJsonResponse：校验失败 422、错误统一 JSON
 * - AllowKefuCors：允许外部系统页面跨域读取公开配置（挂件脚本）
 * - 豁免 CSRF：访客接口无登录态、身份由访客令牌校验；外部站点 iframe 嵌入时第三方 Cookie
 *   可能被浏览器拦截导致 Session 缺失，豁免后跨站嵌入仍可正常建立会话
 * 写接口叠加限流。
 */

use App\Apps\CmsproKefu\Controllers\Home\KefuApiController;
use App\Apps\CmsproKefu\Middleware\AllowKefuCors;
use App\Apps\CmsproKefu\Middleware\ForceJsonResponse;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware([ForceJsonResponse::class, AllowKefuCors::class])->group(function () {
    // 跨域预检（OPTIONS）统一返回 204
    Route::options('/{any?}', fn () => response('', 204))
        ->where('any', '.*')
        ->withoutMiddleware(ValidateCsrfToken::class);

    // 公开配置与 SSE 可用性探测
    Route::get('/config', [KefuApiController::class, 'config'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:120,1');

    // 客服列表公开数据（外部站点客服列表脚本轮询在线状态）
    Route::get('/agents', [KefuApiController::class, 'agents'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:240,1');

    // 创建或恢复会话
    Route::post('/session', [KefuApiController::class, 'openSession'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:30,1');

    // 拉取消息（历史 / 增量）
    Route::get('/messages', [KefuApiController::class, 'messages'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:180,1');

    // 访客发送消息
    Route::post('/send', [KefuApiController::class, 'send'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:60,1');

    // 访客已读
    Route::post('/read', [KefuApiController::class, 'read'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:180,1');

    // 访客请求转人工
    Route::post('/handoff', [KefuApiController::class, 'handoff'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:30,1');

    // 访客结束会话
    Route::post('/close', [KefuApiController::class, 'close'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:30,1');

    // 满意度评价
    Route::post('/rate', [KefuApiController::class, 'rate'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:30,1');

    // SSE 订阅票据（kefusignal 拓展可用时返回）
    Route::get('/sse-ticket', [KefuApiController::class, 'sseTicket'])
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->middleware('throttle:60,1');
});