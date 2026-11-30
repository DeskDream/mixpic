/* MIX图床 / MIX IMAGE HOST — 前台交互 */
(function () {
  'use strict';

  var scriptEl = document.currentScript || Array.prototype.slice.call(document.scripts).filter(function (s) {
    return /\/assets\/js\/app\.js/.test(s.src);
  })[0];
  var BASE = scriptEl ? scriptEl.src.replace(/\/assets\/js\/app\.js.*$/, '') : '';
  var MIX = window.MIX || {};
  var API = {
    upload: (MIX.api && MIX.api.upload) || (BASE + '/api/upload.php'),
    list: (MIX.api && MIX.api.list) || (BASE + '/api/list.php'),
    del: (MIX.api && MIX.api.del) || (BASE + '/api/delete.php')
  };

  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function fmt(n) { return Number(n || 0).toLocaleString('en-US'); }

  /* ---------- 主题 ---------- */
  var root = document.documentElement;
  var themeBtn = $('#theme');
  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
      try { localStorage.setItem('mix-theme', root.dataset.theme); } catch (e) {}
    });
  }

  /* ---------- 提示与复制 ---------- */
  var toast = $('#toast');
  var toastTimer;
  function say(msg) {
    if (!toast) return;
    toast.textContent = msg || '已复制到剪贴板';
    toast.classList.add('on');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toast.classList.remove('on'); }, 1600);
  }
  function copy(text) {
    if (!text) return;
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () { say('已复制到剪贴板'); }, fallback);
    } else {
      fallback();
    }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); } catch (e) {}
      document.body.removeChild(ta);
      say('已复制到剪贴板');
    }
  }

  /* ---------- 本地上传凭证 ---------- */
  var TOKEN_KEY = 'mix-tokens';
  function tokens() {
    try { return JSON.parse(localStorage.getItem(TOKEN_KEY) || '{}') || {}; } catch (e) { return {}; }
  }
  function saveToken(code, token) {
    var t = tokens();
    t[code] = token;
    var keys = Object.keys(t);
    if (keys.length > 200) { keys.slice(0, keys.length - 200).forEach(function (k) { delete t[k]; }); }
    try { localStorage.setItem(TOKEN_KEY, JSON.stringify(t)); } catch (e) {}
  }
  function dropToken(code) {
    var t = tokens();
    delete t[code];
    try { localStorage.setItem(TOKEN_KEY, JSON.stringify(t)); } catch (e) {}
  }

  /* ---------- 上传 ---------- */
  var input = $('#fileInput');
  var drop = $('#drop');
  var pickBtn = $('#pickBtn');
  var upbar = $('#upbar');
  var upText = $('#upText');
  var upPct = $('#upPct');
  var upFill = $('#upFill');
  var maxSize = input ? parseInt(input.dataset.max || '0', 10) || 20 * 1024 * 1024 : 20 * 1024 * 1024;
  var busy = false;

  function pick() {
    if (input) input.click();
  }
  $$('[data-pick]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); pick(); }); });
  if (pickBtn) pickBtn.addEventListener('click', function (e) { e.stopPropagation(); pick(); });
  if (drop) drop.addEventListener('click', pick);
  if (input) {
    input.addEventListener('change', function () {
      uploadFiles(input.files);
      input.value = '';
    });
  }

  if (drop) {
    ['dragenter', 'dragover'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); });
    });
    ['dragleave', 'dragend'].forEach(function (ev) {
      drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('over'); });
    });
    drop.addEventListener('drop', function (e) { e.preventDefault(); drop.classList.remove('over'); });
  }
  ['dragenter', 'dragover', 'drop'].forEach(function (ev) {
    document.addEventListener(ev, function (e) { e.preventDefault(); });
  });
  document.addEventListener('drop', function (e) {
    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
      uploadFiles(e.dataTransfer.files);
    }
  });
  document.addEventListener('paste', function (e) {
    if (!e.clipboardData) return;
    var files = Array.prototype.slice.call(e.clipboardData.files || []).filter(function (f) {
      return /^image\//.test(f.type);
    });
    if (files.length) { e.preventDefault(); uploadFiles(files); }
  });

  function setProgress(pct, text) {
    if (!upbar) return;
    upbar.hidden = false;
    upFill.style.width = Math.max(2, Math.min(100, pct)) + '%';
    upPct.textContent = Math.round(pct) + '%';
    if (text) upText.textContent = text;
  }

  function uploadFiles(fileList) {
    if (busy) { say('正在上传，请稍候'); return; }
    var files = Array.prototype.slice.call(fileList || []).filter(function (f) {
      return /^image\//.test(f.type) || /\.(jpe?g|png|gif|webp|avif)$/i.test(f.name);
    });
    if (!files.length) { say('请选择图片文件'); return; }

    var tooBig = files.filter(function (f) { return f.size > maxSize; });
    if (tooBig.length) {
      say(tooBig[0].name + ' 超过单张大小限制');
      return;
    }
    if (files.length > 20) {
      say('一次最多上传 20 张');
      files = files.slice(0, 20);
    }

    busy = true;
    var fd = new FormData();
    files.forEach(function (f) { fd.append('files[]', f, f.name); });
    setProgress(3, files.length > 1 ? '正在上传 ' + files.length + ' 张图片' : '正在上传');

    var xhr = new XMLHttpRequest();
    xhr.open('POST', API.upload);
    xhr.upload.onprogress = function (e) {
      if (e.lengthComputable) { setProgress(e.loaded / e.total * 94); }
    };
    xhr.onload = function () {
      busy = false;
      var res = null;
      try { res = JSON.parse(xhr.responseText); } catch (e) {}
      if (!res || !res.ok) {
        setProgress(100, '上传失败');
        setTimeout(function () { if (upbar) upbar.hidden = true; }, 1600);
        say((res && res.error) || '上传失败，请重试');
        return;
      }
      setProgress(100, '上传完成');
      setTimeout(function () { if (upbar) upbar.hidden = true; }, 900);

      res.items.forEach(function (item) {
        saveToken(item.code, item.token);
        addCard(item, true);
      });
      showResult(res.items[res.items.length - 1]);
      if (res.errors && res.errors.length) say(res.errors[0]);
      else say(res.items.length > 1 ? '已上传 ' + res.items.length + ' 张' : '上传成功');
      if (res.stats) applyStats(res.stats);
    };
    xhr.onerror = function () {
      busy = false;
      setProgress(100, '网络异常');
      setTimeout(function () { if (upbar) upbar.hidden = true; }, 1600);
      say('网络异常，上传失败');
    };
    setProgress(5);
    xhr.send(fd);
  }

  /* ---------- 结果卡 ---------- */
  var lastItem = null;
  var lastFormats = {};
  var activeKey = 'url';

  function showResult(item, label) {
    lastItem = item;
    var empty = $('#resultEmpty');
    var card = $('#resultCard');
    if (!empty || !card) return;
    empty.hidden = true;
    card.hidden = false;
    $('#rImg').src = item.thumb || item.url;
    $('#rImg').alt = item.name;
    $('#rName').textContent = item.name;
    $('#rMeta').textContent = item.width + ' × ' + item.height + ' · ' + item.size_h + (label ? '' : ' · 刚刚');
    $('#rTag').textContent = item.has_webp ? 'WebP 副本已生成' : '原图已保存 · 未生成 WebP';
    var state = $('#rState');
    if (state) state.textContent = label || '上传成功';
    var webpTab = $('#rTabs button[data-k="webp"]');
    if (webpTab) webpTab.hidden = !item.has_webp;

    var alt = item.name.replace(/\.[^.]+$/, '');
    lastFormats = {
      url: item.url,
      md: '![' + alt + '](' + item.url + ')',
      html: '<img src="' + item.url + '" alt="' + alt + '">',
      bb: '[img]' + item.url + '[/img]',
      webp: item.has_webp ? item.webp : ''
    };
    activeKey = 'url';
    $$('#rTabs button').forEach(function (b) { b.classList.toggle('on', b.dataset.k === activeKey); });
    $('#rUrl').textContent = lastFormats[activeKey];
  }
  if (window.MIX && MIX.latest) {
    showResult(MIX.latest, '最近上传');
  }

  var rTabs = $('#rTabs');
  if (rTabs) {
    rTabs.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-k]');
      if (!b) return;
      activeKey = b.dataset.k;
      $$('#rTabs button').forEach(function (x) { x.classList.toggle('on', x === b); });
      $('#rUrl').textContent = lastFormats[activeKey] || '';
    });
  }
  var rCopy = $('#rCopy');
  if (rCopy) {
    rCopy.addEventListener('click', function () {
      copy(lastFormats[activeKey]);
      var html = rCopy.innerHTML;
      rCopy.classList.add('done');
      rCopy.textContent = '已复制';
      setTimeout(function () { rCopy.classList.remove('done'); rCopy.innerHTML = html; }, 1500);
    });
  }
  var rImg = $('#rImg');
  if (rImg) {
    rImg.addEventListener('click', function () {
      if (lastItem) openLb({
        code: lastItem.code,
        name: lastItem.name,
        url: lastItem.url,
        md: lastItem.md,
        webp: lastItem.has_webp ? lastItem.webp : '',
        orig: lastItem.url + '?dl=1',
        info: lastItem.width + ' × ' + lastItem.height + ' · ' + lastItem.ext + ' · ' + lastItem.size_h,
        thumb: lastItem.thumb || lastItem.url
      });
    });
    rImg.style.cursor = 'zoom-in';
  }

  /* ---------- 图库 ---------- */
  var gal = $('#gal');
  var gallery = $('#gallery');

  function svgCopy() {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="9" y="9" width="11" height="11" rx="2.6"/><path d="M15 5.6A2.6 2.6 0 0 0 12.4 3H5.6A2.6 2.6 0 0 0 3 5.6v6.8A2.6 2.6 0 0 0 5.6 15"/></svg>';
  }
  function svgView() {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 4h6v6M20 4l-7.5 7.5M10 20H4v-6M4 20l7.5-7.5"/></svg>';
  }

  function addCard(item, prepend) {
    if (!gallery) return;
    if (!gal) {
      var emptyBlock = $('.gal-empty', gallery);
      if (emptyBlock) emptyBlock.remove();
      gal = document.createElement('div');
      gal.className = 'gal';
      gal.id = 'gal';
      gal.dataset.count = '0';
      gal.dataset.offset = '0';
      gal.dataset.q = '';
      gal.dataset.sort = 'new';
      gallery.insertBefore(gal, $('.board', gallery));
    }
    var info = item.width + ' × ' + item.height + ' · ' + item.ext + ' · ' + item.size_h + ' · ' + fmt(item.views) + ' 次访问';
    var el = document.createElement('figure');
    el.className = 'g new';
    el.dataset.code = item.code;
    el.dataset.name = item.name;
    el.dataset.url = item.url;
    el.dataset.md = item.md;
    el.dataset.webp = item.has_webp ? item.webp : '';
    el.dataset.orig = item.url + '?dl=1';
    el.dataset.meta = item.width + ' × ' + item.height + ' · ' + item.ext + ' · ' + item.size_h;
    el.dataset.info = info;
    el.innerHTML =
      '<img src="' + item.thumb + '" alt="" loading="lazy">' +
      '<div class="cap">' +
        '<span class="nm"></span><span class="sz"></span>' +
        '<button type="button" title="复制直链">' + svgCopy() + '</button>' +
        '<button class="vbtn" type="button" title="查看大图">' + svgView() + '</button>' +
      '</div>';
    $('.nm', el).textContent = item.name;
    $('.sz', el).textContent = item.size_h;
    $('.cap button', el).dataset.copy = item.url;

    if (prepend) {
      gal.insertBefore(el, gal.firstChild);
    } else {
      gal.appendChild(el);
    }
    gal.dataset.count = gal.children.length;
    gal.classList.toggle('big1', gal.children.length >= 5);
    gal.classList.toggle('big2', gal.children.length >= 10);
    gal.dataset.offset = String((parseInt(gal.dataset.offset, 10) || 0) + 1);
  }

  if (gal) {
    gal.addEventListener('click', function (e) {
      var c = e.target.closest('[data-copy]');
      if (c) { e.stopPropagation(); copy(c.dataset.copy); return; }
      var g = e.target.closest('.g');
      if (g) {
        openLb({
          code: g.dataset.code,
          name: g.dataset.name,
          url: g.dataset.url,
          md: g.dataset.md,
          webp: g.dataset.webp || '',
          orig: g.dataset.orig,
          info: g.dataset.info,
          thumb: $('img', g).currentSrc || $('img', g).src,
          el: g
        });
      }
    });
  }

  /* ---------- 加载更多 ---------- */
  var moreBtn = $('#moreBtn');
  if (moreBtn) {
    moreBtn.addEventListener('click', function () {
      var btn = moreBtn;
      var offset = parseInt(gal.dataset.offset, 10) || 0;
      var q = gal.dataset.q || '';
      var sort = gal.dataset.sort || 'new';
      btn.disabled = true;
      btn.textContent = '加载中…';
      fetch(API.list + '?q=' + encodeURIComponent(q) + '&sort=' + sort + '&limit=20&offset=' + offset)
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res.ok) throw new Error(res.error || '加载失败');
          res.items.forEach(function (it) { addCard(it, false); });
          btn.disabled = false;
          btn.textContent = '加载更多';
          if (!res.has_more && btn.parentNode) btn.parentNode.remove();
        })
        .catch(function (err) {
          btn.disabled = false;
          btn.textContent = '加载更多';
          say(err.message || '加载失败');
        });
    });
  }

  /* ---------- 灯箱 ---------- */
  var lb = $('#lb');
  var lbData = null;

  function canDelete(code) {
    return MIX.admin === true || !!tokens()[code];
  }

  function openLb(data) {
    if (!lb) return;
    lbData = data;
    $('#lbImg').src = data.url;
    $('#lbName').textContent = data.name;
    $('#lbMeta').textContent = data.info || '';
    $('#lbUrl').value = data.url;
    $('#lbMd').value = data.md || '';
    var wpRow = $('#lbWebpRow');
    var wpInput = $('#lbWebp');
    if (wpRow && wpInput) {
      wpRow.hidden = !data.webp;
      wpInput.value = data.webp || '';
    }
    var dl = $('#lbDl');
    if (dl) dl.href = data.orig || data.url;
    var del = $('#lbDel');
    if (del) del.hidden = !canDelete(data.code);
    lb.classList.add('on');
  }
  function closeLb() {
    if (lb) lb.classList.remove('on');
    lbData = null;
  }
  if (lb) {
    $('#lbx').addEventListener('click', closeLb);
    lb.addEventListener('click', function (e) { if (e.target === lb) closeLb(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeLb(); });
    $('#lbCopy1').addEventListener('click', function () { copy($('#lbUrl').value); });
    $('#lbCopy2').addEventListener('click', function () { copy($('#lbMd').value); });
    var lbCopy3 = $('#lbCopy3');
    if (lbCopy3) lbCopy3.addEventListener('click', function () { copy($('#lbWebp').value); });
    var lbDel = $('#lbDel');
    if (lbDel) {
      lbDel.addEventListener('click', function () {
        if (!lbData || !confirm('删除后这张图的链接会立即失效，确定删除吗？')) return;
        deleteImage(lbData.code);
      });
    }
  }

  function deleteImage(code) {
    var token = tokens()[code] || '';
    fetch(API.del, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ code: code, token: token })
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res.ok) throw new Error(res.error || '删除失败');
      var el = document.querySelector('.g[data-code="' + code + '"]');
      if (el) el.remove();
      dropToken(code);
      closeLb();
      say('已删除');
      if (res.stats) applyStats(res.stats);
      var grid = $('#gal');
      if (grid && grid.children.length === 0) {
        setTimeout(function () { location.reload(); }, 400);
      }
    }).catch(function (err) {
      say(err.message || '删除失败');
    });
  }

  /* ---------- 数据卡 ---------- */
  function barsHtml(values) {
    var max = Math.max.apply(null, values.concat([1]));
    return values.map(function (v) {
      var h = Math.max(8, Math.round((Number(v) || 0) / max * 100));
      return '<i style="height:' + h + '%"></i>';
    }).join('');
  }
  var UP_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V6M12 6 6.5 11.5M12 6l5.5 5.5"/></svg>';

  function applyStats(s) {
    if (!s) return;
    var set = function (id, val) { var el = document.getElementById(id); if (el) el.textContent = val; };
    set('sImages', fmt(s.images));
    var todayEl = $('#sToday');
    if (todayEl) todayEl.innerHTML = UP_SVG + '今日 +' + fmt(s.today);
    var barsUp = $('#sBarsUp');
    if (barsUp) barsUp.innerHTML = barsHtml(s.week_ups || []);
    set('sBytes', s.bytes_h);
    set('sQuota', '/ ' + s.quota_h);
    set('sPct', s.pct);
    set('sFree', s.free_h);
    var prog = $('#sProg');
    if (prog) prog.style.width = s.pct + '%';
    set('sViews', s.month_views_h);
    var delta = $('#sDelta');
    if (delta) {
      var txt = s.delta === null
        ? '近 7 天 ' + fmt((s.week_views || []).reduce(function (a, b) { return a + b; }, 0)) + ' 次'
        : '较上月 ' + (s.delta >= 0 ? '+' : '') + s.delta + '%';
      delta.innerHTML = UP_SVG + txt;
    }
    var barsVw = $('#sBarsVw');
    if (barsVw) barsVw.innerHTML = barsHtml(s.week_views || []);
    var cnt = $('.shead .cnt');
    if (cnt && gal && !gal.dataset.q) cnt.textContent = '共 ' + fmt(s.images) + ' 张';
  }
})();
