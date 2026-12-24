<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>客服坐席</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .kefu-badge { display: inline-block; font-size: 12px; line-height: 1; padding: 4px 8px; border-radius: 4px; background: #e6e6e6; color: #5f5f5f; }
        .kefu-badge.s-online { background: rgba(22, 183, 119, .12); color: #16b777; }
        .kefu-badge.s-busy { background: rgba(255, 184, 0, .14); color: #ffb800; }
        .kefu-badge.s-offline { background: #e6e6e6; color: #5f5f5f; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition-duration: .01ms !important; animation-duration: .01ms !important; }
        }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">在线客服 · 客服坐席</div>
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="searchForm" onsubmit="return false;">
                <div class="layui-inline">
                    <div class="layui-input-inline" style="width:220px;">
                        <input type="text" name="keyword" placeholder="昵称 / 管理员账号" class="layui-input" autocomplete="off">
                    </div>
                </div>
                <div class="layui-inline">
                    <button class="layui-btn layui-btn-md" lay-submit lay-filter="doSearch">
                        <i class="layui-icon layui-icon-search"></i> 查询
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-body">
            <table id="agentTable" lay-filter="agentTable"></table>
        </div>
    </div>
</div>

<script type="text/html" id="tableToolbar">
    <div class="layui-btn-container">
        <button class="layui-btn layui-btn-normal layui-btn-sm" lay-event="add" data-permission="cmspro.kefu.agent">
            <i class="fa fa-plus" aria-hidden="true"></i> 新增坐席
        </button>
    </div>
</script>

<script type="text/html" id="statusTpl">
@verbatim
<span class="kefu-badge s-{{ d.status }}">{{ d.status_label || '' }}</span>
@endverbatim
</script>

<script type="text/html" id="adminTpl">
@verbatim
<div>{{ d.admin_name || '-' }}</div>
{{# if (d.admin_username) { }}<div style="font-size:11.5px;color:#5f5f5f;">{{ d.admin_username }}</div>{{# } }}
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'layer', 'jquery'], function () {
    var table = layui.table, form = layui.form, layer = layui.layer, $ = layui.jquery;
    var API = '/admin/cmspro/kefu/api';
    var ADMIN_OPTIONS = [];
    var CURRENT_TABLE_DATA = [];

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
        elem: '#agentTable',
        url: API + '/agents',
        method: 'get',
        where: searchWhere,
        skin: false,
        page: false,
        toolbar: '#tableToolbar',
        defaultToolbar: [],
        done: function () { hidePermButtons(); },
        parseData: function (res) {
            if (res.code === 0 && res.data) {
                ADMIN_OPTIONS = res.data.admins || [];
                CURRENT_TABLE_DATA = res.data.items || [];
            }
            return {
                code: res.code === 0 ? 0 : (res.code || 1),
                msg: res.message || '',
                count: res.data && res.data.items ? res.data.items.length : 0,
                data: res.data && res.data.items ? res.data.items : []
            };
        },
        cols: [[
            { field: 'nickname', title: '客服昵称', minWidth: 130, templet: function (d) { return esc(d.nickname || '-'); } },
            { field: 'admin_name', title: '管理员账号', minWidth: 140, templet: '#adminTpl' },
            { field: 'status_label', title: '状态', width: 90, align: 'center', templet: '#statusTpl' },
            { field: 'serving_count', title: '接待中/上限', width: 120, align: 'center', templet: function (d) { return d.serving_count + ' / ' + d.max_sessions; } },
            { field: 'total_sessions', title: '累计接待', width: 100, align: 'center' },
            { field: 'last_online_at', title: '最后活跃', width: 170, templet: function (d) { return d.last_online_at || '<span style="color:#5f5f5f;">-</span>'; } },
            { field: 'sort', title: '排序', width: 70, align: 'center' },
            { title: '操作', width: 130, align: 'center', fixed: 'right', templet: function () { return '<a class="layui-btn layui-btn-xs" lay-event="edit" data-permission="cmspro.kefu.agent">编辑</a><a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del" data-permission="cmspro.kefu.agent">删除</a>'; } }
        ]]
    });

    table.on('toolbar(agentTable)', function (obj) {
        if (obj.event === 'add') { openForm(null); }
    });
    table.on('tool(agentTable)', function (obj) {
        if (obj.event === 'edit') { openForm(obj.data); }
        if (obj.event === 'del') { doDelete(obj.data); }
    });

    function reload() {
        table.reload('agentTable', { where: searchWhere });
    }

    function openForm(row) {
        var isEdit = !!row;
        var curStatus = isEdit ? (row.status || 'offline') : 'offline';
        var statusOpts = '';
        [['online', '在线'], ['busy', '忙碌'], ['offline', '离线']].forEach(function (s) {
            statusOpts += '<option value="' + s[0] + '"' + (curStatus === s[0] ? ' selected' : '') + '>' + s[1] + '</option>';
        });

        var adminField = '';
        if (isEdit) {
            // 编辑时工作人员不允许变更：仍用 Layui 下拉渲染，置为禁用只读展示
            adminField = '<div class="layui-form-item"><label class="layui-form-label">工作人员</label>'
                + '<div class="layui-input-block"><select name="admin_id" lay-search disabled>'
                + '<option value="' + row.admin_id + '" selected>' + esc(row.admin_name + '（' + row.admin_username + '）') + '</option>'
                + '</select></div></div>';
        } else {
            if (!ADMIN_OPTIONS.length) {
                layer.msg('暂无可用工作人员，请先在「用户管理」中创建账号', { icon: 3 });
                return;
            }
            var opts = '<option value="">请选择工作人员（可输入搜索）</option>';
            ADMIN_OPTIONS.forEach(function (a) {
                opts += '<option value="' + a.id + '">' + esc(a.label) + '</option>';
            });
            adminField = '<div class="layui-form-item"><label class="layui-form-label">工作人员</label>'
                + '<div class="layui-input-block"><select name="admin_id" lay-search lay-verify="required">' + opts + '</select></div></div>';
        }

        var html = '<div style="padding:18px 24px 0;"><form class="layui-form" lay-filter="agentForm">'
            + adminField
            + '<div class="layui-form-item"><label class="layui-form-label">客服昵称</label>'
            + '<div class="layui-input-block"><input type="text" name="nickname" maxlength="50" class="layui-input" placeholder="留空则使用工作人员名称" value="' + (isEdit ? esc(row.nickname) : '') + '"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">初始状态</label>'
            + '<div class="layui-input-block"><select name="status" lay-search>' + statusOpts + '</select></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">接待上限</label>'
            + '<div class="layui-input-block"><input type="number" name="max_sessions" min="1" max="50" class="layui-input" style="width:160px;" value="' + (isEdit ? row.max_sessions : 5) + '"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">排序</label>'
            + '<div class="layui-input-block"><input type="number" name="sort" min="0" max="9999" class="layui-input" style="width:160px;" value="' + (isEdit ? row.sort : 0) + '"></div></div>'
            + '</form></div>';

        layer.open({
            type: 1,
            title: isEdit ? '编辑坐席' : '新增坐席',
            area: ['520px', 'auto'],
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: html,
            btn: ['保存', '取消'],
            success: function (layero) {
                form.render(null, 'agentForm');
            },
            yes: function (index, layero) {
                var getVal = function (name) {
                    var $el = layero.find('[name="' + name + '"]');
                    return $el.length ? $el.val() : '';
                };
                var payload = {
                    nickname: String(getVal('nickname') || '').trim(),
                    max_sessions: parseInt(getVal('max_sessions'), 10) || 0,
                    status: getVal('status') || 'offline',
                    sort: parseInt(getVal('sort'), 10) || 0
                };
                if (!isEdit) {
                    payload.admin_id = parseInt(getVal('admin_id'), 10) || 0;
                    if (!payload.admin_id) { layer.msg('请选择工作人员', { icon: 2 }); return; }
                }
                layer.load(2);
                $.ajax({
                    url: isEdit ? API + '/agents/' + row.id : API + '/agents',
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
        layer.confirm('确定删除坐席「' + esc(row.nickname || row.admin_name) + '」吗？', {
            icon: 3, title: '删除坐席', btn: ['确定删除', '取消']
        }, function (index) {
            layer.close(index);
            $.ajax({
                url: API + '/agents/' + row.id,
                type: 'DELETE',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg(res.message || '删除成功', { icon: 1, time: 1200 }, function () { reload(); });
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
        searchWhere = { keyword: String(data.field.keyword || '').trim() };
        table.reload('agentTable', { where: searchWhere });
        return false;
    });
});
</script>
</body>
</html>