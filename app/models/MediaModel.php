<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;
use Nb\Core\Str;

/**
 * 媒体库
 */
final class MediaModel
{
    /** 允许上传的类型（不含 svg，避免脚本注入） */
    public const ALLOWED = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ];

    public static function paginate(array $filters = [], int $page = 1, int $perPage = 24): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(96, $perPage));

        $query = DB::table('media');

        if (!empty($filters['keyword'])) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $filters['keyword']) . '%';
            $query->whereRaw('`name` LIKE ?', [$keyword]);
        }

        $total = $query->count();

        $items = $total === 0 ? [] : $query
            ->orderBy('id', 'DESC')
            ->limit($perPage)
            ->offset(($page - 1) * $perPage)
            ->get();

        foreach ($items as &$item) {
            $item['size_text'] = self::sizeText((int) $item['size']);
            $item['is_image']  = str_starts_with((string) $item['mime'], 'image/');
            $item['date']      = date('Y-m-d', strtotime((string) $item['create_time']) ?: time());
        }
        unset($item);

        return [
            'items' => $items,
            'pager' => [
                'total'    => $total,
                'page'     => $page,
                'per_page' => $perPage,
                'pages'    => (int) ceil($total / $perPage),
            ],
        ];
    }

    /**
     * 保存单个上传文件
     *
     * @return array{ok:bool, message:string, id:int, url:string}
     */
    public static function store(array $file, int $userId): array
    {
        $fail = static fn (string $message): array => ['ok' => false, 'message' => $message, 'id' => 0, 'url' => ''];

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return $fail(self::uploadError((int) ($file['error'] ?? 0)));
        }

        $original = (string) ($file['name'] ?? 'file');
        $tmp      = (string) ($file['tmp_name'] ?? '');
        $size     = (int) ($file['size'] ?? 0);
        $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION));

        if (!isset(self::ALLOWED[$ext])) {
            return $fail('只允许上传 jpg / jpeg / png / gif / webp 图片');
        }

        if (!is_file($tmp)) {
            return $fail('上传文件不存在');
        }

        $maxMb = max(1, (int) setting('storage.max_size', '5'));
        if ($size > $maxMb * 1024 * 1024) {
            return $fail('图片不能超过 ' . $maxMb . 'MB');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) $finfo->file($tmp);

        if (!in_array($mime, self::ALLOWED, true)) {
            return $fail('文件类型不合法：' . $mime);
        }

        $hash     = sha1_file($tmp) ?: '';
        $existing = $hash === '' ? null : DB::table('media')->where('hash', $hash)->first();

        if ($existing !== null) {
            return ['ok' => true, 'message' => '已存在相同图片，直接复用', 'id' => (int) $existing['id'], 'url' => (string) $existing['url']];
        }

        $relativeDir = '/uploads/' . date('Y/m');
        $absoluteDir = NB_ROOT . $relativeDir;

        if (!is_dir($absoluteDir) && !@mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
            return $fail('无法创建上传目录，请检查 uploads 目录权限');
        }

        $filename = date('d') . '-' . Str::random(16) . '.' . $ext;
        $target   = $absoluteDir . '/' . $filename;

        if (!@move_uploaded_file($tmp, $target)) {
            return $fail('文件保存失败，请检查目录权限');
        }

        @chmod($target, 0644);

        $width = $height = 0;
        $info  = @getimagesize($target);
        if (is_array($info)) {
            $width  = (int) $info[0];
            $height = (int) $info[1];
        }

        $url = $relativeDir . '/' . $filename;

        $id = DB::table('media')->insert([
            'user_id'     => $userId,
            'name'        => mb_substr($original, 0, 120),
            'path'        => $url,
            'url'         => $url,
            'mime'        => $mime,
            'ext'         => $ext,
            'size'        => $size,
            'width'       => $width,
            'height'      => $height,
            'hash'        => $hash,
            'create_time' => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'message' => '上传成功', 'id' => $id, 'url' => $url];
    }

    /** 删除媒体：先删文件再删记录 */
    public static function delete(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        $media = DB::table('media')->where('id', $id)->first();

        if ($media === null) {
            return false;
        }

        $path = (string) $media['path'];

        if (str_starts_with($path, '/uploads/')) {
            $absolute = realpath(NB_ROOT . $path);
            $root     = realpath(NB_ROOT . '/uploads');

            if ($absolute !== false && $root !== false && str_starts_with($absolute, $root) && is_file($absolute)) {
                @unlink($absolute);
            }
        }

        DB::table('media')->where('id', $id)->delete();

        return true;
    }

    public static function sizeText(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024) . ' KB';
        }

        return $bytes . ' B';
    }

    private static function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '文件超出服务器上传限制',
            UPLOAD_ERR_PARTIAL   => '文件只上传了一部分，请重试',
            UPLOAD_ERR_NO_FILE   => '没有选择文件',
            UPLOAD_ERR_NO_TMP_DIR => '缺少临时目录',
            UPLOAD_ERR_CANT_WRITE => '写入磁盘失败',
            default              => '上传失败（错误码 ' . $code . '）',
        };
    }
}
