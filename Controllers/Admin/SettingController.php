<?php

namespace App\Apps\CmsproKefu\Controllers\Admin;

use App\Apps\CmsproKefu\Models\Agent;
use App\Apps\CmsproKefu\Services\ConfigService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AdminUser;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 在线客服 · 应用设置
 *
 * 只允许写入 manifest.json 中 config_groups 声明的配置项，白名单之外的 code 一律拒绝，
 * 避免通过 items 参数越权覆盖框架其它配置。
 */
class SettingController extends Controller
{
    /** 应用标识 */
    private const APP_ID = 'cmspro.kefu';

    /**
     * 可写配置项白名单：name => 校验规则
     */
    private const CONFIG_RULES = [
        // basic
        'enabled' => ['type' => 'switch', 'name' => '启用在线客服'],
        'site_title' => ['type' => 'text', 'name' => '客服名称', 'max' => 50, 'allow_empty' => false],
        'welcome_message' => ['type' => 'text', 'name' => '欢迎语', 'max' => 500, 'allow_empty' => true],
        'work_hours_enabled' => ['type' => 'switch', 'name' => '工作时间'],
        'work_hours_start' => ['type' => 'time', 'name' => '开始时间'],
        'work_hours_end' => ['type' => 'time', 'name' => '结束时间'],
        'offline_message' => ['type' => 'text', 'name' => '离线提示语', 'max' => 500, 'allow_empty' => true],
        'history_limit' => ['type' => 'int', 'name' => '历史消息条数', 'min' => 5, 'max' => 200],
        'poll_interval' => ['type' => 'int', 'name' => '轮询间隔', 'min' => 3, 'max' => 60],

        // widget
        'widget_enabled' => ['type' => 'switch', 'name' => '显示悬浮挂件'],
        'widget_position' => ['type' => 'in', 'name' => '挂件位置', 'values' => ['right_bottom', 'left_bottom', 'right_center']],
        'widget_color' => ['type' => 'color', 'name' => '主题色'],
        'widget_avatar' => ['type' => 'url', 'name' => '客服头像', 'max' => 255],

        // assignment
        'strategy' => ['type' => 'in', 'name' => '分配策略', 'values' => ['least_busy', 'round_robin']],
        'max_sessions_default' => ['type' => 'int', 'name' => '默认接待上限', 'min' => 1, 'max' => 50],
        'queue_tip' => ['type' => 'text', 'name' => '排队提示语', 'max' => 200, 'allow_empty' => true],

        // robot
        'robot_enabled' => ['type' => 'switch', 'name' => '启用机器人'],
        'kb_ids' => ['type' => 'ids', 'name' => '知识库 ID', 'max' => 255],
        'search_limit' => ['type' => 'int', 'name' => '检索条数', 'min' => 1, 'max' => 20],
        'min_score' => ['type' => 'float', 'name' => '命中阈值', 'min' => 0, 'max' => 1],
        'model' => ['type' => 'text', 'name' => '语言模型', 'max' => 100, 'allow_empty' => true],
        'system_prompt' => ['type' => 'text', 'name' => '机器人提示词', 'max' => 2000, 'allow_empty' => true],
        'handoff_tip' => ['type' => 'text', 'name' => '转人工提示', 'max' => 100, 'allow_empty' => true],

        // security
        'rate_limit' => ['type' => 'int', 'name' => '访客发送频率', 'min' => 0, 'max' => 1000],
        'max_content_length' => ['type' => 'int', 'name' => '消息最大长度', 'min' => 50, 'max' => 5000],
        'sensitive_source' => ['type' => 'in', 'name' => '敏感词过滤', 'values' => ['off', 'app']],
    ];

    public function __construct(private readonly ConfigService $config)
    {
    }

    /**
     * 设置页面
     */
    public function index()
    {
        return view('cmspro.kefu::Admin.settings.index');
    }

    /**
     * 获取设置（按配置组分组返回当前值 + 依赖应用可用性）
     */
    public function getSettings()
    {
        $groups = ConfigGroup::where('app_id', self::APP_ID)
            ->orderBy('id')
            ->get();

        $groupIds = $groups->pluck('id')->all();
        $items = ConfigItem::whereIn('group_id', $groupIds)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->groupBy('group_id');

        $prefix = app_id_to_table_prefix(self::APP_ID);
        $out = [];
        foreach ($groups as $g) {
            $groupItems = [];
            foreach ($items->get($g->id, collect()) as $it) {
                // 配置短名 = code 去掉应用前缀（如 app_cmspro_kefu_enabled → enabled）
                $shortName = str_starts_with((string) $it->code, $prefix)
                    ? substr((string) $it->code, strlen($prefix))
                    : (string) $it->name;
                $groupItems[] = [
                    'name' => $shortName,
                    'title' => (string) $it->name,
                    'type' => strtolower((string) $it->type),
                    'value' => (string) $this->config->get($shortName, (string) $it->value),
                    'tips' => (string) $it->tips,
                    'options' => is_array($it->options) ? $it->options : [],
                ];
            }
            $out[] = [
                'name' => (string) $g->code,
                'title' => (string) $g->name,
                'items' => $groupItems,
            ];
        }

        // 「客服代码」Tab 的客服列表代码：可选坐席列表（仅公开展示字段）
        $agentRows = Agent::orderBy('sort')->orderBy('id')->get();
        $adminMap = AdminUser::whereIn('id', $agentRows->pluck('admin_id')->all())
            ->get(['id', 'name', 'username', 'avatar'])
            ->keyBy('id');
        $agents = $agentRows->map(function (Agent $agent) use ($adminMap) {
            $admin = $adminMap->get((int) $agent->admin_id);
            $nickname = trim((string) $agent->nickname);
            if ($nickname === '' && $admin) {
                $nickname = (string) ($admin->name ?: $admin->username);
            }
            $avatar = trim((string) $agent->avatar);
            if ($avatar === '' && $admin) {
                $avatar = (string) ($admin->avatar ?? '');
            }
            $status = array_key_exists((string) $agent->status, Agent::STATUS_LABELS)
                ? (string) $agent->status
                : Agent::STATUS_OFFLINE;

            return [
                'id' => (int) $agent->id,
                'nickname' => $nickname !== '' ? $nickname : '客服',
                'avatar' => $avatar,
                'status' => $status,
                'status_label' => Agent::STATUS_LABELS[$status],
            ];
        })->values()->all();

        return ApiResponse::success([
            'groups' => $out,
            'agents' => $agents,
            'availability' => [
                'localservice' => class_exists(\App\Apps\CmsproLocalservice\Services\ExtensionRuntimeService::class),
                'knowledge' => function_exists('cmspro_knowledge_search'),
                'aibase' => class_exists(\App\Apps\CmsproAibase\Support\Ai::class),
                'sensitivewords' => function_exists('cmspro_sensitivewords_check'),
            ],
        ]);
    }

