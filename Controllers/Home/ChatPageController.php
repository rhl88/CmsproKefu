<?php

namespace App\Apps\CmsproKefu\Controllers\Home;

use App\Apps\CmsproKefu\Services\ConfigService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * 在线客服 · 前台聊天页与挂件脚本
 */
class ChatPageController extends Controller
{
    public function __construct(private readonly ConfigService $config)
    {
    }

    /**
     * 独立聊天页 /kefu
     *
     * 支持 embed=1 时以嵌入模式展示（供悬浮挂件 iframe 使用，隐藏页面外框）。
     */
    public function index(Request $request)
    {
        $enabled = $this->config->isEnabled();

        return view('cmspro.kefu::Home.chat', [
            'enabled' => $enabled,
            'embed' => $request->boolean('embed'),
            'channel' => $request->input('channel') === 'widget' ? 'widget' : 'web',
            'agentId' => max(0, (int) $request->input('agent_id', 0)),
            'title' => (string) $this->config->get('site_title', '在线客服'),
            'color' => $this->safeColor((string) $this->config->get('widget_color', '#2563eb')),
            'avatar' => (string) $this->config->get('widget_avatar', ''),
            'welcome' => (string) $this->config->get('welcome_message', ''),
            'offlineMessage' => (string) $this->config->get('offline_message', ''),
            'workHoursEnabled' => $this->config->bool('work_hours_enabled', false),
            'inWorkTime' => $this->config->isWorkTime(),
        ]);
    }

