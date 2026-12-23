<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>数据统计</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .stat-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 15px; margin-bottom: 15px; }
        .stat-card { background: #fff; border-radius: 8px; padding: 15px 18px; box-shadow: 0 1px 4px rgba(15, 23, 42, .06); }
        .stat-card .label { font-size: 12.5px; color: #5f5f5f; margin-bottom: 6px; }
        .stat-card .value { font-size: 24px; font-weight: 700; color: #333; line-height: 1.2; }
        .stat-card .value small { font-size: 12px; font-weight: 400; color: #5f5f5f; margin-left: 4px; }
        .stat-card.c-wait .value { color: #ffb800; }
        .stat-card.c-serving .value { color: var(--global-primary-color); }
        .stat-card.c-rating .value { color: #ffb800; }
        .panel-title { font-size: 14px; font-weight: 600; color: #333; margin-bottom: 12px; }
        .trend { display: flex; align-items: flex-end; gap: 3px; height: 170px; padding: 0 4px; overflow-x: auto; }
        .trend-col { flex: 1; min-width: 16px; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; }
        .trend-col-bars { display: flex; align-items: flex-end; gap: 2px; height: 140px; }
        .trend-col-bars i { display: block; width: 7px; border-radius: 2px 2px 0 0; min-height: 0; }
        .trend-col-bars i.b-total { background: var(--global-primary-color); }
        .trend-col-bars i.b-closed { background: #ffb800; }
        .trend-date { font-size: 10.5px; color: #5f5f5f; margin-top: 5px; white-space: nowrap; transform: scale(.92); }
        .trend-legend { font-size: 12px; color: #5f5f5f; margin-top: 10px; display: flex; gap: 16px; align-items: center; }
        .trend-legend .dot { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin-right: 5px; }
        .trend-legend .dot.total { background: var(--global-primary-color); }
        .trend-legend .dot.closed { background: #ffb800; }
        .rating-row { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; font-size: 12.5px; color: #5f5f5f; }
        .rating-row .star-lbl { width: 34px; flex: none; }
        .rating-track { flex: 1; height: 10px; background: whitesmoke; border-radius: 5px; overflow: hidden; }
        .rating-fill { height: 100%; background: #ffb800; border-radius: 5px; transition: width .3s ease; }
        .rating-row .cnt { width: 40px; text-align: right; color: #5f5f5f; flex: none; }
        .layui-table td .star { color: #ffb800; }
        .layui-table td .star .off { color: #e6e6e6; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: .01ms !important; animation-duration: .01ms !important; }
        }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">在线客服 · 数据统计</div>
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="rangeForm" onsubmit="return false;">
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:250px;">
                        <input type="text" name="date_range" id="dateRange" placeholder="统计日期范围" class="layui-input" autocomplete="off" readonly>
                    </div>
                </div>
                <div class="layui-inline">
                    <button type="button" class="layui-btn layui-btn-md" id="btnQuery" data-permission="cmspro.kefu.stats">
                        <i class="layui-icon layui-icon-search" aria-hidden="true"></i> 查询
                    </button>
                    <button type="button" class="layui-btn layui-btn-md layui-btn-primary" id="btnLast7" data-permission="cmspro.kefu.stats">近 7 天</button>
                    <button type="button" class="layui-btn layui-btn-md layui-btn-primary" id="btnLast30" data-permission="cmspro.kefu.stats">近 30 天</button>
                </div>
            </form>
        </div>
    </div>

    <div class="stat-cards" id="statCards">
        <div class="stat-card"><div class="label">今日会话</div><div class="value" id="scTodayTotal">0</div></div>
        <div class="stat-card"><div class="label">今日结束</div><div class="value" id="scTodayClosed">0</div></div>
        <div class="stat-card c-wait"><div class="label">当前等待</div><div class="value" id="scWaiting">0</div></div>
        <div class="stat-card c-serving"><div class="label">当前接待中</div><div class="value" id="scServing">0</div></div>
        <div class="stat-card"><div class="label">在线坐席</div><div class="value" id="scAgentsOnline">0</div></div>
        <div class="stat-card"><div class="label">区间内会话</div><div class="value" id="scRangeTotal">0</div></div>
        <div class="stat-card"><div class="label">区间内结束</div><div class="value" id="scRangeClosed">0</div></div>
        <div class="stat-card c-rating"><div class="label">平均评分</div><div class="value"><span id="scRatingAvg">0</span><small id="scRatingCount">（0 条评价）</small></div></div>
        <div class="stat-card"><div class="label">评价率</div><div class="value"><span id="scRatingRate">0</span><small>%</small></div></div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <div class="panel-title">每日会话趋势</div>
            <div class="trend" id="trendBox"></div>
            <div class="trend-legend">
                <span><span class="dot total"></span>新增会话</span>
                <span><span class="dot closed"></span>结束会话</span>
            </div>
        </div>
    </div>

    <div class="layui-row layui-col-space15">
        <div class="layui-col-md4">
            <div class="layui-card">
                <div class="layui-card-body">
                    <div class="panel-title">评分分布</div>
                    <div id="ratingBox"></div>
                </div>
            </div>
        </div>
        <div class="layui-col-md8">
            <div class="layui-card">
                <div class="layui-card-body">
                    <div class="panel-title">按客服统计</div>
                    <table class="layui-table" id="agentTable" style="margin:0;">
                        <thead>
                        <tr>
                            <th>客服</th>
                            <th style="width:100px;text-align:center;">接待会话</th>
                            <th style="width:100px;text-align:center;">评价数</th>
                            <th style="width:130px;text-align:center;">平均评分</th>
                        </tr>
                        </thead>
                        <tbody id="agentBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['layer', 'laydate', 'jquery'], function () {
    var layer = layui.layer, laydate = layui.laydate, $ = layui.jquery;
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
    function pad(n) { return n < 10 ? '0' + n : '' + n; }
    function fmtDate(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function daysAgo(n) {
        var d = new Date();
        d.setDate(d.getDate() - n);
        return fmtDate(d);
    }

    $('#dateRange').val(daysAgo(6) + ' ~ ' + daysAgo(0));

    // 日期区间：单输入框 + laydate 区间选择
    laydate.render({ elem: '#dateRange', range: ' ~ ', trigger: 'click' });

    function hidePermButtons() {
        $('[data-permission]').each(function () {
            if (!window.hasPermission($(this).attr('data-permission'))) { $(this).hide(); }
        });
    }

    function load() {
        var parts = String($('#dateRange').val() || '').split('~');
        var start = $.trim(parts[0] || '');
        var end = $.trim(parts[1] || parts[0] || '');
        if (!start || !end) { layer.msg('请选择日期范围', { icon: 3 }); return; }
        $.ajax({
            url: API + '/stats?date_range=' + encodeURIComponent(start + ' ~ ' + end),
            type: 'GET',
            success: function (res) {
                if (res.code !== 0) { layer.msg(res.message || '加载统计失败', { icon: 2 }); return; }
                render(res.data || {});
            },
            error: function (xhr) {
                if (xhr.status === 401) { return; }
                var body = xhr.responseJSON;
                layer.msg((body && body.message) ? body.message : '加载统计失败', { icon: 2 });
            }
        });
    }

    function render(data) {
        var s = data.summary || {};
        $('#scTodayTotal').text(s.today_total || 0);
        $('#scTodayClosed').text(s.today_closed || 0);
        $('#scWaiting').text(s.waiting || 0);
        $('#scServing').text(s.serving || 0);
        $('#scAgentsOnline').text(s.agents_online || 0);
        $('#scRangeTotal').text(s.range_total || 0);
        $('#scRangeClosed').text(s.range_closed || 0);
        $('#scRatingAvg').text(s.rating_avg || 0);
        $('#scRatingCount').text('（' + (s.rating_count || 0) + ' 条评价）');
        $('#scRatingRate').text(s.rating_rate || 0);

        // 趋势
        var trend = data.trend || [];
        var maxVal = 0;
        trend.forEach(function (t) { maxVal = Math.max(maxVal, t.total || 0, t.closed || 0); });
        var html = '';
        trend.forEach(function (t) {
            var h1 = maxVal > 0 && t.total > 0 ? Math.max(3, Math.round(t.total / maxVal * 140)) : 0;
            var h2 = maxVal > 0 && t.closed > 0 ? Math.max(3, Math.round(t.closed / maxVal * 140)) : 0;
            var label = (t.date || '').slice(5);
            html += '<div class="trend-col" title="' + esc(t.date) + ' 新增 ' + t.total + ' / 结束 ' + t.closed + '">'
                + '<div class="trend-col-bars">'
                + '<i class="b-total" style="height:' + h1 + 'px;"></i>'
                + '<i class="b-closed" style="height:' + h2 + 'px;"></i>'
                + '</div>'
                + '<div class="trend-date">' + esc(label) + '</div>'
                + '</div>';
        });
        $('#trendBox').html(html || '<div style="color:#5f5f5f;padding:20px;">暂无数据</div>');

        // 评分分布
        var ratings = data.rating_distribution || [];
        var rmax = 0;
        ratings.forEach(function (r) { rmax = Math.max(rmax, r.count || 0); });
        var rhtml = '';
        ratings.forEach(function (r) {
            var pct = rmax > 0 ? Math.round(r.count / rmax * 100) : 0;
            rhtml += '<div class="rating-row">'
                + '<span class="star-lbl">' + r.rating + ' 星</span>'
                + '<div class="rating-track"><div class="rating-fill" style="width:' + pct + '%;"></div></div>'
                + '<span class="cnt">' + r.count + '</span>'
                + '</div>';
        });
        $('#ratingBox').html(rhtml || '<div style="color:#5f5f5f;">暂无评价数据</div>');

        // 坐席统计
        var byAgent = data.by_agent || [];
        if (!byAgent.length) {
            $('#agentBody').html('<tr><td colspan="4" style="text-align:center;color:#5f5f5f;padding:24px;">区间内暂无客服接待记录</td></tr>');
        } else {
            var ahtml = '';
            byAgent.forEach(function (a) {
                var avg = Number(a.rating_avg || 0);
                var full = Math.round(avg);
                var stars = '';
                for (var i = 1; i <= 5; i++) {
                    stars += '<i class="fa fa-star' + (i <= full ? '' : ' off') + '" aria-hidden="true"></i>';
                }
                ahtml += '<tr>'
                    + '<td>' + esc(a.agent_name) + '</td>'
                    + '<td style="text-align:center;">' + a.total + '</td>'
                    + '<td style="text-align:center;">' + a.rated_count + '</td>'
                    + '<td style="text-align:center;"><span class="star">' + stars + '</span> ' + avg.toFixed(2) + '</td>'
                    + '</tr>';
            });
            $('#agentBody').html(ahtml);
        }
    }

    $('#btnQuery').on('click', load);
    $('#btnLast7').on('click', function () {
        $('#dateRange').val(daysAgo(6) + ' ~ ' + daysAgo(0));
        load();
    });
    $('#btnLast30').on('click', function () {
        $('#dateRange').val(daysAgo(29) + ' ~ ' + daysAgo(0));
        load();
    });

    hidePermButtons();
    load();
});
</script>
</body>
</html>