    /**
     * 保存设置
     */
    public function update(Request $request)
    {
        $items = $request->input('items', []);
        if (! is_array($items) || $items === []) {
            return ApiResponse::error(40001, '没有需要保存的配置项');
        }

        $error = $this->validateItems($items);
        if ($error !== null) {
            return ApiResponse::error(40001, $error);
        }

        // 依赖应用校验：只拦截「本次由关到开」的动作，已开启状态保持现状必须放行
        if ((int) ($items['robot_enabled'] ?? 0) === 1) {
            $available = function_exists('cmspro_knowledge_search')
                && class_exists(\App\Apps\CmsproAibase\Support\Ai::class);
            if (! $available && $this->currentConfig('robot_enabled') !== '1') {
                return ApiResponse::error(40001, '启用机器人需要先安装并启用「AI 基座」与「AI 知识库」应用');
            }
        }
        if ((string) ($items['sensitive_source'] ?? 'off') === 'app') {
            $available = function_exists('cmspro_sensitivewords_check');
            if (! $available && $this->currentConfig('sensitive_source') !== 'app') {
                return ApiResponse::error(40001, '开启敏感词过滤需要先安装并启用「敏感词过滤」应用');
            }
        }

        $prefix = app_id_to_table_prefix(self::APP_ID);

        foreach ($items as $name => $value) {
            $configItem = ConfigItem::where('code', $prefix . $name)->first();
            if ($configItem) {
                $configItem->value = (string) $value;
                $configItem->save();
            }
        }

        $this->config->flush();

        return ApiResponse::success(null, '保存成功');
    }

    /**
     * 读取配置项库中现值（不走缓存）
     */
    private function currentConfig(string $name): ?string
    {
        $value = ConfigItem::where('code', app_id_to_table_prefix(self::APP_ID) . $name)->value('value');

        return $value === null ? null : (string) $value;
    }

    /**
     * 校验提交的配置项
     *
     * @param array<string, mixed> $items
     */
    private function validateItems(array $items): ?string
    {
        foreach ($items as $name => $value) {
            if (! isset(self::CONFIG_RULES[$name])) {
                return "不支持的配置项：{$name}";
            }

            $rule = self::CONFIG_RULES[$name];
            $label = $rule['name'];
            $str = is_scalar($value) ? trim((string) $value) : '';

            switch ($rule['type']) {
                case 'switch':
                    if (! in_array($str, ['0', '1'], true)) {
                        return "{$label}只能为开启或关闭";
                    }
                    break;

                case 'int':
                    $intValue = filter_var($str, FILTER_VALIDATE_INT);
                    if ($intValue === false) {
                        return "{$label}必须为整数";
                    }
                    if ($intValue < $rule['min'] || $intValue > $rule['max']) {
                        return "{$label}必须在 {$rule['min']} ~ {$rule['max']} 之间";
                    }
                    break;

                case 'float':
                    if (! is_numeric($str)) {
                        return "{$label}必须为数字";
                    }
                    if ((float) $str < $rule['min'] || (float) $str > $rule['max']) {
                        return "{$label}必须在 {$rule['min']} ~ {$rule['max']} 之间";
                    }
                    break;

                case 'time':
                    if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $str)) {
                        return "{$label}格式应为 HH:MM，如 09:00";
                    }
                    break;

                case 'color':
                    if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $str)) {
                        return "{$label}必须为十六进制颜色值，如 #2563eb";
                    }
                    break;

                case 'url':
                    if ($str !== '' && mb_strlen($str) > $rule['max']) {
                        return "{$label}不能超过 {$rule['max']} 个字符";
                    }
                    if ($str !== '' && ! preg_match('#^(https?://|/)#i', $str)) {
                        return "{$label}必须为 http(s) 地址或以 / 开头的站内路径";
                    }
                    break;

                case 'ids':
                    if (mb_strlen($str) > $rule['max']) {
                        return "{$label}不能超过 {$rule['max']} 个字符";
                    }
                    if ($str !== '' && ! preg_match('/^\d+(,\s*\d+)*$/', $str)) {
                        return "{$label}只能为数字 ID，多个用英文逗号分隔";
                    }
                    break;

                case 'in':
                    if (! in_array($str, $rule['values'], true)) {
                        return "{$label}取值无效";
                    }
                    break;

                case 'text':
                default:
                    if ($str === '' && empty($rule['allow_empty'])) {
                        return "{$label}不能为空";
                    }
                    if (mb_strlen($str) > $rule['max']) {
                        return "{$label}不能超过 {$rule['max']} 个字符";
                    }
                    break;
            }
        }

        return null;
    }
}