<?php

namespace App\Apps\CmsproKefu\Middleware;

use App\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * 在线客服应用权限校验中间件
 *
 * 用法：->middleware('cmspro.kefu.permission:workbench')
 * 参数为 manifest.json 中 permissions[].code 的后缀，内部补全为 cmspro.kefu.{suffix}。
 *
 * 放行规则（与框架 CheckPermission 语义保持一致）：
 * 1. 权限码未在 admin_permissions 注册 → 放行，避免误伤存量站点；
 * 2. 超级管理员 → 放行；
 * 3. 当前管理员所属角色已分配该权限 → 放行；
 * 4. 其余 → 页面渲染应用自有 403 页，AJAX/JSON 返回统一错误体 + HTTP 403。
 */
class CheckKefuPermission
{
    /** 权限码前缀 */
    private const PERMISSION_PREFIX = 'cmspro.kefu.';

    /** 权限注册状态缓存前缀（key = 前缀 + 权限码） */
    public const CACHE_KEY_PREFIX = 'cmspro.kefu:permission:registered:';

    /** 权限注册状态缓存时长（秒） */
    private const CACHE_TTL = 300;

    /** 无权限错误码 */
    private const CODE_FORBIDDEN = 40301;

    /** 无权限 HTTP 状态码 */
    private const HTTP_FORBIDDEN = 403;

    public function handle(Request $request, Closure $next, string $suffix = 'workbench'): Response
    {
        if (self::allows($suffix)) {
            return $next($request);
        }

        return $this->deny($request, '无访问权限，请联系管理员在「角色管理」中分配在线客服相关权限');
    }

    /**
     * 判断当前登录管理员是否具备指定在线客服权限
     */
    public static function allows(string $suffix): bool
    {
        $permissionCode = self::PERMISSION_PREFIX . $suffix;

        if (!self::permissionRegistered($permissionCode)) {
            return true;
        }

        $user = auth('admin')->user();

        return $user !== null && $user->hasPermission($permissionCode);
    }

    /**
     * 权限码是否已注册（结果缓存 5 分钟，表不存在视为未注册）
     */
    private static function permissionRegistered(string $permissionCode): bool
    {
        return (bool) Cache::remember(
            self::CACHE_KEY_PREFIX . $permissionCode,
            self::CACHE_TTL,
            function () use ($permissionCode) {
                try {
                    return DB::table('admin_permissions')->where('code', $permissionCode)->exists();
                } catch (\Throwable) {
                    return false;
                }
            }
        );
    }

    /**
     * 拒绝访问
     */
    private function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(ApiResponse::error(self::CODE_FORBIDDEN, $message), self::HTTP_FORBIDDEN);
        }

        return response()->view(
            'cmspro.kefu::Admin.errors.forbidden',
            ['message' => $message],
            self::HTTP_FORBIDDEN
        );
    }
}