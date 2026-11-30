# MIX图床 / MIX IMAGE HOST

一个自托管的 PHP 图床：免登录上传，拖进来就拿到直链、Markdown、HTML；原图保留，自动生成 WebP 副本与缩略图。

- 前台：`/`
- 后台：`/admin`（首次访问先到 `/login` 设置密码）
- 设置：`/settings`

---

## 功能

| 模块 | 说明 |
|---|---|
| 上传 | 拖拽 / 点击 / `Ctrl+V` 粘贴，支持批量，单请求最多 20 张，带实时进度 |
| 链接 | 直链、Markdown、HTML、BBCode 一键复制 |
| 图库 | 错落网格、文件名搜索、按最新/访问量排序、灯箱、加载更多 |
| 删除 | 访客凭本机保存的上传凭证删除自己传的图；管理员可删任意图 |
| 后台 | 全部图片列表、分页、删除、图片总数 / 占用空间 / 本月请求 / 今日新增 |
| 设置 | 站点名称、直链域名、上传上限、空间额度、限流、缩略图、链接风格 |
| 其它 | 深浅色主题、空状态设计、WebP/缩略图自动生成、访问计次 |

索引优先用 SQLite；服务器没有 `pdo_sqlite` 时自动降级为 JSON 索引，功能不变。

---

## 环境要求

- PHP **8.0+**
- 扩展：`fileinfo`、`gd`（需带 WebP 支持）、`mbstring`（可选）、`exif`（可选，JPEG 方向校正）
- 数据库：`pdo_sqlite`（推荐，没有则用 JSON 索引）
- `data/` 目录可写
- Apache 需开启 `mod_rewrite` 且 `AllowOverride All`；Nginx 需手动配置（见下文）

---

## 快速开始

1. 把压缩包解压到网站根目录（或子目录）。
2. 确保 `data/` 可写：
   ```bash
   chmod -R 775 data
   chown -R www-data:www-data data   # 按实际运行用户调整
   ```
3. 浏览器打开站点，点右上角「登录」，首次会要求**设置管理员密码**（≥ 8 位，以 `password_hash` 存到 `data/admin.hash`）。
4. 进 `/settings` 把站点名称、直链域名、空间额度改成你的实际值。
5. 开始上传。

---

## 目录结构

```
.htaccess              重写：/i/ 直链、隐藏 .php、封禁 data/ 与 inc/
index.php              首页（前台）
i.php                  图片出口：计次、缓存协商、强制下载
login.php              登录 / 首次设置密码
logout.php
admin.php              后台图片列表
settings.php           后台设置
inc/
  config.php           出厂默认配置
  db.php               存储层（SQLite / JSON）
  functions.php        公共函数：上传、图片处理、URL、鉴权
  partials.php         页面骨架与页头页脚
api/
  upload.php           上传
  list.php             图库分页
  stats.php            统计数据
  delete.php           删除
assets/
  css/app.css
  js/app.js
data/                  ← 运行时生成，勿放进版本库
  .htaccess            拒绝外部访问
  mix.db               SQLite 索引（或 images.json）
  uploads/YYYY/MM/     原图、缩略图、WebP 副本
  settings.json        后台设置覆盖值
  admin.hash           管理员密码哈希
  rate.json            限流记录
```

---

## 配置

配置分两层：`inc/config.php` 是出厂默认值，后台保存的值写入 `data/settings.json` 并覆盖同名项。**删掉 `settings.json` 即恢复出厂设置。**

### 后台可改（`/settings`）

