<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>快捷回复</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .q-content-cell { white-space: normal; word-break: break-word; color: #5f5f5f; }
        .q-group { display: inline-block; font-size: 12px; padding: 2px 8px; border-radius: 999px; background: rgba(30, 159, 255, .1); color: #1e9fff; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: .01ms !important; animation-duration: .01ms !important; }
        }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">在线客服 · 快捷回复</div>
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="searchForm" onsubmit="return false;">
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:140px;">
                        <select name="status" lay-filter="filter-change">
                            <option value="">全部状态</option>
                            <option value="1">启用</option>
                            <option value="0">停用</option>
                        </select>
                    </div>
                </div>
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:220px;">
                        <input type="text" name="keyword" placeholder="标题 / 内容 / 分组" class="layui-input" autocomplete="off">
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
            <table id="qrTable" lay-filter="qrTable"></table>
        </div>
    </div>
</div>

<script type="text/html" id="tableToolbar">
    <div class="layui-btn-container">
        <button class="layui-btn layui-btn-normal layui-btn-sm" lay-event="add" data-permission="cmspro.kefu.quickreply">
            <i class="fa fa-plus" aria-hidden="true"></i> 新增快捷回复
        </button>
    </div>
</script>

<script type="text/html" id="statusTpl">
@verbatim
{{# if (d.status === 1) { }}
<span class="layui-badge layui-bg-green">启用</span>
{{# } else { }}
<span class="layui-badge layui-bg-gray">停用</span>
{{# } }}
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, $ = layui.jquery;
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

    function hidePermButtons() {
        $('[data-permission]').each(function () {
            if (!window.hasPermission($(this).attr('data-permission'))) { $(this).hide(); }
        });
    }

    table.render({
        elem: '#qrTable',
        url: API + '/quick-replies',
        method: 'get',
        where: searchWhere,
        skin: false,
        page: {
            layout: ['count', 'prev', 'page', 'next', 'limit'],
            groups: 5,
            limit: 20,
            limits: [20, 50, 100]
        },
        toolbar: '#tableToolbar',
        defaultToolbar: [],
        done: function () { hidePermButtons(); },
        request: { pageName: 'page', limitName: 'per_page' },
        parseData: function (res) {
            return {
                code: res.code === 0 ? 0 : (res.code || 1),
                msg: res.message || '',
                count: res.data ? res.data.total : 0,
                data: res.data ? res.data.items : []
            };
        },
        cols: [[
            { field: 'title', title: '标题', minWidth: 140, templet: function (d) { return esc(d.title); } },
            { field: 'group_name', title: '分组', width: 110, align: 'center', templet: function (d) { return d.group_name ? '<span class="q-group">' + esc(d.group_name) + '</span>' : '<span style="color:#5f5f5f;">-</span>'; } },
            { field: 'content', title: '回复内容', minWidth: 260, templet: function (d) { return '<div class="q-content-cell">' + esc(d.content) + '</div>'; } },
            { field: 'sort', title: '排序', width: 70, align: 'center' },
            { field: 'hits', title: '使用次数', width: 90, align: 'center' },
            { field: 'status', title: '状态', width: 80, align: 'center', templet: '#statusTpl' },
            { title: '操作', width: 130, align: 'center', fixed: 'right', templet: function () { return '<a class="layui-btn layui-btn-xs" lay-event="edit" data-permission="cmspro.kefu.quickreply">编辑</a><a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del" data-permission="cmspro.kefu.quickreply">删除</a>'; } }
        ]]
    });

    table.on('toolbar(qrTable)', function (obj) {
        if (obj.event === 'add') { openForm(null); }
    });
    table.on('tool(qrTable)', function (obj) {
        if (obj.event === 'edit') { openForm(obj.data); }
        if (obj.event === 'del') { doDelete(obj.data); }
    });

    function reload(resetPage) {
        table.reload('qrTable', { where: searchWhere, page: resetPage ? { curr: 1 } : undefined });
    }

    function openForm(row) {
        var isEdit = !!row;
        var html = '<div style="padding:18px 24px 0;"><form class="layui-form" lay-filter="qrForm">'
            + '<div class="layui-form-item"><label class="layui-form-label">分组</label>'
            + '<div class="layui-input-block"><input type="text" name="group_name" maxlength="30" class="layui-input" placeholder="选填，如：售前 / 售后" value="' + (isEdit ? esc(row.group_name) : '') + '"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">标题</label>'
            + '<div class="layui-input-block"><input type="text" name="title" maxlength="50" class="layui-input" placeholder="快捷回复列表展示的短标题" value="' + (isEdit ? esc(row.title) : '') + '"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">回复内容</label>'
            + '<div class="layui-input-block"><textarea name="content" maxlength="1000" class="layui-textarea" style="min-height:120px;" placeholder="点击后插入到输入框的完整回复文案">' + (isEdit ? esc(row.content) : '') + '</textarea></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">排序</label>'
            + '<div class="layui-input-block"><input type="number" name="sort" min="0" max="9999" class="layui-input" style="width:160px;" value="' + (isEdit ? row.sort : 0) + '"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">状态</label>'
            + '<div class="layui-input-block"><select name="status">'
            + '<option value="1"' + (!isEdit || row.status === 1 ? ' selected' : '') + '>启用</option>'
            + '<option value="0"' + (isEdit && row.status === 0 ? ' selected' : '') + '>停用</option>'
            + '</select></div></div>'
            + '</form></div>';

        layer.open({
            type: 1,
            title: isEdit ? '编辑快捷回复' : '新增快捷回复',
            area: ['560px', 'auto'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: html,
            btn: ['保存', '取消'],
            success: function (layero) {
                form.render(null, 'qrForm');
            },
            yes: function (index, layero) {
                var getVal = function (name) {
                    var $el = layero.find('[name="' + name + '"]');
                    return $el.length ? $el.val() : '';
                };
                var payload = {
                    group_name: String(getVal('group_name') || '').trim(),
                    title: String(getVal('title') || '').trim(),
                    content: String(getVal('content') || '').trim(),
                    sort: parseInt(getVal('sort'), 10) || 0,
                    status: parseInt(getVal('status'), 10) === 0 ? 0 : 1
                };
                if (!payload.title) { layer.msg('请填写标题', { icon: 2 }); return; }
                if (!payload.content) { layer.msg('请填写回复内容', { icon: 2 }); return; }

                layer.load(2);
                $.ajax({
                    url: isEdit ? API + '/quick-replies/' + row.id : API + '/quick-replies',
                    type: isEdit ? 'PUT' : 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify(payload),
                    success: function (res) {
                        layer.closeAll('loading');
                        if (res.code === 0) {
                            layer.close(index);
                            layer.msg(res.message || '保存成功', { icon: 1, time: 1200 }, function () { reload(); });
                        } else {
                            layer.msg(res.message || '保存失败', { icon: 2 });
                        }
                    },
                    error: function (xhr) {
                        layer.closeAll('loading');
                        if (xhr.status === 401) { return; }
                        layer.msg(ajaxErrorText(xhr, '保存失败'), { icon: 2 });
                    }
                });
            }
        });
    }

    function doDelete(row) {
        layer.confirm('确定删除快捷回复「' + esc(row.title) + '」吗？', {
            icon: 3, title: '删除快捷回复', btn: ['确定删除', '取消']
        }, function (index) {
            layer.close(index);
            $.ajax({
                url: API + '/quick-replies/' + row.id,
                type: 'DELETE',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg(res.message || '删除成功', { icon: 1, time: 1200 }, function () { reload(true); });
                    } else {
                        layer.msg(res.message || '删除失败', { icon: 2 });
                    }
                },
                error: function (xhr) {
                    if (xhr.status === 401) { return; }
                    layer.msg(ajaxErrorText(xhr, '删除失败'), { icon: 2 });
                }
            });
        });
    }

    form.on('submit(doSearch)', function (data) {
        searchWhere = { status: data.field.status || '', keyword: String(data.field.keyword || '').trim() };
        table.reload('qrTable', { where: searchWhere, page: { curr: 1 } });
        return false;
    });

    window.resetSearch = function () {
        form.val('searchForm', { status: '', keyword: '' });
        searchWhere = {};
        table.reload('qrTable', { where: searchWhere, page: { curr: 1 } });
    };
});
</script>
</body>
</html>