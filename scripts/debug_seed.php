<?php

/**
 * 在线客服 · 一次性调试数据脚本（仅开发调试使用）
 *
 * 用途：向当前数据库写入一批可识别的演示数据（坐席 / 会话 / 消息 / 快捷回复），
 *      便于在工作台、会话记录、数据统计等页面直观查看各种状态的效果。
 * 识别标记：会话 visitor_token 前缀 debugseed_、会话编号前缀 KFTEST；
 *          坐席昵称前缀「调试客服」；快捷回复分组名「调试数据」。
 *
 * 用法（在 code 目录执行，重复执行会先清理旧数据再重建，幂等）：
 *   写入：php artisan tinker --execute="require 'app/Apps/CmsproKefu/scripts/debug_seed.php';"
 *   清理：先设置环境变量 KEFU_DEBUG_SEED_ACTION=clean 再执行同一命令
 *
 * 注意：本脚本已在 .exportignore 中排除（scripts/），不会随安装包分发。
 */

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

$action = getenv('KEFU_DEBUG_SEED_ACTION') ?: 'seed';

$convTable = 'app_cmspro_kefu_conversations';
$msgTable = 'app_cmspro_kefu_messages';
$agentTable = 'app_cmspro_kefu_agents';
$qrTable = 'app_cmspro_kefu_quick_replies';

$cleanup = function () use ($convTable, $msgTable, $agentTable, $qrTable): array {
    $ids = DB::table($convTable)
        ->where('visitor_token', 'like', 'debugseed_%')
        ->orWhere('conversation_no', 'like', 'KFTEST%')
        ->pluck('id')
        ->all();

    $msg = 0;
    $conv = 0;
    if ($ids !== []) {
        $msg = DB::table($msgTable)->whereIn('conversation_id', $ids)->delete();
        $conv = DB::table($convTable)->whereIn('id', $ids)->delete();
    }

    $agents = DB::table($agentTable)->where('nickname', 'like', '调试客服%')->delete();
    $qrs = DB::table($qrTable)->where('group_name', '调试数据')->delete();

    return ['conversations' => $conv, 'messages' => $msg, 'agents' => $agents, 'quick_replies' => $qrs];
};

if ($action === 'clean') {
    $removed = $cleanup();
    echo json_encode(['action' => 'clean', 'removed' => $removed], JSON_UNESCAPED_UNICODE), PHP_EOL;

    return;
}

if ($action !== 'seed') {
    echo "未知动作：{$action}（仅支持 seed / clean）", PHP_EOL;

    return;
}

// 先清理旧数据，保证脚本可重复执行
$removed = $cleanup();

$today = Carbon::now()->startOfDay();
$now = Carbon::now();

// ── 1. 坐席：绑定现有管理员账号（不写死 ID，取启用管理员前 3 个）──────────────
$admins = DB::table('admin_users')
    ->where('status', 1)
    ->orderBy('id')
    ->limit(3)
    ->get(['id', 'name', 'username'])
    ->all();

$agentProfiles = [
    ['nickname' => '调试客服·小豆', 'status' => 'online', 'max_sessions' => 5, 'sort' => 1],
    ['nickname' => '调试客服·王芳', 'status' => 'online', 'max_sessions' => 5, 'sort' => 2],
    ['nickname' => '调试客服·李磊', 'status' => 'offline', 'max_sessions' => 3, 'sort' => 3],
];

$agentAdminIds = [];
foreach ($admins as $i => $admin) {
    if (! isset($agentProfiles[$i])) {
        break;
    }
    $profile = $agentProfiles[$i];

    DB::table($agentTable)->insert([
        'admin_id' => $admin->id,
        'nickname' => $profile['nickname'],
        'avatar' => '',
        'status' => $profile['status'],
        'max_sessions' => $profile['max_sessions'],
        'total_sessions' => 0,
        'last_online_at' => $profile['status'] === 'offline' ? $today->copy()->subHours(20) : $now,
        'sort' => $profile['sort'],
        'create_time' => $now,
        'update_time' => $now,
    ]);
    $agentAdminIds[$i] = (int) $admin->id;
}

$agentA = $agentAdminIds[0] ?? null;
$agentB = $agentAdminIds[1] ?? null;

