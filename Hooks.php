<?php

namespace App\Apps\CmsproKefu;

use App\Apps\CmsproKefu\Models\Conversation;
use App\Services\HookManager;

/**
 * 在线客服钩子
 *
 * 一、监听系统钩子（框架提供）
 * - admin.notifications.todos：向后台通知中心注册聚合待办（等待接入的会话）
 * - dashboard.stats：向系统仪表盘统计注入在线客服指标
 *
 * 二、自定义钩子点（在 Service 层对应写操作后触发，其他应用可监听）
 * - cmspro.kefu.conversation.created   Action：会话创建后（参数：Conversation）
 * - cmspro.kefu.message.sent           Action：消息发出后（参数：Conversation, Message）
 * - cmspro.kefu.conversation.closed    Action：会话结束后（参数：Conversation）
 * - cmspro.kefu.conversation.assigned  Action：会话分配给坐席后（参数：Conversation, agent）
 *
 * 所有 register 调用第 4 参必须传 app_id：应用被禁用或卸载时框架据此自动摘除。
 */
class Hooks
{
    private const APP_ID = 'cmspro.kefu';

    public function register(HookManager $hooks): void
    {
        // ══ 一、通知中心聚合待办 ═══════════════════════════════════
        $hooks->registerFilter('admin.notifications.todos', function ($todos) {
            try {
                $waiting = Conversation::waiting()->count();
                if ($waiting > 0) {
                    $todos[] = [
                        'key' => self::APP_ID . '.waiting',
                        'title' => '在线客服待接入',
                        'count' => $waiting,
                        'link' => '/admin/cmspro/kefu/workbench?tab=waiting',
                        'permission_code' => 'cmspro.kefu.workbench',
                    ];
                }

                $adminId = auth('admin')->id();
                if ($adminId !== null) {
                    $mine = Conversation::serving()->where('agent_admin_id', $adminId)->count();
                    if ($mine > 0) {
                        $todos[] = [
                            'key' => self::APP_ID . '.serving',
                            'title' => '我在接待的会话',
                            'count' => $mine,
                            'link' => '/admin/cmspro/kefu/workbench?tab=serving',
                            'permission_code' => 'cmspro.kefu.workbench',
                        ];
                    }
                }
            } catch (\Throwable $e) {
                self::writeLog('admin.notifications.todos', $e->getMessage());
            }

            return $todos;
        }, 10, self::APP_ID);

        // ══ 二、系统仪表盘统计注入 ═════════════════════════════════
        $hooks->registerFilter('dashboard.stats', [$this, 'filterDashboardStats'], 10, self::APP_ID);
    }

    /**
     * 向仪表盘统计注入在线客服指标
     *
     * @param array<string, mixed> $stats
     * @return array<string, mixed>
     */
    public function filterDashboardStats(array $stats): array
    {
        try {
            $stats['kefu_waiting_count'] = Conversation::waiting()->count();
            $stats['kefu_serving_count'] = Conversation::serving()->count();
        } catch (\Throwable $e) {
            self::writeLog('dashboard.stats', $e->getMessage());
        }

        return $stats;
    }

    private static function writeLog(string $hook, string $message): void
    {
        try {
            \Illuminate\Support\Facades\Log::warning('在线客服钩子执行失败', [
                'app' => self::APP_ID,
                'hook' => $hook,
                'error' => $message,
            ]);
        } catch (\Throwable) {
            // 日志系统不可用时静默忽略
        }
    }
}