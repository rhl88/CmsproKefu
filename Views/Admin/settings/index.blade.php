<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>应用设置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { margin: 0; }
        .pear-container { padding-bottom: 70px; }
        .layui-form .layui-form-label { width: 130px; margin-right: 15px; white-space: nowrap; box-sizing: border-box; text-align: left; }
        .layui-form .layui-input-block { margin-left: 145px; }
        .layui-form .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .layui-form .field-tips:hover { color: #1e9fff; }
        /* 保存栏固定底部（U57），不随内容滚动 */
        .bottom-bar {
            position: fixed; left: 0; right: 0; bottom: 0; z-index: 999;
            height: 52px; background: #fff; border-top: 1px solid #e6e6e6; box-sizing: border-box;
            display: flex; align-items: center; justify-content: flex-end; gap: 10px; padding: 0 15px;
        }
        .set-card { background: #fff; border-radius: 6px; padding: 10px 20px 10px; }
        #setContent .layui-form-item { margin-bottom: 18px; }
        .set-empty { padding: 60px 20px; text-align: center; color: #5f5f5f; }
        .set-empty i { font-size: 48px; color: #5f5f5f; display: block; margin-bottom: 12px; }
        .set-avail { font-size: 12px; color: #5f5f5f; padding: 0 2px 6px; }
        .set-avail .on { color: #16b777; }
        .set-avail .off { color: #5f5f5f; }
        /* 图片设置项（客服头像）：文本 + 上传 / 从附件中选择 + 预览 */
        .setting-image-row { display: flex; align-items: center; gap: 8px; flex-wrap: nowrap; }
        .setting-image-row .layui-input { flex: 1; min-width: 0; }
        .setting-image-row .layui-btn { flex-shrink: 0; }
        .setting-image-preview { width: 38px; height: 38px; object-fit: cover; border-radius: 50%; flex-shrink: 0; border: 1px solid #e6e6e6; background: whitesmoke; }
        /* 颜色设置项（主题色）：点击色块/颜色号选择颜色 */
        .setting-color-row { display: inline-flex; align-items: center; gap: 8px; }
        .setting-color-row .layui-input { width: 160px; cursor: pointer; }
        .setting-color-pick {
            width: 38px; height: 38px; padding: 2px; border: 1px solid #e6e6e6; border-radius: 4px;
            background: #fff; cursor: pointer; flex: none;
        }
        .setting-color-pick::-webkit-color-swatch-wrapper { padding: 1px; }
        .setting-color-pick::-webkit-color-swatch { border: 0; border-radius: 2px; }
        /* 客服代码生成 */
        .code-block { margin: 14px 0 20px; }
        .code-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
        .code-actions { display: flex; align-items: center; gap: 8px; }
        .code-title { font-size: 14px; font-weight: 600; color: #333; }
        .code-desc { font-size: 13px; color: #5f5f5f; line-height: 1.7; margin: 0 0 10px; }
        .code-box {
            margin: 0; padding: 12px 14px; background: whitesmoke; border: 1px solid #e6e6e6; border-radius: 6px;
            font-family: Consolas, Monaco, "Courier New", monospace; font-size: 12.5px; line-height: 1.7;
            color: #333; white-space: pre-wrap; word-break: break-all;
        }
        .code-row { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 10px; font-size: 13px; color: #5f5f5f; }
        .code-row .code-size { width: 96px; height: 32px; line-height: 32px; padding: 0 8px; font-size: 13px; }
        .code-row .code-gap { margin-left: 10px; }
        .code-note { font-size: 12.5px; color: #5f5f5f; line-height: 1.7; padding: 10px 12px; background: #fff; border: 1px dashed #e6e6e6; border-radius: 6px; }
        .code-empty { font-size: 13px; color: #5f5f5f; padding: 14px; border: 1px dashed #e6e6e6; border-radius: 6px; margin-bottom: 12px; }
        /* 客服列表代码：选择客服 */
        .agent-picker-head { display: flex; align-items: center; justify-content: space-between; font-size: 13px; color: #5f5f5f; margin: 0 0 8px; }
        .agent-picked-count { color: #1e9fff; }
        .agent-picker { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
        .agent-pick-btn {
            display: inline-flex; align-items: center; gap: 8px; padding: 8px 12px; background: #fff;
            border: 1px solid #e6e6e6; border-radius: 8px; cursor: pointer; color: #333; font-size: 13px;
            line-height: 1.4; transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
        }
        .agent-pick-btn:hover { border-color: #1e9fff; }
        .agent-pick-btn.cs-picked { border-color: #1e9fff; background: #f2f8ff; box-shadow: 0 0 0 1px rgba(30, 159, 255, .15); }
        .agent-pick-avatar {
            width: 32px; height: 32px; border-radius: 50%; object-fit: cover; flex-shrink: 0;
            background: #eef4ff; color: #2563eb; display: inline-flex; align-items: center; justify-content: center;
            font-size: 13px; font-weight: 600;
        }
        .agent-pick-info { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; }
        .agent-pick-name { font-weight: 600; color: #1f2937; max-width: 120px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .agent-pick-status { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; color: #6b7280; }
        .agent-status-dot { width: 7px; height: 7px; border-radius: 50%; background: #9ca3af; display: inline-block; }
        .agent-status-dot.cs-online { background: #16b777; }
        .agent-status-dot.cs-busy { background: #ffb800; }
        .agent-status-dot.cs-offline { background: #9ca3af; }
        /* 代码预览弹层 */
        .kefu-code-preview-layer > .layui-layer-content { padding: 0 !important; overflow: hidden !important; }
        .code-preview-wrap { width: 100%; height: 100%; background: #f5f7fb; }
        .code-preview-frame { width: 100%; height: 100%; border: 0; display: block; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: .01ms !important; animation-duration: .01ms !important; }
        }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <form class="layui-form" lay-filter="settingForm" id="setForm" onsubmit="return false;">
        <div class="layui-row">
            <div class="layui-card">
                <div class="layui-card-body">
                    <div class="layui-tab layui-tab-brief" lay-filter="settingsTab">
                        <ul class="layui-tab-title" id="setTabs"></ul>
                        <div class="layui-tab-content" id="setContent"></div>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <div class="bottom-bar">
        <button type="button" class="layui-btn" id="btnSave" data-permission="cmspro.kefu.setting">保存设置</button>
        <button type="button" class="layui-btn layui-btn-primary" id="btnReload" data-permission="cmspro.kefu.setting">重置</button>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
    var API = '/admin/cmspro/kefu/api';
    var GROUPS = [];
    var AGENTS = [];
    var AVAIL = {};
    var DIRTY = false;
    var KEFU_BASE = @json(rtrim(url('/'), '/'), JSON_UNESCAPED_SLASHES);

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

    function load() {
        $.ajax({
            url: API + '/settings',
            type: 'GET',
            success: function (res) {
                if (res.code !== 0) {
                    layer.msg(res.message || '加载设置失败', { icon: 2 });
                    return;
                }
                GROUPS = (res.data && res.data.groups) || [];
                AGENTS = (res.data && res.data.agents) || [];
                AVAIL = (res.data && res.data.availability) || {};
                renderSettings();
            },
            error: function (xhr) {
                if (xhr.status === 401) { return; }
                layer.msg(ajaxErrorText(xhr, '加载设置失败'), { icon: 2 });
            }
        });
    }

    // ===== 客服代码生成（外部系统接入）=====
    function agentPickerHtml() {
        if (!AGENTS.length) {
            return '<div class="code-empty">暂无可选客服，请先到「客服坐席」页面添加客服。</div>';
        }
        var html = '';
        AGENTS.forEach(function (a) {
            var name = String(a.nickname || '客服');
            var initial = name.trim().charAt(0) || '客';
            var status = String(a.status || 'offline');
            var statusLabel = String(a.status_label || '离线');
            var avatar = a.avatar
                ? '<img src="' + esc(a.avatar) + '" alt="" class="agent-pick-avatar" onerror="this.style.display=\'none\'">'
                : '<span class="agent-pick-avatar">' + esc(initial) + '</span>';
            html += '<button type="button" class="agent-pick-btn cs-picked" data-agent-id="' + esc(a.id) + '" aria-pressed="true">'
                + avatar
                + '<span class="agent-pick-info">'
                + '<span class="agent-pick-name">' + esc(name) + '</span>'
                + '<span class="agent-pick-status"><i class="agent-status-dot cs-' + esc(status) + '"></i>' + esc(statusLabel) + '</span>'
                + '</span>'
                + '</button>';
        });
        return html;
    }

    function buildCodeTabHtml() {
        return '<div class="layui-tab-item"><div class="set-card">'
            + '<div class="code-block">'
            + '<div class="code-head"><span class="code-title">客服列表代码</span><div class="code-actions">'
            + '<button type="button" class="layui-btn layui-btn-sm" id="btnCopyAgentsCode">复制代码</button>'
            + '<button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnPreviewAgentsCode">预览</button>'
            + '</div></div>'
            + '<p class="code-desc">选择要展示的客服后复制代码，粘贴到外部网站页面需要显示客服列表的位置，即可展示所选客服的头像、昵称与在线状态（在线/忙碌/离线，每 20 秒自动刷新）。</p>'
            + '<div class="agent-picker-head"><span>选择客服</span><span class="agent-picked-count" id="agentPickedCount"></span></div>'
            + '<div class="agent-picker" id="agentPicker">' + agentPickerHtml() + '</div>'
            + '<pre class="code-box" id="agentsCodeBox"></pre>'
            + '</div>'
            + '<div class="code-block">'
            + '<div class="code-head"><span class="code-title">客服按钮代码</span><div class="code-actions">'
            + '<button type="button" class="layui-btn layui-btn-sm" id="btnCopyWidgetCode">复制代码</button>'
            + '<button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnPreviewWidgetCode">预览</button>'
            + '</div></div>'
            + '<p class="code-desc">复制后粘贴到外部网站页面 &lt;/body&gt; 前，即可在页面角落显示悬浮客服按钮：位置、主题色、头像取自「挂件设置」，点击按钮弹出客服会话窗口。</p>'
            + '<pre class="code-box" id="widgetCodeBox"></pre>'
            + '</div>'
            + '<div class="code-block">'
            + '<div class="code-head"><span class="code-title">客服窗口代码</span><div class="code-actions">'
            + '<button type="button" class="layui-btn layui-btn-sm" id="btnCopyWindowCode">复制代码</button>'
            + '<button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnPreviewWindowCode">预览</button>'
            + '</div></div>'
            + '<p class="code-desc">以 iframe 方式在外部网站页面中嵌入完整的客服对话窗口，适合帮助中心、联系我们等页面；可按需调整窗口宽高后复制代码。</p>'
            + '<div class="code-row">'
            + '<span>窗口宽度</span><input type="number" id="codeWidth" class="layui-input code-size" data-codegen="1" value="380" min="280" max="1200" step="10"><span>px</span>'
            + '<span class="code-gap">窗口高度</span><input type="number" id="codeHeight" class="layui-input code-size" data-codegen="1" value="600" min="360" max="1200" step="10"><span>px</span>'
            + '</div>'
            + '<pre class="code-box" id="windowCodeBox"></pre>'
            + '</div>'
            + '<div class="code-note">使用提示：外部网站需能够访问当前站点地址（建议同为 HTTPS）；如需按站点区分会话来源，客服窗口代码已内置 channel=widget 参数；客服列表代码仅展示所选客服的公开昵称、头像与在线状态。</div>'
            + '</div></div>';
    }

    function pickedAgentIds() {
        var ids = [];
        $('#agentPicker .agent-pick-btn.cs-picked').each(function () {
            var id = String($(this).attr('data-agent-id') || '');
            if (/^\d+$/.test(id)) { ids.push(id); }
        });
        return ids;
    }

    function kefuAgentsCode() {
        var ids = pickedAgentIds();
        if (!ids.length) { return '<!-- 请先选择要展示的客服 -->'; }
        return '<script src="' + KEFU_BASE + '/kefu/agents.js?ids=' + ids.join(',') + '" defer><\/script>';
    }

    function kefuWidgetCode() {
        return '<script src="' + KEFU_BASE + '/kefu/widget.js" defer><\/script>';
    }

    function kefuWindowCode() {
        var w = parseInt($('#codeWidth').val(), 10);
        var h = parseInt($('#codeHeight').val(), 10);
        if (!w || w < 280 || w > 1200) { w = 380; }
        if (!h || h < 360 || h > 1200) { h = 600; }
        return '<iframe src="' + KEFU_BASE + '/kefu?embed=1&channel=widget" width="' + w + '" height="' + h + '"'
            + ' style="border:0;border-radius:12px;box-shadow:0 8px 30px rgba(0,0,0,.12);max-width:100%;"'
            + ' allow="clipboard-write" loading="lazy"></iframe>';
    }

    function refreshCodeBox() {
        if (!$('#widgetCodeBox').length) { return; }
        var pickedCount = pickedAgentIds().length;
        $('#agentPickedCount').text('已选 ' + pickedCount + ' 人');
        $('#agentsCodeBox').text(kefuAgentsCode());
        $('#widgetCodeBox').text(kefuWidgetCode());
        $('#windowCodeBox').text(kefuWindowCode());
    }

    function copyCodeText(text, okText) {
        var fallback = function () {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            var done = false;
            try { done = document.execCommand('copy'); } catch (e) { done = false; }
            document.body.removeChild(ta);
            layer.msg(done ? (okText || '已复制') : '复制失败，请手动复制', { icon: done ? 1 : 2, time: 1500 });
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                layer.msg(okText || '已复制', { icon: 1, time: 1500 });
            }, fallback);
        } else {
            fallback();
        }
    }

    // ===== 客服代码预览（layer 内嵌 iframe 按真实接入方式渲染）=====
    function codePreviewDoc(bodyHtml) {
        return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
            + '<meta name="viewport" content="width=device-width, initial-scale=1">'
            + '<style>'
            + 'html,body{margin:0;padding:0;min-height:100%;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;background:#f5f7fb;color:#1f2937;}'
            + '.demo-page{min-height:100vh;box-sizing:border-box;padding:28px;}'
            + '.demo-card{max-width:640px;margin:0 auto;background:#fff;border:1px solid #e6e6e6;border-radius:12px;padding:24px 28px;box-shadow:0 4px 16px rgba(15,23,42,.05);}'
            + '.demo-title{font-size:18px;font-weight:600;margin:0 0 8px;}'
            + '.demo-desc{font-size:13px;color:#6b7280;line-height:1.7;margin:0 0 16px;}'
            + '.demo-note{font-size:13px;color:#6b7280;margin:0 0 12px;}'
            + '</style></head><body>' + bodyHtml + '</body></html>';
    }

    function openCodePreview(title, bodyHtml) {
        layer.open({
            type: 1,
            title: title,
            area: ['85%', '85%'],
            maxmin: true,
            shade: [0.5, '#000'],
            shadeClose: false,
            skin: 'kefu-code-preview-layer',
            content: '<div class="code-preview-wrap"><iframe class="code-preview-frame" title="代码预览"></iframe></div>',
            success: function (layero) {
                var $content = layero.find('> .layui-layer-content');
                var titleH = layero.find('.layui-layer-title').outerHeight() || 0;
                if ($content.length) { $content.height(Math.max(120, layero.height() - titleH)); }
                var frame = layero.find('.code-preview-frame')[0];
                if (frame) { frame.srcdoc = codePreviewDoc(bodyHtml); }
            }
        });
    }

    $(document).on('click', '#agentPicker .agent-pick-btn', function () {
        $(this).toggleClass('cs-picked');
        $(this).attr('aria-pressed', $(this).hasClass('cs-picked') ? 'true' : 'false');
        refreshCodeBox();
    });
    $(document).on('click', '#btnCopyAgentsCode', function () {
        if (!pickedAgentIds().length) {
            layer.msg('请先选择要展示的客服', { icon: 2, time: 1500 });
            return;
        }
        copyCodeText(kefuAgentsCode(), '客服列表代码已复制');
    });
    $(document).on('click', '#btnCopyWidgetCode', function () {
        copyCodeText(kefuWidgetCode(), '客服按钮代码已复制');
    });
    $(document).on('click', '#btnCopyWindowCode', function () {
        copyCodeText(kefuWindowCode(), '客服窗口代码已复制');
    });
    $(document).on('input change', '#codeWidth, #codeHeight', function () {
        refreshCodeBox();
    });
    $(document).on('click', '#btnPreviewAgentsCode', function () {
        if (!pickedAgentIds().length) {
            layer.msg('请先选择要展示的客服', { icon: 2, time: 1500 });
            return;
        }
        var body = '<div class="demo-page">'
            + '<div class="demo-note">以下为外部网站引入代码后的实际展示效果（客服在线状态每 20 秒自动刷新；点击在线客服的头像即可发起对话）：</div>'
            + kefuAgentsCode()
            + '</div>';
        openCodePreview('预览 - 客服列表代码', body);
    });
    $(document).on('click', '#btnPreviewWidgetCode', function () {
        var body = '<div class="demo-page"><div class="demo-card">'
            + '<h1 class="demo-title">示例外部网站页面</h1>'
            + '<p class="demo-desc">右下角为「客服按钮代码」的预览效果，点击悬浮按钮即可展开客服会话窗口；按钮位置、主题色、头像取自「挂件设置」。</p>'
            + '</div></div>'
            + kefuWidgetCode();
        openCodePreview('预览 - 客服按钮代码', body);
    });
    $(document).on('click', '#btnPreviewWindowCode', function () {
        var body = '<div class="demo-page" style="display:flex;align-items:flex-start;justify-content:center;">'
            + kefuWindowCode()
            + '</div>';
        openCodePreview('预览 - 客服窗口代码', body);
    });

    // ===== 图片类设置项（客服头像）：上传 / 从附件中选择 / 预览 =====
    var IMAGE_UPLOAD_URL = '/api/admin/attachments/upload';
    var IMAGE_PICKER_URL = '/admin/attachment?picker=1';

    $(document).on('input', '[data-image-field] input[type="text"]', function () {
        var $wrap = $(this).closest('[data-image-field]');
        var url = $.trim($(this).val());
        var $preview = $wrap.find('[data-image-preview]');
        if (url) { $preview.attr('src', url).show(); } else { $preview.hide().attr('src', ''); }
    });

    $(document).on('click', '[data-image-upload]', function () {
        $(this).closest('[data-image-field]').find('[data-image-file]').trigger('click');
    });

    $(document).on('change', '[data-image-file]', function () {
        var input = this;
        var $wrap = $(input).closest('[data-image-field]');
        if (!input.files || !input.files[0]) { return; }

        var fd = new FormData();
        fd.append('files[]', input.files[0]);
        fd.append('app_id', 'cmspro.kefu');

        var loading = layer.load(2);
        $.ajax({
            url: IMAGE_UPLOAD_URL,
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function (res) {
                layer.close(loading);
                var list = (res && res.data && res.data.success) ? res.data.success : [];
                if (res && Number(res.code) === 0 && list.length > 0) {
                    var url = list[0].url || '';
                    $wrap.find('input[type="text"]').val(url).trigger('input');
                    $wrap.find('[data-image-preview]').attr('src', url).show();
                    layer.msg('上传成功', { icon: 1, time: 1000 });
                } else {
                    var msg = (res && res.message) ? res.message : '上传失败';
                    if (res && res.data && res.data.failed && res.data.failed.length) {
                        msg = res.data.failed[0].message || msg;
                    }
                    layer.msg(msg, { icon: 2 });
                }
            },
            error: function (xhr) {
                layer.close(loading);
                if (xhr.status === 401) { return; }
                layer.msg(ajaxErrorText(xhr, '上传请求失败'), { icon: 2 });
            }
        });
        input.value = '';
    });

    $(document).on('click', '[data-image-pick]', function () {
        var $wrap = $(this).closest('[data-image-field]');
        sessionStorage.removeItem('selectedAttachmentUrl');
        var hostLayer = (window.parent && window.parent.layer) ? window.parent.layer : layer;
        hostLayer.open({
            type: 2,
            title: '选择附件',
            area: ['90%', '80%'],
            maxmin: true,
            shade: [0.5, '#000'],
            shadeClose: false,
            closeBtn: 1,
            content: IMAGE_PICKER_URL,
            success: function (layero, index) {
                if (hostLayer.full) { hostLayer.full(index); }
            },
            end: function () {
                var url = sessionStorage.getItem('selectedAttachmentUrl');
                if (url) {
                    $wrap.find('input[type="text"]').val(url).trigger('input');
                    $wrap.find('[data-image-preview]').attr('src', url).show();
                    sessionStorage.removeItem('selectedAttachmentUrl');
                }
            }
        });
    });

    // ===== 颜色类设置项（主题色）：点击颜色号/色块选择颜色 =====
    $(document).on('click', '[data-color-text]', function () {
        var name = $(this).attr('data-color-text');
        var picker = $('#setForm [data-color-for="' + name + '"]')[0];
        if (picker) { picker.click(); }
    });

    $(document).on('input change', '#setForm [data-color-for]', function () {
        var name = $(this).attr('data-color-for');
        var val = String($(this).val() || '').toLowerCase();
        var $text = $('#setForm [name="' + name + '"]');
        if ($text.val() !== val) { $text.val(val).trigger('change'); }
    });

    function renderSettings() {
        var $tabs = $('#setTabs'), $content = $('#setContent');
        $tabs.html('');
        $content.html('');
        DIRTY = false;

        if (!GROUPS.length) {
            $content.html('<div class="set-empty"><i class="layui-icon layui-icon-set"></i>配置项尚未初始化，请重新启用应用以生成默认配置</div>');
            return;
        }

        var availHtml = '<div class="set-avail">依赖应用：'
            + '本地服务 <span class="' + (AVAIL.localservice ? 'on' : 'off') + '">' + (AVAIL.localservice ? '已安装' : '未安装') + '</span> · '
            + 'AI 基座 <span class="' + (AVAIL.aibase ? 'on' : 'off') + '">' + (AVAIL.aibase ? '已安装' : '未安装') + '</span> · '
            + 'AI 知识库 <span class="' + (AVAIL.knowledge ? 'on' : 'off') + '">' + (AVAIL.knowledge ? '已安装' : '未安装') + '</span> · '
            + '敏感词过滤 <span class="' + (AVAIL.sensitivewords ? 'on' : 'off') + '">' + (AVAIL.sensitivewords ? '已安装' : '未安装') + '</span>'
            + '</div>';
        $content.append(availHtml);

        GROUPS.forEach(function (g, gi) {
            $tabs.append('<li class="' + (gi === 0 ? 'layui-this' : '') + '">' + esc(g.title) + '</li>');
            var html = '<div class="layui-tab-item' + (gi === 0 ? ' layui-show' : '') + '"><div class="set-card">';
            g.items.forEach(function (it) {
                html += '<div class="layui-form-item">';
                html += '<label class="layui-form-label">' + esc(it.title);
                if (it.tips) {
                    html += '<i class="layui-icon layui-icon-tips field-tips" data-tips="' + esc(it.tips) + '"></i>';
                }
                html += '</label><div class="layui-input-block">';
                if (it.type === 'switch') {
                    html += '<input type="checkbox" name="' + esc(it.name) + '" lay-skin="switch" lay-text="开启|关闭"' + (it.value === '1' ? ' checked' : '') + '>';
                } else if (it.type === 'select' && it.options && it.options.length) {
                    html += '<select name="' + esc(it.name) + '">';
                    it.options.forEach(function (o) {
                        var sel = String(o.value) === String(it.value) ? ' selected' : '';
                        html += '<option value="' + esc(o.value) + '"' + sel + '>' + esc(o.label) + '</option>';
                    });
                    html += '</select>';
                } else if (it.type === 'textarea') {
                    html += '<textarea name="' + esc(it.name) + '" class="layui-textarea" style="min-height:80px;">' + esc(it.value) + '</textarea>';
                } else if (it.type === 'number') {
                    html += '<input type="number" step="any" name="' + esc(it.name) + '" value="' + esc(it.value) + '" class="layui-input" style="width:200px;">';
                } else if (it.name === 'widget_color') {
                    var colorVal = /^#[0-9a-fA-F]{6}$/.test(String(it.value || '')) ? String(it.value) : '#2563eb';
                    html += '<div class="setting-color-row">'
                        + '<input type="text" name="' + esc(it.name) + '" value="' + esc(it.value) + '" class="layui-input" readonly data-color-text="' + esc(it.name) + '" title="点击选择颜色" autocomplete="off">'
                        + '<input type="color" class="setting-color-pick" value="' + esc(colorVal) + '" data-color-for="' + esc(it.name) + '" aria-label="选择主题色">'
                        + '</div>';
                } else if (it.name === 'widget_avatar') {
                    var avatarVal = String(it.value || '');
                    html += '<div class="setting-image-row" data-image-field="' + esc(it.name) + '">'
                        + '<input type="text" name="' + esc(it.name) + '" value="' + esc(avatarVal) + '" class="layui-input" placeholder="请输入图片 URL，或上传 / 从附件中选择" autocomplete="off">'
                        + '<button type="button" class="layui-btn layui-btn-primary layui-btn-sm" data-image-upload><i class="fa fa-upload" aria-hidden="true"></i> 上传</button>'
                        + '<button type="button" class="layui-btn layui-btn-primary layui-btn-sm" data-image-pick><i class="fa fa-folder-open-o" aria-hidden="true"></i> 从附件中选择</button>'
                        + '<img src="' + esc(avatarVal) + '" data-image-preview class="setting-image-preview" alt="客服头像预览"' + (avatarVal ? '' : ' style="display:none;"') + ' onerror="this.style.display=\'none\'">'
                        + '<input type="file" data-image-file accept="image/*" style="display:none;">'
                        + '</div>';
                } else {
                    html += '<input type="text" name="' + esc(it.name) + '" value="' + esc(it.value) + '" class="layui-input" autocomplete="off">';
                }
                html += '</div></div>';
            });
            html += '</div></div>';
            $content.append(html);
        });

        // 追加「客服代码」Tab：在线生成外部系统接入用的客服按钮代码与客服窗口代码
        $tabs.append('<li>客服代码</li>');
        $content.append(buildCodeTabHtml());
        refreshCodeBox();

        form.render();
    }

    $('#setTabs').on('click', 'li', function () {
        var i = $(this).index();
        $('#setTabs li').removeClass('layui-this');
        $(this).addClass('layui-this');
        $('#setContent .layui-tab-item').removeClass('layui-show').eq(i).addClass('layui-show');
    });

    // 字段说明：名称右侧问号图标悬停 layer.tips
    $(document).on('mouseenter', '.field-tips', function () {
        var $icon = $(this);
        layer.tips($icon.attr('data-tips'), $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    });
    $(document).on('mouseleave', '.field-tips', function () {
        layer.closeAll('tips');
    });

    $('#setForm').on('input change', 'input:not([data-codegen]), textarea, select', function () {
        DIRTY = true;
    });

    function collect() {
        var items = {};
        GROUPS.forEach(function (g) {
            g.items.forEach(function (it) {
                var $el = $('#setForm [name="' + it.name + '"]');
                if (!$el.length) { return; }
                if (it.type === 'switch') {
                    items[it.name] = $el.prop('checked') ? '1' : '0';
                } else {
                    items[it.name] = String($el.val() == null ? '' : $el.val());
                }
            });
        });
        return items;
    }

    $('#btnSave').on('click', function () {
        if (!GROUPS.length) { return; }
        var $btn = $(this);
        $btn.prop('disabled', true).addClass('layui-btn-disabled');
        $.ajax({
            url: API + '/settings',
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify({ items: collect() }),
            success: function (res) {
                $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                if (res.code === 0) {
                    DIRTY = false;
                    layer.msg(res.message || '保存成功', { icon: 1, time: 1500 });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2 });
                }
            },
            error: function (xhr) {
                $btn.prop('disabled', false).removeClass('layui-btn-disabled');
                if (xhr.status === 401) { return; }
                layer.msg(ajaxErrorText(xhr, '保存失败'), { icon: 2 });
            }
        });
    });

    $('#btnReload').on('click', function () {
        if (DIRTY) {
            layer.confirm('当前修改尚未保存，确定重置吗？', { icon: 3, title: '重置设置' }, function (idx) {
                layer.close(idx);
                load();
            });
            return;
        }
        load();
    });

    $('[data-permission]').each(function () {
        if (!window.hasPermission($(this).attr('data-permission'))) { $(this).hide(); }
    });

    window.addEventListener('beforeunload', function (e) {
        if (DIRTY) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    load();
});
</script>
</body>
</html>