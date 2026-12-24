# 在线客服 · 特性清单

> 版本：1.0.0 | 更新日期：2026-12-23
> 应用版本：1.0.0 | 应用 ID：`cmspro.kefu`

> 本文档系统整理 CmsPro v5 应用开发框架的全部应用特性，并标注本应用中的对应实现位置，作为应用开发的官方参考。

---

## 一、应用体系架构

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 1 | 目录隔离 | 应用代码统一存放在 `app/Apps/CmsproKefu/` 下 | `app/Apps/CmsproKefu/` |
| 2 | 命名空间隔离 | 命名空间 `App\Apps\CmsproKefu` | `App\Apps\CmsproKefu\*` |
| 3 | 数据库隔离 | 应用表统一以 `app_cmspro_kefu_` 为前缀（`app_id_to_table_prefix('cmspro.kefu')`） | `Migrations/*.php` |
| 4 | 视图隔离 | 视图命名空间 `cmspro.kefu::`，映射到 `Views/` 目录 | `ServiceProvider::loadViews()` |
| 5 | 配置隔离 | 配置项 code 以 `app_cmspro_kefu_` 为前缀，短名与 `manifest.json` 的 `items[].name` 一致 | `manifest.json` / `Config/kefu.php` |
| 6 | manifest.json | 应用元数据唯一声明源（菜单、权限、配置组、首页路由） | `manifest.json` |
| 7 | ServiceProvider | 注册配置合并、中间件别名、四组路由、视图命名空间 | `ServiceProvider.php` |
| 8 | 依赖声明 | 可选依赖：`cmspro.localservice`（SSE 推送）、`cmspro.knowledge` + `cmspro.aibase`（AI 机器人）、`cmspro.sensitivewords`（敏感词） | `manifest.json` → `dependencies.optional_app_ids` |

## 二、三终端覆盖

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 9 | 后台管理端（admin） | 页面组中间件 `['web','auth:admin']`，逐条挂权限中间件 | `Routes/admin.php` / `Controllers/Admin/` |
| 10 | 后台接口（admin-api） | 前缀 `/admin/cmspro/kefu/api`，中间件 `[ForceJsonResponse,'web','auth:admin']` + 权限 | `Routes/admin.php` |
| 11 | 前端展示端（home） | 独立聊天页 `/kefu`（支持 `?embed=1` 嵌入模式）、挂件脚本 `/kefu/widget.js`、客服列表脚本 `/kefu/agents.js?ids=1,2`，无认证 | `Routes/home.php` / `Controllers/Home/ChatPageController.php` |
| 12 | 前端 API（home-api） | 前缀 `/api/home/kefu`，中间件 `['web']`，访客令牌校验代替登录 | `Routes/home_api.php` / `Controllers/Home/KefuApiController.php` |
| 13 | 用户中心端 | 未设计独立用户中心页面；站内已登录用户（`auth('web')`）发起会话时自动关联 `user_id` | `ConversationService::openVisitor()` |

