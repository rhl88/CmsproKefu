# 在线客服 · 使用指南

> 版本：1.0.0 | 更新日期：2026-12-23
> 应用版本：1.0.0 | 应用 ID：`cmspro.kefu`

> 本指南帮助开发者快速安装、运行和验证「在线客服」应用。

---

## 一、环境要求

| 项目 | 要求 |
|------|------|
| PHP | >= 8.3 |
| CmsPro | >= 5.0.0 |
| 数据库 | MySQL 5.7+ / MariaDB 10.3+（SQLite 可用于自动化测试） |
| Web 服务器 | Nginx / Apache（需支持 URL 重写） |
| 可选：本地服务应用 | `cmspro.localservice` 已安装启用，用于托管 `kefusignal` 拓展（SSE 实时推送） |
| 可选：AI 知识库 + AI 基座 | `cmspro.knowledge`、`cmspro.aibase` 均已安装启用，用于 AI 机器人兜底回答 |
| 可选：敏感词过滤 | `cmspro.sensitivewords` 已安装启用，用于访客/客服消息敏感词拦截 |

> 所有可选应用缺失时应用仍可正常运行：无本地服务时自动退化为轮询；无知识库/AI 基座时机器人开关保存会被拦截，会话直接进入人工排队；无敏感词应用时 `sensitive_source=app` 保存会被拦截。

## 二、安装

### 2.1 通过后台应用市场安装

1. 进入后台 → 应用管理 → 应用市场，找到「在线客服」（`cmspro.kefu`）并点击安装。
2. 安装过程自动执行：
   - 执行 4 个数据表迁移（会话 / 消息 / 坐席 / 快捷回复）；
   - 同步 `manifest.json` 的 5 组 29 项配置到 `config_items`（含下拉选项 `options`）；
   - 写入 3 条默认快捷回复（问候语 / 请稍等 / 结束语）；
   - 注册 7 个权限码并为已存在的启用角色补授权限；
   - 创建后台菜单「在线客服」及 7 个子菜单。
3. 安装完成后刷新后台页面即可在左侧菜单看到「在线客服」。

### 2.2 验证安装

| 检查项 | 预期结果 |
|--------|---------|
| 数据表 | 存在 `app_cmspro_kefu_conversations`、`app_cmspro_kefu_messages`、`app_cmspro_kefu_agents`、`app_cmspro_kefu_quick_replies` 四张表 |
| 配置项 | `config_items` 中存在 29 条 `code LIKE 'app_cmspro_kefu_%'` 的记录，分属 5 个配置组 |
| 默认快捷回复 | `app_cmspro_kefu_quick_replies` 有 3 条记录 |
| 权限 | `admin_permissions` 存在 7 条 `cmspro.kefu.*` 记录 |
| 菜单 | 后台菜单出现「在线客服」一级菜单和 7 个二级菜单 |
| 自动化测试 | 在 `code` 目录执行 `php artisan test app/Apps/CmsproKefu/Tests` 全部通过 |

## 三、首次配置

进入 后台 → 在线客服 → 应用设置，按需调整 5 组配置：

| 配置组 | 关键配置项（短名） | 说明 |
|--------|------------------|------|
| 客服基础设置 | `enabled`（启用客服）、`site_title`（客服名称）、`welcome_message`（欢迎语）、`work_hours_enabled`/`work_hours_start`/`work_hours_end`（工作时间，结束小于开始按跨天处理）、`offline_message`（离线提示语）、`history_limit`（历史消息条数）、`poll_interval`（轮询间隔，3~60 秒） | 总开关、展示文案与服务时间 |
| 悬浮挂件设置 | `widget_enabled`（悬浮挂件）、`widget_position`（挂件位置：右下角/左下角/右侧居中）、`widget_color`（主题色 `#RRGGBB`）、`widget_avatar`（客服头像地址） | 前台挂件外观 |
| 会话分配设置 | `strategy`（分配策略：`least_busy` 最少会话优先 / `round_robin` 轮询）、`max_sessions_default`（新建坐席默认接待上限）、`queue_tip`（排队提示语） | 自动分配给在线坐席的规则 |
| AI 机器人设置 | `robot_enabled`（启用机器人）、`kb_ids`（知识库 ID，逗号分隔，留空=全部）、`search_limit`（检索条数）、`min_score`（命中阈值 0~1）、`model`（语言模型，留空用默认）、`system_prompt`（提示词）、`handoff_tip`（转人工提示） | 访客消息先由知识库机器人回答 |
| 安全设置 | `rate_limit`（单访客每分钟发送条数，0 不限）、`max_content_length`（单条最大字符数 50~5000）、`sensitive_source`（敏感词过滤：关闭 / 敏感词过滤应用） | 访客发送频率、长度与敏感词拦截 |