| 键 | 说明 | 默认 |
|---|---|---|
| `site_name` | 站点名称，页头与标题 | MIX图床 |
| `site_name_en` | 页头小字，建议全大写 | MIX IMAGE HOST |
| `base_url` | 直链域名，留空自动取访问域名 | 空 |
| `max_size` | 单张上限 | 20 MB |
| `quota_bytes` | 空间额度（只用于进度条展示） | 500 GB |
| `rate_limit` | 每 IP 每小时上传张数 | 60 |
| `thumb_size` | 缩略图最长边 | 720 px |
| `webp_copy` | 是否生成全尺寸 WebP 副本 | 开 |
| `thumbnails` | 是否生成缩略图 | 开 |
| `link_style` | `path`：`/i/abcd1234/图.jpg`；`query`：`/i.php?c=abcd1234` | path |
| `clean_urls` | 隐藏 `.php`（`/admin`、`/api/upload`） | 开 |
| `moderation` | 开启图片审核（Sightengine） | 关 |
| `se_user` / `se_secret` | Sightengine 的 API User / Secret | 空 |
| `mod_threshold` | 命中阈值，越大越宽松 | 0.6 |
| `mod_mode` | `block` 拒绝上传 / `log` 只记日志 | block |

### 只能改文件（`inc/config.php`）

| 键 | 说明 |
|---|---|
| `timezone` | 时区，默认 `Asia/Shanghai` |
| `allowed` | 允许的 MIME → 扩展名映射（默认 jpg/png/gif/webp/avif） |

> 这两项属于底层参数，改错会导致站点报错，所以没放进后台。

---

## 服务器配置

### Apache

`AllowOverride All` 即开即用，`.htaccess` 已包含：

```apache
RewriteRule ^(data|inc)/ - [F,L]
RewriteRule ^i/([A-Za-z0-9]+)/.*$ i.php?c=$1 [L,QSA]
RewriteRule ^(api/[A-Za-z0-9_-]+)$ $1.php [L,QSA]
RewriteRule ^([A-Za-z0-9_-]+)$ $1.php [L,QSA]
```

### Nginx

没有 `.htaccess`，需要手动加：

```nginx
root /var/www/mix;
index index.php;

# 隐藏 .php / 直链
rewrite ^/i/([A-Za-z0-9]+)/.*$ /i.php?c=$1 last;
rewrite ^/api/([A-Za-z0-9_-]+)$ /api/$1.php last;
rewrite ^/([A-Za-z0-9_-]+)$ /$1.php last;

# 禁止访问数据与包含目录
location ~ ^/(data|inc)/ { deny all; }

location ~ \.php$ {
    include fastcgi_params;
    fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
}

client_max_body_size 25m;   # 要大于 max_size
```

如果服务器不支持重写，把后台的 `clean_urls` 关掉、`link_style` 选 `query` 即可照常运行。

---

## API

| 方法 | 地址 | 说明 |
|---|---|---|
| POST | `/api/upload` | 字段 `files[]`，可多张，单请求 ≤ 20 |
| GET | `/api/list` | `q`、`sort=new\|views`、`offset`、`limit`（≤48） |
| GET | `/api/stats` | 图片数、占用空间、本月请求、近 7 天走势 |
| POST | `/api/delete` | JSON `{code, token}`；管理员登录态可省略 token |

上传示例：

```bash
curl -F "files[]=@photo.jpg" https://img.example.com/api/upload
```

返回：

```json
{
  "ok": true,
  "items": [{
    "code": "9aedc1c8",
    "name": "photo.jpg",
    "url": "https://img.example.com/i/9aedc1c8/photo.jpg",
    "thumb": "https://img.example.com/i/9aedc1c8/photo.jpg?v=thumb",
    "webp": "https://img.example.com/i/9aedc1c8/photo.jpg?v=webp",
    "md": "![photo](https://img.example.com/i/9aedc1c8/photo.jpg)",
    "width": 1000, "height": 667,
    "size": 185210, "size_h": "181 KB",
    "token": "e88eb507…"
  }],
  "stats": { "images": 1, "today": 1 }
}
```

`token` 是删除凭证，只在本次响应返回，前端存在浏览器 `localStorage` 里。

---

## 图片地址规则

