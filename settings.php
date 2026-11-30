<?php
/**
 * 后台设置：写入 data/settings.json，覆盖 config.php 的默认值
 */
declare(strict_types=1);

require __DIR__ . '/inc/functions.php';
require __DIR__ . '/inc/partials.php';
boot();

if (!admin_exists() || !admin_logged()) {
    header('Location: ' . page_url('login'));
    exit;
}

$errors = [];
$saved  = isset($_GET['saved']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $errors[] = '页面已过期，请重新提交';
    } else {
        $name    = trim((string) ($_POST['site_name'] ?? ''));
        $nameEn  = trim((string) ($_POST['site_name_en'] ?? ''));
        $baseUrl = trim((string) ($_POST['base_url'] ?? ''));
        $quotaGb = (float) ($_POST['quota_gb'] ?? 0);
        $maxMb   = (int) ($_POST['max_size_mb'] ?? 0);
        $rate    = (int) ($_POST['rate_limit'] ?? 0);
        $thumb   = (int) ($_POST['thumb_size'] ?? 0);
        $style   = ($_POST['link_style'] ?? 'path') === 'query' ? 'query' : 'path';

        if ($name === '' || str_len($name) > 24) {
            $errors[] = '站点名称需要 1–24 个字符';
        }
        if (str_len($nameEn) > 40) {
            $errors[] = '英文名最长 40 个字符';
        }
        if ($baseUrl !== '' && !preg_match('#^https?://[^\s/?\#]+(/[^\s?\#]*)?$#i', $baseUrl)) {
            $errors[] = '直链域名格式不对，例如 https://img.example.com';
        }
        if ($quotaGb < 0.1 || $quotaGb > 102400) {
            $errors[] = '空间额度需要 0.1–102400 GB';
        }
        if ($maxMb < 1 || $maxMb > 200) {
            $errors[] = '单张上限需要 1–200 MB';
        }
        if ($rate < 1 || $rate > 2000) {
            $errors[] = '每小时上传上限需要 1–2000 张';
        }
        if ($thumb < 240 || $thumb > 2560) {
            $errors[] = '缩略图最长边需要 240–2560 像素';
        }

        $threshold = (float) ($_POST['mod_threshold'] ?? 0.6);
        if ($threshold < 0.1 || $threshold > 1) {
            $errors[] = '审核阈值需要 0.1–1 之间';
        }
        $seUser   = trim((string) ($_POST['se_user'] ?? ''));
        $seSecret = trim((string) ($_POST['se_secret'] ?? ''));
        if (!empty($_POST['moderation']) && ($seUser === '' || ($seSecret === '' && (string) cfg('se_secret', '') === ''))) {
            $errors[] = '开启图片审核需要填写 Sightengine 的 API User 与 Secret';
        }
        if (!empty($_POST['moderation']) && !function_exists('curl_init') && !ini_get('allow_url_fopen')) {
            $errors[] = '服务器未启用 cURL 也未开启 allow_url_fopen，无法调用审核接口';
        }

        if (!$errors) {
            try {
                $patch = [
                    'site_name'    => $name,
                    'site_name_en' => $nameEn !== '' ? $nameEn : 'MIX IMAGE HOST',
                    'base_url'     => rtrim($baseUrl, '/'),
                    'quota_bytes'  => (int) round($quotaGb * 1073741824),
                    'max_size'     => $maxMb * 1048576,
                    'rate_limit'   => $rate,
                    'thumb_size'   => $thumb,
                    'link_style'   => $style,
                    'clean_urls'   => !empty($_POST['clean_urls']),
                    'webp_copy'    => !empty($_POST['webp_copy']),
                    'thumbnails'   => !empty($_POST['thumbnails']),
                    'moderation'   => !empty($_POST['moderation']),
                    'se_user'      => $seUser,
                    'mod_threshold' => round($threshold, 2),
                    'mod_mode'     => (string) ($_POST['mod_mode'] ?? 'block') === 'log' ? 'log' : 'block',
                ];
                // 密钥留空表示不修改，避免把已有密钥覆盖成空
                if ($seSecret !== '') {
                    $patch['se_secret'] = $seSecret;
                }
                settings_save($patch);

                $wordFile = data_dir() . '/words.txt';
                if (@file_put_contents($wordFile, (string) ($_POST['words'] ?? ''), LOCK_EX) === false) {
                    throw new RuntimeException('敏感词库写入失败，请检查 data 目录权限');
                }

                header('Location: ' . page_url('settings') . '?saved=1');
                exit;
            } catch (Throwable $ex) {
                $errors[] = $ex->getMessage();
            }
        }
    }
}

