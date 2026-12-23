# CmsPro 在线客服扩展指南

> 版本：1.0.0 | 更新日期：2026-12-23
> 适用应用：CmsproKefu v1.0.0+ | 应用 ID：`cmspro.kefu`

---

## 一、概述

本应用向其他 CmsPro 应用提供以下扩展能力：

1. **Service 层**：会话生命周期（打开/分配/接入/转接/结束）、消息收发与已读、配置读取、访客令牌、机器人调度、实时推送客户端、kefusignal 拓展运行时编排。
2. **Action 钩子点**：会话创建、会话分配、会话结束、消息发出 4 个写操作钩子。
3. **模型**：`Conversation`、`Message`、`Agent`、`QuickReply` 可直接查询本应用数据表。
4. **实时通道**：其他应用可复用 `RealtimeService` 的票据签发与 `publish()` 机制（频道名需在 `kefusignal` 白名单内）。

所有扩展调用均通过 `app(ServiceClass::class)` 容器解析，不直接实例化（构造函数依赖由容器注入）。

## 二、前置检查

调用前建议先判断应用是否已安装并启用（类存在即代表代码已部署）：

```php
use App\Apps\CmsproKefu\Services\ConversationService;
use App\Apps\CmsproKefu\Services\ConfigService;

if (! class_exists(ConversationService::class)) {
    // 在线客服未安装
}
if (! app(ConfigService::class)->isEnabled()) {
    // 在线客服总开关已关闭
}
```

数据表是否就绪可用 `\Illuminate\Support\Facades\Schema::hasTable('app_cmspro_kefu_conversations')` 判断（未安装时服务层查询会抛异常，需自行 try/catch）。

## 三、Service 层调用

### 3.1 服务类一览

| 类 | 路径 | 职责 |
|----|------|------|
| `Services\ConfigService` | `app/Apps/CmsproKefu/Services/ConfigService.php` | 读取应用配置 |
| `Services\ConversationService` | 同目录 | 会话与坐席分配 |
| `Services\MessageService` | 同目录 | 消息读写与校验 |
| `Services\RobotService` | 同目录 | AI 知识库机器人 |
| `Services\VisitorTokenService` | 同目录 | 访客令牌校验 |
| `Services\RealtimeService` | 同目录 | SSE 推送客户端（签发票据 / 发布事件 / 探测可用性） |
| `Services\KefuSignalRuntime` | 同目录 | kefusignal 拓展安装与启停 |

### 3.2 ConfigService

| 方法 | 签名 | 说明 |
|------|------|------|
| `getConfigs` | `(): array` | 读取全部配置（短名 => 值），整体缓存 300s |
| `get` | `get(string $key, $default = null): mixed` | 读取单项配置（短名，不含 `app_cmspro_kefu_` 前缀） |
| `bool` | `bool(string $key, bool $default = false): bool` | 布尔配置（`1/true/on/yes` 为真） |
| `int` | `int(string $key, int $default = 0): int` | 整型配置 |
| `float` | `float(string $key, float $default = 0.0): float` | 浮点配置 |
| `isEnabled` | `(): bool` | 总开关 `enabled` |
| `isWorkTime` | `(): bool` | 当前是否处于服务时间（支持跨天，未启用工作时间限制恒为 true） |
| `flush` | `(): void` | 清除配置缓存 |

```php
$config = app(\App\Apps\CmsproKefu\Services\ConfigService::class);
$title = (string) $config->get('site_title', '在线客服');
$online = $config->isEnabled() && $config->isWorkTime();
```

### 3.3 ConversationService