## 三、路由系统

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 14 | 页面路由 | `/admin/cmspro/kefu/{workbench,conversations,agents,quick-replies,stats,settings,realtime}` 共 7 个 | `Routes/admin.php` |
| 15 | 工作台接口 | `GET /api/workbench/overview`、`GET /api/workbench/conversations`、`GET /api/workbench/conversations/{id}/messages`、`POST .../{id}/claim|send|read|transfer|close`、`GET /api/workbench/agents|quick-replies|sse-ticket`、`POST /api/workbench/heartbeat|status` | `Routes/admin.php` / `WorkbenchController` |
| 16 | 会话记录接口 | `GET /api/conversations`、`GET /api/conversations/{id}`、`GET /api/conversations/{id}/messages` | `ConversationController` |
| 17 | 客服坐席接口 | `GET /api/agents`（含管理员下拉）、`POST /api/agents`、`PUT /api/agents/{id}`、`DELETE /api/agents/{id}` | `AgentController` |
| 18 | 快捷回复接口 | `GET/POST /api/quick-replies`、`PUT/DELETE /api/quick-replies/{id}` | `QuickReplyController` |
| 19 | 统计接口 | `GET /api/stats?date_range=开始 ~ 结束`（兼容旧参数 `start_date`/`end_date`） | `StatsController::data()` |
| 20 | 设置接口 | `GET /api/settings`、`PUT /api/settings`（`items` 白名单校验） | `SettingController` |
| 21 | 实时服务接口 | `GET /api/realtime/overview`、`POST /api/realtime/{install,start,stop,restart}`、`GET /api/realtime/logs` | `RealtimeController` |
| 22 | 访客接口 | `GET /config`、`POST /session`、`GET /messages`、`POST /send|read|handoff|close|rate`、`GET /sse-ticket`（均以 `/api/home/kefu` 为前缀） | `Routes/home_api.php` / `KefuApiController` |
| 23 | 路由参数约束 | 所有 `{id}` 路由均加 `->whereNumber('id')` | `Routes/admin.php` |
| 24 | 权限中间件逐条挂载 | `cmspro.kefu.permission:{suffix}` 逐条挂载，避免组级中间件叠加导致「需同时拥有多个权限」 | `Routes/admin.php` / `Middleware/CheckKefuPermission.php` |
| 25 | 强制 JSON 中间件 | 接口组 `ForceJsonResponse` 排在 `auth:admin` 之前，保证未登录 401、校验失败 422 均为 JSON | `Middleware/ForceJsonResponse.php` |

## 四、数据层

### 4.1 数据表

| 表名 | 说明 | 关键字段 | 迁移文件 |
|------|------|---------|---------|
| `app_cmspro_kefu_conversations` | 会话表 | `conversation_no`（唯一）、`channel`、`visitor_token`、`user_id`、`visitor_name`、`visitor_contact`、`source_url`、`agent_admin_id`、`status`、`close_reason`、`last_message_at`、`last_message_preview`、`last_sender_type`、`visitor_unread`、`agent_unread`、`rating`、`rating_comment`、`rated_at`、`closed_at` | `Migrations/2026_12_23_000001_create_app_cmspro_kefu_conversations_table.php` |
| `app_cmspro_kefu_messages` | 消息表 | `conversation_id`、`sender_type`、`sender_id`、`msg_type`、`content`、`meta`（JSON）、`is_read`、`status`、`update_time` | `Migrations/2026_12_23_000002_create_app_cmspro_kefu_messages_table.php`、`2026_12_23_000005_add_status_update_time_to_app_cmspro_kefu_messages_table.php` |
| `app_cmspro_kefu_agents` | 客服坐席表 | `admin_id`（唯一）、`nickname`、`avatar`、`status`（online/busy/offline）、`max_sessions`、`total_sessions`、`last_online_at`、`sort` | `Migrations/2026_12_23_000003_create_app_cmspro_kefu_agents_table.php` |
| `app_cmspro_kefu_quick_replies` | 快捷回复表 | `group_name`、`title`、`content`、`sort`、`hits`、`status` | `Migrations/2026_12_23_000004_create_app_cmspro_kefu_quick_replies_table.php` |

- 全部迁移带 `Schema::hasTable` 幂等保护；表注释仅在 MySQL 下执行 `ALTER TABLE ... COMMENT`，兼容 SQLite 测试环境。
- 消息表基础字段 `status`（默认 1）与 `update_time` 由 `2026_12_23_000005` 补充，迁移内用 `Schema::hasColumn` 逐列判重，新增安装与已装环境均幂等可执行；模型 `Message` 同步 `UPDATED_AT = 'update_time'`、`$casts` 与 `$fillable`。
- 全部时间字段通过模型 `$casts` 统一输出 `Y-m-d H:i:s`；Controller/Service 手写响应数组取模型 `toArray()` 序列化后的日期字段，不二次 `format()`。

### 4.2 模型