$cur = cfg();
$v   = [
    'site_name'    => (string) $cur['site_name'],
    'site_name_en' => (string) $cur['site_name_en'],
    'base_url'     => (string) $cur['base_url'],
    'quota_gb'     => round((int) $cur['quota_bytes'] / 1073741824, 2),
    'max_size_mb'  => (int) round((int) $cur['max_size'] / 1048576),
    'rate_limit'   => (int) $cur['rate_limit'],
    'thumb_size'   => (int) $cur['thumb_size'],
    'link_style'   => (string) $cur['link_style'],
    'clean_urls'   => !empty($cur['clean_urls']),
    'webp_copy'    => !empty($cur['webp_copy']),
    'thumbnails'   => !empty($cur['thumbnails']),
    'moderation'   => !empty($cur['moderation']),
    'se_user'      => (string) $cur['se_user'],
    'mod_threshold' => (string) $cur['mod_threshold'],
    'mod_mode'     => (string) $cur['mod_mode'],
    'words'        => is_file(data_dir() . '/words.txt')
        ? (string) file_get_contents(data_dir() . '/words.txt')
        : implode("\n", array_map('strval', (array) cfg('bad_words', []))),
];

$hasSecret = (string) cfg('se_secret', '') !== '';
if ($errors && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $v = array_merge($v, array_map(static fn($x) => is_string($x) ? trim($x) : $x, $_POST));
}

$gdWebp = function_exists('imagewebp');
?>
<?php mix_head('设置'); ?>
<?php mix_header('admin'); ?>