> 每个配置项名称右侧的「?」图标悬停可查看字段说明。

## 四、日常使用流程

### 4.1 添加客服坐席

1. 进入 后台 → 在线客服 → 客服坐席，点击「添加坐席」，在「工作人员」下拉中搜索并选择绑定账号（编辑时工作人员只读不可变更），设置昵称、同时接待上限（1~50）、初始状态与排序；工作人员与初始状态均为 Layui 下拉，支持输入关键字搜索。
2. 坐席需具备 `cmspro.kefu.workbench` 权限（对应后台角色授权）才能进入工作台。
3. 坐席在工作台右上角切换状态：**在线 / 忙 / 离线**。上线后会自动接起排队中的会话（最多循环 10 次，直到坐席满额或无排队）。

### 4.2 客服工作台

页面地址：`/admin/cmspro/kefu/workbench`

- 会话列表按 `scope` 切换：进行中 / 待接入 / 机器人接待 / 接待中 / 我的会话 / 已结束，支持关键词搜索（会话编号、访客名称、联系方式）。
- 接待动作：**接入**（`claim`）、**发送回复**、**转接**给其他坐席、**结束会话**、查看/回复即自动清空客服未读。
- 转接后原坐席失去归属，再发送或结束将被拒绝（`40303`）。
- 结束会话后系统自动尝试接起下一个排队访客。
- 右侧可插入已启用的快捷回复。
- 坐席列表右上角的「添加坐席」以及未加入坐席时的引导链接，均以 98% 宽高的弹出层（iframe）打开「客服坐席」页；关闭弹出层后工作台自动刷新坐席状态与坐席列表。

### 4.2 客服设置与「客服代码」生成

- 客服设置页 `/admin/cmspro/kefu/settings`：按配置组（基础 / 挂件 / 分配 / 机器人 / 安全）分 Tab 展示，保存与重置按钮固定在页面底部右侧，不随内容滚动。
- 挂件设置增强：「客服头像」为单行文本框，右侧提供「上传」（调框架附件上传接口 `/api/admin/attachments/upload`，`app_id=cmspro.kefu`）与「从附件中选择」（弹层选择附件库图片）按钮，并在末尾显示圆形头像预览；「主题色」文本框只读，点击颜色号或色块弹出颜色选择器，选中后自动回填十六进制色值。
- 页面末尾内置「**客服代码**」Tab，用于在线生成外部系统接入代码，每段代码均提供「复制代码」与「预览」按钮（预览以弹出层内嵌 iframe，按真实接入方式渲染代码效果）：
  - **客服列表代码**：勾选要展示的客服（默认全选，可点击取消/恢复，显示已选人数），生成 `<script src="https://你的域名/kefu/agents.js?ids=1,2" defer></script>`；粘贴到外部网站需要显示客服列表的位置，即可展示所选客服的头像、昵称与在线状态（在线/忙碌/离线，每 20 秒自动刷新）；**在线客服的头像可点击**，点击后在当前页面弹出客服对话窗口（`/kefu?embed=1&channel=widget&agent_id=客服ID`），并优先把会话分配给该客服（若该客服已离线或接待已满则回退自动分配/排队）。列表脚本请求 `/api/home/kefu/agents?ids=...`，仅返回所选客服的公开信息；在线客服总开关关闭时统一按离线展示；
  - **客服按钮代码**：`<script src="https://你的域名/kefu/widget.js" defer></script>`，粘贴到外部网站 `</body>` 前即可显示悬浮客服按钮（位置/主题色/头像取自「挂件设置」），点击弹出客服窗口；
  - **客服窗口代码**：可填写窗口宽度（280–1200px，默认 380）与高度（360–1200px，默认 600），生成 `<iframe src="https://你的域名/kefu?embed=1&channel=widget" ... allow="clipboard-write">` 嵌入代码。
- 外部站点接入说明：`/api/home/kefu/*` 访客接口已附带 `Access-Control-Allow-Origin: *` 跨域响应头（支持 OPTIONS 预检），并豁免 CSRF（访客身份由 `X-Kefu-Token` 令牌校验），因此外部站点引入挂件脚本、客服列表脚本或 iframe 嵌入聊天窗口均可正常建立会话/读取公开状态；外部站点需可访问当前站点地址，HTTPS 页面建议使用 HTTPS 地址。

