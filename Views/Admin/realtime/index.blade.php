<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>实时服务</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .rt-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 15px; margin-bottom: 15px; }
        .rt-card { background: #fff; border-radius: 8px; padding: 15px 18px; box-shadow: 0 1px 4px rgba(15, 23, 42, .06); }
        .rt-card .k { font-size: 12.5px; color: #5f5f5f; margin-bottom: 6px; }
        .rt-card .v { font-size: 16px; font-weight: 600; color: #333; display: flex; align-items: center; gap: 6px; }
        .dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; background: #e6e6e6; }
        .dot.ok { background: #16b777; }
        .dot.bad { background: #ff5722; }
        .dot.warn { background: #ffb800; }
        .rt-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 15px; }
        .rt-kv { font-size: 13px; line-height: 2; color: #5f5f5f; }
        .rt-kv .k { display: inline-block; width: 110px; color: #5f5f5f; }
        .rt-kv code { background: whitesmoke; border-radius: 4px; padding: 1px 6px; font-family: Consolas, Monaco, monospace; font-size: 12px; color: #333; }
        .rt-pre { background: #333; color: #fff; border-radius: 8px; padding: 12px 14px; font-family: Consolas, Monaco, monospace; font-size: 12px; line-height: 1.6; max-height: 360px; overflow: auto; white-space: pre-wrap; word-break: break-all; margin: 0; }
        .rt-tip { font-size: 12.5px; color: #5f5f5f; line-height: 1.8; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: .01ms !important; animation-duration: .01ms !important; }
        }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">在线客服 · 实时服务（kefusignal 本地服务拓展）</div>
        <div class="layui-card-body">
            <div class="rt-tip" style="margin-bottom:12px;">
                实时通道由本地服务应用的可选拓展 <code>kefusignal</code> 承担 SSE 推送（独立 Go 进程）；拓展不可用时，客服工作台与访客聊天自动降级为 HTTP 轮询，功能不受影响。
            </div>
            <div class="rt-actions">
                <button type="button" class="layui-btn layui-btn-sm" id="btnInstall" data-permission="cmspro.kefu.realtime"><i class="fa fa-download" aria-hidden="true"></i> 安装 / 更新拓展</button>
                <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnStart" data-permission="cmspro.kefu.realtime"><i class="fa fa-play" aria-hidden="true"></i> 写入配置并启动</button>
                <button type="button" class="layui-btn layui-btn-sm layui-btn-warm" id="btnRestart" data-permission="cmspro.kefu.realtime"><i class="fa fa-refresh" aria-hidden="true"></i> 重启</button>
                <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" id="btnStop" data-permission="cmspro.kefu.realtime"><i class="fa fa-stop" aria-hidden="true"></i> 停止</button>
                <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnReload" data-permission="cmspro.kefu.realtime"><i class="fa fa-eye" aria-hidden="true"></i> 刷新状态</button>
                <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnLogs" data-permission="cmspro.kefu.realtime"><i class="fa fa-file-text-o" aria-hidden="true"></i> 查看日志</button>
            </div>
        </div>
    </div>

    <div class="rt-grid" id="rtCards"></div>

    <div class="layui-row layui-col-space15">
        <div class="layui-col-md6">
            <div class="layui-card">
                <div class="layui-card-body">
                    <div style="font-size:14px;font-weight:600;margin-bottom:10px;color:#333;">接入信息</div>
                    <div class="rt-kv" id="rtConfig">加载中…</div>
                </div>
            </div>
        </div>
        <div class="layui-col-md6">
            <div class="layui-card">
                <div class="layui-card-body">
                    <div style="font-size:14px;font-weight:600;margin-bottom:10px;color:#333;">Nginx 反向代理参考</div>
                    <pre class="rt-pre" id="nginxSample"># 在站点配置中追加：将 /kefu-sse/ 反代到本地推送进程（SSE 需关闭缓冲）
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
}</pre>
                    <div class="rt-tip" style="margin-top:8px;">未配置反代时 SSE 连接失败，前端会自动降级为轮询（按设置的「轮询间隔」）。</div>
                </div>
            </div>
        </div>
    </div>

    <div class="layui-card" id="logCard" style="display:none;">
        <div class="layui-card-header">运行日志（最近 200 行）</div>
        <div class="layui-card-body">
            <pre class="rt-pre" id="logBox"></pre>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['layer', 'jquery'], function () {
    var layer = layui.layer, $ = layui.jquery;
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
        }
        return fallback;
    }

    function card(label, text, dotClass) {
        return '<div class="rt-card"><div class="k">' + label + '</div><div class="v">'
            + '<span class="dot ' + (dotClass || '') + '"></span>' + text + '</div></div>';
    }

    function loadOverview() {
        $.ajax({
            url: API + '/realtime/overview',
            type: 'GET',
            success: function (res) {
                if (res.code !== 0) { layer.msg(res.message || '读取状态失败', { icon: 2 }); return; }
                render(res.data || {});
            },
            error: function (xhr) {
                if (xhr.status === 401) { return; }
                layer.msg(ajaxErrorText(xhr, '读取状态失败'), { icon: 2 });
            }
        });
    }

    function render(d) {
        var ext = d.extension || {};
        var probe = d.probe || {};
        var cfg = d.config || {};
        var sse = d.sse || {};

        var html = '';
        html += card('本地服务应用', ext.available ? '已就绪' : '未安装', ext.available ? 'ok' : 'bad');
        html += card('kefusignal 拓展', ext.installed ? ('已安装' + (ext.installed_version ? ' · v' + esc(ext.installed_version) : '')) : '未安装', ext.installed ? 'ok' : 'warn');
        html += card('运行状态', ext.running ? '运行中' : '未运行', ext.running ? 'ok' : 'bad');
        html += card('本机探活', probe.reachable ? '可达' : '不可达', probe.reachable ? 'ok' : 'bad');
        html += card('SSE 订阅', sse.available ? '可用' : '不可用（轮询降级）', sse.available ? 'ok' : 'warn');
        var conns = probe.stats && (typeof probe.stats.connections !== 'undefined') ? probe.stats.connections : null;
        html += card('当前 SSE 连接数', conns === null ? '-' : String(conns), '');
        $('#rtCards').html(html);

        var kv = ''
            + '<div><span class="k">运行配置：</span><code>' + esc(cfg.path || '-') + '</code>' + (cfg.exists ? ' <span style="color:#16b777;">已生成</span>' : ' <span style="color:#ffb800;">未生成</span>') + '</div>'
            + '<div><span class="k">本机监听：</span><code>' + esc(cfg.listen || '-') + '</code></div>'
            + '<div><span class="k">公网路径：</span><code>' + esc(cfg.sse_url || '-') + '</code></div>'
            + '<div><span class="k">反代目标：</span><code>' + esc(cfg.nginx_upstream || '-') + '</code></div>'
            + (ext.message ? '<div><span class="k">状态说明：</span>' + esc(ext.message) + '</div>' : '')
            + (probe.error ? '<div><span class="k">探活信息：</span>' + esc(probe.error) + '</div>' : '');
        $('#rtConfig').html(kv);
    }

    function doAction(path, confirmText, okText) {
        var go = function () {
            layer.load(2);
            $.ajax({
                url: API + '/realtime/' + path,
                type: 'POST',
                contentType: 'application/json',
                data: '{}',
                success: function (res) {
                    layer.closeAll('loading');
                    if (res.code === 0) {
                        layer.msg(res.message || okText, { icon: 1, time: 1500 });
                        loadOverview();
                    } else {
                        layer.msg(res.message || '操作失败', { icon: 2 });
                    }
                },
                error: function (xhr) {
                    layer.closeAll('loading');
                    if (xhr.status === 401) { return; }
                    layer.msg(ajaxErrorText(xhr, '操作失败'), { icon: 2 });
                }
            });
        };
        if (confirmText) {
            layer.confirm(confirmText, { icon: 3, title: '确认操作' }, function (idx) {
                layer.close(idx);
                go();
            });
        } else {
            go();
        }
    }

    $('#btnInstall').on('click', function () {
        doAction('install', '安装/更新将从本地服务拓展库下载 kefusignal 并自动写入配置、启动。确定继续吗？', '安装成功');
    });
    $('#btnStart').on('click', function () { doAction('start', '', '已启动'); });
    $('#btnRestart').on('click', function () { doAction('restart', '', '已重启'); });
    $('#btnStop').on('click', function () {
        doAction('stop', '停止后 SSE 推送不可用，客服与访客将自动降级为轮询。确定停止吗？', '已停止');
    });
    $('#btnReload').on('click', loadOverview);
    $('#btnLogs').on('click', function () {
        $('#logCard').show();
        $('#logBox').text('加载中…');
        $.ajax({
            url: API + '/realtime/logs?tail=200',
            type: 'GET',
            success: function (res) {
                if (res.code !== 0) {
                    $('#logBox').text(res.message || '读取日志失败');
                    return;
                }
                var data = res.data;
                var text = '';
                if (typeof data === 'string') {
                    text = data;
                } else if (data && typeof data.content === 'string') {
                    text = data.content;
                } else if (data && Array.isArray(data.lines)) {
                    text = data.lines.join('\n');
                } else if (data && typeof data.logs === 'string') {
                    text = data.logs;
                } else {
                    text = data ? JSON.stringify(data, null, 2) : '（暂无日志）';
                }
                $('#logBox').text(text || '（暂无日志）');
            },
            error: function (xhr) {
                if (xhr.status === 401) { return; }
                $('#logBox').text(ajaxErrorText(xhr, '读取日志失败'));
            }
        });
    });

    $('[data-permission]').each(function () {
        if (!window.hasPermission($(this).attr('data-permission'))) { $(this).hide(); }
    });

    loadOverview();
});
</script>
</body>
</html>