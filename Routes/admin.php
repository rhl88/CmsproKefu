<?php

/**
 * 在线客服 · 后台页面与接口路由
 *
 * 挂载信息（ServiceProvider::registerRoutes）：
 * - 前缀：admin/cmspro/kefu
 * - 中间件在本文件内分两组声明：页面组 ['web','auth:admin']、
 *   接口组 [ForceJsonResponse,'web','auth:admin']（顺序见 ServiceProvider 注释）
 *
 * 权限中间件别名 cmspro.kefu.permission:{suffix}，suffix 对应 manifest.json
 * permissions[].code 的后缀。逐条挂载，避免组级中间件叠加导致「需同时拥有多个权限」。
 */

use App\Apps\CmsproKefu\Controllers\Admin\AgentController;
use App\Apps\CmsproKefu\Controllers\Admin\ConversationController;
use App\Apps\CmsproKefu\Controllers\Admin\QuickReplyController;
use App\Apps\CmsproKefu\Controllers\Admin\RealtimeController;
use App\Apps\CmsproKefu\Controllers\Admin\SettingController;
use App\Apps\CmsproKefu\Controllers\Admin\StatsController;
use App\Apps\CmsproKefu\Controllers\Admin\WorkbenchController;
use App\Apps\CmsproKefu\Middleware\ForceJsonResponse;
use Illuminate\Support\Facades\Route;

/** 页面路由中间件：保留无权限时渲染应用自有 403 视图的能力，不强制 JSON */
$webMiddleware = ['web', 'auth:admin'];

/** 接口路由中间件：ForceJsonResponse 必须排在 auth 之前，保证校验失败 422、会话过期 401 均为 JSON */
$apiMiddleware = [ForceJsonResponse::class, 'web', 'auth:admin'];

// ══ 一、页面路由 ══════════════════════════════════════════════
Route::middleware($webMiddleware)->group(function () {
    // 客服工作台
    Route::get('/workbench', [WorkbenchController::class, 'index'])
        ->middleware('cmspro.kefu.permission:workbench');

    // 会话记录
    Route::get('/conversations', [ConversationController::class, 'index'])
        ->middleware('cmspro.kefu.permission:session');

    // 客服坐席
    Route::get('/agents', [AgentController::class, 'index'])
        ->middleware('cmspro.kefu.permission:agent');

    // 快捷回复
    Route::get('/quick-replies', [QuickReplyController::class, 'index'])
        ->middleware('cmspro.kefu.permission:quickreply');

    // 客服统计
    Route::get('/stats', [StatsController::class, 'index'])
        ->middleware('cmspro.kefu.permission:stats');

    // 实时通道（kefusignal 拓展）
    Route::get('/realtime', [RealtimeController::class, 'index'])
        ->middleware('cmspro.kefu.permission:realtime');

    // 客服设置
    Route::get('/settings', [SettingController::class, 'index'])
        ->middleware('cmspro.kefu.permission:setting');
});

// ══ 二、接口路由（前缀 /api）══════════════════════════════════
Route::prefix('api')->middleware($apiMiddleware)->group(function () {
    // ── 工作台 ──
    Route::get('/workbench/overview', [WorkbenchController::class, 'overview'])
        ->middleware('cmspro.kefu.permission:workbench');
    Route::get('/workbench/conversations', [WorkbenchController::class, 'conversations'])
        ->middleware('cmspro.kefu.permission:workbench');
    Route::get('/workbench/conversations/{id}/messages', [WorkbenchController::class, 'messages'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:workbench');
    Route::post('/workbench/conversations/{id}/claim', [WorkbenchController::class, 'claim'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:workbench');
    Route::post('/workbench/conversations/{id}/send', [WorkbenchController::class, 'send'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:workbench');
    Route::post('/workbench/conversations/{id}/read', [WorkbenchController::class, 'read'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:workbench');
    Route::post('/workbench/conversations/{id}/transfer', [WorkbenchController::class, 'transfer'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:workbench');
    Route::post('/workbench/conversations/{id}/close', [WorkbenchController::class, 'close'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:workbench');
    Route::get('/workbench/agents', [WorkbenchController::class, 'agents'])
        ->middleware('cmspro.kefu.permission:workbench');
    Route::get('/workbench/quick-replies', [WorkbenchController::class, 'quickReplies'])
        ->middleware('cmspro.kefu.permission:workbench');
    Route::get('/workbench/sse-ticket', [WorkbenchController::class, 'sseTicket'])
        ->middleware('cmspro.kefu.permission:workbench');
    Route::post('/workbench/heartbeat', [WorkbenchController::class, 'heartbeat'])
        ->middleware('cmspro.kefu.permission:workbench');
    Route::post('/workbench/status', [WorkbenchController::class, 'status'])
        ->middleware('cmspro.kefu.permission:workbench');

    // ── 会话记录（只读）──
    Route::get('/conversations', [ConversationController::class, 'list'])
        ->middleware('cmspro.kefu.permission:session');
    Route::get('/conversations/{id}', [ConversationController::class, 'detail'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:session');
    Route::get('/conversations/{id}/messages', [ConversationController::class, 'messages'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:session');

    // ── 客服坐席 ──
    Route::get('/agents', [AgentController::class, 'list'])
        ->middleware('cmspro.kefu.permission:agent');
    Route::post('/agents', [AgentController::class, 'store'])
        ->middleware('cmspro.kefu.permission:agent');
    Route::put('/agents/{id}', [AgentController::class, 'update'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:agent');
    Route::delete('/agents/{id}', [AgentController::class, 'destroy'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:agent');

    // ── 快捷回复 ──
    Route::get('/quick-replies', [QuickReplyController::class, 'list'])
        ->middleware('cmspro.kefu.permission:quickreply');
    Route::post('/quick-replies', [QuickReplyController::class, 'store'])
        ->middleware('cmspro.kefu.permission:quickreply');
    Route::put('/quick-replies/{id}', [QuickReplyController::class, 'update'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:quickreply');
    Route::delete('/quick-replies/{id}', [QuickReplyController::class, 'destroy'])
        ->whereNumber('id')
        ->middleware('cmspro.kefu.permission:quickreply');

    // ── 统计 ──
    Route::get('/stats', [StatsController::class, 'data'])
        ->middleware('cmspro.kefu.permission:stats');

    // ── 设置 ──
    Route::get('/settings', [SettingController::class, 'getSettings'])
        ->middleware('cmspro.kefu.permission:setting');
    Route::put('/settings', [SettingController::class, 'update'])
        ->middleware('cmspro.kefu.permission:setting');

    // ── 实时通道 ──
    Route::get('/realtime/overview', [RealtimeController::class, 'overview'])
        ->middleware('cmspro.kefu.permission:realtime');
    Route::post('/realtime/install', [RealtimeController::class, 'install'])
        ->middleware('cmspro.kefu.permission:realtime');
    Route::post('/realtime/start', [RealtimeController::class, 'start'])
        ->middleware('cmspro.kefu.permission:realtime');
    Route::post('/realtime/stop', [RealtimeController::class, 'stop'])
        ->middleware('cmspro.kefu.permission:realtime');
    Route::post('/realtime/restart', [RealtimeController::class, 'restart'])
        ->middleware('cmspro.kefu.permission:realtime');
    Route::get('/realtime/logs', [RealtimeController::class, 'logs'])
        ->middleware('cmspro.kefu.permission:realtime');
});