<?php

namespace App\Apps\CmsproKefu;

use App\Models\AdminPermission;
use App\Models\AdminRole;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 在线客服安装脚本
 *
 * 执行顺序（框架控制）：
 * - 安装：install() → 迁移 → 注册菜单/配置/权限 → postInstall()
 * - 卸载：uninstall() → 回滚迁移 → 删除菜单/配置/权限
 * - 升级：upgrade() → 增量迁移 → 更新菜单/权限
 *
 * 注意：uninstall() 中禁止直接 DELETE 应用数据表，表清理一律交给迁移 down()。
 */
class Install
{
    /** 应用标识 */
    private const APP_ID = 'cmspro.kefu';

    /** 默认快捷回复（首次安装时创建） */
    private const DEFAULT_QUICK_REPLIES = [
        [
            'group_name' => '常用',
            'title' => '问候语',
            'content' => '您好，很高兴为您服务，请问有什么可以帮您？',
            'sort' => 1,
        ],
        [
            'group_name' => '常用',
            'title' => '请稍等',
            'content' => '请稍等，我马上帮您核实一下。',
            'sort' => 2,
        ],
        [
            'group_name' => '常用',
            'title' => '结束语',
            'content' => '感谢您的咨询，如还有其他问题欢迎随时联系我们，祝您生活愉快！',
            'sort' => 3,
        ],
    ];

    public function install(): void
    {
        $this->runMigrations();
        $this->seedDefaultConfigs();
        $this->seedDefaultQuickReplies();
        $this->grantPermissionsToExistingRoles();
        $this->clearPermissionCache();
    }

    /**
     * 卸载
     *
     * 必须自行回滚迁移，确保业务表与 migrations 记录一定被清理（详见开发文档第十二章兜底要求）。
     */
    public function uninstall(): void
    {
        $this->rollbackMigrations();
        $this->removeConfigs();
        $this->clearPermissionCache();
    }

    public function upgrade(string $fromVersion, string $toVersion): void
    {
        $this->runMigrations();
        $this->seedDefaultConfigs();
        $this->seedDefaultQuickReplies();

        if (version_compare($fromVersion, '1.0.0', '<')) {
            // 1.0.0 为首个版本，无历史数据需要转换
        }

        $this->grantPermissionsToExistingRoles();
        $this->clearPermissionCache();
    }

    /**
     * 清除权限注册状态缓存
     *
     * CheckKefuPermission 会把「权限码是否已注册」缓存 5 分钟，安装/升级/卸载后立即清理，
     * 避免刚注册或刚移除权限的短时间内仍读到旧状态。
     */
    protected function clearPermissionCache(): void
    {
        $permissions = $this->readManifest()['permissions'] ?? [];

        foreach ($permissions as $permission) {
            $code = is_array($permission) ? ($permission['code'] ?? null) : $permission;
            if ($code) {
                Cache::forget(\App\Apps\CmsproKefu\Middleware\CheckKefuPermission::CACHE_KEY_PREFIX . $code);
            }
        }
    }

