<?php

namespace App\Apps\CmsproKefu\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 在线客服 · 强制 JSON 响应中间件
 *
 * 把 Accept 头置为 application/json，使校验失败恒返回 422 JSON、会话过期恒返回 401 JSON。
 * ⚠️ 必须排在 auth:admin / auth:web 之前，且仅挂载在接口路由组。
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}