<?php

namespace App\Apps\CmsproKefu\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 在线客服 · 访客接口跨域中间件
 *
 * 外部系统接入「客服按钮代码」（/kefu/widget.js）后，挂件脚本需跨域读取
 * /api/home/kefu/config；访客接口本身无登录态（身份靠 X-Kefu-Token 访客令牌），
 * 故统一返回 Access-Control-Allow-Origin: *，且不携带凭据。后台管理接口不走本中间件。
 */
class AllowKefuCors
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Access-Control-Allow-Origin', '*');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, X-Requested-With, X-Kefu-Token');
        $response->headers->set('Access-Control-Max-Age', '86400');

        return $response;
    }
}