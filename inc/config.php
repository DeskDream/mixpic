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

    // 内容审核：开启后上传时调用 Sightengine 检查图片
    // 免费额度 2000 次/月（每天 500），在 /settings 里填 api_user / api_secret
    'moderation'   => false,
    'se_user'      => '',
    'se_secret'    => '',
    // 命中阈值（0–1），越大越宽松
    'mod_threshold' => 0.6,
    // 命中后：block = 直接拒绝上传；log = 只写 data/moderation.log，图片照常保存
    'mod_mode'     => 'block',
    // 审核接口地址（一般不用改）
    'mod_endpoint' => 'https://api.sightengine.com/1.0/check.json',
    // 使用的模型：裸露 / 武器·毒品·酒精 / 血腥，逗号分隔
    'mod_models'   => 'nudity-2.1,wad,gore-2.0',

    // 敏感词库（文件名匹配）。后台保存后会写入 data/words.txt 并覆盖这里
    'bad_words'    => ['博彩', '赌博', '代开发票', '办证', '裸聊', '约炮', '枪支', '毒品', '洗钱', '刷单'],

    // 时区
    'timezone'     => 'Asia/Shanghai',
];
