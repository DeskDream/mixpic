<?php
/**
 * 登录 / 首次设置管理员密码
 */
declare(strict_types=1);

require __DIR__ . '/inc/functions.php';
require __DIR__ . '/inc/partials.php';
boot();

if (admin_logged()) {
    header('Location: ' . page_url('admin'));
    exit;
}

$setup = !admin_exists();
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $pw  = (string) ($_POST['password'] ?? '');
    $pw2 = (string) ($_POST['password2'] ?? '');
    $tries = (int) ($_SESSION['login_tries'] ?? 0);

    if (!csrf_ok($_POST['csrf'] ?? null)) {
        $error = '页面已过期，请重新提交';
    } elseif ($tries >= 8) {
        $error = '尝试次数过多，请关闭浏览器后再试';
    } elseif ($setup) {
        if (str_len($pw) < 8) {
            $error = '密码至少 8 位';
        } elseif ($pw !== $pw2) {
            $error = '两次输入的密码不一致';
        } else {
            admin_set_password($pw);
            $_SESSION['admin'] = true;
            session_regenerate_id(true);
            header('Location: ' . page_url('admin'));
            exit;
        }
    } elseif (admin_verify($pw)) {
        $_SESSION['admin'] = true;
        unset($_SESSION['login_tries']);
        session_regenerate_id(true);
        header('Location: ' . page_url('admin'));
        exit;
    } else {
        $_SESSION['login_tries'] = $tries + 1;
        $error = '密码不正确';
    }
}
?>
<?php mix_head($setup ? '初始化' : '登录'); ?>
<?php mix_header('bare'); ?>

<main class="wrap">
  <div class="auth">
    <form class="box" method="post" action="<?= e(page_url('login')) ?>">
      <h1><?= $setup ? '设置管理员密码' : '登录后台' ?></h1>
      <p class="sub"><?= $setup
          ? '第一次使用，先为后台设置一个密码。密码只保存在服务器上，忘记可删除 data/admin.hash 后重新设置。'
          : '输入管理员密码，管理全部图片与统计数据。' ?></p>

      <?php if ($error !== ''): ?>
        <div class="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <div class="field">
        <label for="password">密码</label>
        <input type="password" id="password" name="password" autocomplete="<?= $setup ? 'new-password' : 'current-password' ?>" required autofocus>
      </div>
      <?php if ($setup): ?>
        <div class="field">
          <label for="password2">确认密码</label>
          <input type="password" id="password2" name="password2" autocomplete="new-password" required>
        </div>
      <?php endif; ?>
      <button class="btn solid" type="submit"><?= $setup ? '设置并进入' : '登录' ?></button>
    </form>
  </div>
</main>

<script>
  var tb = document.getElementById('theme');
  if (tb) tb.addEventListener('click', function () {
    var r = document.documentElement;
    r.dataset.theme = r.dataset.theme === 'dark' ? 'light' : 'dark';
    try { localStorage.setItem('mix-theme', r.dataset.theme); } catch (e) {}
  });
</script>
</body>
</html>