### 4.3 会话记录与统计

- 会话记录：`/admin/cmspro/kefu/conversations`，按状态、坐席、是否评价、渠道、关键词、创建日期范围筛选（日期为 laydate 单框区间选择器，提交参数 `date_range=开始 ~ 结束`）；点击「查看」按钮或**直接双击任意行**均可打开会话详情弹层，查看完整对话与评价（需具备会话记录查看权限）。
- 数据统计：`/admin/cmspro/kefu/stats`，同样以 laydate 单框区间选择器选择统计范围（默认近 7 天，快捷按钮近 7 天 / 近 30 天），展示汇总指标（待接入、接待中、今日总量/结束量、区间总量/结束量、评分均值与评价率）、1~5 星评分分布、每日趋势（最多 92 天）、按坐席统计。
- 后台 7 个页面均已接入按钮级权限：无对应 `cmspro.kefu.*` 权限的按钮会自动隐藏；页面路由仍由后端权限中间件兜底拦截。

### 4.4 访客接入：挂件或独立聊天页

**方式一：悬浮挂件**（推荐）——在任意前台页面 `</body>` 前加入：

```html
<script src="https://你的域名/kefu/widget.js" defer></script>
```

脚本会请求 `/api/home/kefu/config`，当 `enabled` 与 `widget.enabled` 均为开启时，按 `widget_position` / `widget_color` / `widget_avatar` 在页面角落渲染悬浮按钮，点击后以 iframe 打开 `/kefu?embed=1&channel=widget`。

> 官网首页（Cmsprohome 应用）的浮动客服弹层已内置接入本应用：安装并启用在线客服后，官网访客点击客服头像发起的对话会直接进入本应用会话体系（`channel=web`，`source_url` 记录来源页面），在工作台实时查看与回复；未启用时官网保持原有 AI 知识库对话兜底。

**方式二：独立聊天页**——直接访问 `https://你的域名/kefu`，或在站内用 iframe / 链接引入；对话界面与官网首页弹出层在线客服保持一致（白色头部、浅灰消息区、固定高度输入框与「发送」按钮，输入超过两行才显示滚动条）。

**方式三：API 自助接入**——按第五章「访客 API」自行实现聊天界面。

> 以上方式的代码均可在后台「客服设置 → 客服代码」Tab 在线生成并一键复制，无需手工拼接站点地址。

### 4.5 实时推送（SSE）与轮询降级

- 未安装 `kefusignal` 拓展时：访客页与工作台均按 `poll_interval`（秒）轮询接口，功能完整可用。
- 安装并启用后：PHP 在消息/状态变化后 POST 到拓展 `/publish`，浏览器凭短时票据订阅拓展 `/sse` 接收 `update` 信号后立即拉取增量数据；SSE 仅传「有新数据」信号，不传消息正文。
- 拓展不可达（未运行、网络异常、1 秒超时）时 `publish()` 静默返回 false，前端自动退化为轮询。

#### 在后台启用 `kefusignal` 拓展

前置条件：`cmspro.localservice` 已安装启用，且版本服务端已上传 `kefusignal` 服务拓展（三平台 zip 见 `app/Apps/CmsproLocalservice/ext-src/kefusignal/dist/`）。

1. 进入 后台 → 在线客服 → 实时服务 页面，查看拓展状态、探活结果与配置路径。
2. 点击「安装/更新」：从本地服务拓展库下载 `kefusignal` → 自动写入 `storage/app_cmspro_kefu/config/kefusignal.json`（含共享密钥）→ 下发配置并启动。
3. 点击「启动」「重启」「停止」可分别控制拓展进程；「查看日志」读取 `storage/app_cmspro_kefu/logs/kefusignal.log`。

#### 配置 Nginx 反向代理（公网访问 SSE 必需）

在站点 Nginx 配置中加入：

```nginx
location ^~ /kefu-sse/ {
    proxy_pass http://127.0.0.1:19482/;
    proxy_http_version 1.1;
    proxy_set_header Connection "";
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_buffering off;
    proxy_cache off;
    proxy_read_timeout 3600s;
    chunked_transfer_encoding on;
}
```

`nginx -t && nginx -s reload` 后访问 `/admin/cmspro/kefu/api/realtime/overview`，`sse.available` 为 `true` 即表示 SSE 通道就绪。

> 如需修改监听端口或公网前缀，在 `Config/kefu.php` 中调整 `signal_listen`（仅允许回环地址）与 `signal_public_prefix`，并在反代配置中同步；修改后重启拓展。

