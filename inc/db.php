<?php
/**
 * 数据存储层：优先 SQLite，环境不支持时自动降级为 JSON 索引。
 * 两种驱动对上层暴露同一组 store_* 方法。
 */
declare(strict_types=1);

/** 无 mbstring 时的兜底字符串工具 */
function str_contains_i(string $haystack, string $needle): bool
{
    if ($needle === '') {
        return true;
    }
    if (function_exists('mb_stripos')) {
        return mb_stripos($haystack, $needle) !== false;
    }
    return stripos($haystack, $needle) !== false;
}

function str_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

final class Store
{
    private ?PDO $pdo = null;
    private string $driver = 'json';
    private string $jsonFile;

    public function __construct(string $dataDir)
    {
        $this->jsonFile = rtrim($dataDir, '/\\') . '/images.json';

        if (extension_loaded('pdo_sqlite')) {
            try {
                $pdo = new PDO('sqlite:' . rtrim($dataDir, '/\\') . '/mix.db');
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                $pdo->exec('PRAGMA journal_mode=WAL');
                $pdo->exec('PRAGMA busy_timeout=5000');
                $pdo->exec('CREATE TABLE IF NOT EXISTS images (
                    code       TEXT PRIMARY KEY,
                    name       TEXT    NOT NULL,
                    ext        TEXT    NOT NULL,
                    mime       TEXT    NOT NULL,
                    size       INTEGER NOT NULL DEFAULT 0,
                    width      INTEGER NOT NULL DEFAULT 0,
                    height     INTEGER NOT NULL DEFAULT 0,
                    file       TEXT    NOT NULL,
                    thumb      TEXT,
                    webp       TEXT,
                    views      INTEGER NOT NULL DEFAULT 0,
                    token      TEXT    NOT NULL,
                    ip         TEXT,
                    created_at INTEGER NOT NULL
                )');
                $pdo->exec('CREATE INDEX IF NOT EXISTS idx_images_created ON images(created_at DESC)');
                $pdo->exec('CREATE TABLE IF NOT EXISTS daily (
                    day     TEXT PRIMARY KEY,
                    views   INTEGER NOT NULL DEFAULT 0,
                    uploads INTEGER NOT NULL DEFAULT 0
                )');
                $this->pdo = $pdo;
                $this->driver = 'sqlite';
                return;
            } catch (Throwable $e) {
                $this->pdo = null;
            }
        }

        if (!is_file($this->jsonFile)) {
            file_put_contents($this->jsonFile, '{"images":[],"daily":{}}', LOCK_EX);
        }
    }

    public function driver(): string
    {
        return $this->driver;
    }

    /* ---------------- 写 ---------------- */