| 模型 | 说明 | 常量 / 作用域 |
|------|------|--------------|
| `Models\Conversation` | 会话模型 | `STATUS_ROBOT/WAITING/SERVING/CLOSED`、`SENDER_VISITOR/AGENT/ROBOT/SYSTEM`、`CHANNEL_WIDGET/WEB`、`STATUS_LABELS`、`OPEN_STATUSES`、`ACTIVE_STATUSES`；`scopeWaiting` / `scopeServing` / `scopeOpen` / `scopeOwnedByToken`；`getStatusLabelAttribute()`、`isClosed()`、`isOpen()` |
| `Models\Message` | 消息模型 | `SENDER_*`、`TYPE_TEXT/TYPE_IMAGE/TYPE_SYSTEM`；`meta` 数组转换 |
| `Models\Agent` | 坐席模型 | `STATUS_ONLINE/BUSY/OFFLINE`、`STATUS_LABELS`、`isAvailable()` |
| `Models\QuickReply` | 快捷回复模型 | `scopeEnabled()` |

### 4.3 服务层

| 服务 | 职责 |
|------|------|
| `Services\ConfigService` | 读配置（`config_items` 覆盖 `Config/kefu.php`），整体缓存 300s，`flush()` 失效；`isEnabled()`、`isWorkTime()`（支持跨天） |
| `Services\VisitorTokenService` | 访客令牌生成（32 位十六进制）与格式校验（16-64 位 `[A-Za-z0-9_-]`）；`fromRequest()` 优先 `X-Kefu-Token` 头 |
| `Services\ConversationService` | 会话打开/复用、坐席自动分配（`least_busy` 最少会话优先 / `round_robin` 轮询）、手动接入 `claim`、转接 `transfer`、结束 `close`（结束自动接起下一个排队）、排队位次 `queuePosition`、概览统计 `stats`、`publishConversationUpdate` |
| `Services\MessageService` | 消息落库 `append`（维护摘要与未读数）、访客/客服发送校验（状态、归属、空内容、超长、频控 `rate_limit`/分钟、敏感词）、增量拉取 `listMessages`、双向已读、`conversationPayload`、`publishUpdate` |
| `Services\RobotService` | AI 知识库机器人：`available()`、`shouldHandle()`、`dispatch()`（测试环境同步、生产环境 `app()->terminating`）、`handle()`（转人工关键词 → 知识库检索 → 阈值判断 → AI 基座生成 → 写入 robot 消息）、`handoff()`（写系统提示并尝试分配坐席） |
| `Services\RealtimeService` | kefusignal 拓展 PHP 侧客户端：频道名、HMAC 订阅票据签发/校验、`publish()`（1s 超时，失败静默返回 false）、`isAvailable()`（探测 `/healthz`，缓存 5s） |
| `Services\KefuSignalRuntime` | kefusignal 拓展运行时编排：定位/生成共享密钥、写运行配置 `storage/app_cmspro_kefu/config/kefusignal.json`、经本地服务 `ExtensionRuntimeService` 安装/启停/读日志、`overview()`、`probe()` |

### 4.4 状态流转

```
robot（机器人接待中，仅 robot_enabled=1 且知识库+AI 基座可用时创建）
  ├─ 命中知识库 → 写入 robot 消息，保持 robot
  └─ 未命中 / 访客要求转人工 / 模型失败 → handoff → waiting（写系统提示，尝试分配坐席）
waiting（等待人工）
  ├─ 有在线且未满额的坐席 → 自动分配 → serving（记录 agent_admin_id，坐席 total_sessions+1）
  └─ 坐席手动接入 claim → serving
serving（人工接待中）
  ├─ 转接 transfer → serving（换 agent_admin_id）
  ├─ 客服/访客结束 close → closed（close_reason=agent|visitor，自动尝试接起下一排队会话）
  └─ 访客评价 rate → 记录 rating / rating_comment / rated_at
closed（已结束）：访客再次发起会话将创建新会话
```

## 五、钩子系统

