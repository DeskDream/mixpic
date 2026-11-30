<?php
/**
 * MIX图床 / MIX IMAGE HOST — 首页
 */
declare(strict_types=1);

require __DIR__ . '/inc/functions.php';
require __DIR__ . '/inc/partials.php';
boot();

$q    = trim((string) ($_GET['q'] ?? ''));
$sort = ($_GET['sort'] ?? 'new') === 'views' ? 'views' : 'new';
$per  = 20;

$rows  = store()->listing($q, $sort, $per, 0);
$total = store()->count($q);
$stats = format_stats(store()->stats());

// 首屏结果卡：有图时直接展示最近一张，避免刷新后又回到“等待上传”
$latest = $rows ? image_payload($rows[0]) : null;

$qBase = static function (array $override) use ($q, $sort): string {
    $params = array_merge(['q' => $q, 'sort' => $sort], $override);
    $params = array_filter($params, static fn($v) => $v !== '' && $v !== null);
    return page_url() . ($params ? '?' . http_build_query($params) : '') . '#gallery';
};

$deltaText = $stats['delta'] === null
    ? '近 7 天 ' . number_format(array_sum($stats['week_views'])) . ' 次'
    : '较上月 ' . ($stats['delta'] >= 0 ? '+' : '') . $stats['delta'] . '%';
?>
<?php mix_head('图片托管'); ?>
<?php mix_header(); ?>