| 方法 | 签名 | 返回 |
|------|------|------|
| `openVisitor` | `(string $visitorToken, array $data = []): array` | `['conversation'=>Conversation, 'created'=>bool]`；`$data` 支持 `channel`、`user_id`、`visitor_name`、`visitor_contact`、`source_url`；同令牌已有未结束会话则复用并尝试分配 |
| `tryAssign` | `(Conversation $conversation): ?Agent` | 仅 `waiting`、无归属、处于服务时间时分配在线且未满额坐席（`strategy=least_busy` 或 `round_robin`）；成功返回坐席否则 null |
| `claim` | `(int $conversationId, int $adminId): array` | `ApiResponse` 数组；错误码 `40401` 不存在、`41001` 已结束、`40302` 非坐席、`40901` 被他人接待；已归属自己时幂等成功 |
| `transfer` | `(int $conversationId, int $toAdminId, int $operatorAdminId): array` | `ApiResponse` 数组；错误码 `40401`、`41001`、`41002`（非接待中）、`40001`（转给自己）、`40402`（目标非坐席） |
| `close` | `(int $conversationId, string $by = 'agent', string $reason = ''): array` | `ApiResponse` 数组；`close_reason` 取 `$reason`，为空时取 `$by`；结束后自动尝试接起下一个排队会话 |
| `queuePosition` | `(Conversation $conversation): int` | 排队位次（仅 `waiting`，1 为最前，否则 0） |
| `findForVisitor` | `(int $conversationId, string $visitorToken): ?Conversation` | 按会话 ID + 访客令牌校验归属 |
| `stats` | `(): array` | `waiting/serving/today_total/today_closed/rating_avg/rating_count/agents_online` |
| `generateConversationNo` | `(): string` | 生成 `KF+年月日+6位流水号` |
| `publishConversationUpdate` | `(Conversation $conversation, string $type): void` | 向 `session:{id}`、`workbench`、`agent:{admin_id}` 发布 `update` 信号 |

```php
$conversations = app(\App\Apps\CmsproKefu\Services\ConversationService::class);
$result = $conversations->openVisitor($token, ['user_id' => $userId, 'channel' => 'web']);
$stats  = $conversations->stats();
```

### 3.4 MessageService

| 方法 | 签名 | 说明 |
|------|------|------|
| `append` | `(Conversation $c, string $senderType, ?int $senderId, string $msgType, string $content, array $meta = []): Message` | 落库并维护会话摘要与双向未读数（visitor 消息 `agent_unread++`，其余 `visitor_unread++`） |
| `sendByVisitor` | `(Conversation $c, string $content): array` | 访客发送（校验顺序：已结束 `41001` → 空 `42201` → 超长 `42202` → 频控 `42901` → 敏感词 `42203`），成功发钩子与 SSE 信号 |
| `sendByAgent` | `(int $conversationId, int $adminId, string $content): array` | 客服发送；错误码 `40401`/`41001`/`41002`（非接待中）/`40303`（非归属）/`42201`/`42202`/`42203`；成功后 `agent_unread=0` |
| `sendSystem` | `(Conversation $c, string $content): Message` | 发送系统提示消息 |
| `listMessages` | `(Conversation $c, int $afterId = 0): Collection` | `afterId=0` 返回最近 `history_limit` 条（正序）；`>0` 返回增量（最多 200 条） |
| `markReadByVisitor` | `(Conversation $c): void` | 非访客消息置已读，`visitor_unread` 清零 |
| `markReadByAgent` | `(Conversation $c): void` | 访客消息置已读，`agent_unread` 清零 |
| `conversationPayload` | `(Conversation $c): array` | 对外会话载荷（时间统一 `Y-m-d H:i:s`） |
| `checkRateLimit` | `(string $visitorToken): bool` | 单令牌每分钟频控（`rate_limit`，0 不限） |
| `passSensitive` | `(string $content): bool` | 敏感词检测（`sensitive_source=app` 且 `cmspro_sensitivewords_check()` 存在时调用） |
| `publishUpdate` | `(Conversation $c, string $type): void` | 向会话/工作台/坐席频道发布 `update` 信号 |

### 3.5 RobotService

| 方法 | 签名 | 说明 |
|------|------|------|
| `available` | `(): bool` | 知识库检索函数 + AI 基座类存在且 `Ai::installed()` 与 `Ai::available('language')` 均为真 |
| `shouldHandle` | `(Conversation $c): bool` | `status=robot` 且 `available()` |
| `dispatch` | `(Conversation $c, string $text): void` | 非测试环境延迟到 `app()->terminating` 执行；测试环境同步执行 |
| `handle` | `(Conversation $c, string $visitorText): void` | 转人工关键词 → 知识库检索 → 阈值判断 → AI 生成 → 写入 robot 消息（`meta.sources`）；任一环节失败转人工 |
| `handoff` | `(Conversation $c): void` | 状态改为 `waiting`，写系统提示（`handoff_tip`），发布信号并 `tryAssign` |
| `wantsHuman` | `(string $text): bool` | 是否命中转人工关键词 |

### 3.6 RealtimeService