// ── 2. 快捷回复（分组「调试数据」，便于一次性清理）────────────────────────────
$quickReplies = [
    ['group_name' => '调试数据', 'title' => '发票指引', 'content' => '如需开具发票，请提供抬头、税号与接收邮箱，我们会尽快为您开具电子发票。', 'sort' => 10],
    ['group_name' => '调试数据', 'title' => '退款流程', 'content' => '退款将在审核通过后 1-3 个工作日原路退回，请耐心等待到账通知。', 'sort' => 11],
];
foreach ($quickReplies as $qr) {
    DB::table($qrTable)->insert($qr + [
        'hits' => 0,
        'status' => 1,
        'create_time' => $now,
        'update_time' => $now,
    ]);
}

// ── 3. 会话与消息 ───────────────────────────────────────────────────────────
/**
 * 写入一条会话及其消息
 *
 * @param array<string, mixed>      $conv    会话字段
 * @param array<int, array<string,mixed>> $messages 消息列表（需含 sender_type/content/at 等）
 */
$insertConversation = function (array $conv, array $messages) use ($convTable, $msgTable): int {
    $id = DB::table($convTable)->insertGetId($conv);

    foreach ($messages as $m) {
        DB::table($msgTable)->insert([
            'conversation_id' => $id,
            'sender_type' => $m['sender_type'],
            'sender_id' => $m['sender_id'] ?? null,
            'msg_type' => $m['msg_type'] ?? 'text',
            'content' => $m['content'],
            'meta' => isset($m['meta']) ? json_encode($m['meta'], JSON_UNESCAPED_UNICODE) : null,
            'is_read' => $m['is_read'] ?? 0,
            'create_time' => $m['at'],
        ]);
    }

    return (int) $id;
};

$seq = 0;
$nextNo = function (Carbon $day) use (&$seq): string {
    $seq++;

    return 'KFTEST' . $day->format('Ymd') . sprintf('%02d', $seq);
};

$ids = [];

// 3.1 等待人工（今天 09:42，2 条访客消息未读）
$day = $today->copy();
$ids['waiting'] = $insertConversation([
    'conversation_no' => $nextNo($day),
    'channel' => 'widget',
    'visitor_token' => 'debugseed_zhouxiao',
    'user_id' => null,
    'visitor_name' => '小周',
    'visitor_contact' => '13700000001',
    'source_url' => 'https://www.cmspro.cn/help/2',
    'agent_admin_id' => null,
    'status' => 'waiting',
    'close_reason' => '',
    'last_message_at' => $day->copy()->setTime(9, 44),
    'last_message_preview' => '请问人工客服什么时候上班？',
    'last_sender_type' => 'visitor',
    'visitor_unread' => 0,
    'agent_unread' => 2,
    'rating' => 0,
    'rating_comment' => '',
    'rated_at' => null,
    'closed_at' => null,
    'create_time' => $day->copy()->setTime(9, 42),
    'update_time' => $day->copy()->setTime(9, 44),
], [
    ['sender_type' => 'visitor', 'content' => '你好，我想咨询一下续费的问题', 'at' => $day->copy()->setTime(9, 42), 'is_read' => 0],
    ['sender_type' => 'visitor', 'content' => '请问人工客服什么时候上班？', 'at' => $day->copy()->setTime(9, 44), 'is_read' => 0],
]);

// 3.2 人工接待中（今天 10:15，客服=第 1 个坐席，1 条访客消息未读）
$day = $today->copy();
$ids['serving'] = $insertConversation([
    'conversation_no' => $nextNo($day),
    'channel' => 'web',
    'visitor_token' => 'debugseed_chennvs',
    'user_id' => null,
    'visitor_name' => '陈女士',
    'visitor_contact' => 'chen@example.com',
    'source_url' => 'https://www.cmspro.cn/',
    'agent_admin_id' => $agentA,
    'status' => 'serving',
    'close_reason' => '',
    'last_message_at' => $day->copy()->setTime(10, 21),
    'last_message_preview' => '好的，我这就去试试',
    'last_sender_type' => 'visitor',
    'visitor_unread' => 0,
    'agent_unread' => 1,
    'rating' => 0,
    'rating_comment' => '',
    'rated_at' => null,
    'closed_at' => null,
    'create_time' => $day->copy()->setTime(10, 15),
    'update_time' => $day->copy()->setTime(10, 21),
], [
    ['sender_type' => 'system', 'msg_type' => 'system', 'content' => '访客通过独立聊天页发起咨询', 'at' => $day->copy()->setTime(10, 15), 'is_read' => 1],
    ['sender_type' => 'visitor', 'content' => '您好，我把订单号发给你能帮忙查一下吗？', 'at' => $day->copy()->setTime(10, 15), 'is_read' => 1],
    ['sender_type' => 'agent', 'sender_id' => $agentA, 'content' => '可以的，请把订单号发给我，我马上帮您查询。', 'at' => $day->copy()->setTime(10, 17), 'is_read' => 1],
    ['sender_type' => 'visitor', 'content' => '好的，我这就去试试', 'at' => $day->copy()->setTime(10, 21), 'is_read' => 0],
]);

