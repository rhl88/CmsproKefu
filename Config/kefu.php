<?php

/**
 * 在线客服默认配置
 *
 * 数据库 config_items 已有记录时以数据库值为准（框架 registerConfigGroups 覆盖），
 * 本文件仅在配置项缺失时作为兜底；键名与 manifest.json 的 config_groups[].items[].name 一一对应。
 */
return [
    // ── 客服基础 ──
    'enabled' => 1,
    'site_title' => '在线客服',
    'welcome_message' => '您好，欢迎咨询，请问有什么可以帮您？',
    'work_hours_enabled' => 0,
    'work_hours_start' => '09:00',
    'work_hours_end' => '18:00',
    'offline_message' => '当前为非工作时间，您可以留言，我们会尽快回复。',
    'history_limit' => 30,
    'poll_interval' => 8,

    // ── 悬浮挂件 ──
    'widget_enabled' => 1,
    'widget_position' => 'right_bottom',
    'widget_color' => '#2563eb',
    'widget_avatar' => '',

    // ── 会话分配 ──
    'strategy' => 'least_busy',
    'max_sessions_default' => 5,
    'queue_tip' => '当前咨询人数较多，正在为您排队，请稍候…',

    // ── AI 机器人 ──
    'robot_enabled' => 0,
    'kb_ids' => '',
    'search_limit' => 3,
    'min_score' => 0.35,
    'model' => '',
    'system_prompt' => '你是在线客服助手，请依据给出的知识库资料简洁准确地回答访客问题；资料不足时如实说明无法回答，并引导访客转接人工客服。',
    'handoff_tip' => '已为您转接人工客服，请稍候…',

    // ── 安全 ──
    'rate_limit' => 20,
    'max_content_length' => 1000,
    'sensitive_source' => 'off',

    // ── 运行时参数（不在 manifest config_groups 中，不出现在设置页）──
    // kefusignal 本地服务拓展的标识、本机监听地址（仅回环）与公网反代路径前缀
    'signal_extension' => 'kefusignal',
    'signal_listen' => '127.0.0.1:19482',
    'signal_public_prefix' => '/kefu-sse',
];