| 方法 | 签名 | 说明 |
|------|------|------|
| `channelForConversation` | `(int $conversationId): string` | `session:{id}` |
| `channelForWorkbench` | `(): string` | `workbench` |
| `channelForAgent` | `(int $adminId): string` | `agent:{adminId}` |
| `issueTicket` | `(string $channel, int $ttl = 300): string` | 签发 HMAC 订阅票据，TTL 最小 30 秒 |
| `verifyTicket` | `(string $token): ?array` | 校验返回 `['channel'=>string,'exp'=>int]`，失败/过期返回 null |
| `publish` | `(string $channel, string $event, array $data = []): bool` | POST 拓展 `/publish`（1s 超时），失败静默 `false` |
| `isAvailable` | `(): bool` | 探测 `/healthz`，结果缓存 5 秒 |
| `flushAvailability` | `(): void` | 清除可用性缓存 |
| `endpoint` | `(): string` | 拓展本机地址 `http://{signal_listen}` |
| `ssePublicPath` | `(): string` | 浏览器订阅路径 `{signal_public_prefix}/sse` |

### 3.7 KefuSignalRuntime

`extensionName()`、`available()`、`listen()`、`publicPrefix()`、`configPath()`、`secretPath()`、`logPath()`、`secret()`（读取或生成 ≥32 位共享密钥）、`runtimeConfig()`、`writeRuntimeFile()`、`extensionState()`、`probe()`、`overview()`、`install()`、`start()`、`restart()`、`stop()`、`logs(int $tail)`。除 `install/start/...` 返回 `ApiResponse` 数组外，其余为配置/状态数组。

### 3.8 调用示例：其他应用通知在线客服

```php
use App\Apps\CmsproKefu\Models\Conversation;
use App\Apps\CmsproKefu\Services\ConversationService;
use App\Apps\CmsproKefu\Services\MessageService;
use Illuminate\Support\Facades\Log;

try {
    $conversations = app(ConversationService::class);
    $messages = app(MessageService::class);

    // 为已登录用户打开（或复用）会话
    $result = $conversations->openVisitor($visitorToken, ['user_id' => auth('web')->id()]);
    $conversation = $result['conversation'];

    // 追加一条系统提示并推送信号
    if ($conversation->isOpen()) {
        $messages->sendSystem($conversation, '您的订单已发货，如有疑问请在此留言。');
    }
} catch (\Throwable $e) {
    Log::warning('调用在线客服失败', ['error' => $e->getMessage()]);
}
```

## 四、钩子扩展点

### 4.1 自定义 Action 钩子点

| 钩子名 | 触发时机 | 参数 | 触发位置 |
|--------|---------|------|---------|
| `cmspro.kefu.conversation.created` | 会话创建后（不含复用） | `(Conversation)` | `ConversationService::openVisitor()` |
| `cmspro.kefu.conversation.assigned` | 会话分配给坐席后 | `(Conversation, Agent)` | `ConversationService::tryAssign()`、`transfer()` |
| `cmspro.kefu.conversation.closed` | 会话结束后 | `(Conversation)` | `ConversationService::close()` |
| `cmspro.kefu.message.sent` | 访客或客服消息发出后 | `(Conversation, Message)` | `MessageService::sendByVisitor()`、`sendByAgent()` |

所有自定义钩子触发均有 try/catch 保护，监听器异常不会影响客服主流程。

### 4.2 本应用监听的系统钩子

| 钩子名 | 类型 | 作用 |
|--------|------|------|
| `admin.notifications.todos` | Filter | 注入后台通知中心待办：`cmspro.kefu.waiting`（待接入数）、`cmspro.kefu.serving`（我在接待数） |
| `dashboard.stats` | Filter | 注入系统仪表盘指标 `kefu_waiting_count`、`kefu_serving_count` |

### 4.3 注册 Hook 监听（其他应用监听本应用钩子）

在自身 `Hooks.php` 的 `register(HookManager $hooks)` 中：

```php
$hooks->registerAction('cmspro.kefu.conversation.closed', function ($conversation) {
    // 例如：把会话摘要写入工单/表单记录
}, 10, 'vendor.myapp');

$hooks->registerAction('cmspro.kefu.message.sent', function ($conversation, $message) {
    // 例如：统计访客消息量
}, 10, 'vendor.myapp');
```

第 4 参必须传自身 `app_id`，应用被禁用或卸载时框架据此自动摘除监听。

## 五、辅助函数

本应用未注册全局辅助函数。访客令牌校验使用 `Services\VisitorTokenService::isValid(string $token)` 或 `fromRequest(Request $request): ?string`。

知识库机器人依赖的外部辅助函数（来自其他应用，非本应用提供）：