    public function insert(array $row): void
    {
        if ($this->pdo) {
            $st = $this->pdo->prepare('INSERT INTO images
                (code,name,ext,mime,size,width,height,file,thumb,webp,views,token,ip,created_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $st->execute([
                $row['code'], $row['name'], $row['ext'], $row['mime'],
                (int) $row['size'], (int) $row['width'], (int) $row['height'],
                $row['file'], $row['thumb'], $row['webp'],
                (int) ($row['views'] ?? 0), $row['token'], $row['ip'], (int) $row['created_at'],
            ]);
            $this->bumpDaily('uploads');
            return;
        }

        $db = $this->readJson();
        array_unshift($db['images'], $row);
        $day = date('Y-m-d', (int) $row['created_at']);
        $db['daily'][$day]['uploads'] = ($db['daily'][$day]['uploads'] ?? 0) + 1;
        $this->writeJson($db);
    }

    public function remove(string $code): ?array
    {
        $row = $this->find($code);
        if (!$row) {
            return null;
        }
        if ($this->pdo) {
            $st = $this->pdo->prepare('DELETE FROM images WHERE code = ?');
            $st->execute([$code]);
            return $row;
        }
        $db = $this->readJson();
        $db['images'] = array_values(array_filter($db['images'], static fn($i) => $i['code'] !== $code));
        $this->writeJson($db);
        return $row;
    }

    public function incView(string $code): void
    {
        if ($this->pdo) {
            $this->pdo->prepare('UPDATE images SET views = views + 1 WHERE code = ?')->execute([$code]);
            $this->bumpDaily('views');
            return;
        }
        $db = $this->readJson();
        foreach ($db['images'] as &$i) {
            if ($i['code'] === $code) {
                $i['views'] = (int) $i['views'] + 1;
                break;
            }
        }
        unset($i);
        $day = date('Y-m-d');
        $db['daily'][$day]['views'] = ($db['daily'][$day]['views'] ?? 0) + 1;
        $this->writeJson($db);
    }

    private function bumpDaily(string $field): void
    {
        $day   = date('Y-m-d');
        $col   = $field === 'views' ? 'views' : 'uploads';
        $this->pdo->prepare('INSERT OR IGNORE INTO daily (day, views, uploads) VALUES (?,0,0)')->execute([$day]);
        $this->pdo->prepare("UPDATE daily SET $col = $col + 1 WHERE day = ?")->execute([$day]);
    }

    /* ---------------- 读 ---------------- */

    public function find(string $code): ?array
    {
        if ($this->pdo) {
            $st = $this->pdo->prepare('SELECT * FROM images WHERE code = ? LIMIT 1');
            $st->execute([$code]);
            $row = $st->fetch();
            return $row ?: null;
        }
        foreach ($this->readJson()['images'] as $row) {
            if ($row['code'] === $code) {
                return $row;
            }
        }
        return null;
    }

    /** @return array<int,array> */
    public function listing(string $q = '', string $sort = 'new', int $limit = 20, int $offset = 0): array
    {
        if ($this->pdo) {
            $where = '';
            $args = [];
            if ($q !== '') {
                $where = 'WHERE name LIKE ?';
                $args[] = '%' . $q . '%';
            }
            $order = $sort === 'views' ? 'views DESC, created_at DESC' : 'created_at DESC';
            $sql = "SELECT * FROM images $where ORDER BY $order LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset);
            $st = $this->pdo->prepare($sql);
            $st->execute($args);
            return $st->fetchAll();
        }

        $rows = $this->readJson()['images'];
        if ($q !== '') {
            $rows = array_values(array_filter($rows, static fn($i) => str_contains_i((string) $i['name'], $q)));
        }
        usort($rows, static function ($a, $b) use ($sort) {
            if ($sort === 'views' && (int) $a['views'] !== (int) $b['views']) {
                return (int) $b['views'] <=> (int) $a['views'];
            }
            return (int) $b['created_at'] <=> (int) $a['created_at'];
        });
        return array_slice($rows, max(0, $offset), max(1, $limit));
    }

    public function count(string $q = ''): int
    {
        if ($this->pdo) {
            if ($q === '') {
                return (int) $this->pdo->query('SELECT COUNT(*) FROM images')->fetchColumn();
            }
            $st = $this->pdo->prepare('SELECT COUNT(*) FROM images WHERE name LIKE ?');
            $st->execute(['%' . $q . '%']);
            return (int) $st->fetchColumn();
        }
        $rows = $this->readJson()['images'];
        if ($q === '') {
            return count($rows);
        }
        return count(array_filter($rows, static fn($i) => str_contains_i((string) $i['name'], $q)));
    }

    public function bytes(): int
    {
        if ($this->pdo) {
            return (int) $this->pdo->query('SELECT COALESCE(SUM(size),0) FROM images')->fetchColumn();
        }
        $sum = 0;
        foreach ($this->readJson()['images'] as $i) {
            $sum += (int) $i['size'];
        }
        return $sum;
    }

    /** 汇总统计：图片数、今日上传、占用空间、本月/上月请求、近 7 天走势 */
    public function stats(): array
    {
        $now   = time();
        $today = date('Y-m-d');
        $month = date('Y-m');
        $prev  = date('Y-m', strtotime('first day of last month'));
        $week  = [];
        for ($i = 6; $i >= 0; $i--) {
            $week[] = date('Y-m-d', strtotime("-$i day"));
        }

        if ($this->pdo) {
            $total = (int) $this->pdo->query('SELECT COUNT(*) FROM images')->fetchColumn();
            $bytes = (int) $this->pdo->query('SELECT COALESCE(SUM(size),0) FROM images')->fetchColumn();
            $todayUp = (int) $this->pdo->query("SELECT COUNT(*) FROM images WHERE created_at >= " . (int) strtotime($today))->fetchColumn();
            $rows = $this->pdo->query('SELECT day, views, uploads FROM daily')->fetchAll();
        } else {
            $db    = $this->readJson();
            $total = count($db['images']);
            $bytes = 0;
            $todayUp = 0;
            foreach ($db['images'] as $i) {
                $bytes += (int) $i['size'];
                if ((int) $i['created_at'] >= strtotime($today)) {
                    $todayUp++;
                }
            }
            $rows = [];
            foreach (($db['daily'] ?? []) as $day => $v) {
                $rows[] = ['day' => $day, 'views' => $v['views'] ?? 0, 'uploads' => $v['uploads'] ?? 0];
            }
        }

        $monthViews = 0;
        $prevViews  = 0;
        $weekViews  = array_fill(0, 7, 0);
        $weekUps    = array_fill(0, 7, 0);
        $map        = [];
        foreach ($rows as $r) {
            $map[$r['day']] = $r;
            $ym = substr((string) $r['day'], 0, 7);
            if ($ym === $month) {
                $monthViews += (int) $r['views'];
            } elseif ($ym === $prev) {
                $prevViews += (int) $r['views'];
            }
        }
        foreach ($week as $i => $day) {
            $weekViews[$i] = (int) ($map[$day]['views'] ?? 0);
            $weekUps[$i]   = (int) ($map[$day]['uploads'] ?? 0);
        }

        return [
            'images'      => $total,
            'today'       => $todayUp,
            'bytes'       => $bytes,
            'month_views' => $monthViews,
            'prev_views'  => $prevViews,
            'week_views'  => $weekViews,
            'week_ups'    => $weekUps,
        ];
    }

    /* ---------------- JSON 驱动 ---------------- */

    private function readJson(): array
    {
        $fp = @fopen($this->jsonFile, 'r');
        if (!$fp) {
            return ['images' => [], 'daily' => []];
        }
        flock($fp, LOCK_SH);
        $raw = stream_get_contents($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
        $db = json_decode((string) $raw, true);
        if (!is_array($db)) {
            return ['images' => [], 'daily' => []];
        }
        $db['images'] = $db['images'] ?? [];
        $db['daily']  = $db['daily'] ?? [];
        return $db;
    }

    private function writeJson(array $db): void
    {
        $fp = fopen($this->jsonFile, 'c+');
        if (!$fp) {
            throw new RuntimeException('数据文件不可写');
        }
        flock($fp, LOCK_EX);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($db, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function store(): Store
{
    static $s = null;
    if ($s === null) {
        $s = new Store(data_dir());
    }
    return $s;
}
