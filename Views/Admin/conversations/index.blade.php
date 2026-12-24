<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>会话记录</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .kefu-badge { display: inline-block; font-size: 12px; line-height: 1; padding: 4px 8px; border-radius: 4px; background: #e6e6e6; color: #5f5f5f; }
        .kefu-badge.s-waiting { background: rgba(255, 184, 0, .14); color: #ffb800; }
        .kefu-badge.s-robot { background: rgba(22, 183, 119, .12); color: #16b777; }
        .kefu-badge.s-serving { background: rgba(22, 183, 119, .12); color: #16b777; }
        .kefu-badge.s-closed { background: #e6e6e6; color: #5f5f5f; }
        .kefu-stars { color: #ffb800; letter-spacing: 1px; }
        .kefu-stars .off { color: #e6e6e6; }
        .conv-no { font-family: Consolas, Monaco, monospace; font-size: 12px; color: #5f5f5f; }
        .conv-contact { font-size: 11.5px; color: #5f5f5f; margin-top: 2px; }
        .conv-dbl-tip { float: right; font-size: 12px; color: #5f5f5f; font-weight: normal; }
        .layui-table-body .layui-table tbody tr { cursor: pointer; }
        /* 详情弹窗 */
        .conv-detail { display: flex; flex-direction: column; height: 100%; }
        .conv-detail-info { flex: none; padding: 10px 16px; background: whitesmoke; border-bottom: 1px solid #e6e6e6; font-size: 12.5px; color: #5f5f5f; display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 16px; }
        .conv-detail-info .lbl { color: #5f5f5f; margin-right: 4px; }
        .conv-detail-msgs { flex: 1; overflow-y: auto; padding: 14px 16px; display: flex; flex-direction: column; gap: 10px; background: whitesmoke; }
        .cd-row { display: flex; gap: 8px; max-width: 82%; }
        .cd-row.visitor { align-self: flex-end; flex-direction: row-reverse; }
        .cd-row.system { align-self: center; max-width: 92%; }
        .cd-av { width: 28px; height: 28px; border-radius: 50%; flex: none; display: flex; align-items: center; justify-content: center; font-size: 11px; color: #fff; background: #5f5f5f; }
        .cd-av.visitor { background: #ffb800; }
        .cd-av.agent { background: var(--global-primary-color); }
        .cd-av.robot { background: #16b777; }
        .cd-body { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
        .cd-row.visitor .cd-body { align-items: flex-end; }
        .cd-who { font-size: 11px; color: #5f5f5f; }
        .cd-bubble { padding: 7px 11px; border-radius: 10px; background: #fff; border: 1px solid #e6e6e6; line-height: 1.6; font-size: 13px; white-space: pre-wrap; word-break: break-word; border-top-left-radius: 3px; }
        .cd-row.visitor .cd-bubble { background: var(--global-primary-color); border-color: var(--global-primary-color); color: #fff; border-top-left-radius: 10px; border-top-right-radius: 3px; }
        .cd-sys { font-size: 12px; color: #5f5f5f; background: rgba(148, 163, 184, .15); border-radius: 999px; padding: 3px 12px; }
        .cd-src { font-size: 12px; color: #5f5f5f; background: whitesmoke; border: 1px dashed #e6e6e6; border-radius: 8px; padding: 4px 8px; margin-top: 3px; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">在线客服 · 会话记录 <span class="conv-dbl-tip">双击任意行查看会话详情</span></div>
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="searchForm" onsubmit="return false;">
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:130px;">
                        <select name="status" lay-filter="filter-change">
                            <option value="">全部状态</option>
                            <option value="robot">机器人接待</option>
                            <option value="waiting">等待人工</option>
                            <option value="serving">接待中</option>
                            <option value="closed">已结束</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:130px;">
                        <select name="rated" lay-filter="filter-change">
                            <option value="">全部评价</option>
                            <option value="1">已评价</option>
                            <option value="0">未评价</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:120px;">
                        <select name="channel" lay-filter="filter-change">
                            <option value="">全部渠道</option>
                            <option value="widget">悬浮挂件</option>
                            <option value="web">网页会话</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:250px;">
                        <input type="text" name="date_range" id="dateRange" placeholder="创建日期范围" class="layui-input" autocomplete="off" readonly>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:190px;">
                        <input type="text" name="keyword" placeholder="编号 / 访客 / 联系方式 / 摘要" class="layui-input" autocomplete="off">
                    </div>
                </div>
                <div class="layui-inline">
                    <button class="layui-btn layui-btn-md" lay-submit lay-filter="doSearch">
                        <i class="layui-icon layui-icon-search"></i> 查询
                    </button>
                    <button type="button" class="layui-btn layui-btn-md layui-btn-primary" onclick="resetSearch()">
                        <i class="layui-icon layui-icon-refresh"></i> 重置
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <table id="convTable" lay-filter="convTable"></table>
        </div>
    </div>
</div>

<script type="text/html" id="statusTpl">
@verbatim
<span class="kefu-badge s-{{ d.status }}">{{ d.status_label || '' }}</span>
@endverbatim
</script>

<script type="text/html" id="visitorTpl">
@verbatim
<div>{{ d.visitor_name || '' }}</div>
{{# if (d.visitor_contact) { }}<div class="conv-contact">{{ d.visitor_contact }}</div>{{# } }}
@endverbatim
</script>

<script type="text/html" id="ratingTpl">
@verbatim
{{# if (d.rating > 0) { }}
<span class="kefu-stars">{{ d.rating }} 星</span>
{{# } else { }}
<span style="color:#5f5f5f;">-</span>
{{# } }}
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'laydate', 'jquery'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, laydate = layui.laydate, $ = layui.jquery;
    var API = '/admin/cmspro/kefu/api';

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    top.location.href = '/admin/login';
                });
            }
        }
    });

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

    var searchWhere = {};

    // 日期区间：单输入框 + laydate 区间选择
    laydate.render({ elem: '#dateRange', range: ' ~ ', trigger: 'click' });

    function hidePermButtons() {
        $('[data-permission]').each(function () {
            if (!window.hasPermission($(this).attr('data-permission'))) { $(this).hide(); }
        });
    }

    table.render({
        elem: '#convTable',
        url: API + '/conversations',
        method: 'get',
        where: searchWhere,
        skin: false,
        page: {
            layout: ['count', 'prev', 'page', 'next', 'limit'],
            groups: 5,
            limit: 20,
            limits: [20, 50, 100]
        },
        request: { pageName: 'page', limitName: 'per_page' },
        done: function () { hidePermButtons(); },
        parseData: function (res) {
            return {
                code: res.code === 0 ? 0 : (res.code || 1),
                msg: res.message || '',
                count: res.data ? res.data.total : 0,
                data: res.data ? res.data.items : []
            };
        },
        cols: [[
            { field: 'conversation_no', title: '会话编号', width: 158, templet: function (d) { return '<span class="conv-no">' + esc(d.conversation_no) + '</span>'; } },
            { field: 'visitor_name', title: '访客', minWidth: 130, templet: '#visitorTpl' },
            { field: 'status_label', title: '状态', width: 105, align: 'center', templet: '#statusTpl' },
            { field: 'channel', title: '渠道', width: 90, align: 'center', templet: function (d) { return d.channel === 'widget' ? '悬浮挂件' : '网页'; } },
            { field: 'agent_name', title: '接待客服', width: 110, templet: function (d) { return d.agent_name ? esc(d.agent_name) : '<span style="color:#5f5f5f;">-</span>'; } },
            { field: 'message_count', title: '消息数', width: 80, align: 'center' },
            { field: 'last_message_preview', title: '最后消息', minWidth: 180, templet: function (d) { return d.last_message_preview ? esc(d.last_message_preview) : '<span style="color:#5f5f5f;">-</span>'; } },
            { field: 'rating', title: '评价', width: 76, align: 'center', templet: '#ratingTpl' },
            { field: 'create_time', title: '创建时间', width: 160 },
            { field: 'closed_at', title: '结束时间', width: 160, templet: function (d) { return d.closed_at || '<span style="color:#5f5f5f;">-</span>'; } },
            { title: '操作', width: 90, align: 'center', fixed: 'right', templet: function (d) { return '<a class="layui-btn layui-btn-xs" lay-event="detail" data-permission="cmspro.kefu.session" ondblclick="event.stopPropagation();">查看</a>'; } }
        ]]
    });

    table.on('tool(convTable)', function (obj) {
        if (obj.event === 'detail') { openDetail(obj.data); }
    });

    // 双击行查看详情（与「查看」按钮同权限；操作列按钮上的双击已在按钮上阻止冒泡）
    table.on('rowDouble(convTable)', function (obj) {
        if (!window.hasPermission || !window.hasPermission('cmspro.kefu.session')) { return; }
        openDetail(obj.data);
    });

    var detailLayerIndex = null;
    function openDetail(row) {
        if (detailLayerIndex !== null) { layer.close(detailLayerIndex); detailLayerIndex = null; }
        var idx = layer.open({
            type: 1,
            title: '会话记录 · ' + esc(row.conversation_no),
            area: ['780px', '82%'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: '<div class="conv-detail"><div class="conv-detail-info" id="convDetailInfo">加载中…</div><div class="conv-detail-msgs" id="convDetailMsgs"></div></div>',
            success: function () {
                $.ajax({
                    url: API + '/conversations/' + row.id,
                    type: 'GET',
                    success: function (res) {
                        if (res.code !== 0) {
                            layer.msg(res.message || '加载失败', { icon: 2 });
                            return;
                        }
                        renderDetail(res.data);
                    },
                    error: function (xhr) {
                        if (xhr.status === 401) { return; }
                        layer.msg(ajaxErrorText(xhr, '加载失败'), { icon: 2 });
                    }
                });
            },
            end: function () { if (detailLayerIndex === idx) { detailLayerIndex = null; } }
        });
        detailLayerIndex = idx;
    }

    function renderDetail(data) {
        var c = data.conversation || {};
        var msgs = data.messages || [];
        var info = ''
            + '<div><span class="lbl">访客：</span>' + esc(c.visitor_name || '-') + (c.visitor_contact ? '（' + esc(c.visitor_contact) + '）' : '') + '</div>'
            + '<div><span class="lbl">状态：</span>' + esc(c.status_label || '-') + '</div>'
            + '<div><span class="lbl">接待客服：</span>' + esc(c.agent_name || '-') + '</div>'
            + '<div><span class="lbl">创建时间：</span>' + esc(c.create_time || '-') + '</div>'
            + '<div><span class="lbl">结束时间：</span>' + esc(c.closed_at || '-') + '</div>'
            + '<div><span class="lbl">会话时长：</span>' + (function () {
                var sec = parseInt(c.duration_seconds || 0, 10);
                if (sec < 60) { return sec + ' 秒'; }
                if (sec < 3600) { return Math.floor(sec / 60) + ' 分钟'; }
                return Math.floor(sec / 3600) + ' 小时 ' + Math.floor((sec % 3600) / 60) + ' 分';
            })() + '</div>'
            + '<div><span class="lbl">来源页面：</span>' + esc(c.source_url || '-') + '</div>'
            + '<div><span class="lbl">评价：</span>' + (c.rating > 0 ? (c.rating + ' 星' + (c.rating_comment ? '（' + esc(c.rating_comment) + '）' : '')) : '未评价') + '</div>'
            + '<div><span class="lbl">消息数：</span>' + (c.message_count || 0) + '</div>';

        $('#convDetailInfo').html(info);

        if (!msgs.length) {
            $('#convDetailMsgs').html('<div style="text-align:center;color:#5f5f5f;padding:30px;">暂无消息记录</div>');
            return;
        }
        var html = '';
        msgs.forEach(function (m) {
            if (m.sender_type === 'system') {
                html += '<div class="cd-row system"><div class="cd-sys">' + esc(m.content) + '</div></div>';
                return;
            }
            var isVisitor = m.sender_type === 'visitor';
            var isRobot = m.sender_type === 'robot';
            var av = isVisitor ? '访' : (isRobot ? 'AI' : '客');
            var avCls = isVisitor ? 'visitor' : (isRobot ? 'robot' : 'agent');
            var who = isVisitor ? '访客' : (isRobot ? '智能助手' : '客服');
            html += '<div class="cd-row ' + (isVisitor ? 'visitor' : 'staff') + '">'
                + '<div class="cd-av ' + avCls + '">' + av + '</div>'
                + '<div class="cd-body"><div class="cd-who">' + who + ' · ' + esc(m.create_time || '') + '</div>'
                + '<div class="cd-bubble">' + esc(m.content) + '</div>';
            if (isRobot && m.meta && m.meta.sources && m.meta.sources.length) {
                html += '<div class="cd-src">参考知识：';
                m.meta.sources.forEach(function (s) {
                    html += '<div>· ' + esc(typeof s === 'string' ? s : (s && s.title ? s.title : '')) + '</div>';
                });
                html += '</div>';
            }
            html += '</div></div>';
        });
        $('#convDetailMsgs').html(html);
        var box = document.getElementById('convDetailMsgs');
        if (box) { box.scrollTop = box.scrollHeight; }
    }

    form.on('submit(doSearch)', function (data) {
        searchWhere = data.field;
        table.reload('convTable', { where: searchWhere, page: { curr: 1 } });
        return false;
    });

    window.resetSearch = function () {
        form.val('searchForm', { status: '', rated: '', channel: '', date_range: '', keyword: '' });
        searchWhere = {};
        table.reload('convTable', { where: searchWhere, page: { curr: 1 } });
    };
});
</script>
</body>
</html>