<main class="wrap">
  <section class="hero" id="upload">
    <div class="grid">
      <div>
        <div class="chip r1"><i></i>免登录 · 即传即用</div>
        <h1 class="r1">图片放进来，<br><span class="accent">链接</span>拿回去。</h1>
        <p class="lead r2">拖一张图进来，立刻得到直链、Markdown、HTML 三种格式。原图不压缩，自动生成 WebP 副本与缩略图，链接永久有效。</p>

        <div class="upcard r3">
          <div class="drop" id="drop">
            <div class="ic">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 16V4M12 4 7.5 8.5M12 4l4.5 4.5"/><path d="M4 15v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>
              </svg>
            </div>
            <h3><span class="only-desktop">拖拽图片到这里</span><span class="only-mobile">选择图片上传</span></h3>
            <p>或点击选择文件<span class="kbd-tip">，也可以按 <span class="kbd">Ctrl</span> + <span class="kbd">V</span> 粘贴截图</span></p>
            <span class="btn solid" id="pickBtn">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
              选择图片
            </span>
          </div>
          <div class="limits">
            <span>单张 <?= e(human_size((int) cfg('max_size'))) ?></span>
            <span>支持批量</span>
            <span>JPG / PNG / GIF / WebP / AVIF</span>
          </div>
          <div class="upbar" id="upbar" hidden>
            <div class="t"><span id="upText">正在上传</span><b class="mono" id="upPct">0%</b></div>
            <div class="prog"><i id="upFill"></i></div>
          </div>
        </div>

        <div class="feats r4">
          <div class="feat"><span class="fi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 12.5 9 17.5 20 6.5"/></svg></span>原图保留</div>
          <div class="feat"><span class="fi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 3v18M3 12h18"/></svg></span>自动 WebP</div>
          <div class="feat"><span class="fi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 8v4.5l3 1.8"/></svg></span>永久直链</div>
        </div>
      </div>

      <div class="stage r4">
        <div class="result empty" id="resultEmpty"<?= $latest ? ' hidden' : '' ?>>
          <div class="shot">
            <span class="eic">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3.2" y="3.2" width="17.6" height="17.6" rx="5"/><circle cx="8.6" cy="8.6" r="1.5" fill="currentColor" stroke="none"/>
                <path d="m4 16.4 4.6-4.4 3.6 3.4 2.9-2.8 4.9 4.6"/>
              </svg>
            </span>
            <b>还没有上传</b>
            <small>把图片拖进左侧方框，直链会立刻出现在这里</small>
          </div>
          <div class="head">
            <span class="ok">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M4 12.5 9 17.5 20 6.5"/></svg>
            </span>
            <div style="min-width:0">
              <div class="nm">等待第一张图片</div>
              <div class="meta">原图保存 · 自动生成 WebP 副本</div>
            </div>
          </div>
          <div class="tabs">
            <button class="on" type="button">直链</button>
            <button type="button">Markdown</button>
            <button type="button">HTML</button>
            <button type="button">BBCode</button>
          </div>
          <div class="urlrow">
            <code><?= e(base_url()) ?>/i/1a2b3c4d/图片.jpg</code>
            <button class="copy" type="button" disabled>复制</button>
          </div>
        </div>

        <div class="result" id="resultCard"<?= $latest ? '' : ' hidden' ?>>
          <div class="shot">
            <img id="rImg" alt="<?= $latest ? e($latest['name']) : '' ?>"<?= $latest ? ' src="' . e($latest['thumb']) . '"' : '' ?>>
            <span class="tag" id="rTag"><?= $latest ? ($latest['has_webp'] ? 'WebP 副本已生成' : '原图已保存') : '已保存' ?></span>
          </div>
          <div class="head">
            <span class="ok">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M4 12.5 9 17.5 20 6.5"/></svg>
            </span>
            <div style="min-width:0">
              <div class="nm" id="rName"><?= $latest ? e($latest['name']) : '' ?></div>
              <div class="meta" id="rMeta"><?= $latest ? e($latest['width'] . ' × ' . $latest['height'] . ' · ' . $latest['size_h']) : '' ?></div>
            </div>
            <span class="r" id="rState"><?= $latest ? '最近上传' : '上传成功' ?></span>
          </div>
          <div class="tabs" id="rTabs">
            <button class="on" type="button" data-k="url">直链</button>
            <button type="button" data-k="md">Markdown</button>
            <button type="button" data-k="html">HTML</button>
            <button type="button" data-k="bb">BBCode</button>
            <button type="button" data-k="webp"<?= ($latest && $latest['has_webp']) ? '' : ' hidden' ?>>WebP</button>
          </div>
          <div class="urlrow">
            <code id="rUrl"><?= $latest ? e($latest['url']) : '' ?></code>
            <button class="copy" id="rCopy" type="button">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="9" y="9" width="11" height="11" rx="2.6"/><path d="M15 5.6A2.6 2.6 0 0 0 12.4 3H5.6A2.6 2.6 0 0 0 3 5.6v6.8A2.6 2.6 0 0 0 5.6 15"/></svg>
              复制
            </button>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="section" id="gallery">
    <div class="shead">
      <h2>最近上传</h2>
      <span class="cnt">共 <?= number_format($stats['images']) ?> 张<?= $q !== '' ? ' · 匹配 ' . number_format($total) . ' 张' : '' ?></span>
      <span class="sp"></span>
      <form class="search" method="get" action="<?= e(page_url()) ?>#gallery" role="search">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        <input name="q" value="<?= e($q) ?>" placeholder="搜索文件名" aria-label="搜索文件名">
        <?php if ($sort !== 'new'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
      </form>
      <div class="sorts">
        <a class="<?= $sort === 'new' ? 'on' : '' ?>" href="<?= e($qBase(['sort' => ''])) ?>">最新</a>
        <a class="<?= $sort === 'views' ? 'on' : '' ?>" href="<?= e($qBase(['sort' => 'views'])) ?>">最多访问</a>
      </div>
    </div>

    <?php if ($rows): ?>
      <div class="gal<?= count($rows) >= 5 ? ' big1' : '' ?><?= count($rows) >= 10 ? ' big2' : '' ?>" id="gal" data-count="<?= count($rows) ?>" data-total="<?= $total ?>" data-offset="<?= count($rows) ?>" data-q="<?= e($q) ?>" data-sort="<?= e($sort) ?>">
        <?php foreach ($rows as $row): $p = image_payload($row); ?>
          <figure class="g"
            data-code="<?= e($p['code']) ?>"
            data-name="<?= e($p['name']) ?>"
            data-url="<?= e($p['url']) ?>"
            data-md="<?= e($p['md']) ?>"
            data-webp="<?= $p['has_webp'] ? e($p['webp']) : '' ?>"
            data-orig="<?= e($p['url']) ?>?dl=1"
            data-meta="<?= e($p['width'] . ' × ' . $p['height'] . ' · ' . $p['ext'] . ' · ' . $p['size_h']) ?>"
            data-info="<?= e($p['width'] . ' × ' . $p['height'] . ' · ' . $p['ext'] . ' · ' . $p['size_h'] . ' · ' . number_format($p['views']) . ' 次访问') ?>">
            <img src="<?= e($p['thumb']) ?>" alt="<?= e($p['name']) ?>" loading="lazy">
            <div class="cap">
              <span class="nm"><?= e($p['name']) ?></span>
              <span class="sz"><?= e($p['size_h']) ?></span>
              <button type="button" title="复制直链" data-copy="<?= e($p['url']) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="9" y="9" width="11" height="11" rx="2.6"/><path d="M15 5.6A2.6 2.6 0 0 0 12.4 3H5.6A2.6 2.6 0 0 0 3 5.6v6.8A2.6 2.6 0 0 0 5.6 15"/></svg>
              </button>
              <button class="vbtn" type="button" title="查看大图">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 4h6v6M20 4l-7.5 7.5M10 20H4v-6M4 20l7.5-7.5"/></svg>
              </button>
            </div>
          </figure>
        <?php endforeach; ?>
      </div>
      <?php if ($total > count($rows)): ?>
        <div class="more-wrap">
          <button class="btn ghost" id="moreBtn" type="button">加载更多</button>
        </div>
      <?php endif; ?>
    <?php elseif ($q !== ''): ?>
      <div class="gal-empty">
        <span class="eic">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.6-3.6"/></svg>
        </span>
        <h3>没有找到「<?= e($q) ?>」</h3>
        <p>换个关键词试试，或者看看全部图片。</p>
        <a class="btn ghost" href="<?= e(page_url()) ?>#gallery">查看全部</a>
      </div>
    <?php else: ?>
      <div class="gal-empty">
        <span class="eic">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3.2" y="3.2" width="17.6" height="17.6" rx="5"/><circle cx="8.6" cy="8.6" r="1.5" fill="currentColor" stroke="none"/>
            <path d="m4 16.4 4.6-4.4 3.6 3.4 2.9-2.8 4.9 4.6"/>
          </svg>
        </span>
        <h3>图库还空着</h3>
        <p>上传第一张图片，它会立刻出现在这里，直链随取随用。</p>
        <button class="btn solid" type="button" data-pick>选择图片</button>
      </div>
    <?php endif; ?>

    <div class="board">
      <div class="card">
        <div class="top">
          <span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3.5" y="4.5" width="17" height="15" rx="3.2"/><circle cx="8.8" cy="9.6" r="1.4" fill="currentColor" stroke="none"/><path d="m5 16.6 4.2-4 3.3 3.1 2.6-2.5 4.4 4.2"/></svg></span>
          <span class="l">已托管图片</span>
        </div>
        <div class="v"><span id="sImages"><?= number_format($stats['images']) ?></span><em>张</em></div>
        <div class="foot">
          <span class="trend" id="sToday">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V6M12 6 6.5 11.5M12 6l5.5 5.5"/></svg>今日 +<?= number_format($stats['today']) ?>
          </span>
          <span class="bars" id="sBarsUp"><?= bar_html($stats['week_ups']) ?></span>
        </div>
      </div>
      <div class="card">
        <div class="top">
          <span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><ellipse cx="12" cy="6.4" rx="7.2" ry="3.1"/><path d="M4.8 6.4v5.6c0 1.7 3.2 3.1 7.2 3.1s7.2-1.4 7.2-3.1V6.4"/><path d="M4.8 12v5.6c0 1.7 3.2 3.1 7.2 3.1s7.2-1.4 7.2-3.1V12"/></svg></span>
          <span class="l">占用空间</span>
        </div>
        <div class="v"><span id="sBytes"><?= e($stats['bytes_h']) ?></span><em id="sQuota">/ <?= e($stats['quota_h']) ?></em></div>
        <div class="prog"><i id="sProg" style="width:<?= (float) $stats['pct'] ?>%"></i></div>
        <div class="prog-row"><span>已用 <span id="sPct"><?= (float) $stats['pct'] ?></span>%</span><span>可用 <span id="sFree"><?= e($stats['free_h']) ?></span></span></div>
      </div>
      <div class="card">
        <div class="top">
          <span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 13.5h3.2l2-5.2 3.6 9.4 2.4-6.2 1.8 2H20.5"/></svg></span>
          <span class="l">本月请求</span>
        </div>
        <div class="v"><span id="sViews"><?= e($stats['month_views_h']) ?></span><em>次</em></div>
        <div class="foot">
          <span class="trend" id="sDelta">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V6M12 6 6.5 11.5M12 6l5.5 5.5"/></svg><?= e($deltaText) ?>
          </span>
          <span class="bars" id="sBarsVw"><?= bar_html($stats['week_views']) ?></span>
        </div>
      </div>
    </div>
  </section>

  <?php mix_footer(); ?>
</main>

<input type="file" id="fileInput" accept="image/jpeg,image/png,image/gif,image/webp,image/avif" multiple hidden data-max="<?= (int) cfg('max_size') ?>">

<div class="lb" id="lb">
  <button class="x" id="lbx" type="button"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
  <div class="box">
    <div class="pic"><img id="lbImg" alt=""></div>
    <div class="info">
      <h4 id="lbName"></h4>
      <div class="sm" id="lbMeta"></div>
      <div class="lbf"><label>直链</label><div class="v"><input readonly id="lbUrl"><button type="button" id="lbCopy1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="9" y="9" width="11" height="11" rx="2.6"/><path d="M15 5.6A2.6 2.6 0 0 0 12.4 3H5.6A2.6 2.6 0 0 0 3 5.6v6.8A2.6 2.6 0 0 0 5.6 15"/></svg></button></div></div>
      <div class="lbf"><label>Markdown</label><div class="v"><input readonly id="lbMd"><button type="button" id="lbCopy2"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="9" y="9" width="11" height="11" rx="2.6"/><path d="M15 5.6A2.6 2.6 0 0 0 12.4 3H5.6A2.6 2.6 0 0 0 3 5.6v6.8A2.6 2.6 0 0 0 5.6 15"/></svg></button></div></div>
      <div class="lbf" id="lbWebpRow" hidden><label>WebP</label><div class="v"><input readonly id="lbWebp"><button type="button" id="lbCopy3"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="9" y="9" width="11" height="11" rx="2.6"/><path d="M15 5.6A2.6 2.6 0 0 0 12.4 3H5.6A2.6 2.6 0 0 0 3 5.6v6.8A2.6 2.6 0 0 0 5.6 15"/></svg></button></div></div>
      <div class="acts">
        <a class="btn solid" id="lbDl" href="#" download>下载原图</a>
        <button class="btn danger del" id="lbDel" type="button" hidden title="删除这张图片">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M9 7V5h6v2M6 7l1 13h10l1-13"/></svg>
        </button>
      </div>
    </div>
  </div>
</div>

<div class="toast" id="toast">已复制到剪贴板</div>
<script>window.MIX = { admin: <?= admin_logged() ? 'true' : 'false' ?>, latest: <?= json_encode($latest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>, api: {
  upload: <?= json_encode(page_url('api/upload')) ?>,
  list:   <?= json_encode(page_url('api/list')) ?>,
  del:    <?= json_encode(page_url('api/delete')) ?>,
  stats:  <?= json_encode(page_url('api/stats')) ?>
} };</script>
<script src="<?= e(asset_url('assets/js/app.js')) ?>"></script>
</body>
</html>