| 函数 / 类 | 来源应用 | 用途 |
|-----------|---------|------|
| `cmspro_knowledge_search(string $query, array $kbIds, array $options): array` | `cmspro.knowledge` | 知识库检索，返回 `items`/`context` |
| `\App\Apps\CmsproAibase\Support\Ai::installed()` / `available('language')` / `for('cmspro.kefu','robot_chat')` | `cmspro.aibase` | 语言模型可用性与调用 |
| `cmspro_sensitivewords_check(string $content, string $scene, string $source): array` | `cmspro.sensitivewords` | 敏感词检测，返回 `passed` |

## 六、模型引用

| 模型 | 表 | 主要常量 | 主要方法 / 作用域 |
|------|----|---------|------------------|
| `Models\Conversation` | `app_cmspro_kefu_conversations` | `STATUS_ROBOT/WAITING/SERVING/CLOSED`、`CHANNEL_WIDGET/WEB`、`SENDER_VISITOR/AGENT/ROBOT/SYSTEM`、`STATUS_LABELS`、`OPEN_STATUSES`、`ACTIVE_STATUSES` | `scopeWaiting`、`scopeServing`、`scopeOpen`、`scopeOwnedByToken`、`status_label` 访问器、`isClosed()`、`isOpen()` |
| `Models\Message` | `app_cmspro_kefu_messages` | `SENDER_VISITOR/AGENT/ROBOT/SYSTEM`、`TYPE_TEXT/TYPE_IMAGE/TYPE_SYSTEM` | `conversation()` 关联；`meta` 为数组转换 |
| `Models\Agent` | `app_cmspro_kefu_agents` | `STATUS_ONLINE/BUSY/OFFLINE`、`STATUS_LABELS` | `isAvailable()`（online 且未满额） |
| `Models\QuickReply` | `app_cmspro_kefu_quick_replies` | — | `scopeEnabled()` |

数据表前缀 `app_cmspro_kefu_`（`app_id_to_table_prefix('cmspro.kefu')`）。

## 七、注意事项

1. **数据隔离**：读写本应用数据请统一走模型或 Service，切勿直接拼接 SQL 修改 `visitor_token`、`status` 等关键字段，避免破坏状态机与未读数。
2. **钩子归属**：监听本应用钩子时第 4 参传自身 `app_id`；本应用内部 `fireHook` 已捕获异常，监听器内仍建议自行 try/catch。
3. **事务处理**：`openVisitor`、`tryAssign`、`claim`、`transfer`、`close`、`sendBy*` 未包裹外层事务，调用方如需原子性请自行 `DB::transaction`。
4. **配置缓存**：直接改 `config_items` 表后须调用 `app(ConfigService::class)->flush()`，否则最长 300 秒内仍读到旧值。
5. **依赖声明**：若你的应用强依赖在线客服，请在自身 `manifest.json` 的 `dependencies.app_ids` 中声明 `cmspro.kefu`；仅可选增强则放 `optional_app_ids`。
6. **实时推送**：`RealtimeService::publish()` 失败静默返回 `false`，不会抛异常；请勿把推送结果当作业务成功的判据。频道名仅允许 `workbench`、`session:{数字}`、`agent:{数字}`，其他名称会被 `kefusignal` 拒绝。
7. **HTTP 语义**：所有后台与访客接口业务错误均以 HTTP 200 + `code` 返回（未登录 401、无权限 403 除外），调用方需判断 `code === 0`。
8. **时间格式**：模型输出时间统一 `Y-m-d H:i:s`，禁止再二次格式化或转 ISO 8601。
9. **外部站点嵌入**：访客接口 `/api/home/kefu/*` 叠加 `Middleware\AllowKefuCors`（返回 `Access-Control-Allow-Origin: *`，支持 OPTIONS 预检），并逐路由 `withoutMiddleware(ValidateCsrfToken::class)` 豁免 CSRF；访客接口无登录态、身份只认 `X-Kefu-Token` 访客令牌，如需新增访客路由请保持同样的 CORS 与 CSRF 处理，后台接口不受影响。

## 八、版本与更新日志

| 版本 | 日期 | 更新人 | 说明 |
|------|------|--------|------|
| 1.0.0 | 2026-12-23 | 开发团队 | 初始版本；同日验收整改同步：消息表新增 `status`/`update_time` 基础字段（迁移 `2026_12_23_000005`），时间字段统一取模型序列化结果不二次 `format()` |