<?php
/**
 * MIX图床 / MIX IMAGE HOST — 默认配置
 * 这里的值只是出厂默认；后台「设置」页保存的内容会写入 data/settings.json
 * 并覆盖同名项，无需改动本文件。
 */
return [
    // 站点名称
    'site_name'    => 'MIX图床',
    'site_name_en' => 'MIX IMAGE HOST',

    // 直链域名（不带结尾斜杠）。留空 = 自动使用当前访问域名
    'base_url'     => '',

    // 直链风格：path = /i/abcd1234/图片.jpg（需要 Apache 重写）
    //           query = /i.php?c=abcd1234（无重写环境用这个）
    'link_style'   => 'path',

    // 隐藏 .php 后缀：true 时页面地址为 /、/admin、/api/upload
    // 需要 Apache 重写；没有重写环境请改为 false，会退回 /index.php 形式
    'clean_urls'   => true,

    // 单张图片大小上限（字节）
    'max_size'     => 20 * 1024 * 1024,

    // 空间额度，仅用于前台进度条展示
    'quota_bytes'  => 500 * 1024 * 1024 * 1024,

    // 保存时额外生成 WebP 副本 / 缩略图（依赖 GD 扩展）
    'webp_copy'    => true,
    'thumbnails'   => true,

    // 缩略图最长边（像素）
    'thumb_size'   => 720,

    // 允许上传的图片类型
    'allowed'      => [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ],

    // 同一 IP 每小时最多上传张数
    'rate_limit'   => 60,

    // 时区
    'timezone'     => 'Asia/Shanghai',
];
