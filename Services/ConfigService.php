<?php

namespace App\Apps\CmsproKefu\Services;

use App\Models\ConfigItem;
use Illuminate\Support\Facades\Cache;

/**
 * 在线客服配置服务
 *
 * 数据来源优先级：数据库 config_items > Config/kefu.php 默认值。
 * 整体缓存，配置保存后调用 flush() 失效。
 */
class ConfigService
{
    /** 配置整体缓存键 */
    public const CONFIG_CACHE_KEY = 'cmspro.kefu:configs';

    /** 缓存时长（秒） */
    private const CONFIG_CACHE_TTL = 300;

    /** 配置 code 前缀 */
    private const TABLE_PREFIX = 'app_cmspro_kefu_';

    /**
     * 读取全部配置
     *
     * @return array<string, mixed>
     */
    public function getConfigs(): array
    {
        return Cache::remember(self::CONFIG_CACHE_KEY, self::CONFIG_CACHE_TTL, function () {
            $defaults = (array) config('apps.cmspro.kefu', []);
            $items = [];

            try {
                $rows = ConfigItem::where('code', 'like', self::TABLE_PREFIX . '%')->get();
                foreach ($rows as $row) {
                    $key = substr($row->code, strlen(self::TABLE_PREFIX));
                    if ($key !== '' && $key !== false) {
                        $items[$key] = $row->value;
                    }
                }
            } catch (\Throwable) {
                // 配置表尚未就绪（应用未安装）时静默回落默认值
                $items = [];
            }

            return array_merge($defaults, $items);
        });
    }

    /**
     * 读取单个配置项
     *
     * @param string $key     配置名（不含应用前缀）
     * @param mixed  $default 缺省值
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        $configs = $this->getConfigs();

        return array_key_exists($key, $configs) ? $configs[$key] : $default;
    }

    /** 布尔配置 */
    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default ? '1' : '0');

        return in_array((string) $value, ['1', 'true', 'on', 'yes'], true);
    }

    /** 整型配置 */
    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    /** 浮点配置 */
    public function float(string $key, float $default = 0.0): float
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (float) $value : $default;
    }

    /** 总开关：在线客服是否启用 */
    public function isEnabled(): bool
    {
        return $this->bool('enabled', true);
    }

    /**
     * 当前是否处于人工/机器人服务时间
     *
     * 未启用工作时间限制时恒为 true；开始时间大于结束时间按跨天处理。
     */
    public function isWorkTime(): bool
    {
        if (! $this->bool('work_hours_enabled', false)) {
            return true;
        }

        $start = $this->normalizeTime((string) $this->get('work_hours_start', '09:00'), '09:00');
        $end = $this->normalizeTime((string) $this->get('work_hours_end', '18:00'), '18:00');
        $now = date('H:i');

        if ($start === $end) {
            return true;
        }

        if ($start < $end) {
            return $now >= $start && $now < $end;
        }

        // 跨天：如 22:00 - 08:00
        return $now >= $start || $now < $end;
    }

    /** 清除配置缓存（设置保存后调用） */
    public function flush(): void
    {
        Cache::forget(self::CONFIG_CACHE_KEY);
    }

    /**
     * 规范化 HH:MM 时间字符串
     */
    private function normalizeTime(string $value, string $fallback): string
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', trim($value))) {
            return trim($value);
        }

        return $fallback;
    }
}