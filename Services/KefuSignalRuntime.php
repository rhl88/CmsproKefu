<?php

namespace App\Apps\CmsproKefu\Services;

use App\Apps\CmsproLocalservice\Services\ExtensionPackageService;
use App\Apps\CmsproLocalservice\Services\ExtensionRuntimeService;
use App\Apps\CmsproLocalservice\Services\LocalServiceClient;
use App\Http\Responses\ApiResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * kefusignal 拓展（本地服务 SSE 推送网关）运行时编排
 *
 * 经本地服务通用 ExtensionRuntimeService 安装/启停/读日志，并生成拓展运行配置
 * （storage/app_cmspro_kefu/config/kefusignal.json）。本应用不修改本地服务代码。
 */
class KefuSignalRuntime
{
    /** 拓展标识（manifest extension.json 的 name） */
    private const EXTENSION_NAME = 'kefusignal';

    /** 共享密钥文件名 */
    private const SECRET_FILE = 'kefusignal.secret';

    public function extensionName(): string
    {
        return (string) (config('apps.cmspro.kefu.signal_extension', self::EXTENSION_NAME) ?: self::EXTENSION_NAME);
    }

    /**
     * 本地服务应用是否已安装并可用（类存在即可调用）
     */
    public function available(): bool
    {
        return class_exists(ExtensionPackageService::class)
            && class_exists(LocalServiceClient::class)
            && class_exists(ExtensionRuntimeService::class);
    }

    /** 拓展监听地址（仅本机回环） */
    public function listen(): string
    {
        return (string) (config('apps.cmspro.kefu.signal_listen', '127.0.0.1:19482') ?: '127.0.0.1:19482');
    }

    /** 公网反代路径前缀 */
    public function publicPrefix(): string
    {
        $prefix = trim((string) (config('apps.cmspro.kefu.signal_public_prefix', '/kefu-sse') ?: '/kefu-sse'), '/');

        return '/' . $prefix;
    }

    public function configPath(): string
    {
        return storage_path('app_cmspro_kefu/config/kefusignal.json');
    }

    public function secretPath(): string
    {
        return storage_path('app_cmspro_kefu/config/' . self::SECRET_FILE);
    }

    public function logPath(): string
    {
        return storage_path('app_cmspro_kefu/logs/kefusignal.log');
    }

    /**
     * 读取（必要时生成）与拓展共享的 HMAC / Bearer 密钥
     */
    public function secret(): string
    {
        $path = $this->secretPath();

        if (is_file($path)) {
            $secret = trim((string) file_get_contents($path));
            if (strlen($secret) >= 32) {
                return $secret;
            }
        }

        $secret = bin2hex(random_bytes(24));
        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, $secret);
        @chmod($path, 0600);