| # | 钩子 | 类型 | 触发时机 / 参数 | 实现位置 |
|---|------|------|----------------|---------|
| 26 | `admin.notifications.todos` | 系统 Filter 监听 | 后台通知中心：注入「在线客服待接入」`cmspro.kefu.waiting` 与「我在接待的会话」`cmspro.kefu.serving` | `Hooks.php` |
| 27 | `dashboard.stats` | 系统 Filter 监听 | 系统仪表盘：注入 `kefu_waiting_count`、`kefu_serving_count` | `Hooks.php` |
| 28 | `cmspro.kefu.conversation.created` | 自定义 Action | 会话创建后，参数 `(Conversation)` | `ConversationService::openVisitor()` |
| 29 | `cmspro.kefu.conversation.assigned` | 自定义 Action | 会话分配给坐席后，参数 `(Conversation, Agent)`（自动分配与转接均触发） | `ConversationService::tryAssign()/transfer()` |
| 30 | `cmspro.kefu.conversation.closed` | 自定义 Action | 会话结束后，参数 `(Conversation)` | `ConversationService::close()` |
| 31 | `cmspro.kefu.message.sent` | 自定义 Action | 访客或客服消息发出后，参数 `(Conversation, Message)` | `MessageService::sendByVisitor()/sendByAgent()` |

- 钩子注册第 4 参均传 `app_id`，应用被禁用或卸载时框架自动摘除监听。
- 自定义钩子触发由 `fireHook()` 包裹 try/catch，钩子异常不影响主流程。

## 六、配置系统

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 32 | 配置组声明 | 5 组 29 项：`basic`(9) / `widget`(4) / `assignment`(3) / `robot`(7) / `security`(3) | `manifest.json` → `config_groups` |
| 33 | 三向同步 | `Install::seedDefaultConfigs()`：新增写默认值、已有仅更新结构保留用户值、manifest 删除的项清理 | `Install.php` |
| 34 | 下拉选项入库 | manifest 中 `options` 随配置项写入 `config_items.options`（JSON） | `Install::seedDefaultConfigs()` |
| 35 | 配置读取 | `ConfigService::get/bool/int/float`，短名读取（不含 `app_cmspro_kefu_` 前缀） | `Services/ConfigService.php` |
| 36 | 配置写入白名单 | `PUT /api/settings` 仅接受 `SettingController::CONFIG_RULES` 声明的 29 个短名并逐项校验；依赖应用未安装时拦截「由关到开」 | `Controllers/Admin/SettingController.php` |
| 37 | 运行时参数 | `signal_extension` / `signal_listen` / `signal_public_prefix` 仅存于 `Config/kefu.php`，不出现在设置页 | `Config/kefu.php` |
| 38 | 配置缓存 | 缓存键 `cmspro.kefu:configs`（300s），保存后 `flush()` | `ConfigService` |

## 七、权限系统

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 39 | 权限声明 | 7 个权限码：`cmspro.kefu.workbench/session/agent/quickreply/stats/setting/realtime` | `manifest.json` → `permissions` |
| 40 | 权限注册 | 安装/升级时为已有启用角色补授全部权限（`syncWithoutDetaching`） | `Install::ensurePermissionsRegistered()/grantPermissionsToExistingRoles()` |
| 41 | 后端校验 | `CheckKefuPermission`：权限码不存在时放行（兼容未注册环境）；无权限时 AJAX 返回 HTTP 403 `ApiResponse::error(40301,…)`，页面渲染 `Admin/errors/forbidden` 视图；权限注册状态缓存 300s，安装/升级/卸载后调用 `clearPermissionCache()` 主动失效 | `Middleware/CheckKefuPermission.php` / `Install.php` |
| 41a | 前端按钮级权限 | 7 个后台页面统一 `@include('admin.partials.permission-script')` 注入 `CMSPRO_PERMISSIONS` 与 `hasPermission()`；工具栏按钮、行内操作按钮与工作台操作按钮声明 `data-permission="cmspro.kefu.*"`，页面初始化/表格 `done` 回调中按 `hasPermission()` 隐藏无权按钮 | `Views/Admin/*/index.blade.php` |

## 八、安装 / 卸载 / 升级

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 42 | 安装 | `install()`：执行迁移（带 `migrations` 记录兜底）→ 同步配置 → 写入 3 条默认快捷回复 → 权限授予存量角色 | `Install.php` |
| 43 | 卸载 | `uninstall()`：逆序回滚迁移（删除 `migrations` 记录）→ 清理配置组/配置项；不直接 DELETE 业务表 | `Install.php` |
| 44 | 升级 | `upgrade($from,$to)`：重跑迁移（幂等）、重同步配置与默认快捷回复、补授权限 | `Install.php` |