| 地址 | 内容 |
|---|---|
| `/i/<code>/<文件名>` | 原图，字节与上传时完全一致 |
| `/i/<code>/<文件名>?v=thumb` | 720px WebP 缩略图，图库使用 |
| `/i/<code>/<文件名>?v=webp` | 全尺寸 WebP 副本（未生成时回退原图） |
| `/i/<code>/<文件名>?dl=1` | 以原文件名下载 |

- 只有**原图**请求会累加访问次数，缩略图不计。
- 响应带 `Cache-Control: immutable` 与 `ETag`，命中缓存返回 304。
- 删除后浏览器/CDN 里已缓存的副本仍可能显示，属正常缓存行为。

---

## 内容审核

上传时有两个检查点，都在 `/settings` 里配置：

**1. 敏感词（本地，免费）**

- 词库在 `data/words.txt`，一行一个，`#` 开头为注释；首次保存设置时自动生成
- 只匹配**文件名**，命中直接拒绝并返回命中的词
- 不依赖任何外部服务，零延迟；编辑器保存务必选「UTF-8 无 BOM」

**2. 图片审核（Sightengine，可选）**

- 免费额度 2000 次/月（每天上限 500），注册后在 dashboard 拿 `api_user` / `api_secret` 填进设置页
- 模型：`nsfw,wad`（裸露 / 色情、武器 / 毒品），命中阈值默认 0.6
- 命中后按 `mod_mode` 处理：`block` 直接拒绝，`log` 只写日志（建议先用 `log` 观察）
- **接口异常（超时、5xx、密钥错）一律放行**，只记日志，避免第三方抖动导致谁都传不了图；日志在 `data/moderation.log`
- 服务器需要 cURL 或 `allow_url_fopen`，设置页底部「审核通道」会显示当前可用性

## 数据与备份

需要备份的全部内容：

```
data/mix.db          图片索引（或 data/images.json）
data/uploads/        原图与衍生文件
data/settings.json   后台设置
data/admin.hash      管理员密码
data/words.txt       敏感词库
data/moderation.log  审核日志（可选）
```

迁移到新服务器：整包上传代码 → 覆盖 `data/` → 若换了域名，改后台「直链域名」。图片文件路径与索引里存的是相对路径，换域名不影响已上传的图。

---

## 常见问题

**上传报 413 / 上传没反应**
PHP 的 `post_max_size` 和 `upload_max_filesize` 要大于单张上限；Nginx 还要调 `client_max_body_size`。

**`/i/...` 直链 404**
重写没生效。确认 `AllowOverride All` + `mod_rewrite`；Nginx 按上面的规则配置；实在不行把 `link_style` 改成 `query`。

**页面空白 / 提示 data 不可写**
给 `data/` 写权限，并确认 PHP 运行用户与你 chown 的用户一致。

**改了设置但前台没变化**
设置保存在 `data/settings.json`，确认写入成功；样式类改动刷新即可，资源已按时间戳自动更新版本号。

**忘了后台密码**
删除 `data/admin.hash`，重新打开 `/login` 会回到“设置管理员密码”流程。

**占用空间和实际磁盘不一致**
卡片统计的是图片文件总大小，不含缩略图/WebP 衍生文件；额度只是展示用的软限制，不会阻止上传。

**图库缩略图模糊 / 想省空间**
在设置页调大缩略图边长，或关闭「额外生成全尺寸 WebP 副本」（约省 25–40% 空间）。

**能上传但后台看不到**
刷新后台页面；如果索引降级成了 JSON，检查 `data/images.json` 是否可写。

---

## 安全说明

- `data/`、`inc/` 被 `.htaccess` 与 Nginx 规则双重封禁；数据文件不是可执行文件。
- 上传做 MIME（finfo）+ `getimagesize` 双重校验、扩展名白名单、随机文件名，不保留用户原始文件名作为磁盘名。
- 全站按 IP 限流（默认 60 张/小时），后台表单带 CSRF token，密码用 `password_hash` 存储。
- 建议开启 HTTPS；`base_url` 填 HTTPS 域名可保证直链不被浏览器标记为不安全内容。

---

版本：v1.0.0
