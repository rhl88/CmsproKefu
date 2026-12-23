<?php

namespace App\Apps\CmsproKefu\Tests;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Services\ConfigService;
use App\Apps\CmsproKefu\ServiceProvider;
use App\Models\AdminPermission;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 在线客服测试基类
 *
 * 1. 注册应用 ServiceProvider（内存库 apps 表为空，应用路由不会自动注册）
 * 2. 顺序执行应用全部迁移，建齐四张业务表
 * 3. 提供管理员、权限、坐席、会话、配置等构造方法
 * 4. 每个用例前清空缓存（配置与权限注册状态均有缓存，避免用例间串扰）
 */
abstract class KefuTestCase extends TestCase
{
    use RefreshDatabase;

    /** 应用标识，与 manifest.json 一致 */
    protected const APP_ID = 'cmspro.kefu';

    /** 后台接口前缀 */
    protected const API = '/admin/cmspro/kefu/api';

    /** 前台访客接口前缀 */
    protected const VISITOR_API = '/api/home/kefu';

    /** 应用声明的权限码 => 中文名称，与 manifest.json 的 permissions 一致 */
    protected const PERMISSIONS = [
        'cmspro.kefu.workbench' => '在线客服-客服工作台',
        'cmspro.kefu.session' => '在线客服-会话记录',
        'cmspro.kefu.agent' => '在线客服-客服坐席',
        'cmspro.kefu.quickreply' => '在线客服-快捷回复',
        'cmspro.kefu.stats' => '在线客服-数据统计',
        'cmspro.kefu.setting' => '在线客服-设置管理',
        'cmspro.kefu.realtime' => '在线客服-实时服务',
    ];

    /** 应用迁移文件，按执行顺序排列 */
    private const MIGRATIONS = [
        '2026_12_23_000001_create_app_cmspro_kefu_conversations_table.php',
        '2026_12_23_000002_create_app_cmspro_kefu_messages_table.php',
        '2026_12_23_000003_create_app_cmspro_kefu_agents_table.php',
        '2026_12_23_000004_create_app_cmspro_kefu_quick_replies_table.php',
        '2026_12_23_000005_add_status_update_time_to_app_cmspro_kefu_messages_table.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->register(ServiceProvider::class);
        $this->createAppTables();
        $this->flushCache();
    }

    /**
     * 清空缓存并将 SSE 可用性固定为「不可用」
     *
     * 测试环境不依赖本机真实 kefusignal 进程是否在运行；需要验证可用状态的用例
     * （RealtimeServiceTest）会自行清理该缓存后再断言。
     */
    protected function flushCache(): void
    {
        Cache::flush();
        Cache::put('cmspro.kefu:sse:available', false, 60);
    }

    /**
     * 执行应用迁移建表（迁移自身带 hasTable 保护，重复调用安全）
     */
    protected function createAppTables(): void
    {
        foreach (self::MIGRATIONS as $file) {
            $path = base_path('app/Apps/CmsproKefu/Migrations/' . $file);
            (require $path)->up();
        }
    }

    // ────────────────────────────────────────────────────────────
    // 账号与权限构造
    // ────────────────────────────────────────────────────────────

    /**
     * 创建启用状态的管理员
     */
    protected function createAdmin(string $prefix = 'kefu'): AdminUser
    {
        return AdminUser::create([
            'username' => $prefix . '_' . uniqid(),
            'password' => bcrypt('123456'),
            'name' => $prefix,
            'status' => 1,
        ]);
    }

    /**
     * 创建角色
     */
    protected function createRole(string $code, string $name = '测试角色'): AdminRole
    {
        return AdminRole::firstOrCreate(
            ['code' => $code],
            ['name' => $name, 'status' => 1]
        );
    }