## 九、实时通道（方案 A：本地服务拓展 kefusignal）

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 45 | 拓展形态 | 独立 Go 进程，位于 `app/Apps/CmsproLocalservice/ext-src/kefusignal/`，不修改本地服务核心代码 | `ext-src/kefusignal/` |
| 46 | 监听与反代 | 默认 `127.0.0.1:19482`（仅回环），公网前缀 `/kefu-sse`，由站点 Nginx 反代 `/kefu-sse/` → `http://127.0.0.1:19482/` | `KefuSignalRuntime` / `ext-src/kefusignal/README.md` |
| 47 | 接口 | `GET /healthz`、`GET /status`、`GET /sse?ticket=…`（SSE 订阅）、`POST /publish`（Bearer 密钥，`{channel,event,data}` → `{delivered}`） | `ext-src/kefusignal/main.go` |
| 48 | 频道约束 | 仅允许 `workbench` / `session:{数字}` / `agent:{数字}` | `ext-src/kefusignal/hub.go` |
| 49 | 票据算法 | `base64url(json{c,e,n}).hex(hmac_sha256(payload, secret))`，PHP 签发、Go 校验，过期或签名不符返回 401 `code=40100` | `RealtimeService` / `hub.go` |
| 50 | 推送语义 | SSE 仅作「有新数据」信号（`event: update` + 单行 JSON），浏览器收到后自行调 HTTP 接口拉增量；25s 心跳 `ping` 注释 | `ext-src/kefusignal/hub.go` |
| 51 | 降级兜底 | 拓展未安装/未运行/不可达时 `publish()` 静默 false、`isAvailable()` false；访客页与工作台自动退化为按 `poll_interval` 轮询 | `RealtimeService` / `chat.blade.php` / `workbench/index.blade.php` |
| 52 | 后台管理 | 「实时服务」页展示拓展状态、探活结果、Nginx 反代配置；支持一键安装/启动/停止/重启与查看日志 | `RealtimeController` / `Views/Admin/realtime/index.blade.php` |
| 53 | 打包产物 | `ext-src/kefusignal/dist/` 下三平台 zip：`kefusignal-1.0.0-windows.zip`、`kefusignal-1.0.0-linux.zip`、`kefusignal-1.0.0-linux-arm64.zip`（构建产物已被 `.gitignore` 忽略） | `ext-src/kefusignal/dist/` |

