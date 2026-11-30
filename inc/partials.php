<?php
/**
 * 页面骨架片段
 */
declare(strict_types=1);

function mix_head(string $title): void
{
    $site = (string) cfg('site_name', 'MIX图床');
    $full = $title === '' ? $site . ' · MIX IMAGE HOST' : $title . ' · ' . $site;
    ?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($full) ?></title>
<meta name="description" content="<?= e($site) ?>，免费图片托管：拖进来就得到直链、Markdown 与 HTML，原图保留并自动生成 WebP。">
<link rel="stylesheet" href="<?= e(asset_url('assets/css/app.css')) ?>">
<script>
  try { var t = localStorage.getItem('mix-theme'); if (t) document.documentElement.dataset.theme = t; } catch (e) {}
</script>
</head>
<body>
    <?php
}

/**
 * @param string $mode home = 前台；admin = 后台；bare = 仅品牌与主题按钮
 */
function mix_header(string $mode = 'home'): void
{
    $site   = (string) cfg('site_name', 'MIX图床');
    $siteEn = (string) cfg('site_name_en', 'MIX IMAGE HOST');
    $theme  = '<button class="icon-btn" id="theme" type="button" title="切换深浅色">'
        . '<svg class="ico-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">'
        . '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.2 5.2l1.4 1.4M17.4 17.4l1.4 1.4M18.8 5.2l-1.4 1.4M6.6 17.4l-1.4 1.4"/></svg>'
        . '<svg class="ico-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">'
        . '<path d="M20.5 14.6A8.6 8.6 0 0 1 9.4 3.5 8.6 8.6 0 1 0 20.5 14.6Z"/></svg>'
        . '</button>';
    ?>
<header>
  <div class="wrap nav">
    <a class="brand" href="<?= e(page_url()) ?>">
      <span class="mk">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
          <rect x="3.2" y="3.2" width="17.6" height="17.6" rx="5"/><circle cx="8.6" cy="8.6" r="1.5" fill="currentColor" stroke="none"/>
          <path d="m4 16.4 4.6-4.4 3.6 3.4 2.9-2.8 4.9 4.6"/>
        </svg>
      </span>
      <div><?= e($site) ?><small><?= e($siteEn) ?></small></div>
    </a>
    <?php if ($mode === 'home'): ?>
      <a class="lnk" href="<?= e(page_url()) ?>#gallery">图库</a>
      <a class="lnk" href="<?= e(page_url()) ?>#upload">上传</a>
      <span class="sp"></span>
      <?= $theme ?>
      <?php if (admin_logged()): ?>
        <a class="btn ghost" href="<?= e(page_url('admin')) ?>">后台</a>
      <?php else: ?>
        <a class="btn ghost" href="<?= e(page_url('login')) ?>">登录</a>
      <?php endif; ?>
      <button class="btn solid" type="button" data-pick>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 16.5V4.5M12 4.5 7.8 8.7M12 4.5l4.2 4.2"/><path d="M4 15.5v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>
        </svg>
        上传图片
      </button>
    <?php elseif ($mode === 'admin'): ?>
      <span class="sp"></span>
      <?= $theme ?>
      <a class="btn ghost" href="<?= e(page_url('settings')) ?>">设置</a>
      <a class="btn ghost nav-back" href="<?= e(page_url()) ?>">返回首页</a>
      <a class="btn ghost" href="<?= e(page_url('logout')) ?>">退出登录</a>
    <?php else: ?>
      <span class="sp"></span>
      <?= $theme ?>
    <?php endif; ?>
  </div>
</header>
    <?php
}

function mix_footer(): void
{
    $site = (string) cfg('site_name', 'MIX图床');
    ?>
<footer>
  <span><?= e($site) ?> · 一个不打扰你的图床</span>
  <span>原图保留 · 自动 WebP · 永久直链 · <?= e(store()->driver() === 'sqlite' ? 'SQLite' : 'JSON') ?> 索引</span>
</footer>
    <?php
}

/** 数据卡里的迷你柱状图 */
function bar_html(array $values): string
{
    $max = max(1, max($values ?: [0]));
    $out = '';
    foreach ($values as $v) {
        $h = max(8, (int) round(((int) $v) / $max * 100));
        $out .= '<i style="height:' . $h . '%"></i>';
    }
    return $out;
}