### 4.6 AI 机器人兜底

前置条件：`cmspro.knowledge` 与 `cmspro.aibase` 均已安装启用，且 `robot_enabled=1`（未安装时保存设置会被拦截）。

会话处理逻辑：

1. 会话创建时（工作时间且机器人可用）状态为 `robot`，访客消息不会直接分配给坐席。
2. 访客消息命中转人工关键词（转人工 / 人工客服 / 人工服务 / 找人工 / 联系人工 / 真人）→ 直接转人工。
3. 否则调用 `cmspro_knowledge_search()` 检索知识库（`kb_ids`、`search_limit`），最高分低于 `min_score` 或检索异常 → 转人工。
4. 命中则拼接参考资料调用 AI 基座语言模型（`Ai::for('cmspro.kefu','robot_chat')->chat()`，`max_tokens=600`，可指定 `model`），回答写入 `sender_type=robot` 的消息（`meta` 含检索来源）。
5. 模型不可用、调用失败或回答为空 → 转人工：状态改为 `waiting`，写入系统提示（`handoff_tip`），并立即尝试分配坐席。

## 五、接口速查

### 5.1 访客 API（前缀 `/api/home/kefu`，无认证）

访客令牌：`X-Kefu-Token` 请求头或参数 `visitor_token`，格式 16-64 位 `[A-Za-z0-9_-]`。除 `/config`、`/session` 外，均须携带令牌且只能访问令牌归属的会话。

| 方法 | URL | 说明 |
|------|-----|------|
| GET | `/config` | 公开配置（站点/挂件/轮询/SSE 可用性等） |
| GET | `/agents?ids=1,2` | 客服列表公开数据（仅所选客服的昵称/头像/状态，无认证；总开关关闭时统一返回离线） |
| POST | `/session` | 创建或恢复会话；`{channel?, visitor_name?, visitor_contact?, source_url?, agent_id?}`（`agent_id` 为指定客服坐席 ID，在线且未满额时优先分配），返回 `visitor_token`、`conversation`、`messages`、`queue_position`、`sse`（含票据） |
| GET | `/messages?conversation_id=&after_id=` | 历史（`after_id=0`）或增量消息，并清访客未读 |
| POST | `/send` | 发送消息 `{conversation_id, content}`，`status=robot` 且机器人可用时触发机器人处理 |
| POST | `/read` | 访客已读 |
| POST | `/handoff` | 请求转人工（机器人接待/等待中 → 等待人工并尝试分配） |
| POST | `/close` | 访客结束会话 |
| POST | `/rate` | 满意度评价 `{rating:1~5, comment?}` |
| GET | `/sse-ticket?conversation_id=` | SSE 订阅票据（`available`、`path`、`ticket`） |

常见错误码（HTTP 200，`code` 为业务码）：`40101` 令牌无效、`40002` 缺少会话编号、`40401` 会话不存在或无权访问、`41001` 会话已结束、`42201` 内容为空、`42202` 超长、`42203` 含敏感词、`42204` 评分无效、`42901` 发送过于频繁、`50302` 在线客服未开启。

### 5.2 后台 API（前缀 `/admin/cmspro/kefu/api`，需登录 + 对应权限）

| 模块 | 接口 |
|------|------|
| 工作台 | `GET /workbench/overview`；`GET /workbench/conversations?scope=&keyword=`；`GET /workbench/conversations/{id}/messages?after_id=`；`POST /workbench/conversations/{id}/claim|send|read|transfer|close`；`GET /workbench/agents`、`/workbench/quick-replies`、`/workbench/sse-ticket`；`POST /workbench/heartbeat`、`/workbench/status` |
| 会话记录 | `GET /conversations?status&rated&channel&date_range&keyword&agent_admin_id&page&per_page`（`date_range=2026-12-20 ~ 2026-12-23`，兼容旧参数 `start_date`/`end_date`）；`GET /conversations/{id}`；`GET /conversations/{id}/messages` |
| 客服坐席 | `GET /agents`（含 `admins` 下拉）；`POST /agents`；`PUT /agents/{id}`；`DELETE /agents/{id}` |
| 快捷回复 | `GET /quick-replies?keyword&status&page&per_page`；`POST /quick-replies`；`PUT /quick-replies/{id}`；`DELETE /quick-replies/{id}` |
| 数据统计 | `GET /stats?date_range=开始 ~ 结束`（兼容旧参数 `start_date`/`end_date`） |
| 应用设置 | `GET /settings`；`PUT /settings`（`{items:{短名:值}}`） |
| 实时服务 | `GET /realtime/overview`；`POST /realtime/install|start|stop|restart`；`GET /realtime/logs?tail=` |

