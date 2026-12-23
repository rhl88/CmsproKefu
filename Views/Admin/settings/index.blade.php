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
        html, body { height: 100%; margin: 0; overflow: hidden; }
        .layui-form { height: 100%; box-sizing: border-box; display: flex; flex-direction: column; }
        .layui-form > .layui-row { height: calc(100vh - 52px); overflow-y: auto; padding: 15px; box-sizing: border-box; margin: 0; }
        .layui-form .layui-form-label { width: 130px; margin-right: 15px; white-space: nowrap; box-sizing: border-box; text-align: left; }
        .layui-form .layui-input-block { margin-left: 145px; }
        .layui-form .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 4px; vertical-align: middle; }
        .layui-form .field-tips:hover { color: #1e9fff; }
        .bottom { height: 52px; flex: none; box-sizing: border-box; border-top: 1px solid #e6e6e6; background: #fff; text-align: right; }
        .button-container { line-height: 52px; padding-right: 15px; }
        .set-card { background: #fff; border-radius: 6px; padding: 10px 20px 10px; }
        #setContent .layui-form-item { margin-bottom: 18px; }
        .set-empty { padding: 60px 20px; text-align: center; color: #5f5f5f; }
        .set-empty i { font-size: 48px; color: #5f5f5f; display: block; margin-bottom: 12px; }
        .set-avail { font-size: 12px; color: #5f5f5f; padding: 0 2px 6px; }
        .set-avail .on { color: #16b777; }
        .set-avail .off { color: #5f5f5f; }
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
        <div class="bottom">
            <div class="button-container">
                <button type="button" class="layui-btn" id="btnSave" data-permission="cmspro.kefu.setting">保存设置</button>
                <button type="button" class="layui-btn layui-btn-primary" id="btnReload" data-permission="cmspro.kefu.setting">重置</button>
            </div>
        </div>
    </form>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
    var API = '/admin/cmspro/kefu/api';
    var GROUPS = [];
    var AVAIL = {};
    var DIRTY = false;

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
                AVAIL = (res.data && res.data.availability) || {};
                renderSettings();
            },
            error: function (xhr) {
                if (xhr.status === 401) { return; }
                layer.msg(ajaxErrorText(xhr, '加载设置失败'), { icon: 2 });
            }
        });
    }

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
                } else {
                    html += '<input type="text" name="' + esc(it.name) + '" value="' + esc(it.value) + '" class="layui-input" autocomplete="off">';
                }
                html += '</div></div>';
            });
            html += '</div></div>';
            $content.append(html);
        });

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

    $('#setForm').on('input change', 'input, textarea, select', function () {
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