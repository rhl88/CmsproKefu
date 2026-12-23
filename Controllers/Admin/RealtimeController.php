<?php

namespace App\Apps\CmsproKefu\Controllers\Admin;

use App\Apps\CmsproKefu\Services\KefuSignalRuntime;
use App\Apps\CmsproKefu\Services\RealtimeService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

/**
 * 在线客服 · 实时服务（kefusignal 本地服务拓展管理）
 */
class RealtimeController extends Controller
{
    public function __construct(
        private readonly KefuSignalRuntime $runtime,
        private readonly RealtimeService $realtime
    ) {
    }

    /**
     * 实时服务页面
     */
    public function index()
    {
        return view('cmspro.kefu::Admin.realtime.index');
    }

    /**
     * 概览：拓展状态、探活结果、SSE 接入配置
     */
    public function overview()
    {
        $overview = $this->runtime->overview();
        $overview['sse'] = [
            'available' => $this->realtime->isAvailable(),
            'public_path' => $this->realtime->ssePublicPath(),
            'endpoint' => $this->realtime->endpoint(),
        ];

        return ApiResponse::success($overview);
    }

    /**
     * 安装（或更新）拓展
     */
    public function install()
    {
        $res = $this->runtime->install();
        $this->realtime->flushAvailability();

        return $res;
    }

    /**
     * 写入配置并启动
     */
    public function start()
    {
        $res = $this->runtime->start();
        $this->realtime->flushAvailability();

        return $res;
    }

    /**
     * 停止
     */
    public function stop()
    {
        $res = $this->runtime->stop();
        $this->realtime->flushAvailability();

        return $res;
    }

    /**
     * 重新写入配置并重启
     */
    public function restart()
    {
        $res = $this->runtime->restart();
        $this->realtime->flushAvailability();

        return $res;
    }

    /**
     * 运行日志
     */
    public function logs(Request $request)
    {
        $tail = max(10, min(2000, (int) $request->input('tail', 200)));

        return $this->runtime->logs($tail);
    }
}