统一响应结构：`{code, message, data, timestamp}`，`code=0` 成功；未登录 HTTP 401；无权限 HTTP 403（`code=40301`）。常见业务错误码：`40001` 参数错误、`40302` 非客服坐席、`40303` 非会话归属客服、`40901` 会话被他人接待 / 坐席重复、`41002` 仅接待中可操作、`41003` 坐席尚有接待中会话不可删除、`40402` 目标不存在、`50301` 本地服务未安装。

## 六、卸载验证

卸载应用后应确认：

| 检查项 | 预期结果 |
|--------|---------|
| 数据表 | 四张 `app_cmspro_kefu_*` 表已被迁移 `down()` 删除 |
| 配置 | `config_items` 中 `app_cmspro_kefu_%` 记录与对应 `config_groups` 已清理 |
| 菜单/权限 | 对应后台菜单与 `cmspro.kefu.*` 权限由框架清理 |
| 运行时文件 | `storage/app_cmspro_kefu/` 目录保留（配置副本与日志，可手动删除）；如已安装 `kefusignal` 拓展请在本地服务中一并卸载 |

## 七、目录结构

```
app/Apps/CmsproKefu/
├── Assets/                     # 应用静态资源（如有）
├── Config/kefu.php             # 配置默认值 + 运行时参数（signal_*）
├── Controllers/
│   ├── Admin/                  # 7 个后台控制器
│   └── Home/                   # ChatPageController、KefuApiController
├── Middleware/                 # CheckKefuPermission、ForceJsonResponse
├── Migrations/                 # 4 个数据表迁移
├── Models/                     # Conversation、Message、Agent、QuickReply
├── Routes/                     # admin.php、home.php、home_api.php
├── Services/                   # Config/VisitorToken/KefuSignalRuntime/Realtime/Conversation/Message/Robot
├── Tests/
│   ├── KefuTestCase.php
│   └── Feature/                # 5 个特性测试类
├── Views/
│   ├── Admin/                  # workbench/conversations/agents/quick-replies/stats/settings/realtime/errors
│   └── Home/chat.blade.php
├── doc/                        # 特性清单 / 使用指南 / 扩展指南
├── Hooks.php
├── Install.php
├── ServiceProvider.php
├── manifest.json
├── icon.svg
├── .exportignore / .gitignore
```

`kefusignal` 拓展源码：`app/Apps/CmsproLocalservice/ext-src/kefusignal/`（`main.go`、`hub.go`、`hub_test.go`、`extension.json`、`README.md`、`go.mod`）。

## 八、常见问题

**Q1：访客发送消息返回 `40101`？**
检查请求是否携带 `X-Kefu-Token` 或 `visitor_token`，且令牌为 16-64 位 `[A-Za-z0-9_-]`。`POST /session` 返回的 `visitor_token` 应持久化在浏览器本地（localStorage）。

**Q2：聊天窗口一直显示排队？**
确认有坐席且状态为「在线」、未达到 `max_sessions`、当前处于服务时间（`work_hours_enabled` 开启时注意跨天配置）。新会话创建或坐席上线/心跳时会自动尝试分配。

**Q3：点击「启用机器人」保存失败？**
需要先安装并启用 `cmspro.knowledge` 与 `cmspro.aibase` 两个应用。若此前已保存为开启状态，可正常关闭或保持。

**Q4：实时服务页显示「本地服务应用未安装或未启用」？**
说明 `cmspro.localservice` 未安装或类不可用；此时不影响客服功能，仅 SSE 降级为轮询。

**Q5：拓展已启动但浏览器仍走轮询？**
① 检查 Nginx 是否已加 `/kefu-sse/` 反代并 reload；② 确认 `overview` 中 `sse.available=true`；③ 确认浏览器所在网络能访问站点 443/80 的 `/kefu-sse/` 路径（非 19482 端口）。

**Q6：如何验证自动化测试？**
在 `code` 目录执行 `php artisan test app/Apps/CmsproKefu/Tests`（内存 SQLite，无需外部依赖，RealtimeService 用 `Http::fake` 模拟拓展）。

## 九、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.0 | 2026-12-23 | 初始版本；同日完成验收整改（按钮级权限、语义色板与主色变量、laydate 日期区间筛选、弹层/表格规范、多表写事务、消息表 `status`/`update_time` 基础字段、README、权限缓存失效） |