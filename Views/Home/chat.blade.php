<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    <style>
        :root {
            --kefu-primary: {{ $color }};
            --kefu-bg: #f4f6fb;
            --kefu-text: #1f2937;
            --kefu-muted: #8b95a5;
            --kefu-border: #e5e9f0;
        }
        * { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
            color: var(--kefu-text);
            background: var(--kefu-bg);
            -webkit-font-smoothing: antialiased;
        }
        .kefu-page {
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 12px;
            background: linear-gradient(160deg, #eef3ff 0%, #f7f9fc 55%, #eef7f3 100%);
        }
        .kefu-app {
            width: 100%;
            max-width: 460px;
            height: 100%;
            max-height: 760px;
            min-height: 420px;
            background: #fff;
            border-radius: 18px;
            box-shadow: 0 18px 50px rgba(31, 41, 55, .14);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            position: relative;
        }
        body.is-embed { background: #fff; }
        body.is-embed .kefu-page { padding: 0; background: #fff; }
        body.is-embed .kefu-app { max-width: none; max-height: none; border-radius: 0; box-shadow: none; }

        /* 顶部 */
        .kefu-header {
            flex: none;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 14px 16px;
            color: #fff;
            background: var(--kefu-primary);
        }
        .kefu-brand { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .kefu-avatar {
            width: 40px; height: 40px; border-radius: 50%;
            background: rgba(255, 255, 255, .22);
            display: flex; align-items: center; justify-content: center;
            overflow: hidden; flex: none;
        }
        .kefu-avatar img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .kefu-brand-text { min-width: 0; }
        .kefu-title { font-size: 16px; font-weight: 600; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .kefu-status { font-size: 12px; opacity: .85; margin-top: 2px; }
        .kefu-header-actions { display: flex; align-items: center; gap: 6px; flex: none; }
        .kefu-header-btn {
            border: 1px solid rgba(255, 255, 255, .45);
            background: rgba(255, 255, 255, .12);
            color: #fff;
            font-size: 12px;
            line-height: 1;
            padding: 7px 10px;
            border-radius: 999px;
            cursor: pointer;
            transition: background .15s ease;
        }
        .kefu-header-btn:hover { background: rgba(255, 255, 255, .26); }
        .kefu-header-btn.icon { padding: 6px 8px; font-size: 16px; border-radius: 50%; width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center; }

        /* 提示条 */
        .kefu-notice {
            flex: none;
            display: none;
            padding: 8px 14px;
            font-size: 12.5px;
            color: #8a5a00;
            background: #fff6e0;
            border-bottom: 1px solid #f5e4bd;
            line-height: 1.5;
        }

        /* 消息区 */
        .kefu-messages {
            flex: 1 1 auto;
            overflow-y: auto;
            padding: 16px 14px 10px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            scroll-behavior: smooth;
        }
        .msg-row { display: flex; align-items: flex-end; gap: 8px; max-width: 88%; }
        .msg-row.is-visitor { align-self: flex-end; flex-direction: row-reverse; }
        .msg-row.is-staff { align-self: flex-start; }
        .msg-badge {
            width: 30px; height: 30px; border-radius: 50%; flex: none;
            display: flex; align-items: center; justify-content: center;
            font-size: 12px; color: #fff; background: #94a3b8; overflow: hidden;
        }
        .msg-badge.is-agent { background: var(--kefu-primary); }
        .msg-badge.is-robot { background: #10b981; }
        .msg-badge img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .msg-body { min-width: 0; display: flex; flex-direction: column; gap: 3px; }
        .msg-row.is-visitor .msg-body { align-items: flex-end; }
        .msg-meta { font-size: 11px; color: var(--kefu-muted); padding: 0 2px; white-space: nowrap; }
        .msg-bubble {
            padding: 9px 12px;
            border-radius: 12px;
            font-size: 14px;
            line-height: 1.6;
            white-space: pre-wrap;
            word-break: break-word;
            background: #fff;
            border: 1px solid var(--kefu-border);
            border-top-left-radius: 4px;
        }
        .msg-row.is-visitor .msg-bubble {
            color: #fff;
            background: var(--kefu-primary);
            border-color: var(--kefu-primary);
            border-top-left-radius: 12px;
            border-top-right-radius: 4px;
        }
        .msg-row.is-system { align-self: center; max-width: 92%; }
        .msg-system {
            font-size: 12px;
            color: #8b95a5;
            background: rgba(148, 163, 184, .14);
            border-radius: 999px;
            padding: 3px 12px;
            line-height: 1.5;
            text-align: center;
        }
        .msg-sources {
            margin-top: 4px;
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            padding: 6px 10px;
            font-size: 12px;
            color: #64748b;
            background: #f8fafc;
        }
        .msg-sources summary { cursor: pointer; color: #475569; }
        .msg-sources li { margin-top: 3px; word-break: break-word; }
        .msg-sources ol { margin: 6px 0 0; padding-left: 18px; }

        /* 评价卡 */
        .kefu-rating {
            display: none;
            flex: none;
            margin: 0 14px 10px;
            border: 1px solid var(--kefu-border);
            border-radius: 14px;
            padding: 12px 14px;
            background: #fafcff;
        }
        .kefu-rating-title { font-size: 13px; font-weight: 600; margin-bottom: 8px; }
        .kefu-stars { display: flex; gap: 6px; margin-bottom: 8px; }
        .kefu-star {
            border: none; background: none; cursor: pointer; padding: 0;
            font-size: 24px; line-height: 1; color: #d5dbe5; transition: color .12s ease;
        }
        .kefu-star.active { color: #f59e0b; }
        .kefu-rating textarea {
            width: 100%; height: 56px; resize: none; border: 1px solid var(--kefu-border);
            border-radius: 8px; padding: 6px 8px; font-size: 12.5px; font-family: inherit; outline: none;
        }
        .kefu-rating-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px; }
        .kefu-btn {
            border: 1px solid var(--kefu-primary); background: var(--kefu-primary); color: #fff;
            font-size: 13px; padding: 6px 14px; border-radius: 8px; cursor: pointer;
        }
        .kefu-btn.ghost { background: #fff; color: var(--kefu-primary); }
        .kefu-btn:disabled { opacity: .5; cursor: not-allowed; }
        .kefu-rating-done { display: none; font-size: 13px; color: #16a34a; }

        /* 输入区 */
        .kefu-footer {
            flex: none;
            display: flex;
            align-items: flex-end;
            gap: 8px;
            padding: 10px 12px 12px;
            border-top: 1px solid var(--kefu-border);
            background: #fff;
        }
        .kefu-footer textarea {
            flex: 1 1 auto;
            resize: none;
            height: 42px;
            max-height: 110px;
            border: 1px solid var(--kefu-border);
            border-radius: 10px;
            padding: 10px 12px;
            font-size: 14px;
            line-height: 1.5;
            font-family: inherit;
            outline: none;
            background: #f8fafc;
            transition: border-color .15s ease, background .15s ease;
        }
        .kefu-footer textarea:focus { border-color: var(--kefu-primary); background: #fff; }
        .kefu-footer textarea:disabled { opacity: .6; }
        .kefu-send {
            flex: none;
            width: 46px; height: 42px;
            border: none; border-radius: 10px;
            background: var(--kefu-primary); color: #fff;
            cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            transition: opacity .15s ease;
        }
        .kefu-send:disabled { opacity: .45; cursor: not-allowed; }
        .kefu-reopen { flex: 1; text-align: center; }

        /* 已关闭 / 停用 占位 */
        .kefu-closed-tip { flex: 1; display: none; align-items: center; justify-content: center; flex-direction: column; gap: 12px; color: var(--kefu-muted); font-size: 13px; padding: 20px; text-align: center; }
        .kefu-closed-tip .kefu-btn { padding: 8px 22px; }

        /* 轻提示 */
        .kefu-toast {
            position: absolute; left: 50%; bottom: 84px; transform: translate(-50%, 8px);
            background: rgba(17, 24, 39, .88); color: #fff; font-size: 13px;
            padding: 7px 14px; border-radius: 999px; opacity: 0; pointer-events: none;
            transition: opacity .18s ease, transform .18s ease; white-space: nowrap; z-index: 20; max-width: 86%;
            overflow: hidden; text-overflow: ellipsis;
        }
        .kefu-toast.show { opacity: 1; transform: translate(-50%, 0); }

        @media (max-width: 520px) {
            .kefu-page { padding: 0; }
            .kefu-app { border-radius: 0; max-height: none; }
        }
    </style>
</head>
<body class="{{ $embed ? 'is-embed' : '' }}">
<div class="kefu-page">
    <div class="kefu-app" id="kefuApp">
        <header class="kefu-header">
            <div class="kefu-brand">
                <div class="kefu-avatar">
                    @if ($avatar !== '')
                        <img src="{{ $avatar }}" alt="">
                    @else
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 13v-2a8 8 0 0 1 16 0v2"/><rect x="2" y="12" width="5" height="8" rx="2" fill="currentColor" stroke="none"/><rect x="17" y="12" width="5" height="8" rx="2" fill="currentColor" stroke="none"/></svg>
                    @endif
                </div>
                <div class="kefu-brand-text">
                    <div class="kefu-title">{{ $title }}</div>
                    <div class="kefu-status" id="kefuStatus">连接中…</div>
                </div>
            </div>
            <div class="kefu-header-actions">
                <button type="button" class="kefu-header-btn" id="btnHandoff" style="display:none;">转人工</button>
                <button type="button" class="kefu-header-btn" id="btnClose" style="display:none;">结束</button>
                @if ($embed)
                    <button type="button" class="kefu-header-btn icon" id="btnEmbedClose" title="收起" aria-label="收起">×</button>
                @endif
            </div>
        </header>

        <div class="kefu-notice" id="kefuNotice"></div>

        <main class="kefu-messages" id="kefuMessages" aria-live="polite"></main>

        <div class="kefu-closed-tip" id="kefuClosedTip">
            <div id="kefuClosedText">会话已结束</div>
            <button type="button" class="kefu-btn" id="btnReopen">重新咨询</button>
        </div>

        <section class="kefu-rating" id="kefuRating">
            <div class="kefu-rating-title">本次服务您还满意吗？</div>
            <div class="kefu-stars" id="kefuStars">
                <button type="button" class="kefu-star" data-value="1">★</button>
                <button type="button" class="kefu-star" data-value="2">★</button>
                <button type="button" class="kefu-star" data-value="3">★</button>
                <button type="button" class="kefu-star" data-value="4">★</button>
                <button type="button" class="kefu-star" data-value="5">★</button>
            </div>
            <textarea id="kefuRatingComment" maxlength="200" placeholder="欢迎留下您的建议（选填）"></textarea>
            <div class="kefu-rating-actions">
                <button type="button" class="kefu-btn" id="btnSubmitRating">提交评价</button>
            </div>
            <div class="kefu-rating-done" id="kefuRatingDone"></div>
        </section>

        <footer class="kefu-footer" id="kefuFooter">
            <textarea id="kefuInput" rows="1" placeholder="请输入您想咨询的问题…" aria-label="输入消息"></textarea>
            <button type="button" class="kefu-send" id="kefuSend" title="发送" aria-label="发送">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/></svg>
            </button>
        </footer>

        <div class="kefu-toast" id="kefuToast"></div>
    </div>
</div>

<script>
(function () {
    'use strict';

    var BOOT = {
        enabled: @json((bool) $enabled),
        embed: @json((bool) $embed),
        channel: @json((string) $channel),
        offlineMessage: @json((string) $offlineMessage),
        workHoursEnabled: @json((bool) $workHoursEnabled),
        inWorkTime: @json((bool) $inWorkTime)
    };
    var API = '/api/home/kefu';
    var TOKEN_KEY = 'cmspro_kefu_visitor_token';
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var CSRF = csrfMeta ? csrfMeta.getAttribute('content') : '';

    var state = {
        cfg: null,
        token: '',
        conversation: null,
        messages: [],
        seen: {},
        lastId: 0,
        queuePosition: 0,
        sse: null,
        es: null,
        pollTimer: null,
        refreshTimer: null,
        refreshing: false,
        sending: false,
        rating: 0,
        rated: false
    };

    var $ = function (id) { return document.getElementById(id); };
    var elMessages = $('kefuMessages');
    var elStatus = $('kefuStatus');
    var elNotice = $('kefuNotice');
    var elInput = $('kefuInput');
    var elSend = $('kefuSend');
    var elFooter = $('kefuFooter');
    var elClosedTip = $('kefuClosedTip');
    var elClosedText = $('kefuClosedText');
    var elRating = $('kefuRating');
    var elToast = $('kefuToast');
    var elHandoff = $('btnHandoff');
    var elCloseBtn = $('btnClose');
    var toastTimer = null;

    // ── 工具 ──────────────────────────────────────────────
    function storageGet(key) {
        try { return localStorage.getItem(key) || ''; } catch (e) { return ''; }
    }
    function storageSet(key, val) {
        try { localStorage.setItem(key, val); } catch (e) { /* 隐私模式下忽略 */ }
    }
    function toast(text) {
        elToast.textContent = text;
        elToast.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { elToast.classList.remove('show'); }, 2200);
    }
    function api(method, path, body) {
        var headers = { 'Accept': 'application/json' };
        if (CSRF) { headers['X-CSRF-TOKEN'] = CSRF; }
        if (state.token) { headers['X-Kefu-Token'] = state.token; }
        var opt = { method: method, headers: headers, credentials: 'same-origin' };
        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            opt.body = JSON.stringify(body || {});
        }
        var url = API + path;
        if (method === 'GET' && body) {
            var qs = Object.keys(body).map(function (k) {
                return encodeURIComponent(k) + '=' + encodeURIComponent(body[k] == null ? '' : body[k]);
            }).join('&');
            if (qs) { url += (url.indexOf('?') === -1 ? '?' : '&') + qs; }
        }
        return fetch(url, opt).then(function (r) {
            if (r.status === 419) { throw new Error('页面已过期，请刷新后重试'); }
            return r.json();
        }).then(function (res) {
            if (!res || typeof res.code === 'undefined') { throw new Error('服务响应异常'); }
            return res;
        });
    }
    function pad(n) { return n < 10 ? '0' + n : '' + n; }
    function formatTime(str) {
        if (!str) { return ''; }
        var m = /^\d{4}-(\d{2})-(\d{2})\s+(\d{2}):(\d{2})/.exec(str);
        if (!m) { return str; }
        return m[2] + '-' + m[3] + ' ' + m[4] + ':' + m[5];
    }
    function scrollToBottom(force) {
        var nearBottom = elMessages.scrollHeight - elMessages.scrollTop - elMessages.clientHeight < 140;
        if (force || nearBottom) {
            elMessages.scrollTop = elMessages.scrollHeight;
        }
    }
    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function avatarSrc() {
        return (state.cfg && state.cfg.widget && state.cfg.widget.avatar) || '';
    }

    // ── 消息渲染 ──────────────────────────────────────────
    function badgeHtml(type) {
        if (type === 'agent') {
            var av = avatarSrc();
            if (av) { return '<span class="msg-badge is-agent"><img src="' + escapeHtml(av) + '" alt=""></span>'; }
            return '<span class="msg-badge is-agent">客</span>';
        }
        if (type === 'robot') { return '<span class="msg-badge is-robot">AI</span>'; }
        return '<span class="msg-badge">系</span>';
    }

    function buildMessageNode(m) {
        if (m.sender_type === 'system') {
            var sys = document.createElement('div');
            sys.className = 'msg-row is-system';
            sys.innerHTML = '<div class="msg-system">' + escapeHtml(m.content) + '</div>';
            return sys;
        }
        var isVisitor = m.sender_type === 'visitor';
        var row = document.createElement('div');
        row.className = 'msg-row ' + (isVisitor ? 'is-visitor' : 'is-staff');

        if (!isVisitor) {
            var badge = document.createElement('div');
            badge.innerHTML = badgeHtml(m.sender_type);
            row.appendChild(badge.firstChild);
        }

        var body = document.createElement('div');
        body.className = 'msg-body';

        if (!isVisitor) {
            var meta = document.createElement('div');
            meta.className = 'msg-meta';
            var who = m.sender_type === 'robot' ? '智能助手' : (m.sender_type === 'welcome' ? (state.cfg && state.cfg.site_title ? state.cfg.site_title : '客服') : '客服');
            meta.textContent = who + (m.create_time ? ' · ' + formatTime(m.create_time) : '');
            body.appendChild(meta);
        }

        var bubble = document.createElement('div');
        bubble.className = 'msg-bubble';
        bubble.textContent = m.content;
        body.appendChild(bubble);

        if (m.sender_type === 'robot' && m.meta && Array.isArray(m.meta.sources) && m.meta.sources.length) {
            var details = document.createElement('details');
            details.className = 'msg-sources';
            var summary = document.createElement('summary');
            summary.textContent = '参考知识（' + m.meta.sources.length + '）';
            details.appendChild(summary);
            var ol = document.createElement('ol');
            m.meta.sources.forEach(function (s) {
                var li = document.createElement('li');
                li.textContent = typeof s === 'string' ? s : (s && s.title ? s.title : '');
                ol.appendChild(li);
            });
            details.appendChild(ol);
            body.appendChild(details);
        }

        row.appendChild(body);
        return row;
    }

    function appendMessageDom(m, scroll) {
        elMessages.appendChild(buildMessageNode(m));
        if (scroll !== false) { scrollToBottom(scroll === true); }
    }

    function pushMessage(m, scroll) {
        var id = m.id || m._tempId;
        if (id && state.seen[id]) { return false; }
        if (id && m.id) { state.seen[id] = true; }
        state.messages.push(m);
        if (m.id && m.id > state.lastId) { state.lastId = m.id; }
        appendMessageDom(m, scroll);
        return true;
    }

    // ── 会话状态 UI ────────────────────────────────────────
    function applyConversation(c, queuePosition, scroll) {
        if (!c) { return; }
        state.conversation = c;
        if (typeof queuePosition === 'number') { state.queuePosition = queuePosition; }

        var status = c.status;
        var closed = status === 'closed';

        // 顶部状态文案
        if (status === 'robot') { elStatus.textContent = '智能助手接待中'; }
        else if (status === 'waiting') {
            elStatus.textContent = '排队中' + (state.queuePosition > 0 ? ' · 前方 ' + state.queuePosition + ' 位' : '');
        } else if (status === 'serving') { elStatus.textContent = '人工客服接待中'; }
        else { elStatus.textContent = '会话已结束'; }

        // 提示条
        var notice = '';
        if (status === 'waiting') {
            notice = (state.cfg && state.cfg.queue_tip) || '当前咨询人数较多，正在为您排队，请稍候…';
            if (state.queuePosition > 0) { notice += '（当前排在第 ' + state.queuePosition + ' 位）'; }
        } else if (status === 'robot') {
            notice = '当前由智能助手为您解答，如需人工服务可点击右上角「转人工」。';
        }
        if (notice) { elNotice.textContent = notice; elNotice.style.display = 'block'; }
        else { elNotice.style.display = 'none'; }

        // 顶部按钮
        elHandoff.style.display = status === 'robot' ? '' : 'none';
        elCloseBtn.style.display = closed ? 'none' : '';

        // 底部输入 / 关闭占位
        if (closed) {
            elFooter.style.display = 'none';
            elClosedTip.style.display = 'flex';
            elClosedText.textContent = '本次会话已结束';
            // 评价：已评价过则展示结果，未评价且未超出可评价状态则展示评价卡
            if (c.rating > 0 || state.rated) {
                elRating.style.display = 'none';
            } else {
                elRating.style.display = 'block';
            }
        } else {
            elFooter.style.display = 'flex';
            elClosedTip.style.display = 'none';
            elRating.style.display = 'none';
            elInput.disabled = false;
            elSend.disabled = false;
        }
        if (scroll) { scrollToBottom(true); }
    }

    function resetMessagesDom() {
        elMessages.innerHTML = '';
        state.messages = [];
        state.seen = {};
        state.lastId = 0;
        elRating.style.display = 'none';
        elRatingDone.style.display = 'none';
        elRating.querySelector('textarea').value = '';
        state.rating = 0;
        state.rated = false;
        paintStars(0);
    }

    function showWelcome() {
        if (!state.cfg) { return; }
        var welcome = state.cfg.welcome_message || '';
        if (welcome) {
            appendMessageDom({ sender_type: 'welcome', content: welcome, create_time: '' }, false);
        }
    }

    // ── 数据加载 ──────────────────────────────────────────
    function loadConfig() {
        return api('GET', '/config').then(function (res) {
            if (res.code === 0 && res.data) {
                state.cfg = res.data;
            }
            return res;
        });
    }

    function openSession() {
        return api('POST', '/session', {
            channel: BOOT.channel,
            source_url: location.href
        }).then(function (res) {
            if (res.code !== 0) {
                throw new Error(res.message || '会话创建失败');
            }
            var d = res.data || {};
            if (d.visitor_token) {
                state.token = d.visitor_token;
                storageSet(TOKEN_KEY, d.visitor_token);
            }
            resetMessagesDom();
            (d.messages || []).forEach(function (m) { pushMessage(m, false); });
            if (!state.messages.length) { showWelcome(); }
            applyConversation(d.conversation, d.queue_position || 0, true);
            state.sse = d.sse || null;
            startRealtime();
        });
    }

    function refresh() {
        if (!state.conversation || state.refreshing) { return Promise.resolve(); }
        state.refreshing = true;
        return api('GET', '/messages', {
            conversation_id: state.conversation.id,
            after_id: state.lastId
        }).then(function (res) {
            state.refreshing = false;
            if (res.code !== 0) {
                if (res.code === 40401 || res.code === 40101) { return; }
                return;
            }
            var d = res.data || {};
            var gotNew = false;
            var fromStaff = false;
            (d.messages || []).forEach(function (m) {
                if (pushMessage(m, false)) {
                    gotNew = true;
                    if (m.sender_type !== 'visitor') { fromStaff = true; }
                }
            });
            var prevStatus = state.conversation.status;
            applyConversation(d.conversation, d.queue_position || 0, gotNew);
            if (gotNew) { scrollToBottom(fromStaff); }
            if (gotNew && fromStaff && d.conversation && d.conversation.status !== 'closed') {
                // 通知服务端访客已读（静默）
                api('POST', '/read', { conversation_id: state.conversation.id }).catch(function () {});
            }
            if (prevStatus === 'waiting' && d.conversation.status === 'serving') {
                toast('人工客服已接入');
            }
            if (prevStatus !== 'closed' && d.conversation.status === 'closed') {
                toast('会话已结束');
            }
        }).catch(function () {
            state.refreshing = false;
        });
    }

    function debouncedRefresh() {
        clearTimeout(state.refreshTimer);
        state.refreshTimer = setTimeout(function () { refresh(); }, 350);
    }

    // ── 实时：SSE + 轮询兜底 ───────────────────────────────
    function startPolling() {
        if (state.pollTimer) { clearInterval(state.pollTimer); }
        var interval = ((state.cfg && state.cfg.poll_interval) || 8) * 1000;
        state.pollTimer = setInterval(function () {
            if (document.visibilityState === 'hidden') { return; }
            refresh();
        }, Math.max(3000, interval));
    }

    function closeEventSource() {
        if (state.es) {
            try { state.es.close(); } catch (e) {}
            state.es = null;
        }
    }

    function subscribeSse(ticket) {
        closeEventSource();
        if (!ticket || !state.sse || !state.sse.path) { return; }
        try {
            var url = state.sse.path + '?ticket=' + encodeURIComponent(ticket);
            var es = new EventSource(url);
            state.es = es;
            es.addEventListener('update', function () { debouncedRefresh(); });
            es.onerror = function () {
                // readyState=2 表示连接被服务端拒绝（如票据过期），稍后重新取票再订阅
                if (es.readyState === 2) {
                    closeEventSource();
                    setTimeout(refreshSseTicket, 8000);
                }
            };
        } catch (e) { /* 不支持 EventSource 时仅靠轮询 */ }
    }

    function refreshSseTicket() {
        if (!state.conversation) { return; }
        api('GET', '/sse-ticket', { conversation_id: state.conversation.id }).then(function (res) {
            if (res.code === 0 && res.data && res.data.available && res.data.ticket) {
                state.sse = res.data;
                subscribeSse(res.data.ticket);
            }
        }).catch(function () {});
    }

    function startRealtime() {
        startPolling();
        if (state.sse && state.sse.available && state.sse.ticket) {
            subscribeSse(state.sse.ticket);
        }
    }

    // ── 发送 ──────────────────────────────────────────────
    function autoGrow() {
        elInput.style.height = '42px';
        elInput.style.height = Math.min(110, elInput.scrollHeight) + 'px';
    }

    function send() {
        if (state.sending || !state.conversation || state.conversation.status === 'closed') { return; }
        var text = elInput.value.trim();
        if (!text) { toast('请输入消息内容'); return; }
        var maxLen = (state.cfg && state.cfg.max_content_length) || 1000;
        if (text.length > maxLen) { toast('消息内容不能超过 ' + maxLen + ' 个字符'); return; }

        state.sending = true;
        elSend.disabled = true;
        api('POST', '/send', {
            conversation_id: state.conversation.id,
            content: text
        }).then(function (res) {
            state.sending = false;
            elSend.disabled = false;
            if (res.code !== 0) {
                toast(res.message || '发送失败');
                if (res.code === 41001) { refresh(); }
                return;
            }
            var d = res.data || {};
            elInput.value = '';
            autoGrow();
            if (d.message) { pushMessage(d.message, true); }
            applyConversation(d.conversation, state.queuePosition, true);
            scrollToBottom(true);
            // 机器人回复为异步生成，稍后主动拉取一次
            if (d.conversation && d.conversation.status === 'robot') {
                setTimeout(refresh, 1800);
                setTimeout(refresh, 4500);
            }
        }).catch(function () {
            state.sending = false;
            elSend.disabled = false;
            toast('网络异常，发送失败');
        });
    }

    // ── 操作 ──────────────────────────────────────────────
    function handoff() {
        if (!state.conversation) { return; }
        elHandoff.disabled = true;
        api('POST', '/handoff', { conversation_id: state.conversation.id }).then(function (res) {
            elHandoff.disabled = false;
            if (res.code !== 0) { toast(res.message || '操作失败'); return; }
            var d = res.data || {};
            applyConversation(d.conversation, d.queue_position || 0, false);
            toast(res.message || '已为您转接人工客服');
            refresh();
        }).catch(function () {
            elHandoff.disabled = false;
            toast('网络异常，请稍后重试');
        });
    }

    function closeSession() {
        if (!state.conversation) { return; }
        if (!window.confirm('确定结束本次会话吗？')) { return; }
        api('POST', '/close', { conversation_id: state.conversation.id }).then(function (res) {
            if (res.code !== 0) { toast(res.message || '操作失败'); return; }
            var d = res.data || {};
            if (d.conversation) { applyConversation(d.conversation, 0, false); }
            toast('会话已结束');
        }).catch(function () { toast('网络异常，请稍后重试'); });
    }

    function reopen() {
        openSession().then(function () {
            toast('已开始新的咨询');
        }).catch(function (e) { toast(e.message || '发起咨询失败'); });
    }

    function paintStars(n) {
        var stars = document.querySelectorAll('.kefu-star');
        for (var i = 0; i < stars.length; i++) {
            var v = parseInt(stars[i].getAttribute('data-value'), 10);
            stars[i].classList.toggle('active', v <= n);
        }
    }

    function submitRating() {
        if (!state.conversation) { return; }
        if (state.rating < 1) { toast('请先选择星级'); return; }
        var btn = $('btnSubmitRating');
        btn.disabled = true;
        api('POST', '/rate', {
            conversation_id: state.conversation.id,
            rating: state.rating,
            comment: ($('kefuRatingComment').value || '').trim()
        }).then(function (res) {
            btn.disabled = false;
            if (res.code !== 0) { toast(res.message || '评价失败'); return; }
            state.rated = true;
            elRating.style.display = 'none';
            elRatingDone.style.display = 'block';
            elRatingDone.textContent = '感谢您的评价！';
            toast('感谢您的评价');
        }).catch(function () {
            btn.disabled = false;
            toast('网络异常，请稍后重试');
        });
    }

    // ── 绑定 ──────────────────────────────────────────────
    elSend.addEventListener('click', send);
    elInput.addEventListener('input', autoGrow);
    elInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
            e.preventDefault();
            send();
        }
    });
    elHandoff.addEventListener('click', handoff);
    elCloseBtn.addEventListener('click', closeSession);
    $('btnReopen').addEventListener('click', reopen);
    $('btnSubmitRating').addEventListener('click', submitRating);
    document.querySelectorAll('.kefu-star').forEach(function (star) {
        star.addEventListener('click', function () {
            state.rating = parseInt(star.getAttribute('data-value'), 10);
            paintStars(state.rating);
        });
    });
    var embedClose = $('btnEmbedClose');
    if (embedClose) {
        embedClose.addEventListener('click', function () {
            try { window.parent.postMessage({ type: 'kefu-close' }, '*'); } catch (e) {}
        });
    }
    window.addEventListener('message', function (e) {
        if (e && e.data && e.data.type === 'kefu-open') {
            if (state.conversation) { refresh(); }
        }
    });
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') { refresh(); }
    });

    // ── 启动 ──────────────────────────────────────────────
    function boot() {
        state.token = storageGet(TOKEN_KEY);
        loadConfig().then(function (res) {
            var cfg = state.cfg;
            if (!cfg) {
                elStatus.textContent = '客服暂不可用';
                elFooter.style.display = 'none';
                elClosedTip.style.display = 'flex';
                elClosedText.textContent = '在线客服暂时无法连接，请稍后刷新重试';
                $('btnReopen').style.display = 'none';
                return;
            }
            if (!cfg.enabled) {
                elStatus.textContent = '未开启';
                elFooter.style.display = 'none';
                elClosedTip.style.display = 'flex';
                elClosedText.textContent = '在线客服暂未开启，请稍后再来';
                $('btnReopen').style.display = 'none';
                return;
            }
            var maxLen = cfg.max_content_length || 1000;
            elInput.setAttribute('maxlength', String(maxLen));
            elStatus.textContent = '连接中…';
            openSession().catch(function (e) {
                elStatus.textContent = '会话创建失败';
                toast(e && e.message ? e.message : '会话创建失败，请刷新重试');
            });
        }).catch(function () {
            elStatus.textContent = '连接失败';
            toast('网络异常，请刷新重试');
        });
    }

    boot();
})();
</script>
</body>
</html>