<main class="wrap">
  <section class="hero" style="padding:44px 0 0">
    <div class="chip r1"><i></i>站点设置</div>
    <h1 class="r1" style="font-size:clamp(26px,3vw,36px);margin-bottom:10px">把这里调成你的样子。</h1>
    <p class="lead r2" style="margin-bottom:0">保存后立即生效，写入 <span class="mono">data/settings.json</span>；<span class="mono">inc/config.php</span> 只作为出厂默认值保留。</p>
  </section>

  <?php if ($saved): ?>
    <div class="flash">设置已保存</div>
  <?php endif; ?>
  <?php foreach ($errors as $err): ?>
    <div class="flash err"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form class="panel r4" method="post" action="<?= e(page_url('settings')) ?>">
    <div class="phead">
      <h2>基础信息</h2>
      <span class="cnt">显示在页头与标题</span>
    </div>
    <div class="settings-body">
      <div class="sf">
        <label for="site_name">站点名称</label>
        <input type="text" id="site_name" name="site_name" value="<?= e($v['site_name']) ?>" maxlength="24" required>
        <span class="hint">默认 MIX图床，页头与浏览器标题使用</span>
      </div>
      <div class="sf">
        <label for="site_name_en">英文名</label>
        <input type="text" id="site_name_en" name="site_name_en" value="<?= e($v['site_name_en']) ?>" maxlength="40">
        <span class="hint">页头小字，建议全大写，如 MIX IMAGE HOST</span>
      </div>
      <div class="sf wide">
        <label for="base_url">直链域名</label>
        <input type="text" id="base_url" name="base_url" value="<?= e($v['base_url']) ?>" placeholder="留空则自动使用当前访问域名">
        <span class="hint">填写后，所有直链都用这个域名生成，例如 https://img.example.com</span>
      </div>
    </div>

    <div class="phead" style="border-top:1px solid var(--line)">
      <h2>上传与存储</h2>
      <span class="cnt">影响新上传的文件</span>
    </div>
    <div class="settings-body">
      <div class="sf">
        <label for="max_size_mb">单张上限（MB）</label>
        <input type="number" id="max_size_mb" name="max_size_mb" value="<?= e($v['max_size_mb']) ?>" min="1" max="200" step="1" required>
        <span class="hint">还要不超过 PHP 的 upload_max_filesize / post_max_size</span>
      </div>
      <div class="sf">
        <label for="quota_gb">空间额度（GB）</label>
        <input type="number" id="quota_gb" name="quota_gb" value="<?= e($v['quota_gb']) ?>" min="0.1" max="102400" step="any" required>
        <span class="hint">只用于前台「占用空间」进度条展示</span>
      </div>
      <div class="sf">
        <label for="rate_limit">每 IP 每小时上传上限</label>
        <input type="number" id="rate_limit" name="rate_limit" value="<?= e($v['rate_limit']) ?>" min="1" max="2000" step="1" required>
      </div>
      <div class="sf">
        <label for="thumb_size">缩略图最长边（px）</label>
        <input type="number" id="thumb_size" name="thumb_size" value="<?= e($v['thumb_size']) ?>" min="240" max="2560" step="20" required>
        <span class="hint">影响首页图库清晰度与流量</span>
      </div>
      <div class="sf wide">
        <div class="switch">
          <input type="checkbox" id="webp_copy" name="webp_copy" value="1" <?= $v['webp_copy'] ? 'checked' : '' ?>>
          <label for="webp_copy" style="margin:0">额外生成全尺寸 WebP 副本</label>
        </div>
        <span class="hint">关闭后只保留原图与缩略图，可省约 25–40% 空间；直链仍然返回原图</span>
      </div>
      <div class="sf wide">
        <div class="switch">
          <input type="checkbox" id="thumbnails" name="thumbnails" value="1" <?= $v['thumbnails'] ? 'checked' : '' ?>>
          <label for="thumbnails" style="margin:0">生成缩略图</label>
        </div>
        <span class="hint">关闭后图库直接加载原图，会更慢、更耗流量</span>
      </div>
    </div>

    <div class="phead" style="border-top:1px solid var(--line)">
      <h2>内容审核</h2>
      <span class="cnt">上传时自动检查图片与文件名</span>
    </div>
    <div class="settings-body">
      <div class="sf wide">
        <div class="switch">
          <input type="checkbox" id="moderation" name="moderation" value="1" <?= $v['moderation'] ? 'checked' : '' ?>>
          <label for="moderation" style="margin:0">开启图片审核（Sightengine）</label>
        </div>
        <span class="hint">免费额度 2000 次/月（每天 500 次）。接口超时或报错时会放行上传，并记录到 <span class="mono">data/moderation.log</span></span>
      </div>
      <div class="sf">
        <label for="se_user">Sightengine API User</label>
        <input type="text" id="se_user" name="se_user" value="<?= e($v['se_user']) ?>" placeholder="注册后在 dashboard 获取" autocomplete="off">
      </div>
      <div class="sf">
        <label for="se_secret">Sightengine API Secret</label>
        <input type="password" id="se_secret" name="se_secret" value="" placeholder="<?= $hasSecret ? '已保存，留空则不修改' : '未设置' ?>" autocomplete="new-password">
        <span class="hint">出于安全，已保存的密钥不会回显</span>
      </div>
      <div class="sf">
        <label for="mod_threshold">命中阈值</label>
        <input type="number" id="mod_threshold" name="mod_threshold" value="<?= e($v['mod_threshold']) ?>" min="0.1" max="1" step="0.05" required>
        <span class="hint">0.6 较均衡；调高更宽松，调低更严格</span>
      </div>
      <div class="sf">
        <label for="mod_mode">命中后如何处理</label>
        <select id="mod_mode" name="mod_mode">
          <option value="block" <?= $v['mod_mode'] === 'block' ? 'selected' : '' ?>>直接拒绝上传</option>
          <option value="log" <?= $v['mod_mode'] === 'log' ? 'selected' : '' ?>>仅记录日志，仍然允许上传</option>
        </select>
        <span class="hint">建议先选「仅记录」观察一段时间再改成拒绝</span>
      </div>
      <div class="sf wide">
        <label for="words">敏感词库（匹配文件名）</label>
        <textarea id="words" name="words" rows="6" spellcheck="false"><?= e($v['words']) ?></textarea>
        <span class="hint">一行一个词，<span class="mono">#</span> 开头为注释；命中时直接拒绝上传</span>
      </div>
    </div>

    <div class="phead" style="border-top:1px solid var(--line)">
      <h2>链接与地址</h2>
      <span class="cnt">改动后已有图片链接会随之变化</span>
    </div>
    <div class="settings-body">
      <div class="sf">
        <label for="link_style">直链风格</label>
        <select id="link_style" name="link_style">
          <option value="path" <?= $v['link_style'] === 'path' ? 'selected' : '' ?>>/i/abcd1234/图片.jpg（推荐）</option>
          <option value="query" <?= $v['link_style'] === 'query' ? 'selected' : '' ?>>/i.php?c=abcd1234</option>
        </select>
        <span class="hint">path 需要 Apache 重写；没有重写环境选 query</span>
      </div>
      <div class="sf">
        <div class="switch">
          <input type="checkbox" id="clean_urls" name="clean_urls" value="1" <?= $v['clean_urls'] ? 'checked' : '' ?>>
          <label for="clean_urls" style="margin:0">隐藏 .php 后缀</label>
        </div>
        <span class="hint">开启后页面地址为 /、/admin、/api/upload，需要重写支持</span>
      </div>
    </div>

    <div class="pfoot">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <button class="btn solid" type="submit">保存设置</button>
      <span class="note">保存后立即生效，无需重启</span>
    </div>
    <div class="info-row">
      <span>PHP <b><?= e(PHP_VERSION) ?></b></span>
      <span>索引 <b><?= e(store()->driver() === 'sqlite' ? 'SQLite' : 'JSON') ?></b></span>
      <span>GD / WebP <b><?= $gdWebp ? '可用' : '不可用' ?></b></span>
      <span>审核通道 <b><?= function_exists('curl_init') ? 'cURL' : (ini_get('allow_url_fopen') ? 'Stream' : '不可用') ?></b></span>
      <span>数据目录 <b class="mono">data/</b></span>
      <span>配置文件 <b class="mono"><?= is_file(settings_file()) ? 'data/settings.json' : 'inc/config.php（默认）' ?></b></span>
    </div>
  </form>

  <?php mix_footer(); ?>
</main>
</body>
</html>
