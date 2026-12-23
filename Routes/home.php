<?php

/**
 * 在线客服 · 前台页面路由
 *
 * 挂载信息（ServiceProvider::registerRoutes）：
 * - 无前缀，组级中间件 ['web']，无认证
 */

use App\Apps\CmsproKefu\Controllers\Home\ChatPageController;
use Illuminate\Support\Facades\Route;

// 独立聊天页（embed=1 时为挂件 iframe 嵌入模式）
Route::get('/kefu', [ChatPageController::class, 'index'])->name('cmspro.kefu.chat');

// 悬浮挂件脚本（任意页面引入 <script src="/kefu/widget.js" defer></script>）
Route::get('/kefu/widget.js', [ChatPageController::class, 'widgetScript'])->name('cmspro.kefu.widget');