    /**
     * 构造并登录后台管理员（仅认证，不授予业务权限）
     */
    protected function actingAdmin(?AdminUser $admin = null): AdminUser
    {
        $admin = $admin ?? $this->createAdmin();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    /**
     * 将应用声明的权限码写入框架权限表
     *
     * 权限码不存在时中间件会直接放行，因此权限相关用例必须先调用本方法让校验真正生效。
     */
    protected function registerPermissions(): void
    {
        foreach (self::PERMISSIONS as $code => $name) {
            AdminPermission::firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'module' => self::APP_ID, 'app_id' => self::APP_ID, 'status' => 1]
            );
        }

        $this->flushCache();
    }

    /**
     * 给角色授予指定的在线客服权限（传后缀，如 workbench / setting）
     *
     * @param array<int, string> $suffixes
     */
    protected function grantRole(AdminRole $role, array $suffixes): void
    {
        $codes = array_map(fn ($suffix) => 'cmspro.kefu.' . $suffix, $suffixes);
        $ids = AdminPermission::whereIn('code', $codes)->pluck('id')->all();
        $role->permissions()->syncWithoutDetaching($ids);

        $this->flushCache();
    }

    /**
     * 构造并登录授予了全部在线客服权限的管理员
     */
    protected function actingAdminWithAllPermissions(): AdminUser
    {
        $this->registerPermissions();

        $admin = $this->createAdmin('kefu_perm');
        $role = $this->createRole('kefu_operator', '在线客服');
        $admin->roles()->attach($role->id);
        $this->grantRole($role, ['workbench', 'session', 'agent', 'quickreply', 'stats', 'setting', 'realtime']);

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    // ────────────────────────────────────────────────────────────
    // 业务数据构造
    // ────────────────────────────────────────────────────────────

    /**
     * 为管理员创建坐席
     *
     * @param array<string, mixed> $overrides
     */
    protected function createAgent(AdminUser $admin, array $overrides = []): Agent
    {
        return Agent::create(array_merge([
            'admin_id' => $admin->id,
            'nickname' => $admin->name,
            'avatar' => '',
            'status' => Agent::STATUS_ONLINE,
            'max_sessions' => 5,
            'total_sessions' => 0,
            'sort' => 0,
        ], $overrides));
    }

    /**
     * 直接创建会话（绕过服务层，用于构造查询/流程场景）
     *
     * @param array<string, mixed> $overrides
     */
    protected function createConversation(array $overrides = []): Conversation
    {
        return Conversation::create(array_merge([
            'conversation_no' => 'KFT' . substr((string) uniqid(), -10),
            'channel' => Conversation::CHANNEL_WIDGET,
            'visitor_token' => 'visitor_' . uniqid(),
            'user_id' => null,
            'visitor_name' => '测试访客',
            'visitor_contact' => '',
            'source_url' => '',
            'agent_admin_id' => null,
            'status' => Conversation::STATUS_WAITING,
            'close_reason' => '',
            'last_message_preview' => '',
            'last_sender_type' => '',
            'visitor_unread' => 0,
            'agent_unread' => 0,
            'rating' => 0,
            'rating_comment' => '',
        ], $overrides));
    }

    /**
     * 写入应用配置项（带缓存失效）
     */
    protected function seedConfig(string $key, string $value): void
    {
        $group = ConfigGroup::firstOrCreate(
            ['code' => 'app_cmspro_kefu_basic'],
            ['name' => '客服基础设置', 'app_id' => self::APP_ID, 'sort' => 0, 'status' => 1]
        );

        ConfigItem::updateOrCreate(
            ['code' => 'app_cmspro_kefu_' . $key],
            ['group_id' => $group->id, 'name' => $key, 'type' => 'text', 'value' => $value, 'sort' => 0, 'status' => 1]
        );

        Cache::forget(ConfigService::CONFIG_CACHE_KEY);
    }

    /**
     * 断言四张应用表均已建立
     */
    protected function assertAppTablesExist(): void
    {
        $this->assertTrue(Schema::hasTable('app_cmspro_kefu_conversations'));
        $this->assertTrue(Schema::hasTable('app_cmspro_kefu_messages'));
        $this->assertTrue(Schema::hasTable('app_cmspro_kefu_agents'));
        $this->assertTrue(Schema::hasTable('app_cmspro_kefu_quick_replies'));
    }
}