// 3.3 机器人接待中（今天 11:05，带知识来源）
$day = $today->copy();
$ids['robot'] = $insertConversation([
    'conversation_no' => $nextNo($day),
    'channel' => 'widget',
    'visitor_token' => 'debugseed_ajie',
    'user_id' => null,
    'visitor_name' => '阿杰',
    'visitor_contact' => '',
    'source_url' => 'https://www.cmspro.cn/apps/cmspro.kefu',
    'agent_admin_id' => null,
    'status' => 'robot',
    'close_reason' => '',
    'last_message_at' => $day->copy()->setTime(11, 6),
    'last_message_preview' => '您好，可以在「设置 → 基础设置」中开启悬浮挂件。',
    'last_sender_type' => 'robot',
    'visitor_unread' => 1,
    'agent_unread' => 0,
    'rating' => 0,
    'rating_comment' => '',
    'rated_at' => null,
    'closed_at' => null,
    'create_time' => $day->copy()->setTime(11, 5),
    'update_time' => $day->copy()->setTime(11, 6),
], [
    ['sender_type' => 'visitor', 'content' => '网站上的客服悬浮按钮怎么开启？', 'at' => $day->copy()->setTime(11, 5), 'is_read' => 1],
    [
        'sender_type' => 'robot',
        'content' => '您好，可以在「设置 → 基础设置」中开启悬浮挂件。',
        'at' => $day->copy()->setTime(11, 6),
        'is_read' => 0,
        'meta' => ['sources' => [
            ['title' => '在线客服使用指南 · 悬浮挂件'],
            ['title' => '在线客服使用指南 · 基础设置'],
        ]],
    ],
]);

// 3.4 已结束 + 5 星评价（昨天 15:20，客服=第 2 个坐席）
$day = $today->copy()->subDay();
$ids['closed_good'] = $insertConversation([
    'conversation_no' => $nextNo($day),
    'channel' => 'web',
    'visitor_token' => 'debugseed_lixiansheng',
    'user_id' => null,
    'visitor_name' => '李先生',
    'visitor_contact' => 'liz@example.com',
    'source_url' => 'https://www.cmspro.cn/',
    'agent_admin_id' => $agentB,
    'status' => 'closed',
    'close_reason' => 'agent',
    'last_message_at' => $day->copy()->setTime(15, 34),
    'last_message_preview' => '客服结束了会话',
    'last_sender_type' => 'system',
    'visitor_unread' => 0,
    'agent_unread' => 0,
    'rating' => 5,
    'rating_comment' => '回复很快，讲解清楚，点赞！',
    'rated_at' => $day->copy()->setTime(15, 35),
    'closed_at' => $day->copy()->setTime(15, 34),
    'create_time' => $day->copy()->setTime(15, 20),
    'update_time' => $day->copy()->setTime(15, 35),
], [
    ['sender_type' => 'visitor', 'content' => '怎么把客服加到我们网站？', 'at' => $day->copy()->setTime(15, 20), 'is_read' => 1],
    ['sender_type' => 'agent', 'sender_id' => $agentB, 'content' => '在页面底部引入一行 /kefu/widget.js 脚本即可，具体可参考使用指南。', 'at' => $day->copy()->setTime(15, 22), 'is_read' => 1],
    ['sender_type' => 'visitor', 'content' => '好的，已添加，能看到悬浮按钮了', 'at' => $day->copy()->setTime(15, 26), 'is_read' => 1],
    ['sender_type' => 'agent', 'sender_id' => $agentB, 'content' => '感谢您的咨询，祝您使用愉快！', 'at' => $day->copy()->setTime(15, 33), 'is_read' => 1],
    ['sender_type' => 'system', 'msg_type' => 'system', 'content' => '客服结束了会话', 'at' => $day->copy()->setTime(15, 34), 'is_read' => 1],
]);