    /**
     * 执行迁移（兜底机制）
     *
     * 迁移失败时记录日志并向上抛出，避免「安装提示成功但数据表缺失」的静默故障。
     */
    protected function runMigrations(): void
    {
        $migrationFiles = glob(__DIR__ . '/Migrations/*.php') ?: [];
        sort($migrationFiles);

        foreach ($migrationFiles as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (!method_exists($migration, 'up')) {
                continue;
            }

            try {
                $migration->up();

                DB::table('migrations')->insert([
                    'migration' => $migrationName,
                    'batch' => (int) DB::table('migrations')->max('batch') + 1,
                ]);
            } catch (\Throwable $e) {
                Log::error('在线客服应用迁移执行失败', [
                    'app' => self::APP_ID,
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);

                throw new \RuntimeException(
                    '在线客服应用迁移执行失败：' . basename($file) . '，原因：' . $e->getMessage(),
                    0,
                    $e
                );
            }
        }
    }

    /**
     * 回滚迁移（兜底机制）
     *
     * 逆序回滚全部迁移并删除 migrations 表记录；仅回滚有记录的迁移。
     */
    protected function rollbackMigrations(): void
    {
        $migrationFiles = glob(__DIR__ . '/Migrations/*.php') ?: [];

        foreach (array_reverse($migrationFiles) as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (!DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (!method_exists($migration, 'down')) {
                continue;
            }

            try {
                $migration->down();
                DB::table('migrations')->where('migration', $migrationName)->delete();
            } catch (\Throwable $e) {
                Log::error('在线客服应用迁移回滚失败', [
                    'app' => self::APP_ID,
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 从 manifest.json 同步配置到数据库（三向同步）
     * - 新增配置：写入默认值
     * - 已有配置：仅更新结构，保留用户已设置的 value
     * - 已删除配置：清理 DB 残留
     */
    protected function seedDefaultConfigs(): void
    {
        if (!class_exists(\App\Models\ConfigGroup::class) || !class_exists(\App\Models\ConfigItem::class)) {
            return;
        }

        $manifest = $this->readManifest();
        if ($manifest === []) {
            return;
        }

        $appId = self::APP_ID;
        $prefix = app_id_to_table_prefix($appId);
        $manifestCodes = [];

        foreach ($manifest['config_groups'] ?? [] as $groupDef) {
            $group = \App\Models\ConfigGroup::updateOrCreate(
                ['code' => $prefix . $groupDef['name']],
                [
                    'name' => $groupDef['title'],
                    'app_id' => $appId,
                    'sort' => 0,
                    'status' => 1,
                ]
            );

            foreach ($groupDef['items'] as $index => $item) {
                $fullCode = $prefix . $item['name'];
                $manifestCodes[] = $fullCode;

                $existing = \App\Models\ConfigItem::where('code', $fullCode)->first();

                if ($existing) {
                    // 已有记录 → 仅更新结构信息，不覆盖用户设置的 value
                    $existing->update([
                        'group_id' => $group->id,
                        'name' => $item['title'],
                        'type' => $item['type'] ?? 'text',
                        'options' => $item['options'] ?? null,
                        'tips' => $item['tips'] ?? '',
                        'sort' => $index,
                        'status' => 1,
                    ]);
                } else {
                    \App\Models\ConfigItem::create([
                        'code' => $fullCode,
                        'group_id' => $group->id,
                        'name' => $item['title'],
                        'type' => $item['type'] ?? 'text',
                        'options' => $item['options'] ?? null,
                        'value' => $item['value'] ?? '',
                        'tips' => $item['tips'] ?? '',
                        'sort' => $index,
                        'status' => 1,
                    ]);
                }
            }
        }

        // 清理 manifest 中已删除的配置项
        \App\Models\ConfigItem::where('code', 'like', $prefix . '%')
            ->whereNotIn('code', $manifestCodes)
            ->delete();

        // 清理无子项的配置组
        \App\Models\ConfigGroup::where('app_id', $appId)
            ->whereDoesntHave('items')
            ->delete();
    }

    /**
     * 创建默认快捷回复（仅在表为空时写入）
     */
    protected function seedDefaultQuickReplies(): void
    {
        $modelClass = Models\QuickReply::class;
        if (!class_exists($modelClass)) {
            return;
        }

        try {
            if ($modelClass::query()->exists()) {
                return;
            }

            foreach (self::DEFAULT_QUICK_REPLIES as $reply) {
                $modelClass::create(array_merge($reply, ['hits' => 0, 'status' => 1]));
            }
        } catch (\Throwable $e) {
            Log::warning('在线客服默认快捷回复创建失败', [
                'app' => self::APP_ID,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 卸载时清理配置
     */
    protected function removeConfigs(): void
    {
        try {
            $prefix = app_id_to_table_prefix(self::APP_ID);
            \App\Models\ConfigItem::where('code', 'like', $prefix . '%')->delete();
            \App\Models\ConfigGroup::where('app_id', self::APP_ID)->delete();
        } catch (\Throwable $e) {
            Log::warning('在线客服配置清理失败', ['app' => self::APP_ID, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 读取 manifest.json
     *
     * @return array<string, mixed>
     */
    protected function readManifest(): array
    {
        $manifestPath = __DIR__ . '/manifest.json';
        if (!file_exists($manifestPath)) {
            return [];
        }

        return json_decode((string) file_get_contents($manifestPath), true) ?: [];
    }

    /**
     * 为已存在的启用角色补授应用权限
     */
    protected function grantPermissionsToExistingRoles(): void
    {
        if (!class_exists(AdminPermission::class) || !class_exists(AdminRole::class)) {
            return;
        }

        $permissionIds = $this->ensurePermissionsRegistered();
        if ($permissionIds === []) {
            return;
        }

        try {
            AdminRole::enabled()->each(function (AdminRole $role) use ($permissionIds): void {
                $role->permissions()->syncWithoutDetaching($permissionIds);
            });
        } catch (\Throwable $e) {
            Log::warning('在线客服权限授予存量角色失败', ['app' => self::APP_ID, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 确保 manifest 声明的权限已写入框架权限表（幂等）
     *
     * @return array<int, int> 权限主键集合
     */
    protected function ensurePermissionsRegistered(): array
    {
        $permissions = $this->readManifest()['permissions'] ?? [];
        $permissionIds = [];

        foreach ($permissions as $permission) {
            $code = is_array($permission) ? ($permission['code'] ?? null) : $permission;
            if (!$code) {
                continue;
            }

            $name = is_array($permission) ? ($permission['name'] ?? $code) : $permission;

            $permissionIds[] = AdminPermission::firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'module' => self::APP_ID, 'app_id' => self::APP_ID]
            )->id;
        }

        return $permissionIds;
    }
}