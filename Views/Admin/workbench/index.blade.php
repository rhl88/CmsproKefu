<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>客服工作台</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; }
        body { background: whitesmoke; overflow: hidden; font-size: 13px; color: #333; }
        .wb { display: flex; height: 100vh; gap: 10px; padding: 10px; box-sizing: border-box; }
        .wb-col-list { width: 300px; flex: none; background: #fff; border-radius: 10px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 1px 4px rgba(15, 23, 42, .06); }
        .wb-col-chat { flex: 1 1 auto; min-width: 0; background: #fff; border-radius: 10px; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 1px 4px rgba(15, 23, 42, .06); }
        .wb-col-side { width: 240px; flex: none; display: flex; flex-direction: column; gap: 10px; overflow: hidden; }

        /* 左列 */
        .wb-list-head { padding: 10px 12px 8px; border-bottom: 1px solid #e6e6e6; }
        .wb-stats { display: flex; gap: 6px; margin-bottom: 8px; }
        .wb-stat { flex: 1; background: whitesmoke; border-radius: 8px; padding: 6px 0; text-align: center; }
        .wb-stat .num { display: block; font-size: 17px; font-weight: 700; color: var(--global-primary-color); line-height: 1.2; }
        .wb-stat:nth-child(1) .num { color: #ffb800; }
        .wb-stat:nth-child(2) .num { color: var(--global-primary-color); }
        .wb-stat span:last-child { font-size: 11px; color: #5f5f5f; }
        .wb-tabs { display: flex; gap: 4px; margin-bottom: 8px; }
        .wb-tabs button { flex: 1; border: none; background: whitesmoke; color: #5f5f5f; border-radius: 6px; padding: 6px 0; font-size: 12.5px; cursor: pointer; }
        .wb-tabs button.on { background: var(--global-primary-color); color: #fff; }
        .wb-search { display: flex; gap: 6px; }
        .wb-search input { flex: 1; border: 1px solid #e6e6e6; border-radius: 6px; padding: 0 8px; height: 30px; font-size: 12.5px; outline: none; }
        .wb-search input:focus { border-color: var(--global-primary-color); }
        .wb-search button { border: none; background: var(--global-primary-color); color: #fff; border-radius: 6px; padding: 0 10px; height: 30px; cursor: pointer; font-size: 12.5px; }
        .wb-list { flex: 1; overflow-y: auto; padding: 6px; }
        .wb-item { padding: 9px 10px; border-radius: 8px; cursor: pointer; margin-bottom: 4px; border: 1px solid transparent; }
        .wb-item:hover { background: whitesmoke; }
        .wb-item.active { background: rgba(22, 183, 119, .1); border-color: #16b777; }
        .wb-item-top { display: flex; justify-content: space-between; align-items: center; gap: 6px; }
        .wb-item-name { font-weight: 600; font-size: 13px; color: #333; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .wb-item-time { font-size: 11px; color: #5f5f5f; flex: none; }
        .wb-item-mid { display: flex; align-items: center; gap: 6px; margin-top: 4px; }
        .wb-item-preview { font-size: 12px; color: #5f5f5f; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; flex: 1; }
        .wb-item-bottom { display: flex; justify-content: space-between; align-items: center; margin-top: 4px; font-size: 11px; color: #5f5f5f; }
        .wb-badge { display: inline-block; font-size: 11px; line-height: 1; padding: 3px 6px; border-radius: 4px; background: #e6e6e6; color: #5f5f5f; flex: none; }
        .wb-badge.s-waiting { background: rgba(255, 184, 0, .14); color: #ffb800; }
        .wb-badge.s-robot { background: rgba(22, 183, 119, .12); color: #16b777; }
        .wb-badge.s-serving { background: rgba(22, 183, 119, .12); color: #16b777; }
        .wb-badge.s-closed { background: #e6e6e6; color: #5f5f5f; }
        .wb-unread { display: inline-block; min-width: 16px; height: 16px; line-height: 16px; text-align: center; padding: 0 4px; background: #ff5722; color: #fff; border-radius: 8px; font-size: 11px; }
        .wb-wait-min { color: #ffb800; }

        /* 中列 */
        .wb-empty { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; color: #5f5f5f; gap: 8px; }
        .wb-empty-icon { font-size: 40px; }
        .wb-empty a { color: var(--global-primary-color); text-decoration: none; }
        .wb-chat { flex: 1; display: flex; flex-direction: column; min-height: 0; }
        .wb-chat-head { flex: none; display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 14px; border-bottom: 1px solid #e6e6e6; }
        .wb-chat-title { display: flex; align-items: center; gap: 8px; min-width: 0; }
        .wb-visitor { font-size: 15px; font-weight: 600; }
        .wb-chat-sub { font-size: 12px; color: #5f5f5f; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .wb-chat-actions { display: flex; gap: 6px; flex: none; }
        .wb-btn { border: 1px solid #e6e6e6; background: #fff; color: #333; border-radius: 6px; padding: 0 12px; height: 30px; line-height: 28px; font-size: 12.5px; cursor: pointer; }
        .wb-btn:hover { border-color: var(--global-primary-color); color: var(--global-primary-color); }
        .wb-btn.ok { background: var(--global-primary-color); border-color: var(--global-primary-color); color: #fff; }
        .wb-btn.ok:hover { background: var(--global-primary-color); color: #fff; }
        .wb-btn.danger { color: #ff5722; border-color: #ff5722; }
        .wb-btn.danger:hover { background: #ff5722; border-color: #ff5722; color: #fff; }
        .wb-btn:disabled { opacity: .5; cursor: not-allowed; }
        .wb-msgs { flex: 1; overflow-y: auto; padding: 14px; background: whitesmoke; display: flex; flex-direction: column; gap: 12px; }
        .wb-msg-row { display: flex; gap: 8px; max-width: 78%; }
        .wb-msg-row.mine, .wb-msg-row.visitor { align-self: flex-end; flex-direction: row-reverse; }
        .wb-msg-row.staff { align-self: flex-start; }
        .wb-msg-row.sys { align-self: center; max-width: 90%; }
        .wb-msg-av { width: 30px; height: 30px; border-radius: 50%; flex: none; display: flex; align-items: center; justify-content: center; font-size: 12px; color: #fff; background: #5f5f5f; }
        .wb-msg-av.visitor { background: #ffb800; }
        .wb-msg-av.agent { background: var(--global-primary-color); }
        .wb-msg-av.robot { background: #16b777; }
        .wb-msg-body { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
        .wb-msg-row.mine .wb-msg-body, .wb-msg-row.visitor .wb-msg-body { align-items: flex-end; }
        .wb-msg-who { font-size: 11px; color: #5f5f5f; }
        .wb-msg-bubble { padding: 8px 12px; border-radius: 10px; background: #fff; border: 1px solid #e6e6e6; line-height: 1.6; font-size: 13.5px; white-space: pre-wrap; word-break: break-word; border-top-left-radius: 3px; }
        .wb-msg-row.mine .wb-msg-bubble, .wb-msg-row.visitor .wb-msg-bubble { background: var(--global-primary-color); border-color: var(--global-primary-color); color: #fff; border-top-left-radius: 10px; border-top-right-radius: 3px; }
        .wb-msg-row.visitor .wb-msg-bubble { background: #5f5f5f; border-color: #5f5f5f; }
        .wb-msg-sys { font-size: 12px; color: #5f5f5f; background: rgba(148, 163, 184, .15); border-radius: 999px; padding: 3px 12px; }
        .wb-msg-src { font-size: 12px; color: #5f5f5f; background: whitesmoke; border: 1px dashed #e6e6e6; border-radius: 8px; padding: 5px 9px; margin-top: 2px; }
        .wb-msg-src div { margin-top: 2px; }
        .wb-input-area { flex: none; border-top: 1px solid #e6e6e6; padding: 10px 12px; background: #fff; }
        .wb-input-tip { font-size: 12px; color: #ffb800; background: rgba(255, 184, 0, .12); border: 1px solid #ffb800; border-radius: 6px; padding: 5px 9px; margin-bottom: 8px; display: none; }
        .wb-input-area textarea { width: 100%; height: 76px; border: 1px solid #e6e6e6; border-radius: 8px; padding: 8px 10px; resize: none; outline: none; font-size: 13.5px; line-height: 1.6; font-family: inherit; box-sizing: border-box; }
        .wb-input-area textarea:focus { border-color: var(--global-primary-color); }
        .wb-input-area textarea:disabled { background: whitesmoke; }
        .wb-input-bar { display: flex; justify-content: space-between; align-items: center; margin-top: 8px; }
        .wb-input-count { font-size: 12px; color: #5f5f5f; }

        /* 右列 */
        .wb-side-card { background: #fff; border-radius: 10px; padding: 10px 12px; box-shadow: 0 1px 4px rgba(15, 23, 42, .06); }
        .wb-side-card.wb-quick-card { flex: 1; min-height: 0; display: flex; flex-direction: column; }
        .wb-side-title { font-size: 13px; font-weight: 600; margin-bottom: 8px; color: #333; }
        .wb-status-btns { display: flex; gap: 6px; }
        .wb-status-btns button { flex: 1; border: 1px solid #e6e6e6; background: #fff; border-radius: 6px; height: 28px; font-size: 12px; cursor: pointer; color: #5f5f5f; }
        .wb-status-btns button.on { background: var(--global-primary-color); border-color: var(--global-primary-color); color: #fff; }
        .wb-status-tip { margin-top: 8px; font-size: 12px; color: #5f5f5f; }
        .wb-status-tip a { color: var(--global-primary-color); }
        .wb-quick { flex: 1; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; }
        .wb-quick-item { text-align: left; border: 1px solid #e6e6e6; background: whitesmoke; border-radius: 8px; padding: 6px 8px; cursor: pointer; font-size: 12.5px; }
        .wb-quick-item:hover { border-color: var(--global-primary-color); background: rgba(22, 183, 119, .06); }
        .wb-quick-item .q-title { font-weight: 600; color: #333; }
        .wb-quick-item .q-content { color: #5f5f5f; margin-top: 2px; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .wb-agents { display: flex; flex-direction: column; gap: 6px; max-height: 220px; overflow-y: auto; }
        .wb-agent-row { display: flex; align-items: center; justify-content: space-between; font-size: 12.5px; }
        .wb-agent-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 5px; background: #e6e6e6; }
        .wb-agent-dot.online { background: #16b777; }
        .wb-agent-dot.busy { background: #ffb800; }
        .wb-agent-dot.offline { background: #e6e6e6; }
        .wb-agent-meta { color: #5f5f5f; font-size: 11.5px; }
        .wb-agents-empty, .wb-quick-empty { color: #5f5f5f; font-size: 12px; padding: 4px 0; }
        .wb-side-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
        .wb-side-head .wb-side-title { margin-bottom: 0; }
        .wb-side-link { font-size: 12px; color: #1e9fff; cursor: pointer; text-decoration: none; }
        .wb-side-link:hover { text-decoration: underline; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: .01ms !important; animation-duration: .01ms !important; }
        }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="wb">
    {{-- 左列：会话列表 --}}
    <aside class="wb-col-list">
        <div class="wb-list-head">
            <div class="wb-stats">
                <div class="wb-stat"><span class="num" id="stWaiting">0</span><span>等待</span></div>
                <div class="wb-stat"><span class="num" id="stServing">0</span><span>接待中</span></div>
                <div class="wb-stat"><span class="num" id="stOnline">0</span><span>在线坐席</span></div>
            </div>
            <div class="wb-tabs" id="wbTabs">
                <button type="button" data-scope="active" class="on">进行中</button>
                <button type="button" data-scope="waiting">等待</button>
                <button type="button" data-scope="mine">我的</button>
                <button type="button" data-scope="closed">已结束</button>
            </div>
            <div class="wb-search">
                <input type="text" id="wbKeyword" placeholder="搜索访客 / 会话编号" autocomplete="off">
                <button type="button" id="wbSearchBtn">查询</button>
            </div>
        </div>
        <div class="wb-list" id="wbList"></div>
    </aside>

    {{-- 中列：聊天区 --}}
    <section class="wb-col-chat">
        <div class="wb-empty" id="wbEmpty">
            <div class="wb-empty-icon"><i class="fa fa-comments-o"></i></div>
            <div>请从左侧选择一个会话</div>
            <div class="wb-empty-tip">未加入坐席？<a href="javascript:;" class="js-agents-popup" data-permission="cmspro.kefu.agent">前往「客服坐席」添加自己</a></div>
        </div>
        <div class="wb-chat" id="wbChat" style="display:none;">
            <div class="wb-chat-head">
                <div class="wb-chat-title">
                    <span class="wb-visitor" id="wbVisitor">访客</span>
                    <span class="wb-badge" id="wbChatStatus"></span>
                    <span class="wb-chat-sub" id="wbChatSub"></span>
                </div>
                <div class="wb-chat-actions" id="wbChatActions">
                    <button type="button" class="wb-btn ok" id="wbClaimBtn" data-permission="cmspro.kefu.workbench">接入会话</button>
                    <button type="button" class="wb-btn" id="wbTransferBtn" data-permission="cmspro.kefu.workbench">转接</button>
                    <button type="button" class="wb-btn danger" id="wbCloseBtn" data-permission="cmspro.kefu.workbench">结束会话</button>
                </div>
            </div>
            <div class="wb-msgs" id="wbMsgs"></div>
            <div class="wb-input-area">
                <div class="wb-input-tip" id="wbInputTip"></div>
                <textarea id="wbInput" placeholder="输入回复内容，Enter 发送，Shift+Enter 换行" maxlength="1000"></textarea>
                <div class="wb-input-bar">
                    <span class="wb-input-count" id="wbInputCount">0 / 1000</span>
                    <button type="button" class="wb-btn ok" id="wbSendBtn" data-permission="cmspro.kefu.workbench">发送</button>
                </div>
            </div>
        </div>
    </section>

    {{-- 右列：状态 / 快捷回复 / 坐席 --}}
    <aside class="wb-col-side">
        <div class="wb-side-card">
            <div class="wb-side-title">我的坐席状态</div>
            <div id="wbAgentBox"></div>
        </div>
        <div class="wb-side-card wb-quick-card">
            <div class="wb-side-title">快捷回复</div>
            <div class="wb-quick" id="wbQuick"></div>
        </div>
        <div class="wb-side-card">
            <div class="wb-side-head">
                <div class="wb-side-title">坐席列表</div>
                <a href="javascript:;" class="wb-side-link js-agents-popup" data-permission="cmspro.kefu.agent">添加坐席</a>
            </div>
            <div class="wb-agents" id="wbAgents"></div>
        </div>
    </aside>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['layer', 'jquery'], function () {
    var layer = layui.layer, $ = layui.jquery;

    var API = '/admin/cmspro/kefu/api';
    var ME = { id: {{ (int) $adminId }}, name: @json((string) $adminName) };
    var CSRF = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': CSRF },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    top.location.href = '/admin/login';
                });
            }
        }
    });

    var WB = {
        scope: 'active',
        keyword: '',
        list: [],
        listJson: '',
        current: null,
        messages: [],
        seen: {},
        lastId: 0,
        myAgent: null,
        agents: [],
        quickReplies: [],
        pollInterval: 8,
        pollTimer: null,
        refreshTimer: null,
        es: null,
        sseAvailable: false,
        pollBusy: false,
        heartbeatTimer: null,
        maxLength: 1000,
        sending: false
    };

    var elList = $('#wbList');
    var elMsgs = $('#wbMsgs');
    var elInput = $('#wbInput');

    // ── 基础工具 ──────────────────────────────────────────
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function ajaxErrorText(xhr, fallback) {
        var body = xhr && xhr.responseJSON;
        if (body) {
            if (body.message) { return body.message; }
            if (body.errors) {
                var first = Object.values(body.errors)[0];
                if (first && first.length) { return first[0]; }
            }
        }
        return fallback;
    }
    function buildQuery(params) {
        var parts = [];
        Object.keys(params || {}).forEach(function (k) {
            if (params[k] !== '' && params[k] !== null && params[k] !== undefined) {
                parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(params[k]));
            }
        });
        return parts.length ? '?' + parts.join('&') : '';
    }
    function request(method, path, data, params) {
        return new Promise(function (resolve, reject) {
            var opt = {
                url: API + path + buildQuery(params),
                type: method,
                success: function (res) { resolve(res); },
                error: function (xhr) {
                    if (xhr.status === 401) { reject({ message: '登录已过期' }); return; }
                    reject({ message: ajaxErrorText(xhr, '请求失败'), xhr: xhr });
                }
            };
            if (method !== 'GET') {
                opt.contentType = 'application/json';
                opt.data = JSON.stringify(data || {});
            }
            $.ajax(opt);
        });
    }
    function get(path, params) { return request('GET', path, null, params); }
    function post(path, data) { return request('POST', path, data || {}); }
    function shortTime(str) {
        if (!str) { return ''; }
        var m = /^\d{4}-(\d{2})-(\d{2})\s+(\d{2}):(\d{2})/.exec(str);
        if (!m) { return str; }
        var today = new Date();
        var isToday = (m[1] === ('0' + (today.getMonth() + 1)).slice(-2) && m[2] === ('0' + today.getDate()).slice(-2));
        return isToday ? m[3] + ':' + m[4] : m[1] + '-' + m[2] + ' ' + m[3] + ':' + m[4];
    }
    function scrollBottom(force) {
        var el = elMsgs[0];
        if (!el) { return; }
        if (force || el.scrollHeight - el.scrollTop - el.clientHeight < 160) {
            el.scrollTop = el.scrollHeight;
        }
    }
    function formatDuration(sec) {
        sec = Math.max(0, parseInt(sec || 0, 10));
        if (sec < 60) { return sec + ' 秒'; }
        if (sec < 3600) { return Math.floor(sec / 60) + ' 分钟'; }
        return Math.floor(sec / 3600) + ' 小时 ' + Math.floor((sec % 3600) / 60) + ' 分';
    }

    // ── 概览 ──────────────────────────────────────────────
    function loadOverview() {
        return get('/workbench/overview').then(function (res) {
            if (res.code !== 0) { return; }
            var d = res.data || {};
            applyStats(d.stats);
            var prevInterval = WB.pollInterval;
            WB.pollInterval = Math.max(3, parseInt(d.poll_interval || 8, 10));
            if (prevInterval !== WB.pollInterval) { startPolling(); }
            WB.sseAvailable = !!(d.sse && d.sse.available);
            var prevAgentStatus = WB.myAgent ? WB.myAgent.status : null;
            WB.myAgent = d.my_agent || null;
            renderAgentBox();
            if (!prevAgentStatus && WB.myAgent) { connectSse(); }
        }).catch(function () {});
    }
    function applyStats(stats) {
        if (!stats) { return; }
        $('#stWaiting').text(String(stats.waiting || 0));
        $('#stServing').text(String(stats.serving || 0));
        $('#stOnline').text(String(stats.agents_online || 0));
    }

    // ── 会话列表 ──────────────────────────────────────────
    function loadList(silent) {
        return get('/workbench/conversations', { scope: WB.scope, keyword: WB.keyword }).then(function (res) {
            if (res.code !== 0) {
                if (!silent) { layer.msg(res.message || '加载会话失败', { icon: 2 }); }
                return;
            }
            var d = res.data || {};
            WB.list = d.items || [];
            WB.kind = d.items || [];
            applyStats(d.stats);
            var json = JSON.stringify(WB.list);
            if (json !== WB.listJson) {
                WB.listJson = json;
                renderList();
            }
        }).catch(function (e) {
            if (!silent && e && e.message !== '登录已过期') { layer.msg(e.message || '加载会话失败', { icon: 2 }); }
        });
    }
    function renderList() {
        if (!WB.list.length) {
            elList.html('<div style="padding:30px 10px;text-align:center;color:#5f5f5f;font-size:12.5px;">暂无会话</div>');
            return;
        }
        var html = '';
        WB.list.forEach(function (c) {
            var active = WB.current && WB.current.id === c.id ? ' active' : '';
            var badgeCls = 's-' + c.status;
            var sub = '';
            if (c.status === 'waiting') {
                sub = '<span class="wb-wait-min">已等 ' + (c.wait_minutes || 0) + ' 分钟</span>';
            } else if (c.agent_name) {
                sub = esc(c.agent_name);
            } else {
                sub = '#' + esc(c.conversation_no);
            }
            var unread = c.agent_unread > 0 ? '<span class="wb-unread">' + c.agent_unread + '</span>' : '';
            html += '<div class="wb-item' + active + '" data-id="' + c.id + '">'
                + '<div class="wb-item-top">'
                + '<span class="wb-item-name">' + esc(c.visitor_name) + '</span>'
                + '<span class="wb-item-time">' + esc(shortTime(c.last_message_at || c.create_time)) + '</span>'
                + '</div>'
                + '<div class="wb-item-mid">'
                + '<span class="wb-badge ' + badgeCls + '">' + esc(c.status_label) + '</span>'
                + '<span class="wb-item-preview">' + esc(c.last_message_preview || '（暂无消息）') + '</span>'
                + '</div>'
                + '<div class="wb-item-bottom"><span>' + sub + '</span>' + unread + '</div>'
                + '</div>';
        });
        elList.html(html);
    }
    elList.on('click', '.wb-item', function () {
        var id = parseInt($(this).attr('data-id'), 10);
        if (WB.current && WB.current.id === id) { return; }
        var item = null;
        WB.list.forEach(function (c) { if (c.id === id) { item = c; } });
        if (item) { openConversation(item); }
    });

    function findListItem(id) {
        for (var i = 0; i < WB.list.length; i++) {
            if (WB.list[i].id === id) { return WB.list[i]; }
        }
        return null;
    }

    // ── 打开会话 ──────────────────────────────────────────
    function openConversation(item) {
        WB.current = item;
        WB.messages = [];
        WB.seen = {};
        WB.lastId = 0;
        $('#wbEmpty').hide();
        $('#wbChat').show();
        renderList();
        renderChatHeader();
        elMsgs.html('<div style="text-align:center;color:#5f5f5f;padding:20px;">加载中…</div>');
        get('/workbench/conversations/' + item.id + '/messages', { after_id: 0 }).then(function (res) {
            if (res.code !== 0) {
                layer.msg(res.message || '加载消息失败', { icon: 2 });
                return;
            }
            var d = res.data || {};
            WB.current = d.conversation || WB.current;
            WB.messages = [];
            WB.seen = {};
            WB.lastId = 0;
            elMsgs.html('');
            (d.messages || []).forEach(function (m) { pushMessage(m, false); });
            renderChatHeader();
            scrollBottom(true);
        }).catch(function (e) {
            if (e && e.message !== '登录已过期') { layer.msg(e.message || '加载消息失败', { icon: 2 }); }
        });
    }

    function renderChatHeader() {
        var c = WB.current;
        if (!c) { return; }
        $('#wbVisitor').text(c.visitor_name || '访客');
        var badge = $('#wbChatStatus');
        badge.attr('class', 'wb-badge s-' + c.status).text(c.status_label || '');
        var subParts = ['#' + c.conversation_no, '渠道：' + (c.channel === 'widget' ? '悬浮挂件' : '网页')];
        if (c.source_url) { subParts.push('来源：' + c.source_url); }
        if (c.agent_name) { subParts.push('客服：' + c.agent_name); }
        $('#wbChatSub').text(subParts.join(' · ')).attr('title', c.source_url || '');

        var isMine = c.status === 'serving' && c.agent_admin_id === ME.id;
        var isClosed = c.status === 'closed';
        var canClaim = (c.status === 'robot' || c.status === 'waiting') && c.agent_admin_id === null;

        $('#wbClaimBtn').toggle(canClaim).prop('disabled', false);
        $('#wbTransferBtn').toggle(isMine);
        $('#wbCloseBtn').toggle(!isClosed && (isMine || c.agent_admin_id === null));

        var tip = $('#wbInputTip');
        var input = elInput;
        if (isClosed) {
            tip.text('会话已结束，仅可查看记录').show();
            input.prop('disabled', true);
            $('#wbSendBtn').prop('disabled', true);
        } else if (isMine) {
            tip.hide();
            input.prop('disabled', false);
            $('#wbSendBtn').prop('disabled', false);
        } else if (c.status === 'serving') {
            tip.text('该会话由「' + (c.agent_name || '其他客服') + '」接待中，您仅可查看').show();
            input.prop('disabled', true);
            $('#wbSendBtn').prop('disabled', true);
        } else {
            tip.text(c.status === 'waiting' ? '访客正在排队，点击右上角「接入会话」后即可回复' : '机器人接待中，点击「接入会话」后即可回复').show();
            input.prop('disabled', true);
            $('#wbSendBtn').prop('disabled', true);
        }
    }

    // ── 消息渲染 ──────────────────────────────────────────
    function buildMsgNode(m, isMineConv) {
        if (m.sender_type === 'system') {
            return '<div class="wb-msg-row sys"><div class="wb-msg-sys">' + esc(m.content) + '</div></div>';
        }
        var isVisitor = m.sender_type === 'visitor';
        var isRobot = m.sender_type === 'robot';
        var isMe = m.sender_type === 'agent' && isMineConv;
        var cls = isVisitor ? 'visitor' : (isMe ? 'mine' : 'staff');
        var av = isVisitor ? '访' : (isRobot ? 'AI' : (isMe ? '我' : '客'));
        var avCls = isVisitor ? 'visitor' : (isRobot ? 'robot' : 'agent');
        var who = isVisitor ? '访客' : (isRobot ? '智能助手' : (isMe ? '我' : '客服'));
        var time = shortTime(m.create_time);
        var html = '<div class="wb-msg-row ' + cls + '">'
            + '<div class="wb-msg-av ' + avCls + '">' + av + '</div>'
            + '<div class="wb-msg-body">'
            + '<div class="wb-msg-who">' + esc(who) + (time ? ' · ' + esc(time) : '') + '</div>'
            + '<div class="wb-msg-bubble">' + esc(m.content) + '</div>';
        if (isRobot && m.meta && m.meta.sources && m.meta.sources.length) {
            var srcHtml = '<div class="wb-msg-src">参考知识：';
            m.meta.sources.forEach(function (s) {
                var t = (typeof s === 'string') ? s : (s && s.title ? s.title : '');
                srcHtml += '<div>· ' + esc(t) + '</div>';
            });
            srcHtml += '</div>';
            html += srcHtml;
        }
        html += '</div></div>';
        return html;
    }
    function pushMessage(m, scroll, force) {
        var key = m.id ? String(m.id) : ('t' + (m._tempId || Math.random()));
        if (WB.seen[key]) { return false; }
        WB.seen[key] = true;
        WB.messages.push(m);
        if (m.id && m.id > WB.lastId) { WB.lastId = m.id; }
        var isMineConv = WB.current && WB.current.status === 'serving' && WB.current.agent_admin_id === ME.id;
        elMsgs.append(buildMsgNode(m, isMineConv));
        if (scroll) { scrollBottom(scroll === true); }
        return true;
    }
    function renderAllMessages() {
        elMsgs.html('');
        var isMineConv = WB.current && WB.current.status === 'serving' && WB.current.agent_admin_id === ME.id;
        var html = '';
        WB.messages.forEach(function (m) { html += buildMsgNode(m, isMineConv); });
        elMsgs.html(html);
        scrollBottom(true);
    }

    function refreshCurrent(force) {
        if (!WB.current) { return Promise.resolve(); }
        var cid = WB.current.id;
        return get('/workbench/conversations/' + cid + '/messages', { after_id: WB.lastId }).then(function (res) {
            if (res.code !== 0 || !WB.current || WB.current.id !== cid) { return; }
            var d = res.data || {};
            var prevStatus = WB.current.status;
            var prevMine = (prevStatus === 'serving' && WB.current.agent_admin_id === ME.id);
            WB.current = d.conversation || WB.current;
            var gotNew = false;
            var fromOther = false;
            (d.messages || []).forEach(function (m) {
                if (pushMessage(m, false)) {
                    gotNew = true;
                    if (m.sender_type !== 'agent') { fromOther = true; }
                }
            });
            var nowMine = (WB.current.status === 'serving' && WB.current.agent_admin_id === ME.id);
            if (gotNew) { scrollBottom(fromOther || force); }
            if (prevMine !== nowMine || prevStatus !== WB.current.status) {
                renderAllMessages();
                renderChatHeader();
            }
        }).catch(function () {});
    }

    // ── 操作 ──────────────────────────────────────────────
    function claim() {
        if (!WB.current) { return; }
        $('#wbClaimBtn').prop('disabled', true);
        post('/workbench/conversations/' + WB.current.id + '/claim').then(function (res) {
            $('#wbClaimBtn').prop('disabled', false);
            if (res.code !== 0) { layer.msg(res.message || '接入失败', { icon: 2 }); return; }
            WB.current = (res.data && res.data.conversation) || WB.current;
            renderChatHeader();
            layer.msg(res.message || '已接入会话', { icon: 1, time: 1000 });
            elInput.focus();
            refreshAll();
        }).catch(function (e) {
            $('#wbClaimBtn').prop('disabled', false);
            if (e && e.message !== '登录已过期') { layer.msg(e.message || '接入失败', { icon: 2 }); }
        });
    }
    function closeConversation() {
        if (!WB.current) { return; }
        layer.confirm('确定结束与「' + esc(WB.current.visitor_name) + '」的会话吗？', { icon: 3, title: '结束会话' }, function (idx) {
            layer.close(idx);
            post('/workbench/conversations/' + WB.current.id + '/close').then(function (res) {
                if (res.code !== 0) { layer.msg(res.message || '操作失败', { icon: 2 }); return; }
                WB.current = (res.data && res.data.conversation) || WB.current;
                renderChatHeader();
                layer.msg(res.message || '会话已结束', { icon: 1, time: 1000 });
                refreshAll();
            }).catch(function (e) {
                if (e && e.message !== '登录已过期') { layer.msg(e.message || '操作失败', { icon: 2 }); }
            });
        });
    }
    function openTransfer() {
        if (!WB.current) { return; }
        var candidates = WB.agents.filter(function (a) {
            return a.admin_id !== ME.id && a.status !== 'offline';
        });
        if (!candidates.length) {
            layer.msg('当前没有其他在线坐席可转接', { icon: 3 });
            return;
        }
        var html = '<div style="padding:14px 16px;max-height:340px;overflow-y:auto;">';
        candidates.forEach(function (a) {
            html += '<div class="transfer-row" data-id="' + a.admin_id + '" style="display:flex;justify-content:space-between;align-items:center;padding:8px 10px;border:1px solid #e6e6e6;border-radius:8px;margin-bottom:6px;cursor:pointer;">'
                + '<span>' + esc(a.nickname || a.admin_name) + ' <span style="color:#5f5f5f;font-size:12px;">' + esc(a.admin_name) + '</span></span>'
                + '<span style="font-size:12px;color:#5f5f5f;">' + esc(a.status_label) + ' · 接待中 ' + a.serving_count + '/' + a.max_sessions + '</span>'
                + '</div>';
        });
        html += '</div>';
        var idx = layer.open({
            type: 1, title: '转接给其他客服', area: ['420px', 'auto'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: html,
            success: function (layero) {
                layero.find('.transfer-row').on('click', function () {
                    var toId = parseInt($(this).attr('data-id'), 10);
                    layer.close(idx);
                    doTransfer(toId);
                });
            }
        });
    }
    function doTransfer(toId) {
        post('/workbench/conversations/' + WB.current.id + '/transfer', { to_admin_id: toId }).then(function (res) {
            if (res.code !== 0) { layer.msg(res.message || '转接失败', { icon: 2 }); return; }
            layer.msg(res.message || '已转接', { icon: 1, time: 1200 });
            WB.current = (res.data && res.data.conversation) || WB.current;
            renderChatHeader();
            refreshAll();
        }).catch(function (e) {
            if (e && e.message !== '登录已过期') { layer.msg(e.message || '转接失败', { icon: 2 }); }
        });
    }
    function sendMessage() {
        if (!WB.current || WB.sending) { return; }
        var text = elInput.val().trim();
        if (!text) { return; }
        if (text.length > WB.maxLength) { layer.msg('回复内容不能超过 ' + WB.maxLength + ' 个字符', { icon: 2 }); return; }
        WB.sending = true;
        $('#wbSendBtn').prop('disabled', true);
        post('/workbench/conversations/' + WB.current.id + '/send', { content: text }).then(function (res) {
            WB.sending = false;
            $('#wbSendBtn').prop('disabled', false);
            if (res.code !== 0) {
                layer.msg(res.message || '发送失败', { icon: 2 });
                if (res.code === 41001 || res.code === 41002 || res.code === 40303) { refreshAll(); }
                return;
            }
            elInput.val('');
            updateInputCount();
            var d = res.data || {};
            if (d.message) { pushMessage(d.message, true, true); }
            if (d.conversation) {
                WB.current = Object.assign({}, WB.current, d.conversation);
                renderChatHeader();
            }
            elInput.focus();
            refreshAll();
        }).catch(function (e) {
            WB.sending = false;
            $('#wbSendBtn').prop('disabled', false);
            if (e && e.message !== '登录已过期') { layer.msg(e.message || '发送失败', { icon: 2 }); }
        });
    }
    function updateInputCount() {
        var len = (elInput.val() || '').length;
        $('#wbInputCount').text(len + ' / ' + WB.maxLength);
    }

    // ── 坐席状态 / 坐席列表 / 快捷回复 ─────────────────────
    function renderAgentBox() {
        var box = $('#wbAgentBox');
        if (!WB.myAgent) {
            box.html('<div class="wb-status-tip" style="margin-top:0;">您还不是客服坐席，无法接入会话。<br><a href="javascript:;" class="js-agents-popup">前往坐席管理添加自己</a></div>');
            return;
        }
        var st = WB.myAgent.status;
        var html = '<div class="wb-status-btns">'
            + '<button type="button" data-st="online" class="' + (st === 'online' ? 'on' : '') + '">在线</button>'
            + '<button type="button" data-st="busy" class="' + (st === 'busy' ? 'on' : '') + '">忙碌</button>'
            + '<button type="button" data-st="offline" class="' + (st === 'offline' ? 'on' : '') + '">离线</button>'
            + '</div>'
            + '<div class="wb-status-tip">接待中 ' + WB.myAgent.serving_count + ' / ' + WB.myAgent.max_sessions + ' · 累计 ' + WB.myAgent.total_sessions + ' 次</div>';
        box.html(html);
    }
    $('#wbAgentBox').on('click', 'button[data-st]', function () {
        var st = $(this).attr('data-st');
        if (!WB.myAgent || WB.myAgent.status === st) { return; }
        post('/workbench/status', { status: st }).then(function (res) {
            if (res.code !== 0) { layer.msg(res.message || '切换失败', { icon: 2 }); return; }
            if (res.data && res.data.my_agent) { WB.myAgent = res.data.my_agent; }
            renderAgentBox();
            layer.msg(res.message || '状态已切换', { icon: 1, time: 1000 });
            refreshAll();
        }).catch(function (e) {
            if (e && e.message !== '登录已过期') { layer.msg(e.message || '切换失败', { icon: 2 }); }
        });
    });

    function loadAgents() {
        return get('/workbench/agents').then(function (res) {
            if (res.code !== 0) { return; }
            WB.agents = (res.data && res.data.agents) || [];
            renderAgents();
        }).catch(function () {});
    }
    function renderAgents() {
        if (!WB.agents.length) {
            $('#wbAgents').html('<div class="wb-agents-empty">暂无坐席</div>');
            return;
        }
        var html = '';
        WB.agents.forEach(function (a) {
            var name = a.nickname || a.admin_name || ('管理员#' + a.admin_id);
            html += '<div class="wb-agent-row">'
                + '<span><span class="wb-agent-dot ' + esc(a.status) + '"></span>' + esc(name) + (a.admin_id === ME.id ? '（我）' : '') + '</span>'
                + '<span class="wb-agent-meta">' + esc(a.status_label) + ' · ' + a.serving_count + '/' + a.max_sessions + '</span>'
                + '</div>';
        });
        $('#wbAgents').html(html);
    }

    // ── 添加坐席：iframe 弹出层（98% 宽高）────────────────────
    function openAgentsLayer() {
        layer.open({
            type: 2,
            title: '客服坐席',
            area: ['98%', '98%'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            maxmin: false,
            content: '/admin/cmspro/kefu/agents',
            end: function () {
                // 关闭后刷新概览与坐席列表：可能刚把自己添加为坐席
                loadOverview();
                loadAgents();
            }
        });
    }
    $(document).on('click', '.js-agents-popup', function (e) {
        e.preventDefault();
        openAgentsLayer();
    });

    function loadQuickReplies() {
        return get('/workbench/quick-replies').then(function (res) {
            if (res.code !== 0) { return; }
            WB.quickReplies = (res.data && res.data.items) || [];
            renderQuickReplies();
        }).catch(function () {});
    }
    function renderQuickReplies() {
        if (!WB.quickReplies.length) {
            $('#wbQuick').html('<div class="wb-quick-empty">暂无快捷回复</div>');
            return;
        }
        var html = '';
        WB.quickReplies.forEach(function (q, i) {
            html += '<button type="button" class="wb-quick-item" data-i="' + i + '">'
                + '<div class="q-title">' + esc(q.title) + (q.group_name ? ' <span style="font-weight:400;color:#5f5f5f;font-size:11.5px;">[' + esc(q.group_name) + ']</span>' : '') + '</div>'
                + '<div class="q-content">' + esc(q.content) + '</div>'
                + '</button>';
        });
        $('#wbQuick').html(html);
    }
    $('#wbQuick').on('click', '.wb-quick-item', function () {
        var i = parseInt($(this).attr('data-i'), 10);
        var q = WB.quickReplies[i];
        if (!q || elInput.prop('disabled')) { return; }
        var cur = elInput.val();
        elInput.val(cur ? cur + q.content : q.content);
        updateInputCount();
        elInput.focus();
    });

    // ── SSE + 轮询 ────────────────────────────────────────
    function closeSse() {
        if (WB.es) { try { WB.es.close(); } catch (e) {} WB.es = null; }
    }
    function connectSse() {
        closeSse();
        if (!WB.sseAvailable || typeof EventSource === 'undefined') { return; }
        get('/workbench/sse-ticket').then(function (res) {
            if (res.code !== 0 || !res.data || !res.data.available || !res.data.ticket) { return; }
            var url = res.data.path + '?ticket=' + encodeURIComponent(res.data.ticket);
            var es = new EventSource(url);
            WB.es = es;
            es.addEventListener('update', function () {
                clearTimeout(WB.refreshTimer);
                WB.refreshTimer = setTimeout(function () { refreshAll(true); }, 400);
            });
            es.onerror = function () {
                if (es.readyState === 2) {
                    closeSse();
                    setTimeout(connectSse, 8000);
                }
            };
        }).catch(function () {});
    }
    function startPolling() {
        if (WB.pollTimer) { clearInterval(WB.pollTimer); }
        WB.pollTimer = setInterval(function () {
            if (document.visibilityState === 'hidden') { return; }
            refreshAll(true);
        }, Math.max(3000, WB.pollInterval * 1000));
    }
    function refreshAll(silent) {
        if (WB.pollBusy) { return; }
        WB.pollBusy = true;
        var jobs = [loadList(true), loadAgents()];
        if (WB.current) { jobs.push(refreshCurrent(false)); }
        Promise.all(jobs).then(function () {
            WB.pollBusy = false;
            renderList();
        }).catch(function () { WB.pollBusy = false; });
    }

    // ── 初始化 ────────────────────────────────────────────
    $('#wbTabs').on('click', 'button', function () {
        var scope = $(this).attr('data-scope');
        if (scope === WB.scope) { return; }
        WB.scope = scope;
        $('#wbTabs button').removeClass('on');
        $(this).addClass('on');
        loadList();
    });
    $('#wbSearchBtn').on('click', function () { WB.keyword = $('#wbKeyword').val().trim(); loadList(); });
    $('#wbKeyword').on('keydown', function (e) {
        if (e.key === 'Enter') { WB.keyword = $(this).val().trim(); loadList(); }
    });
    $('#wbClaimBtn').on('click', claim);
    $('#wbCloseBtn').on('click', closeConversation);
    $('#wbTransferBtn').on('click', openTransfer);
    $('#wbSendBtn').on('click', sendMessage);
    elInput.on('input', updateInputCount);
    elInput.on('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
            e.preventDefault();
            sendMessage();
        }
    });
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') { refreshAll(true); }
    });

    function hidePermButtons() {
        $('[data-permission]').each(function () {
            if (!window.hasPermission($(this).attr('data-permission'))) { $(this).hide(); }
        });
    }

    updateInputCount();
    hidePermButtons();
    loadOverview().then(function () {
        loadList();
        loadAgents();
        loadQuickReplies();
        startPolling();
        if (WB.sseAvailable) { connectSse(); }
        WB.heartbeatTimer = setInterval(function () {
            if (document.visibilityState === 'hidden') { return; }
            post('/workbench/heartbeat').then(function (res) {
                if (res.code === 0 && res.data) {
                    applyStats(res.data.stats);
                    if (res.data.my_agent) { WB.myAgent = res.data.my_agent; renderAgentBox(); }
                }
            }).catch(function () {});
        }, 60000);
    });
});
</script>
</body>
</html>