// 3.5 已结束 + 3 星评价（昨天 16:40，客服=第 1 个坐席）
$day = $today->copy()->subDay();
$ids['closed_mid'] = $insertConversation([
    'conversation_no' => $nextNo($day),
    'channel' => 'widget',
    'visitor_token' => 'debugseed_wangtongxue',
    'user_id' => null,
    'visitor_name' => '王同学',
    'visitor_contact' => '13800000002',
    'source_url' => 'https://www.cmspro.cn/help',
    'agent_admin_id' => $agentA,
    'status' => 'closed',
    'close_reason' => 'agent',
    'last_message_at' => $day->copy()->setTime(16, 52),
    'last_message_preview' => '好的，谢谢',
    'last_sender_type' => 'visitor',
    'visitor_unread' => 0,
    'agent_unread' => 0,
    'rating' => 3,
    'rating_comment' => '等待时间有点长，不过问题解决了',
    'rated_at' => $day->copy()->setTime(16, 55),
    'closed_at' => $day->copy()->setTime(16, 52),
    'create_time' => $day->copy()->setTime(16, 40),
    'update_time' => $day->copy()->setTime(16, 55),
], [
    ['sender_type' => 'visitor', 'content' => '登录后台一直提示密码错误', 'at' => $day->copy()->setTime(16, 40), 'is_read' => 1],
    ['sender_type' => 'agent', 'sender_id' => $agentA, 'content' => '抱歉让您久等了，我这边已经帮您重置密码，请查收邮件。', 'at' => $day->copy()->setTime(16, 48), 'is_read' => 1],
    ['sender_type' => 'visitor', 'content' => '好的，谢谢', 'at' => $day->copy()->setTime(16, 52), 'is_read' => 1],
]);

// 3.6 已结束未评价（前天 09:30，访客主动结束，客服=第 2 个坐席）
$day = $today->copy()->subDays(2);
$ids['closed_unrated'] = $insertConversation([
    'conversation_no' => $nextNo($day),
    'channel' => 'widget',
    'visitor_token' => 'debugseed_zhaoxiansheng',
    'user_id' => null,
    'visitor_name' => '赵先生',
    'visitor_contact' => '',
    'source_url' => '',
    'agent_admin_id' => $agentB,
    'status' => 'closed',
    'close_reason' => 'visitor',
    'last_message_at' => $day->copy()->setTime(9, 38),
    'last_message_preview' => '访客结束了会话',
    'last_sender_type' => 'system',
    'visitor_unread' => 0,
    'agent_unread' => 0,
    'rating' => 0,
    'rating_comment' => '',
    'rated_at' => null,
    'closed_at' => $day->copy()->setTime(9, 38),
    'create_time' => $day->copy()->setTime(9, 30),
    'update_time' => $day->copy()->setTime(9, 38),
], [
    ['sender_type' => 'visitor', 'content' => '价格是多少？', 'at' => $day->copy()->setTime(9, 30), 'is_read' => 1],
    ['sender_type' => 'agent', 'sender_id' => $agentB, 'content' => '基础功能免费，增值模块按需购买。', 'at' => $day->copy()->setTime(9, 34), 'is_read' => 1],
    ['sender_type' => 'visitor', 'content' => '好的知道了', 'at' => $day->copy()->setTime(9, 37), 'is_read' => 1],
    ['sender_type' => 'system', 'msg_type' => 'system', 'content' => '访客结束了会话', 'at' => $day->copy()->setTime(9, 38), 'is_read' => 1],
]);

echo json_encode([
    'action' => 'seed',
    'removed_before_seed' => $removed,
    'agents' => count($agentAdminIds),
    'quick_replies_added' => count($quickReplies),
    'conversations' => count($ids),
    'conversation_ids' => $ids,
], JSON_UNESCAPED_UNICODE), PHP_EOL;