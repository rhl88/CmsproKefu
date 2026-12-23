# 在线客服（CmsproKefu）

> 应用ID：`cmspro.kefu` | 应用版本：1.0.0 | 依赖：PHP ≥ 8.3，CmsPro ≥ 5.0.0

- 官方地址：https://www.cmspro.cn/apps/cmspro.kefu
- 运行环境：CmsPro v5 应用框架，安装方式见 [CMSPRO 安装教程](https://www.cmspro.cn/help/2)

## 1. 应用简介

面向网站访客的在线客服系统：

- **访客端**：悬浮挂件（一行 `<script src="站点/kefu/widget.js" defer></script>`）、独立聊天页 `/kefu`（支持 `embed=1` 嵌入）、自动欢迎语、满意度评价、会话结束与重新咨询
- **实时通道**：SSE 由本地服务应用（`cmspro.localservice`）的可选拓展 `kefusignal` 承担；拓展不可用时自动降级为 HTTP 轮询，功能不受影响
- **AI 机器人兜底**（可选依赖）：AI 知识库检索 + AI 基座语言模型生成回答，未命中或访客要求转人工时进入人工排队
- **客服工作台**：会话列表（进行中/等待/我的/已结束）、消息收发、接入/转接/结束会话、坐席状态切换、快捷回复、坐席列表、SSE + 轮询双通道
- **后台管理**：会话记录（筛选与详情只读回溯）、客服坐席、快捷回复、数据统计（趋势/评分分布/按客服统计）、应用设置、实时服务（kefusignal 拓展安装与启停）
- **安全能力**：7 项权限码（前端按钮级 + 后端路由级双重校验）、可选敏感词过滤（对接 `cmspro.sensitivewords`）、访客发送频控、消息长度限制
- **权限码**：`cmspro.kefu.workbench` / `session` / `agent` / `quickreply` / `stats` / `setting` / `realtime`

## 2. 目录结构

```
CmsproKefu/
├── Assets/
│   └── icons/                        # 应用自带 SVG 图标（悬浮挂件耳机图标）
├── Config/kefu.php                   # 配置默认值
├── Controllers/
│   ├── Admin/                        # 后台控制器（工作台/会话/坐席/快捷回复/统计/设置/实时）
│   └── Home/                         # 前台控制器（聊天页与挂件脚本、访客 API）
├── Middleware/                       # 权限校验（CheckKefuPermission）、强制 JSON 响应
├── Migrations/                       # 4 张业务表建表迁移 + 消息表基础字段补充迁移
├── Models/                           # Conversation / Message / Agent / QuickReply
├── Services/                         # 会话、消息、机器人、实时推送、kefusignal、配置等服务
├── Routes/                           # 后台路由、前台路由、访客 API 路由
├── Views/
│   ├── Admin/                        # 后台 7 个页面 + 无权限 403 视图
│   └── Home/chat.blade.php           # 独立聊天页
├── Tests/                            # 应用级测试（51 个用例）
├── doc/                              # 应用文档（使用指南 / 特性清单 / 扩展指南 / 验收报告）
├── scripts/                          # 调试造数脚本（不随导出包分发）
├── Install.php                       # 安装 / 卸载 / 升级钩子
├── Hooks.php                         # 应用钩子定义
├── ServiceProvider.php               # 服务注册、路由与中间件挂载
└── manifest.json                     # 应用清单（菜单、配置、权限声明）
```

## 3. 文档

- [在线客服 · 使用指南](doc/CmsPro-在线客服-使用指南.md)
- [在线客服 · 特性清单](doc/CmsPro-在线客服-特性清单.md)
- [在线客服 · 扩展指南](doc/CmsPro-在线客服-扩展指南.md)
- [在线客服 · 验收报告](doc/CmsPro-在线客服-验收报告-20261223.md)

## 4. 测试

```bash
# 在 code 目录执行应用级测试
php artisan test app/Apps/CmsproKefu/Tests
```