<?php
/**
 * 后台：图片管理与统计
 */
declare(strict_types=1);

require __DIR__ . '/inc/functions.php';
require __DIR__ . '/inc/partials.php';
boot();

if (!admin_exists() || !admin_logged()) {
    header('Location: ' . page_url('login'));
    exit;
}

$q    = trim((string) ($_GET['q'] ?? ''));
$sort = ($_GET['sort'] ?? 'new') === 'views' ? 'views' : 'new';
$page = max(1, (int) ($_GET['page'] ?? 1));
$per  = 24;

$total = store()->count($q);
$pages = max(1, (int) ceil($total / $per));
$page  = min($page, $pages);
$rows  = store()->listing($q, $sort, $per, ($page - 1) * $per);
$stats = format_stats(store()->stats());

$link = static function (array $override) use ($q, $sort, $page): string {
    $params = array_merge(['q' => $q, 'sort' => $sort, 'page' => $page], $override);
    $params = array_filter($params, static fn($v) => $v !== '' && $v !== null);
    return page_url('admin') . ($params ? '?' . http_build_query($params) : '');
};
?>
<?php mix_head('后台'); ?>
<?php mix_header('admin'); ?>

<main class="wrap">
  <section class="hero" style="padding:44px 0 0">
    <div class="chip r1"><i></i>管理后台</div>
    <h1 class="r1" style="font-size:clamp(26px,3vw,36px);margin-bottom:10px">图片与流量，一览无余。</h1>
    <p class="lead r2" style="margin-bottom:0">这里可以看到全部上传记录、访问次数与空间占用，也可以随时删除任意图片。</p>
  </section>

  <div class="board stats4 r3">
    <div class="card">
      <div class="top">
        <span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3.5" y="4.5" width="17" height="15" rx="3.2"/><circle cx="8.8" cy="9.6" r="1.4" fill="currentColor" stroke="none"/><path d="m5 16.6 4.2-4 3.3 3.1 2.6-2.5 4.4 4.2"/></svg></span>
        <span class="l">图片总数</span>
      </div>
      <div class="v"><?= number_format($stats['images']) ?><em>张</em></div>
    </div>
    <div class="card">
      <div class="top">
        <span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><ellipse cx="12" cy="6.4" rx="7.2" ry="3.1"/><path d="M4.8 6.4v5.6c0 1.7 3.2 3.1 7.2 3.1s7.2-1.4 7.2-3.1V6.4"/><path d="M4.8 12v5.6c0 1.7 3.2 3.1 7.2 3.1s7.2-1.4 7.2-3.1V12"/></svg></span>
        <span class="l">占用空间</span>
      </div>
      <div class="v"><?= e($stats['bytes_h']) ?><em>/ <?= e($stats['quota_h']) ?></em></div>
    </div>
    <div class="card">
      <div class="top">
        <span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 13.5h3.2l2-5.2 3.6 9.4 2.4-6.2 1.8 2H20.5"/></svg></span>
        <span class="l">本月请求</span>
      </div>
      <div class="v"><?= e($stats['month_views_h']) ?><em>次</em></div>
    </div>
    <div class="card">
      <div class="top">
        <span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V6M12 6 6.5 11.5M12 6l5.5 5.5"/></svg></span>
        <span class="l">今日新增</span>
      </div>
      <div class="v"><?= number_format($stats['today']) ?><em>张</em></div>
    </div>
  </div>

  <div class="panel r4">
    <div class="phead">
      <h2>全部图片</h2>
      <span class="cnt" id="totalLabel">共 <?= number_format($total) ?> 张</span>
      <span class="sp"></span>
      <form class="search" method="get" action="<?= e(page_url('admin')) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        <input name="q" value="<?= e($q) ?>" placeholder="搜索文件名" aria-label="搜索文件名">
        <?php if ($sort !== 'new'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
      </form>
      <div class="sorts">
        <a class="<?= $sort === 'new' ? 'on' : '' ?>" href="<?= e($link(['sort' => '', 'page' => 1])) ?>">最新</a>
        <a class="<?= $sort === 'views' ? 'on' : '' ?>" href="<?= e($link(['sort' => 'views', 'page' => 1])) ?>">最多访问</a>
      </div>
    </div>

    <?php if ($rows): ?>
      <div class="rows" id="rows">
        <div class="row head">
          <span>预览</span><span>文件名</span><span>大小</span><span>访问</span><span>上传时间</span><span></span>
        </div>
        <?php foreach ($rows as $row): $p = image_payload($row); ?>
          <div class="row" data-code="<?= e($p['code']) ?>">
            <span class="th"><img src="<?= e($p['thumb']) ?>" alt="" loading="lazy"></span>
            <div>
              <div class="nm"><?= e($p['name']) ?></div>
              <div class="sub"><span><?= e($p['width'] . ' × ' . $p['height']) ?></span><span class="mono"><?= e($p['code']) ?></span></div>
            </div>
            <span class="mt"><?= e($p['size_h']) ?><small><?= e($p['ext']) ?></small></span>
            <span class="mt views"><?= number_format($p['views']) ?><small>次</small></span>
            <span class="mt time"><?= e(date('Y-m-d', $p['created'])) ?><small><?= e(date('H:i', $p['created'])) ?></small></span>
            <div class="ops">
              <button type="button" data-copy="<?= e($p['url']) ?>" title="复制直链">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="9" y="9" width="11" height="11" rx="2.6"/><path d="M15 5.6A2.6 2.6 0 0 0 12.4 3H5.6A2.6 2.6 0 0 0 3 5.6v6.8A2.6 2.6 0 0 0 5.6 15"/></svg>
              </button>
              <button type="button" class="del" data-del="<?= e($p['code']) ?>" title="删除">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M9 7V5h6v2M6 7l1 13h10l1-13"/></svg>
              </button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if ($pages > 1): ?>
        <div class="pager">
          <a class="<?= $page <= 1 ? 'off' : '' ?>" href="<?= e($link(['page' => $page - 1])) ?>">上一页</a>
          <span>第 <?= $page ?> / <?= $pages ?> 页</span>
          <a class="<?= $page >= $pages ? 'off' : '' ?>" href="<?= e($link(['page' => $page + 1])) ?>">下一页</a>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <div style="padding:46px 20px;text-align:center;color:var(--muted);font-size:13px">
        <?= $q !== '' ? '没有匹配「' . e($q) . '」的图片' : '还没有上传过图片' ?>
      </div>
    <?php endif; ?>
  </div>

  <?php mix_footer(); ?>
</main>

<div class="toast" id="toast">已复制到剪贴板</div>
<script>window.MIX = { admin: true, api: { del: <?= json_encode(page_url('api/delete')) ?> } };</script>
<script>
  (function () {
    var tb = document.getElementById('theme');
    if (tb) tb.addEventListener('click', function () {
      var r = document.documentElement;
      r.dataset.theme = r.dataset.theme === 'dark' ? 'light' : 'dark';
      try { localStorage.setItem('mix-theme', r.dataset.theme); } catch (e) {}
    });

    var toast = document.getElementById('toast'), timer;
    function say(m) {
      toast.textContent = m;
      toast.classList.add('on');
      clearTimeout(timer);
      timer = setTimeout(function () { toast.classList.remove('on'); }, 1500);
    }
    function copy(text) {
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(function () { say('已复制到剪贴板'); });
      } else {
        var ta = document.createElement('textarea');
        ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        say('已复制到剪贴板');
      }
    }

    var rows = document.getElementById('rows');
    if (!rows) return;
    rows.addEventListener('click', function (e) {
      var cp = e.target.closest('[data-copy]');
      if (cp) { copy(cp.dataset.copy); return; }

      var del = e.target.closest('[data-del]');
      if (!del) return;
      var code = del.dataset.del;
      if (!confirm('删除后链接立即失效，确定删除这张图片吗？')) return;
      del.disabled = true;
      var endpoint = (window.MIX && window.MIX.api && window.MIX.api.del) || 'api/delete';
      fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ code: code })
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) throw new Error(res.error || '删除失败');
        var row = rows.querySelector('.row[data-code="' + code + '"]');
        if (row) row.remove();
        say('已删除');
        var label = document.getElementById('totalLabel');
        if (label && res.stats) label.textContent = '共 ' + Number(res.stats.images).toLocaleString('en-US') + ' 张';
      }).catch(function (err) {
        del.disabled = false;
        say(err.message || '删除失败');
      });
    });
  })();
</script>
</body>
</html>