## 十、视图规范

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 54 | 完整 HTML | 后台 7 个页面、错误页与前台聊天页均为独立完整 HTML（引用 Pear Admin / Layui 公共资源）；后台错误页同样引入 `Admin/css/variables.css` | `Views/**` |
| 54a | 界面一致性 | 主色统一引用 `var(--global-primary-color)`、其余颜色收敛到语义色板（#1e9fff/#16b777/#ff5722/#ffb800/#5f5f5f/#e6e6e6/whitesmoke）；列表 `skin: false` + 完整 `page` 配置对象；日期筛选用 laydate 单输入框区间（`date_range`）；弹层统一 `shade:[0.5,'#000']`、`shadeClose:0`、`closeBtn:1` | `Views/Admin/*/index.blade.php` |
| 54b | 图标规范 | 视图与挂件不再内联自绘 SVG 或 `★` 字符：后台与聊天页使用 FontAwesome 图标并加 `aria-hidden="true"`，挂件耳机图标存放在 `Assets/icons/kefu-headset.svg` 并以 CSS mask 渲染 | `Views/**` / `Assets/icons/` |
| 55 | 前台聊天页 | `Home/chat.blade.php`：对话界面与 Cmsprohome 首页弹出层在线客服统一（白色头部、浅灰消息区、白色/主色气泡、底部「发送」按钮、输入框固定 66px 仅多行溢出时显示滚动条）；SSE 订阅 + 二进制/事件流降级轮询 + 评价弹窗 + `embed` 模式 `postMessage('kefu-close')`；引入 FontAwesome 图标、触控目标 ≥44px、输入字号 16px、支持 `prefers-reduced-motion`、结束会话使用自绘确认弹层 | `Views/Home/chat.blade.php` |
| 56 | 悬浮挂件 | `ChatPageController::widgetScript()` 输出自包含 JS：`fetch /api/home/kefu/config` 后按 `widget` 配置挂按钮 + iframe `/kefu?embed=1&channel=widget`；默认图标用 `Assets/icons/kefu-headset.svg` 经 CSS mask 渲染 | `Controllers/Home/ChatPageController.php` |
| 57 | 设置页 UI 规范 | 标签文案 ≤5 汉字（manifest title 已全部改短）；字段说明仅由名称右侧 `field-tips` 图标悬停 `layer.tips` 承载；保存/重置按钮栏 `.bottom-bar` 固定页面底部右侧（position: fixed，内容区 padding-bottom 70px）；客服头像支持上传/从附件中选择+圆形预览；主题色点击颜色号/色块选择颜色 | `Views/Admin/settings/index.blade.php` |
| 57a | 客服代码生成 | 设置页内置「客服代码」Tab：在线生成「客服列表代码」（勾选客服生成 `/kefu/agents.js?ids=...` 一行 script，展示所选客服头像/昵称/在线状态并每 20 秒刷新，点击在线客服头像弹出对话窗口并携带 `agent_id` 优先分配该客服）、「客服按钮代码」（`/kefu/widget.js` 一行 script）与「客服窗口代码」（iframe 嵌入，可调宽 280–1200 / 高 360–1200，默认 380×600）；三段代码均带「复制代码」与「预览」按钮，预览在 layer 弹层内嵌 iframe 按真实接入方式渲染；设置为 `GET /api/home/kefu/agents?ids=` 公开状态接口（总开关关闭统一离线） | `Views/Admin/settings/index.blade.php` / `Controllers/Home/ChatPageController.php` / `Controllers/Home/KefuApiController.php` |
| 57b | 外部站点接入 | 访客接口叠加 `AllowKefuCors`（`Access-Control-Allow-Origin: *` + OPTIONS 预检 204）并逐路由豁免 CSRF，保障外部站点挂件脚本跨域读配置、iframe 跨站嵌入建立会话 | `Middleware/AllowKefuCors.php` / `Routes/home_api.php` |
| 58 | 无权限页 | `Admin/errors/forbidden.blade.php`，接收 `$message` 变量 | `Views/Admin/errors/` |

## 十一、菜单系统

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 59 | 后台菜单 | 一级菜单「在线客服」（`code=admin_cmspro_kefu`，`order=130`），7 个二级菜单对应 7 个页面 | `manifest.json` → `menus` |
| 60 | 首页路由 | `home_routes`: `/kefu` → 在线客服聊天页 | `manifest.json` → `home_routes` |

## 十二、测试

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 61 | 测试基类 | `KefuTestCase`：注册 ServiceProvider、执行 5 个迁移、清缓存；提供管理员/权限/坐席/会话/配置构造方法 | `Tests/KefuTestCase.php` |
| 62 | 特性测试 | 7 个测试类 64 个用例 624 个断言，全部通过：`VisitorApiTest`、`WorkbenchTest`、`AdminManageTest`、`RobotTest`、`RealtimeServiceTest`、`AcceptanceFixTest`（验收整改回归）、`SettingsCodeAndCorsTest`（设置页底部栏/客服代码/头像上传/主题色/跨域） | `Tests/Feature/` |
| 63 | Go 拓展测试 | `hub_test.go`：票据校验、频道校验、订阅广播等单元测试（`go test ./...` 通过） | `ext-src/kefusignal/hub_test.go` |
| 64 | 应用 README | 应用根目录 `README.md`：官方地址、简介、目录结构、文档索引与测试命令 | `README.md` |

## 十三、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.0 | 2026-12-23 | 初始版本：访客挂件/聊天页、工作台、会话记录、坐席、快捷回复、统计、设置、AI 机器人兜底、kefusignal 实时推送拓展；同日完成验收整改（按钮级权限、语义色板、laydate 日期区间、弹层与表格规范、多表写事务、消息表基础字段、README、权限缓存失效） |