    /**
     * 悬浮挂件脚本 /kefu/widget.js
     *
     * 任意页面引入一行 <script src="站点/kefu/widget.js" defer></script> 即可显示客服悬浮按钮。
     * 脚本按 /api/home/kefu/config 的配置决定是否显示、位置、主题色、头像。
     */
    public function widgetScript(Request $request)
    {
        $baseUrl = $request->getSchemeAndHttpHost();

        $js = <<<JS
(function () {
  'use strict';
  if (window.__cmsproKefuLoaded) { return; }
  window.__cmsproKefuLoaded = true;

  var BASE = __BASE__;
  var ICON_URL = __ICON__;
  var cfgUrl = BASE + '/api/home/kefu/config';

  function ready(fn) {
    if (document.readyState !== 'loading') { fn(); } else { document.addEventListener('DOMContentLoaded', fn); }
  }

  fetch(cfgUrl, { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      var cfg = res && res.data ? res.data : null;
      if (!cfg || !cfg.enabled || !cfg.widget || !cfg.widget.enabled) { return; }
      ready(function () { mount(cfg); });
    })
    .catch(function () {});

  function mount(cfg) {
    var w = cfg.widget;
    var z = 2147483000;

    var box = document.createElement('div');
    box.id = 'cmspro-kefu-widget';
    box.style.cssText = 'position:fixed;z-index:' + z + ';';

    if (w.position === 'left_bottom') { box.style.left = '20px'; box.style.bottom = '24px'; }
    else if (w.position === 'right_center') { box.style.right = '16px'; box.style.top = '50%'; box.style.transform = 'translateY(-50%)'; }
    else { box.style.right = '20px'; box.style.bottom = '24px'; }

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.setAttribute('aria-label', (cfg.site_title || '在线客服'));
    btn.style.cssText = 'width:56px;height:56px;border-radius:50%;border:none;cursor:pointer;padding:0;'
      + 'background:' + w.color + ';color:#fff;font-size:22px;box-shadow:0 6px 20px rgba(0,0,0,.18);'
      + 'display:flex;align-items:center;justify-content:center;transition:transform .15s ease;overflow:hidden;';
    btn.onmouseenter = function () { btn.style.transform = 'scale(1.06)'; };
    btn.onmouseleave = function () { btn.style.transform = 'scale(1)'; };

    if (w.avatar) {
      btn.innerHTML = '<img src="' + w.avatar.replace(/"/g, '&quot;') + '" style="width:100%;height:100%;object-fit:cover;display:block;" alt="">';
    } else {
      // 使用应用自带的 SVG 图标（Assets/icons/kefu-headset.svg），通过 mask 继承按钮文字色
      btn.innerHTML = '';
      var icon = document.createElement('span');
      icon.setAttribute('aria-hidden', 'true');
      icon.style.cssText = 'width:26px;height:26px;display:block;background-color:currentColor;'
        + '-webkit-mask:url("' + ICON_URL + '") center / contain no-repeat;'
        + 'mask:url("' + ICON_URL + '") center / contain no-repeat;';
      btn.appendChild(icon);
    }

    var panel = document.createElement('div');
    panel.style.cssText = 'position:absolute;bottom:70px;right:0;width:380px;height:600px;max-width:calc(100vw - 24px);max-height:calc(100vh - 100px);'
      + 'background:#fff;border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.22);overflow:hidden;display:none;';
    if (w.position === 'left_bottom') { panel.style.left = '0'; panel.style.right = 'auto'; }
    if (w.position === 'right_center') { panel.style.bottom = 'auto'; panel.style.top = '70px'; }

    var iframe = document.createElement('iframe');
    iframe.src = BASE + '/kefu?embed=1&channel=widget';
    iframe.style.cssText = 'width:100%;height:100%;border:none;';
    iframe.allow = 'clipboard-write';
    panel.appendChild(iframe);

    var opened = false;
    btn.addEventListener('click', function () {
      opened = !opened;
      panel.style.display = opened ? 'block' : 'none';
      if (opened) { iframe.contentWindow.postMessage({ type: 'kefu-open' }, '*'); }
    });

    window.addEventListener('message', function (e) {
      if (e && e.data && e.data.type === 'kefu-close') {
        opened = false;
        panel.style.display = 'none';
      }
    });

    box.appendChild(panel);
    box.appendChild(btn);
    document.body.appendChild(box);
  }
})();
JS;

        $js = str_replace('__BASE__', json_encode(rtrim($baseUrl, '/')), $js);
        $js = str_replace('__ICON__', json_encode(asset('apps/cmspro.kefu/icons/kefu-headset.svg')), $js);

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * 客服列表脚本 /kefu/agents.js?ids=1,2
     *
     * 按 URL 中的 ids 拉取 /api/home/kefu/agents，在脚本所在位置渲染所选客服卡片，
     * 展示头像、昵称与在线状态（在线/忙碌/离线），每 20 秒刷新一次状态。
     */
    public function agentListScript(Request $request)
    {
        $baseUrl = $request->getSchemeAndHttpHost();

        $raw = trim((string) $request->query('ids', ''));
        $ids = [];
        if ($raw !== '' && preg_match('/^\d+(,\s*\d+)*$/', $raw)) {
            foreach (explode(',', $raw) as $part) {
                $id = (int) trim($part);
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
            $ids = array_slice(array_values(array_unique($ids)), 0, 50);
        }
        $idsText = implode(',', $ids);

        $js = <<<'JS'
(function () {
  'use strict';
  var script = document.currentScript;
  if (!script) {
    var scripts = document.getElementsByTagName('script');
    for (var i = scripts.length - 1; i >= 0; i--) {
      if (scripts[i].src && scripts[i].src.indexOf('/kefu/agents.js') !== -1) { script = scripts[i]; break; }
    }
  }
  var BASE = __BASE__;
  var IDS = __IDS__;
  if (!IDS) { return; }

  var STATUS_META = {
    online: { label: '在线', color: '#16b777' },
    busy: { label: '忙碌', color: '#ffb800' },
    offline: { label: '离线', color: '#9ca3af' }
  };
  var apiUrl = BASE + '/api/home/kefu/agents?ids=' + encodeURIComponent(IDS);

  var box = document.createElement('div');
  box.className = 'cmspro-kefu-agents';
  box.setAttribute('data-kefu-agents', IDS);
  box.style.cssText = 'display:flex;flex-wrap:wrap;gap:12px;align-items:stretch;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;';

  function mount() {
    if (box.parentNode) { return; }
    if (script && script.parentNode) {
      script.parentNode.insertBefore(box, script);
    } else if (document.body) {
      document.body.appendChild(box);
    }
  }
  if (document.readyState !== 'loading') { mount(); }
  else { document.addEventListener('DOMContentLoaded', mount); }

  // ── 点击在线客服头像发起对话（弹窗内嵌聊天页，并携带指定客服 ID）──
  var chatModal = null;
  var chatFrame = null;

  function closeChat() {
    if (chatModal && chatModal.parentNode) { chatModal.parentNode.removeChild(chatModal); }
    chatModal = null;
    chatFrame = null;
  }

  function openChat(agentId) {
    var id = String(agentId == null ? '' : agentId);
    if (!/^\d+$/.test(id)) { return; }
    if (!chatModal) {
      chatModal = document.createElement('div');
      chatModal.className = 'cmspro-kefu-chat-modal';
      chatModal.style.cssText = 'position:fixed;inset:0;z-index:2147483001;background:rgba(15,23,42,.45);display:flex;align-items:center;justify-content:center;padding:16px;box-sizing:border-box;';
      var panel = document.createElement('div');
      panel.className = 'cmspro-kefu-chat-panel';
      panel.style.cssText = 'position:relative;width:400px;max-width:100%;height:640px;max-height:100%;background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.28);';
      chatFrame = document.createElement('iframe');
      chatFrame.className = 'cmspro-kefu-chat-frame';
      chatFrame.setAttribute('allow', 'clipboard-write');
      chatFrame.style.cssText = 'width:100%;height:100%;border:0;display:block;';
      panel.appendChild(chatFrame);
      chatModal.appendChild(panel);
      chatModal.addEventListener('click', function (e) { if (e.target === chatModal) { closeChat(); } });
      document.body.appendChild(chatModal);
    }
    chatFrame.src = BASE + '/kefu?embed=1&channel=widget&agent_id=' + encodeURIComponent(id);
  }

  window.addEventListener('message', function (e) {
    if (e && e.data && e.data.type === 'kefu-close') { closeChat(); }
  });

  function render(list) {
    while (box.firstChild) { box.removeChild(box.firstChild); }
    if (!list || !list.length) { return; }
    list.forEach(function (a) {
      var meta = STATUS_META[a.status] || STATUS_META.offline;
      var initial = String(a.nickname || '客').trim().charAt(0) || '客';

      var card = document.createElement('div');
      card.className = 'cmspro-kefu-agent';
      card.style.cssText = 'display:flex;align-items:center;gap:10px;min-width:170px;padding:10px 14px;background:#fff;border:1px solid #e5e7eb;border-radius:10px;box-shadow:0 2px 8px rgba(15,23,42,.05);box-sizing:border-box;';

      var nameText = String(a.nickname || '客服');
      var canChat = a.status === 'online' && /^\d+$/.test(String(a.id == null ? '' : a.id));
      var avatar = document.createElement(canChat ? 'button' : 'span');
      if (canChat) {
        avatar.type = 'button';
        avatar.className = 'cmspro-kefu-agent-avatar';
        avatar.title = '点击咨询';
        avatar.setAttribute('aria-label', '向' + nameText + '发起对话');
        avatar.addEventListener('click', function (e) { e.stopPropagation(); openChat(a.id); });
      }
      avatar.style.cssText = 'width:40px;height:40px;border-radius:50%;overflow:hidden;flex-shrink:0;background:#eef4ff;color:#2563eb;display:inline-flex;align-items:center;justify-content:center;font-size:15px;font-weight:600;'
        + (canChat ? 'border:0;padding:0;cursor:pointer;transition:box-shadow .15s ease;' : '');
      if (canChat) {
        avatar.onmouseenter = function () { avatar.style.boxShadow = '0 0 0 3px rgba(37,99,235,.18)'; };
        avatar.onmouseleave = function () { avatar.style.boxShadow = 'none'; };
      }
      if (a.avatar) {
        var img = document.createElement('img');
        img.alt = '';
        img.src = a.avatar;
        img.style.cssText = 'width:100%;height:100%;object-fit:cover;display:block;';
        img.onerror = function () {
          if (img.parentNode) { img.parentNode.removeChild(img); }
          avatar.textContent = initial;
        };
        avatar.appendChild(img);
      } else {
        avatar.textContent = initial;
      }

      var info = document.createElement('span');
      info.style.cssText = 'display:flex;flex-direction:column;gap:3px;min-width:0;';

      var name = document.createElement('span');
      name.className = 'cmspro-kefu-agent-name';
      name.textContent = a.nickname || '客服';
      name.style.cssText = 'font-size:14px;font-weight:600;color:#1f2937;line-height:1.4;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:140px;';

      var state = document.createElement('span');
      state.className = 'cmspro-kefu-agent-status';
      state.setAttribute('data-status', a.status || 'offline');
      state.style.cssText = 'display:inline-flex;align-items:center;gap:5px;font-size:12px;line-height:1.4;color:#6b7280;';

      var dot = document.createElement('i');
      dot.style.cssText = 'width:8px;height:8px;border-radius:50%;flex-shrink:0;background:' + meta.color + ';';
      var label = document.createElement('span');
      label.textContent = a.status_label || meta.label;

      state.appendChild(dot);
      state.appendChild(label);
      info.appendChild(name);
      info.appendChild(state);
      card.appendChild(avatar);
      card.appendChild(info);
      box.appendChild(card);
    });
  }

  function load() {
    if (document.hidden) { return; }
    fetch(apiUrl, { credentials: 'omit', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (res) {
        if (res && Number(res.code) === 0 && res.data) { render(res.data.agents || []); }
      })
      .catch(function () {});
  }

  function start() {
    mount();
    load();
    setInterval(load, 20000);
  }
  if (document.readyState !== 'loading') { start(); }
  else { document.addEventListener('DOMContentLoaded', start); }
})();
JS;

        $js = str_replace('__BASE__', json_encode(rtrim($baseUrl, '/')), $js);
        $js = str_replace('__IDS__', json_encode($idsText), $js);

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * 主题色安全处理：非法值回退默认蓝
     */
    protected function safeColor(string $color): string
    {
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) ? $color : '#2563eb';
    }
}