<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>无访问权限</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        body { background: whitesmoke; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
        .forbidden-box { background: #fff; border-radius: 12px; padding: 40px 36px; text-align: center; box-shadow: 0 6px 24px rgba(15, 23, 42, .08); max-width: 420px; }
        .forbidden-box .icon { font-size: 46px; color: #ffb800; margin-bottom: 14px; }
        .forbidden-box h2 { font-size: 18px; color: #333; margin: 0 0 10px; }
        .forbidden-box p { font-size: 13.5px; color: #5f5f5f; line-height: 1.7; margin: 0 0 18px; }
        .forbidden-box a { display: inline-block; padding: 8px 20px; border-radius: 6px; background: var(--global-primary-color); color: #fff; text-decoration: none; font-size: 13px; }
    </style>
</head>
<body>
<div class="forbidden-box">
    <div class="icon"><i class="fa fa-lock"></i></div>
    <h2>无访问权限</h2>
    <p>{{ $message ?? '您没有访问该页面的权限，请联系管理员分配在线客服相关权限。' }}</p>
    <a href="javascript:history.back();">返回上一页</a>
</div>
</body>
</html>