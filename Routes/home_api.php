<?php

/**
 * 在线客服 · 前台访客接口路由
 *
 * 挂载信息（ServiceProvider::registerRoutes）：
 * - 前缀：api/home/kefu
 * - 组级中间件：['web']，无认证；访客身份由 visitor_token 校验（X-Kefu-Token 请求头）
 *
 * 接口组额外叠加 ForceJsonResponse（校验失败 422、错误统一 JSON），写接口叠加限流。
 */

use App\Apps\CmsproKefu\Controllers\Home\KefuApiController;
use App\Apps\CmsproKefu\Middleware\ForceJsonResponse;
use Illuminate\Support\Facades\Route;

Route::middleware([ForceJsonResponse::class])->group(function () {
    // 公开配置与 SSE 可用性探测
    Route::get('/config', [KefuApiController::class, 'config'])->middleware('throttle:120,1');

    // 创建或恢复会话
    Route::post('/session', [KefuApiController::class, 'openSession'])->middleware('throttle:30,1');

    // 拉取消息（历史 / 增量）
    Route::get('/messages', [KefuApiController::class, 'messages'])->middleware('throttle:180,1');

    // 访客发送消息
    Route::post('/send', [KefuApiController::class, 'send'])->middleware('throttle:60,1');

    // 访客已读
    Route::post('/read', [KefuApiController::class, 'read'])->middleware('throttle:180,1');

    // 访客请求转人工
    Route::post('/handoff', [KefuApiController::class, 'handoff'])->middleware('throttle:30,1');

    // 访客结束会话
    Route::post('/close', [KefuApiController::class, 'close'])->middleware('throttle:30,1');

    // 满意度评价
    Route::post('/rate', [KefuApiController::class, 'rate'])->middleware('throttle:30,1');

    // SSE 订阅票据（kefusignal 拓展可用时返回）
    Route::get('/sse-ticket', [KefuApiController::class, 'sseTicket'])->middleware('throttle:60,1');
});