        return $secret;
    }

    /**
     * Go 拓展进程读取的运行配置
     *
     * @return array<string, mixed>
     */
    public function runtimeConfig(): array
    {
        return [
            'listen' => $this->listen(),
            'public_prefix' => $this->publicPrefix(),
            'secret' => $this->secret(),
            'log_file' => $this->logPath(),
        ];
    }

    /**
     * 写出运行时配置文件（0600），返回绝对路径
     */
    public function writeRuntimeFile(): string
    {
        $path = $this->configPath();
        File::ensureDirectoryExists(dirname($path));
        File::ensureDirectoryExists(dirname($this->logPath()));

        $json = json_encode($this->runtimeConfig(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new \RuntimeException('运行配置序列化失败');
        }
        if (file_put_contents($path, $json) === false) {
            throw new \RuntimeException('无法写入配置文件');
        }
        @chmod($path, 0600);

        return $path;
    }

    /**
     * 读取拓展状态（运行状态、版本、路径、runtime 诊断等）
     */
    public function extensionState(): array
    {
        if (! $this->available()) {
            return [
                'available' => false,
                'installed' => false,
                'running' => false,
                'message' => '本地服务应用未安装或未启用',
            ];
        }

        try {
            $res = app(ExtensionRuntimeService::class)->state($this->extensionName());
            $code = (int) ($res['code'] ?? -1);
            if ($code === 0 && is_array($res['data'] ?? null)) {
                $item = $res['data'];
                $installed = ! empty($item['installed_version']) || trim((string) ($item['path'] ?? '')) !== '';
                $phase = (string) ($item['runtime']['phase'] ?? ($item['phase'] ?? ''));

                return array_merge([
                    'available' => true,
                    'installed' => $installed,
                    'running' => in_array($phase, ['running', 'healthy'], true),
                ], $item);
            }

            if ($code === 40403) {
                return [
                    'available' => true,
                    'installed' => false,
                    'running' => false,
                    'message' => '未在本地服务中找到推送拓展（' . $this->extensionName() . '）',
                ];
            }

            return [
                'available' => true,
                'installed' => false,
                'running' => false,
                'message' => (string) ($res['message'] ?? '读取本地服务拓展状态失败'),
            ];
        } catch (\Throwable $e) {
            return [
                'available' => false,
                'installed' => false,
                'running' => false,
                'message' => '读取本地服务拓展状态失败：' . $e->getMessage(),
            ];
        }
    }

    /**
     * 探测拓展本机 /status 接口
     *
     * @return array<string, mixed>
     */
    public function probe(): array
    {
        $base = 'http://' . $this->listen();
        $timeout = 2;

        try {
            $health = Http::timeout($timeout)->get($base . '/healthz');
            if (! $health->successful()) {
                return ['reachable' => false, 'error' => '健康检查返回 HTTP ' . $health->status(), 'stats' => []];
            }

            $status = Http::timeout($timeout)->acceptJson()->get($base . '/status');
            $stats = $status->successful() ? (array) ($status->json('data') ?? []) : [];

            return ['reachable' => true, 'error' => '', 'stats' => $stats];
        } catch (\Throwable $e) {
            return ['reachable' => false, 'error' => '状态接口不可达：' . $e->getMessage(), 'stats' => []];
        }
    }

    /**
     * 概览：拓展状态、探测结果、配置与部署提示
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $state = $this->extensionState();
        $installed = ! empty($state['installed']);
        $running = ! empty($state['running']);

        if (! $installed) {
            $probe = ['reachable' => false, 'error' => '尚未安装 ' . $this->extensionName() . ' 拓展', 'stats' => []];
        } elseif (! $running) {
            $probe = ['reachable' => false, 'error' => '拓展当前未运行', 'stats' => []];
        } else {
            $probe = $this->probe();
        }

        return [
            'extension' => $state,
            'probe' => $probe,
            'config' => [
                'path' => $this->configPath(),
                'exists' => is_file($this->configPath()),
                'listen' => $this->listen(),
                'public_prefix' => $this->publicPrefix(),
                'nginx_upstream' => 'http://' . $this->listen(),
                'sse_url' => $this->publicPrefix() . '/sse',
            ],
        ];
    }

    /**
     * 在线安装/更新拓展，安装成功后自动写入配置并启动
     */
    public function install(): array
    {
        $res = $this->callRuntime('install', []);
        if (($res['code'] ?? -1) !== 0) {
            return $res;
        }

        $started = $this->applyAndRun(true);
        if (($started['code'] ?? -1) !== 0) {
            return ApiResponse::error(
                (int) ($started['code'] ?? 50001),
                '拓展已安装，但启动失败：' . (string) ($started['message'] ?? '未知错误')
            );
        }

        return ApiResponse::success([
            'install' => $res['data'] ?? null,
            'runtime' => $started['data'] ?? null,
        ], 'kefusignal 拓展安装成功，推送服务已启动');
    }

    /** 写入配置、下发并启动拓展 */
    public function start(): array
    {
        return $this->applyAndRun(false);
    }

    /** 重新写入配置、下发并重启拓展 */
    public function restart(): array
    {
        return $this->applyAndRun(true);
    }

    /** 停止拓展 */
    public function stop(): array
    {
        return $this->callRuntime('stop', []);
    }

    /** 读取拓展运行日志 */
    public function logs(int $tail = 200): array
    {
        return $this->callRuntime('logs', [$tail]);
    }

    /**
     * 写入配置 → 下发本地服务 → 启动或重启
     */
    protected function applyAndRun(bool $restart): array
    {
        if (! $this->available()) {
            return ApiResponse::error(50301, '本地服务应用未安装或未启用');
        }

        try {
            $configPath = $this->writeRuntimeFile();
        } catch (\Throwable $e) {
            return ApiResponse::error(50001, '写入推送服务运行配置失败：' . $e->getMessage());
        }

        try {
            $runtime = app(ExtensionRuntimeService::class);
            $payload = [
                'autostart' => true,
                'user_session' => false,
                'args' => ['--config', $configPath],
                'env' => new \stdClass(),
            ];
            $built = $runtime->buildConfig($this->extensionName(), ['config_file' => $configPath], $payload);
            if ((int) ($built['code'] ?? -1) !== 0) {
                return $built;
            }
            $applied = $runtime->applyConfig($this->extensionName(), (array) ($built['data'] ?? []), 1);
            if ((int) ($applied['code'] ?? -1) !== 0) {
                return ApiResponse::error(
                    50003,
                    '写入本地服务拓展配置失败：' . (string) ($applied['message'] ?? '未知错误')
                );
            }

            $action = $restart ? 'restart' : 'start';
            $res = $runtime->{$action}($this->extensionName());

            return is_array($res) ? $res : ApiResponse::error(50001, '本地服务返回格式异常');
        } catch (\Throwable $e) {
            return ApiResponse::error(50001, '调用本地服务失败：' . $e->getMessage());
        }
    }

    protected function callRuntime(string $method, array $extraArgs = []): array
    {
        if (! $this->available()) {
            return ApiResponse::error(50301, '本地服务应用未安装或未启用');
        }

        try {
            $runtime = app(ExtensionRuntimeService::class);
            $res = $runtime->{$method}($this->extensionName(), ...$extraArgs);

            return is_array($res) ? $res : ApiResponse::error(50001, '本地服务返回格式异常');
        } catch (\Throwable $e) {
            return ApiResponse::error(50001, '调用本地服务失败：' . $e->getMessage());
        }
    }
}