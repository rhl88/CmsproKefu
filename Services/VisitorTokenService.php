<?php

namespace App\Apps\CmsproKefu\Services;

use Illuminate\Http\Request;

/**
 * 访客令牌服务
 *
 * 访客无需登录即可发起会话，身份依据浏览器生成的随机令牌（visitor_token）。
 * 所有访客接口必须携带令牌，并且只能访问令牌归属于本端的会话。
 */
class VisitorTokenService
{
    /** 令牌格式：16-64 位字母数字与下划线、短横线 */
    private const TOKEN_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/';

    /**
     * 生成新的访客令牌（32 位十六进制）
     */
    public function generate(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * 从请求中提取并校验访客令牌
     *
     * 优先请求头 X-Kefu-Token，其次请求体 visitor_token。
     */
    public function fromRequest(Request $request): ?string
    {
        $token = (string) ($request->header('X-Kefu-Token') ?: $request->input('visitor_token', ''));

        return $this->isValid($token) ? $token : null;
    }

    /** 校验令牌格式 */
    public function isValid(string $token): bool
    {
        return (bool) preg_match(self::TOKEN_PATTERN, $token);
    }
}